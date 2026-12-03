<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\User;
use App\Services\QmsRepositoryPolicy;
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

    public function test_storage_pages_are_restricted_and_show_unmonitored_values(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0));
        $this->get('/super-admin/documents')->assertOk()->assertSee('Document Storage')->assertSee('Not monitored')->assertDontSee('Browse authorized records');
        $this->get('/super-admin/documents/storage-status')->assertOk()->assertSee('Capacity and utilization')->assertSee('Not monitored');
        $this->get('/super-admin/documents/integrity')->assertOk()->assertSee('Checksum verification')->assertSee('Not recorded');
        $this->get('/super-admin/dashboard')->assertOk()->assertSee('Storage capacity and utilization: Not monitored.')
            ->assertDontSee('536870912')->assertDontSee('Department Compliance')->assertDontSee('Active Audits')->assertDontSee('Open CARs');
        $this->actingAs($this->actor(1))->get('/super-admin/documents/integrity')->assertForbidden();
    }
}
