<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, College, ComplianceCheck, Department, User};
use Illuminate\Support\Facades\{DB, Http};
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class SuperAdminDashboardMongoTest extends TestCase
{
    private ?string $databaseName = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') { $this->markTestSkipped('Requires an isolated MongoDB database.'); }
        $this->databaseName = 'complitrack_dashboard_test_'.bin2hex(random_bytes(5));
        config(['database.connections.mongodb.database' => $this->databaseName]);
        DB::purge('mongodb');
        $this->assertSame($this->databaseName, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
    }

    protected function tearDown(): void
    {
        if ($this->databaseName) {
            $database = DB::connection('mongodb')->getMongoDB();
            if ($database->getDatabaseName() === $this->databaseName && str_starts_with($this->databaseName, 'complitrack_dashboard_test_')) { $database->drop(); }
            DB::purge('mongodb');
        }
        parent::tearDown();
    }

    private function actor(int $role = 0): User
    {
        return User::create(['fullName' => 'Dashboard test', 'email' => bin2hex(random_bytes(5)).'@example.test', 'roleId' => $role, 'isActive' => true]);
    }

    public function test_technical_dashboard_does_not_expose_audit_or_document_data(): void
    {
        $super = $this->actor();
        $college = College::create(['collegeCode' => 'CET', 'collegeName' => 'CET', 'isActive' => true, 'pilotEnabled' => true]);
        $units = collect(config('qms.departments'))->map(fn ($name, $code) => Department::create(['departmentCode' => $code,
            'departmentName' => $name, 'collegeName' => 'CET', 'collegeId' => $college->getKey(), 'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]))->values();
        $office = Department::create(['departmentName' => 'Office of the Dean', 'collegeName' => 'CET', 'collegeId' => $college->getKey(), 'unitType' => 'college_office', 'ownershipVerified' => true, 'isActive' => true]);
        Department::create(['departmentName' => 'Legacy Engineering', 'collegeName' => 'CET', 'unitType' => 'legacy_unclassified', 'isActive' => true]);
        User::create(['fullName' => 'Inactive registered account', 'roleId' => 3, 'isActive' => false]);
        $accepted = Audit::create(['auditCode' => 'COMPLETED', 'departmentId' => $units[0]->getKey(), 'status' => 'accepted',
            'items' => [['result' => 'C'], ['result' => 'N'], ['result' => 'O']]]);
        Audit::create(['auditCode' => 'OBSERVATIONS-ONLY', 'departmentId' => $units[1]->getKey(), 'status' => 'accepted', 'items' => [['result' => 'O']]]);
        Audit::create(['auditCode' => 'ZERO-COMPLIANCE', 'departmentId' => $units[2]->getKey(), 'status' => 'accepted', 'items' => [['result' => 'N']]]);
        foreach (['draft', 'ready', 'submitted', 'returned'] as $status) {
            Audit::create(['auditCode' => strtoupper($status), 'departmentId' => $units[3]->getKey(), 'status' => $status, 'items' => [['result' => 'C']]]);
        }
        ComplianceCheck::create(['checkCode' => 'LEGACY-OPEN', 'departmentId' => $units[3]->getKey(), 'result' => 'non_compliant', 'correctiveStatus' => 'open', 'dueDate' => now()->subDays(2)]);
        $linked = ComplianceCheck::create(['checkCode' => 'LINKED-IN-PROGRESS', 'departmentId' => $units[0]->getKey(), 'auditeeId' => $super->getKey(), 'result' => 'non_compliant', 'correctiveStatus' => 'in_progress', 'dueDate' => now()->addDays(2)]);
        $linked->forceFill(['sourceAuditId' => new ObjectId((string) $accepted->getKey())])->save();
        ComplianceCheck::create(['checkCode' => 'CLOSED', 'result' => 'non_compliant', 'correctiveStatus' => 'closed']);
        ComplianceCheck::create(['checkCode' => 'COMPLIANT-IS-NOT-A-CAR', 'result' => 'compliant', 'correctiveStatus' => 'open']);
        foreach ([[$units[0], 'file', 1536, true], [$office, 'file', 1048576, true], [$units[0], 'physical-original', 9999, true], [$units[0], 'file', 99999, false]] as [$unit, $type, $bytes, $verified]) {
            ArchiveDocument::create(['departmentId' => $unit->getKey(), 'collegeId' => $college->getKey(), 'recordType' => $type, 'fileSize' => $bytes, 'ownershipVerified' => $verified]);
        }
        $response = $this->actingAs($super)->getJson('/api/v1/system/dashboard')->assertOk()
            ->assertJsonPath('data.stats.totalUsers', 2)->assertJsonPath('data.stats.cetDepartments', 5)
            ->assertJsonMissingPath('data.stats.activeAudits')->assertJsonMissingPath('data.stats.openCars')
            ->assertJsonMissingPath('data.stats.archivedDocuments')->assertJsonMissingPath('data.stats.archiveStorageBytes')
            ->assertJsonMissingPath('data.recordSummary')->assertJsonMissingPath('data.departmentCompliance')
            ->assertJsonMissingPath('data.recentAuditActivity')->assertJsonMissingPath('data.correctiveAttention')
            ->assertJsonCount(6, 'data.userGrowth');
        $linked->update(['correctiveStatus' => 'closed']);
        $this->getJson('/api/v1/system/dashboard')->assertOk()->assertJsonMissingPath('data.stats.openCars');

    }

    public function test_management_routes_remain_super_admin_only_and_do_not_grant_audit_editing(): void
    {
        $this->getJson('/api/v1/system/dashboard')->assertUnauthorized();
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role));
            foreach (['/api/v1/system/dashboard', '/api/v1/system/dashboard/health', '/api/v1/dashboard/health', '/api/v1/documents/organization', '/super-admin/dashboard', '/super-admin/departments'] as $url) {
                $this->getJson($url)->assertForbidden();
            }
            $this->patchJson('/api/v1/documents/organization/'.new ObjectId(), ['responsibility' => 'college_dean', 'unitIds' => [], 'collegeIds' => []])->assertForbidden();
        }
        $this->actingAs($this->actor());
        foreach (['dashboard', 'users', 'roles', 'departments', 'documents', 'logs', 'settings'] as $page) { $this->get('/super-admin/'.$page)->assertOk(); }
        $this->get('/audits')->assertForbidden();
        $this->postJson('/api/v1/compliance-checks', ['departmentId' => (string) new ObjectId(), 'auditeeId' => (string) new ObjectId(),
            'referenceStandard' => 'ISO9001-9.2', 'result' => 'compliant'])->assertForbidden();
        $this->get('/super-admin/dashboard')->assertDontSee('Department Compliance')->assertDontSee('Active Audits')->assertSee('System Health');
        $this->get('/super-admin/organizations')->assertOk()->assertSee('Organization Registry')->assertSee('Administrative scope');
    }

    public function test_department_choices_require_configured_parents_and_preserve_parent_identity(): void
    {
        $this->actingAs($this->actor());
        $campus = \App\Models\Campus::create(['campusKey' => 'synthetic-a', 'campusName' => 'Synthetic Campus A', 'isActive' => true]);
        foreach (['SYN-A', 'SYN-B'] as $index => $code) {
            $this->postJson('/api/v1/organizations', ['level' => 'college', 'code' => $code, 'name' => 'Synthetic College '.$index,
                'parentId' => (string) $campus->getKey()])->assertCreated()->assertJsonPath('data.pilotEnabled', false);
            $this->postJson('/api/v1/departments', ['departmentCode' => 'CHOICE-'.$index, 'departmentName' => 'Synthetic department '.$index,
                'collegeName' => $code, 'campusName' => 'Synthetic Campus A'])->assertCreated()->assertJsonPath('data.collegeName', $code);
        }
        $department = Department::where('departmentCode', 'CHOICE-0')->firstOrFail();
        $parent = $department->collegeId;
        $this->patchJson('/api/v1/departments/'.$department->getKey(), ['collegeName' => 'SYN-B'])->assertUnprocessable();
        $this->assertSame($parent, $department->fresh()->collegeId);
        $this->patchJson('/api/v1/organizations/unit/'.$department->getKey(), ['name' => 'Renamed synthetic department'])->assertOk();
        $this->assertSame($parent, $department->fresh()->collegeId);
    }

    public function test_unconfigured_and_cross_campus_department_parents_are_rejected(): void
    {
        $this->actingAs($this->actor());
        $payload = ['departmentCode' => 'SYN-UNIT', 'departmentName' => 'Synthetic unit', 'campusName' => 'Synthetic Campus A'];
        $this->postJson('/api/v1/departments', $payload + ['collegeName' => 'UNCONFIGURED'])->assertUnprocessable()->assertJsonValidationErrors('collegeName');
        $this->postJson('/api/v1/departments', $payload)->assertUnprocessable()->assertJsonValidationErrors('collegeName');
        $campus = \App\Models\Campus::create(['campusKey' => 'synthetic-b', 'campusName' => 'Synthetic Campus B', 'isActive' => true]);
        $this->postJson('/api/v1/organizations', ['level' => 'college', 'code' => 'SYN-B', 'name' => 'Synthetic College B',
            'parentId' => (string) $campus->getKey()])->assertCreated();
        $this->postJson('/api/v1/departments', $payload + ['collegeName' => 'SYN-B'])->assertUnprocessable()->assertJsonValidationErrors('collegeName');
        $id = $this->postJson('/api/v1/departments', array_replace($payload, ['collegeName' => 'SYN-B', 'campusName' => 'Synthetic Campus B']))
            ->assertCreated()->json('data._id');
        $this->patchJson('/api/v1/departments/'.$id, ['campusName' => 'Synthetic Campus A'])->assertUnprocessable();
        $this->assertSame('Synthetic Campus B', Department::findOrFail($id)->campusName);
    }

    public function test_department_sorting_and_search_apply_before_five_row_pagination(): void
    {
        $this->actingAs($this->actor());
        foreach (['Zulu', 'Alpha', 'Mike', 'Bravo', 'Yankee', 'Charlie'] as $index => $name) {
            Department::create(['departmentCode' => 'SORT-'.$index, 'departmentName' => 'Sort '.$name,
                'collegeName' => 'College of Agriculture', 'campusName' => 'Claveria', 'isActive' => true]);
        }
        $query = '/api/v1/departments?perPage=5&search=Sort&includeSummary=1';
        $this->getJson($query.'&sortBy=departmentName&sortDirection=asc')->assertOk()->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.departmentName', 'Sort Alpha')->assertJsonPath('meta.lastPage', 2)->assertJsonPath('summary.total', 6);
        $this->getJson($query.'&page=2&sortBy=departmentName&sortDirection=asc')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.departmentName', 'Sort Zulu');
        $this->getJson($query.'&sortBy=departmentName&sortDirection=desc')->assertOk()->assertJsonPath('data.0.departmentName', 'Sort Zulu');
        $this->getJson($query.'&sortBy=departmentCode&sortDirection=desc')->assertOk()->assertJsonPath('data.0.departmentCode', 'SORT-5');
        $this->getJson($query.'&sortBy=campusName&sortDirection=asc')->assertOk()->assertJsonCount(5, 'data');
        $this->getJson($query.'&sortBy=collegeName&sortDirection=desc')->assertOk()->assertJsonCount(5, 'data');
        $this->getJson($query.'&sortBy=password')->assertUnprocessable();
        $this->getJson($query.'&sortDirection=invalid')->assertUnprocessable();
        Department::where('departmentCode', 'SORT-0')->update(['isActive' => false]);
        $this->getJson($query.'&status=inactive&campusName=Claveria')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.departmentName', 'Sort Zulu')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('summary.inactive', 1)->assertJsonPath('summary.active', 0);
        $this->getJson($query.'&status=active')->assertOk()->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 5)->assertJsonPath('meta.lastPage', 1);
        $this->getJson($query.'&campusName=Jasaan')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->getJson($query.'&status=invalid')->assertUnprocessable();
    }

    public function test_health_checks_use_realtime_response_and_do_not_fabricate_availability(): void
    {
        $this->actingAs($this->actor());
        Http::preventStrayRequests();
        Http::fakeSequence()->push(['status' => 'ok', 'database' => 'ok'])
            ->push(['status' => 'unavailable', 'database' => 'unavailable'], 503)->push('<html>Wrong service</html>')
            ->push(['status' => 'ok', 'database' => 'ok', 'pushConfigured' => true]);
        $this->getJson('/api/v1/system/dashboard/health')->assertOk()->assertJsonPath('data.laravel', 'ok')
            ->assertJsonPath('data.mongodb', 'ok')->assertJsonPath('data.realtime', 'ok')
            ->assertJsonCount(4, 'data.components')->assertJsonPath('data.components.1.name', 'Node.js Service')
            ->assertJsonPath('data.components.3.name', 'FCM Push Service')->assertJsonPath('data.components.3.status', 'Not Configured');
        $this->getJson('/api/v1/system/dashboard/health')->assertOk()->assertJsonPath('data.realtime', 'unavailable')
            ->assertJsonPath('data.components.1.status', 'Unavailable')->assertJsonPath('data.components.3.status', 'Unknown');
        $this->getJson('/api/v1/system/dashboard/health')->assertOk()->assertJsonPath('data.realtime', 'unavailable');
        config(['services.complitrack.realtime_health_url' => 'https://realtime.example.test/service-health']);
        $this->getJson('/api/v1/dashboard/health')->assertOk()->assertJsonPath('data.components.3.status', 'Configured');
        Http::assertSent(fn ($request) => $request->url() === 'https://realtime.example.test/service-health');
    }
}
