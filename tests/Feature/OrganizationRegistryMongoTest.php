<?php

namespace Tests\Feature;

use App\Models\{Campus, College, Department, User};
use Illuminate\Support\Facades\{DB, File};
use Tests\TestCase;

class OrganizationRegistryMongoTest extends TestCase
{
    private ?string $databaseName = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') { $this->markTestSkipped('Requires isolated MongoDB.'); }
        if (!str_contains((string) config('database.connections.mongodb.dsn'), '127.0.0.1:27018')) {
            throw new \RuntimeException('Registry tests require the isolated loopback MongoDB on port 27018.');
        }
        $this->databaseName = 'complitrack_registry_test_'.bin2hex(random_bytes(5));
        config(['database.connections.mongodb.database' => $this->databaseName,
            'system.path' => storage_path('framework/testing/'.$this->databaseName)]);
        $compiled = storage_path('framework/testing/'.$this->databaseName.'/views');
        File::ensureDirectoryExists($compiled);
        config(['view.compiled' => $compiled]);
        DB::purge('mongodb');
        $this->assertSame($this->databaseName, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        if ($this->databaseName) {
            $database = DB::connection('mongodb')->getMongoDB();
            if ($database->getDatabaseName() === $this->databaseName && str_starts_with($this->databaseName, 'complitrack_registry_test_')) { $database->drop(); }
            DB::purge('mongodb');
        }
        parent::tearDown();
    }

    private function actor(int $role = 0): User
    {
        return User::create(['fullName' => 'Registry fixture', 'roleId' => $role, 'isActive' => true]);
    }

    public function test_logging_failure_rolls_back_each_organization_level_and_its_log(): void
    {
        $this->actingAs($this->actor());
        $campus = Campus::create(['campusName' => 'Parent Campus', 'campusKey' => 'parent', 'isActive' => true]);
        $college = College::create(['collegeName' => 'Parent College', 'collegeCode' => 'PARENT', 'campusId' => $campus->getKey(), 'isActive' => true]);
        $payloads = [
            ['level' => 'campus', 'name' => 'New Campus', 'code' => 'NEW-CAMPUS', 'campusType' => 'major'],
            ['level' => 'college', 'name' => 'New College', 'code' => 'NEW-COLLEGE', 'parentId' => (string) $campus->getKey()],
            ['level' => 'unit', 'name' => 'New Department', 'code' => 'NEW-UNIT', 'parentId' => (string) $college->getKey(), 'kind' => 'academic_department'],
        ];
        $this->mock(\App\Services\AuditLogService::class, function ($mock) {
            $mock->shouldReceive('record')->times(3)->andReturnUsing(function (...$arguments) {
                (new \App\Services\AuditLogService())->record(...$arguments);
                throw new \RuntimeException('Synthetic logging failure after insertion');
            });
        });
        foreach ($payloads as $payload) {
            $this->postJson('/api/v1/organizations', $payload)->assertStatus(500);
            $this->assertSame(1, Campus::count());
            $this->assertSame(1, College::count());
            $this->assertSame(0, Department::count());
            $this->assertSame(0, \App\Models\AuditLog::count());
        }
        $this->app->instance(\App\Services\AuditLogService::class, new \App\Services\AuditLogService());
        foreach ($payloads as $payload) { $this->postJson('/api/v1/organizations', $payload)->assertCreated(); }
        $this->assertSame(2, Campus::count());
        $this->assertSame(2, College::count());
        $this->assertSame(1, Department::count());
        $this->assertSame(3, \App\Models\AuditLog::count());
    }

