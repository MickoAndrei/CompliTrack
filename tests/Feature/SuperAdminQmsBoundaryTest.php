<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\User;
use App\Services\DocumentStorageDiagnostics;
use App\Services\QmsRepositoryPolicy;
use App\Services\SystemSettingsService;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class SuperAdminQmsBoundaryTest extends TestCase
{
    private function actor(int $role): User
    {
        $user = new User(['fullName' => 'Boundary test', 'roleId' => $role, 'isActive' => true]);
        $user->setAttribute('_id', new ObjectId());
        return $user;
    }

    public function test_super_admin_cannot_access_repository_metadata_or_document_paths(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0));
        $id = (string) new ObjectId();
        foreach (["/api/v1/documents", "/api/v1/documents/tree", "/api/v1/documents/audit-folders",
            "/api/v1/documents/folders/$id", "/api/v1/documents/$id", "/api/v1/documents/$id/download",
            "/api/v1/documents/$id/verify-checksum"] as $path) {
            $this->getJson($path)->assertForbidden()->assertJsonMissing(['name' => 'Confidential']);
        }
        $this->postJson('/api/v1/documents/folders', [])->assertForbidden();
        $this->patchJson("/api/v1/documents/folders/$id/star", [])->assertForbidden();
        $this->postJson("/api/v1/documents/$id/editor", [])->assertForbidden();
        $this->assertSame([], app(QmsRepositoryPolicy::class)->navigation($this->actor(0)));
    }

    public function test_repository_routes_retain_all_three_non_ict_roles(): void
    {
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/api/v1/documents/tree', 'GET'));
        $this->assertContains('role:1,2,3', $route->gatherMiddleware());
        $this->withoutMiddleware(SystemAccess::class);
        $this->mock(\App\Http\Controllers\Api\V1\QmsArchiveController::class)
            ->shouldReceive('tree')->times(3)->andReturn(response()->json(['delegated' => true]));
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role))->getJson('/api/v1/documents/tree')
                ->assertOk()->assertJsonPath('delegated', true);
        }
    }

    public function test_storage_pages_show_diagnostics_only_to_super_admins(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0));
        $this->mock(SystemSettingsService::class)->shouldReceive('read')->andReturn([
            'lastBackup' => ['file' => 'private-backup.ctbackup', 'completedAt' => '2026-01-01T00:00:00Z'],
            'lastRestoreDrillAt' => '2026-01-02T00:00:00Z',
        ]);
        $root = storage_path('framework/testing/storage-probe-'.bin2hex(random_bytes(8)));
        mkdir($root, 0775, true);
        config(['filesystems.disks.local.root' => $root, 'system.timezone' => 'UTC']);
        $this->beforeApplicationDestroyed(fn () => rmdir($root));

        $overview = $this->get('/super-admin/documents')->assertOk()
            ->assertSee('Document Storage')->assertSee('Super Admin access')->assertSee('Operational')
            ->assertSee('Jan 1, 2026 00:00:00 UTC')->assertSee('Jan 2, 2026 00:00:00 UTC')
            ->assertSee('href="/super-admin/dashboard#system-health"', false)
            ->assertDontSee('ICT')->assertDontSee('private-backup.ctbackup')->assertDontSee('Browse authorized records');
        $this->assertDoesNotMatchRegularExpression('/<h2\b[^>]*>\s*Document Storage\s*<\/h2>/', $overview->getContent());
        $this->get('/super-admin/documents/storage-status')->assertOk()
            ->assertSee('Capacity and utilization')->assertSee('Operational')->assertSee('free of')
            ->assertSee('<meter class="storage-usage-meter"', false)->assertDontSee($root);
        $this->get('/super-admin/documents/integrity')->assertOk()->assertSee('Test file checksum verification')->assertSee('Not run');
        $this->post('/super-admin/documents/integrity')->assertRedirect('/super-admin/documents/integrity');
        $this->get('/super-admin/documents/integrity')->assertOk()->assertSee('Verified');
        $this->get('/super-admin/documents')->assertOk()->assertSee('Verified');
        $this->assertSame([], glob($root.'/.storage-probe-*'));

        config(['filesystems.disks.local.root' => $root.'/missing']);
        $this->get('/super-admin/documents/storage-status')->assertOk()->assertSee('Unavailable')->assertSee('Capacity unavailable')
            ->assertDontSee('<meter', false);
        $this->post('/super-admin/documents/integrity')->assertRedirect('/super-admin/documents/integrity');
        $this->get('/super-admin/documents/integrity')->assertOk()->assertSee('Verification failed');
        $this->get('/super-admin/dashboard')->assertOk()->assertSee('Active accounts')->assertSee('Accounts not active')
            ->assertSee('id="system-health"', false)
            ->assertDontSee('Active Audits')
            ->assertDontSee('Department Compliance')->assertDontSee('Open CARs');
        $this->actingAs($this->actor(1))->get('/super-admin/documents/integrity')->assertForbidden();
        $this->post('/super-admin/documents/integrity')->assertForbidden();
    }

    public function test_storage_meter_changes_level_at_capacity_thresholds(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0));

        $diagnostics = $this->mock(DocumentStorageDiagnostics::class);
        $diagnostics->shouldReceive('availability')->andReturn(['status' => 'Operational', 'detail' => '']);

        foreach ([['79.9', 'normal'], ['80', 'elevated'], ['90', 'elevated'], ['90.1', 'high']] as [$percent, $level]) {
            $diagnostics->shouldReceive('capacity')->once()->andReturn([
                'total' => 1000,
                'free' => 1000 - 10 * (float) $percent,
                'usedPercent' => (float) $percent,
            ]);
            $this->get('/super-admin/documents/storage-status')->assertOk()
                ->assertSee('data-usage="'.$level.'" min="0" max="100" value="'.$percent.'"', false);
        }
    }
}