    public function test_departments_links_redirect_and_registry_is_super_admin_only(): void
    {
        foreach (['/super-admin/departments', '/super-admin/organizations'] as $path) { $this->getJson($path)->assertUnauthorized(); }
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role));
            $this->getJson('/super-admin/departments')->assertForbidden();
            $this->getJson('/super-admin/organizations')->assertForbidden();
            $this->postJson('/api/v1/organizations', ['level' => 'campus', 'name' => 'Denied', 'code' => 'DENIED'])->assertForbidden();
        }
        $this->actingAs($this->actor());
        $tab = str_repeat('a', 32);
        $this->get('/super-admin/departments?_tab='.$tab)->assertRedirect('/super-admin/organizations?_tab='.$tab);
        $this->get('/super-admin/organizations')->assertOk()->assertSee('Organization Registry')->assertSee('Departments / Office units')
            ->assertSee('Rows per page')->assertSee('Administrative scope')->assertDontSee('href="/super-admin/departments"', false);
        $this->actingAs($this->actor(1))->get('/admin/departments')->assertRedirect('/admin/organizations');
        $this->get('/admin/organizations')->assertOk()->assertSee('Organization Registry')->assertDontSee('Register organization')->assertDontSee('Administrative scope');
    }

    public function test_admin_registry_data_remains_within_authorized_scope(): void
    {
        $campus = Campus::create(['campusName' => 'Campus', 'campusKey' => 'campus', 'isActive' => true]);
        $college = College::create(['collegeName' => 'College', 'collegeCode' => 'COL', 'campusId' => $campus->getKey(), 'isActive' => true, 'pilotEnabled' => true]);
        $units = [];
        foreach (['Allowed', 'Outside'] as $name) {
            $units[] = Department::create(['departmentName' => $name, 'departmentCode' => strtoupper($name),
                'campusId' => $campus->getKey(), 'collegeId' => $college->getKey(),
                'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]);
        }
        $admin = User::create(['fullName' => 'Scoped admin', 'roleId' => 1, 'isActive' => true,
            'administrativeScopes' => [['level' => 'unit', 'organizationId' => (string) $units[0]->getKey()]]]);
        $this->actingAs($admin)->getJson('/api/v1/organizations')->assertOk()
            ->assertJsonPath('canManage', false)->assertJsonCount(1, 'units')
            ->assertJsonPath('units.0.departmentName', 'Allowed')->assertJsonMissing(['departmentName' => 'Outside']);
    }

    public function test_registration_enforces_college_parent_for_departments_and_offices(): void
    {
        $this->actingAs($this->actor());
        $campus = Campus::create(['campusName' => 'Campus', 'campusKey' => 'campus', 'isActive' => true]);
        $college = College::create(['collegeName' => 'College', 'collegeCode' => 'COL', 'campusId' => $campus->getKey(), 'campusName' => 'Campus', 'isActive' => true]);
        $payload = ['level' => 'unit', 'name' => 'Office', 'code' => 'OFFICE', 'kind' => 'college_office'];
        $this->postJson('/api/v1/organizations', $payload + ['parentLevel' => 'campus', 'parentId' => (string) $campus->getKey()])->assertUnprocessable();
        $this->postJson('/api/v1/organizations', $payload + ['parentLevel' => 'university', 'kind' => 'system_office'])->assertUnprocessable();
        $created = $this->postJson('/api/v1/organizations', $payload + ['parentId' => (string) $college->getKey()])->assertCreated();
        $this->assertSame((string) $college->getKey(), (string) Department::findOrFail($created->json('data.id') ?? $created->json('data._id'))->collegeId);
        $this->postJson('/api/v1/organizations', ['level' => 'college', 'name' => 'Department Office', 'code' => 'DO', 'kind' => 'department_office', 'parentId' => (string) $campus->getKey()])->assertCreated();
    }

    public function test_registered_unit_management_preserves_existing_department_records_and_guards(): void
    {
        $this->actingAs($this->actor());
        $campus = Campus::create(['campusName' => 'Synthetic Campus', 'campusKey' => 'SYN', 'isActive' => true]);
        $college = College::create(['collegeName' => 'Synthetic College', 'collegeCode' => 'SYN', 'campusId' => $campus->getKey(), 'campusName' => $campus->campusName, 'isActive' => true]);
        $payload = ['level' => 'unit', 'name' => 'Synthetic Department', 'code' => 'SYN-UNIT', 'parentId' => (string) $college->getKey(), 'kind' => 'academic_department'];
        $created = $this->postJson('/api/v1/organizations', $payload)->assertCreated();
        $id = $created->json('data.id') ?? $created->json('data._id');
        $unit = Department::findOrFail($id);
        $this->assertTrue(\App\Models\AuditLog::where('entityType', 'department')->where('action', 'Registered organization')->where('domain', 'system')->exists());
        $this->assertSame((string) $college->getKey(), (string) $unit->collegeId);
        $this->getJson('/api/v1/departments?search=SYN-UNIT')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/organizations', array_replace($payload, ['code' => 'SYN-DUPLICATE']))->assertUnprocessable();
        $this->postJson('/api/v1/organizations', array_replace($payload, ['name' => 'Different name']))->assertUnprocessable();
        $other = Department::create(['departmentCode' => 'OTHER', 'departmentName' => 'Existing sibling', 'collegeId' => $college->getKey(), 'isActive' => true]);
        $this->patchJson('/api/v1/organizations/unit/'.$id, ['name' => $other->departmentName])->assertUnprocessable();
        $this->patchJson('/api/v1/organizations/unit/'.$id, ['name' => '   '])->assertUnprocessable();
        $this->patchJson('/api/v1/organizations/unit/'.$id, ['name' => 'Renamed Department', 'parentId' => (string) $campus->getKey(), 'code' => 'CHANGED'])->assertOk();
        $this->assertSame('Renamed Department', $unit->fresh()->departmentName);
        $this->assertSame('SYN-UNIT', $unit->fresh()->departmentCode);
        $this->assertSame((string) $college->getKey(), (string) $unit->fresh()->collegeId);
        $this->patchJson('/api/v1/organizations/unit/'.$id, ['isActive' => false])->assertOk();
        $this->assertFalse($unit->fresh()->isActive);
        $this->patchJson('/api/v1/organizations/unit/'.$id, ['isActive' => true])->assertOk();
        $person = $this->actor(3); $person->departmentId = $unit->getKey(); $person->save();
        $this->getJson('/api/v1/organizations/unit/'.$id.'/impact')->assertOk()->assertJsonPath('data.affectedAccounts', 1);
        $this->patchJson('/api/v1/organizations/unit/'.$id, ['isActive' => false])->assertUnprocessable();
        $this->assertTrue($unit->fresh()->isActive);
        $this->assertSame((string) $unit->getKey(), (string) $person->fresh()->departmentId);
        $this->assertTrue($person->fresh()->isActive);
    }
}
