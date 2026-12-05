<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, Campus, College, ComplianceCheck, Department, User};
use App\Services\{AnnualAuditReport, AtlWorkspace, DocumentEditorAccess, OrganizationBackfill, OrganizationScope, QmsArchiveAccess, QmsRepositoryPolicy, RoleScopeService};
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Synthetic future-scope fixtures; these are never USTP pilot validation results. */
class OrganizationScopeMongoTest extends TestCase
{
    private ?string $database = null;
    private array $campuses = [];
    private array $colleges = [];
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['organization.institutionalGovernanceEnabled'=>true]);
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') { $this->markTestSkipped('Requires isolated MongoDB.'); }
        if (!str_contains((string) config('database.connections.mongodb.dsn'), '127.0.0.1:27018')) {
            throw new \RuntimeException('Organization scope tests require the isolated loopback MongoDB on port 27018.');
        }
        $this->database = 'ct_organization_test_'.bin2hex(random_bytes(6));
        config(['database.connections.mongodb.database' => $this->database]); DB::purge('mongodb');
        $this->assertSame($this->database, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
        $this->withoutVite();
        foreach (['Synthetic Campus A', 'Synthetic Campus B'] as $name) {
            $this->campuses[] = Campus::create(['campusName' => $name, 'campusKey' => $name, 'isActive' => true]);
        }
        foreach ([0, 0, 1] as $i => $campus) {
            $this->colleges[] = College::create(['collegeName' => 'Synthetic College '.$i, 'collegeCode' => 'SYN-'.$i,
                'campusId' => $this->campuses[$campus]->getKey(), 'campusName' => $this->campuses[$campus]->campusName,
                'isActive' => true, 'pilotEnabled' => true]);
            foreach ([0, 1] as $n) {
                $this->units[] = Department::create(['departmentName' => 'Synthetic Unit '.$i.'-'.$n,
                    'departmentCode' => 'SYN-'.$i.'-'.$n, 'collegeId' => $this->colleges[$i]->getKey(),
                    'campusId' => $this->campuses[$campus]->getKey(), 'collegeName' => 'SYN-'.$i,
                    'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]);
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->database) {
            $db = DB::connection('mongodb')->getMongoDB();
            if ($db->getDatabaseName() === $this->database && str_starts_with($this->database, 'ct_organization_test_')) { $db->drop(); }
            DB::purge('mongodb');
        }
        parent::tearDown();
    }

    private function user(int $role, array $extra = []): User
    {
        return User::create($extra + ['fullName' => 'Synthetic Account', 'roleId' => $role, 'isActive' => true,
            'departmentId' => $this->units[0]->getKey()]);
    }

    private function admin(string $level, string $id): User
    {
        return $this->user(1, ['administrativeScopes' => [['level' => $level, 'organizationId' => $id]]]);
    }

    private function document(int $unit, User $owner, array $extra = []): ArchiveDocument
    {
        return ArchiveDocument::create($extra + ['departmentId' => $this->units[$unit]->getKey(), 'collegeId' => $this->units[$unit]->collegeId,
            'uploadedByUserId' => $owner->getKey(), 'title' => 'Synthetic document', 'visibility' => 'department',
            'recordType' => 'file', 'originalName' => 'synthetic.docx', 'ownershipVerified' => true, 'downloadAllowed' => true]);
    }

    public function test_administrative_scopes_expand_only_through_registry_ids(): void
    {
        $scope = app(OrganizationScope::class);
        foreach ([['university', 'ustp', 6], ['campus', (string) $this->campuses[0]->getKey(), 4],
            ['college', (string) $this->colleges[1]->getKey(), 2], ['unit', (string) $this->units[4]->getKey(), 1]] as [$level, $id, $count]) {
            $this->assertCount($count, $scope->administrativeIds($this->admin($level, $id)));
        }
        $none = $this->user(1, ['administrativeScopes' => []]);
        $this->assertSame([], $scope->administrativeIds($none));
        $this->colleges[1]->update(['collegeName' => 'Renamed organizational office', 'collegeCode' => 'DIFFERENT']);
        $this->assertCount(2, $scope->administrativeIds($this->admin('college', (string) $this->colleges[1]->getKey())));
    }

    public function test_scope_only_admin_creation_requires_super_admin_and_no_fictitious_membership(): void
    {
        $this->mock(\App\Services\PasswordResetService::class, function ($mock) { $mock->shouldReceive('send')->once(); });
        $payload = ['fullName' => 'Synthetic Campus Admin', 'email' => 'synthetic-admin@example.test', 'roleId' => 1,
            'departmentId' => null, 'administrativeScopes' => [['level' => 'campus', 'organizationId' => (string) $this->campuses[1]->getKey()]]];
        $this->actingAs($this->user(0))->postJson('/api/v1/users', $payload)->assertCreated();
        $admin = User::where('email', $payload['email'])->firstOrFail();
        $this->assertNull($admin->departmentId);
        $this->assertNull($admin->archiveResponsibility);
        $this->assertCount(2, app(OrganizationScope::class)->administrativeIds($admin));
        $this->patchJson('/api/v1/users/'.$admin->getKey(), ['fullName' => 'Updated Synthetic Admin', 'departmentId' => null])->assertOk();
        $this->postJson('/api/v1/users', array_replace($payload, ['email' => 'synthetic-auditor@example.test', 'roleId' => 2]))->assertUnprocessable();
        $this->actingAs($this->admin('university', 'ustp'))->postJson('/api/v1/users', array_replace($payload,
            ['email' => 'synthetic-forbidden@example.test', 'roleId' => 3, 'departmentId' => (string) $this->units[0]->getKey()]))->assertForbidden();
        $this->patchJson('/api/v1/users/'.$admin->getKey().'/organizational-scopes', ['administrativeScopes' => []])->assertForbidden();
    }

    public function test_cross_college_auditor_and_department_head_has_only_home_files_and_shared_evidence(): void
    {
        $auditor = $this->user(2, ['archiveResponsibility' => 'department_head', 'archiveUnitIds' => [$this->units[0]->getKey()],
            'assignedDepartmentIds' => [$this->units[2]->getKey(), $this->units[4]->getKey()]]);
        $owner = $this->user(3, ['departmentId' => $this->units[2]->getKey()]);
        $home = $this->document(0, $auditor); $private = $this->document(2, $owner);
        $audit = Audit::create(['departmentId' => $this->units[2]->getKey(), 'auditorId' => $auditor->getKey(), 'status' => 'ready']);
        $shared = $this->document(2, $owner, ['sharedAuditIds' => [$audit->getKey()], 'visibility' => 'restricted']);
        $otherCampus = $this->document(4, $owner);
        $this->actingAs($auditor);
        $access = app(QmsArchiveAccess::class);
        $this->assertEqualsCanonicalizing([(string) $home->getKey(), (string) $shared->getKey()], $access->documents($auditor)->get(['_id'])->map(fn ($record) => (string) $record->getKey())->all());
        $this->getJson('/api/v1/documents/'.$private->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$otherCampus->getKey())->assertNotFound();
        $this->get('/api/v1/documents/'.$otherCampus->getKey().'/download')->assertNotFound();
        $this->postJson('/api/v1/documents/'.$otherCampus->getKey().'/editor')->assertNotFound();
        $this->assertTrue(app(DocumentEditorAccess::class)->visible($auditor, $shared));
        $this->assertFalse(app(DocumentEditorAccess::class)->canEdit($auditor, $shared));
        $this->assertTrue(app(QmsRepositoryPolicy::class)->departmentMember($auditor, (string) $this->units[0]->getKey()));
        $this->assertFalse(app(QmsRepositoryPolicy::class)->departmentMember($auditor, (string) $this->units[2]->getKey()));
    }

    public function test_reviewer_assignment_does_not_expand_administrative_document_scope(): void
    {
        $admin = $this->admin('college', (string) $this->colleges[0]->getKey());
        $owner = $this->user(3, ['departmentId' => $this->units[4]->getKey()]);
        $auditor = $this->user(2, ['assignedDepartmentIds' => [$this->units[4]->getKey()]]);
        $audit = Audit::create(['departmentId' => $this->units[4]->getKey(), 'auditorId' => $auditor->getKey(), 'reviewerId' => $admin->getKey(), 'status' => 'submitted']);
        $private = $this->document(4, $owner, ['visibility' => 'restricted']);
        $shared = $this->document(4, $owner, ['sharedAuditIds' => [$audit->getKey()]]);
        $this->actingAs($admin);
        $this->assertSame(1, app(AtlWorkspace::class)->audits($admin)->count());
        $this->assertFalse(app(QmsArchiveAccess::class)->documents($admin)->where('_id', $private->getKey())->exists());
        $this->assertTrue(app(QmsArchiveAccess::class)->documents($admin)->where('_id', $shared->getKey())->exists());
        $this->assertTrue(app(DocumentEditorAccess::class)->visible($admin, $shared));
        $this->assertFalse(app(DocumentEditorAccess::class)->canEdit($admin, $shared));
        $this->getJson('/api/v1/documents/'.$private->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/organization')->assertOk()->assertJsonMissing(['_id' => (string) $owner->getKey()]);
        $this->patchJson('/api/v1/documents/organization/'.$owner->getKey(), ['responsibility' => 'faculty_staff', 'unitIds' => [], 'collegeIds' => []])->assertNotFound();
    }

    public function test_legacy_document_grants_cannot_override_unverified_authority_or_hidden_folders(): void
    {
        $reader = $this->user(2, ['assignedDepartmentIds' => []]); $owner = $this->user(3);
        $folder = \App\Models\QmsCategory::create(['collegeId' => $this->colleges[2]->getKey(), 'departmentId' => $this->units[4]->getKey(),
            'name' => 'Synthetic private parent', 'folderPolicy' => 'department', 'classification' => 'restricted', 'userManaged' => true, 'isActive' => true]);
        $document = $this->document(4, $owner, ['categoryId' => $folder->getKey(), 'visibility' => 'restricted', 'accessUserIds' => [$reader->getKey()]]);
        $this->actingAs($reader)->getJson('/api/v1/documents/'.$document->getKey())->assertNotFound();
        $this->get('/api/v1/documents/'.$document->getKey().'/download')->assertNotFound();
        $this->postJson('/api/v1/documents/'.$document->getKey().'/editor')->assertNotFound();
        $this->assertFalse(app(DocumentEditorAccess::class)->visible($reader, $document));
        $this->assertSame([(string) $reader->getKey()], array_map('strval', $document->fresh()->accessUserIds));
        $this->assertFalse(app(QmsRepositoryPolicy::class)->permissions($reader, $folder)['view']);
        $document->update(['accessUserIds' => []]);
        $this->getJson('/api/v1/documents/'.$document->getKey())->assertNotFound();
    }

    public function test_scoped_admin_folders_are_flexible_and_cannot_be_moved_across_colleges(): void
    {
        $admin = $this->admin('college', (string) $this->colleges[0]->getKey());
        $this->actingAs($admin);
        $first = $this->postJson('/api/v1/documents/folders', ['name' => 'Synthetic freely named folder',
            'folderPolicy' => 'department', 'unitId' => (string) $this->units[0]->getKey()])->assertCreated()->json('data._id');
        $this->postJson('/api/v1/documents/folders', ['name' => 'Denied', 'folderPolicy' => 'department',
            'unitId' => (string) $this->units[4]->getKey()])->assertForbidden();
        $this->getJson('/api/v1/documents/tree')->assertOk()->assertDontSee('Synthetic Unit 2-');
        $university = $this->admin('university', 'ustp');
        $this->actingAs($university);
        $other = $this->postJson('/api/v1/documents/folders', ['name' => 'Synthetic other college container',
            'folderPolicy' => 'administration', 'collegeId' => (string) $this->colleges[2]->getKey()])->assertCreated()->json('data._id');
        $this->patchJson('/api/v1/documents/folders/'.$first, ['operation' => 'move', 'parentId' => $other])->assertUnprocessable();
        $this->assertSame(2, \App\Models\QmsCategory::count()); // No automatic hierarchy.
    }

    public function test_reports_cars_dashboards_and_user_directory_filter_the_assigned_college(): void
    {
        $admin = $this->admin('college', (string) $this->colleges[0]->getKey());
        $inside = $this->user(3); $outside = $this->user(3, ['departmentId' => $this->units[4]->getKey()]);
        foreach ([$inside, $outside] as $user) {
            ComplianceCheck::create(['departmentId' => $user->departmentId, 'auditeeId' => $user->getKey(), 'result' => 'non_compliant', 'correctiveStatus' => 'open']);
        }
        $this->actingAs($admin);
        $this->assertSame(1, app(RoleScopeService::class)->checks($admin)->count());
        $this->assertFalse(app(RoleScopeService::class)->users($admin)->where('_id', $outside->getKey())->exists());
        $this->getJson('/api/v1/users/'.$outside->getKey())->assertNotFound();
        $this->getJson('/api/v1/admin/workspace')->assertOk()->assertJsonPath('data.stats.openCars', 1);
        $report = app(AnnualAuditReport::class)->generate($admin, 2026);
        $this->assertStringNotContainsString('Synthetic Unit 2-', json_encode($report));
    }

    public function test_disabled_future_college_is_not_exposed_and_registry_writes_require_super_admin(): void
    {
        $this->colleges[2]->update(['pilotEnabled' => false]);
        $auditor = $this->user(2, ['assignedDepartmentIds' => [$this->units[4]->getKey()]]);
        $audit = Audit::create(['departmentId' => $this->units[4]->getKey(), 'auditorId' => $auditor->getKey(), 'status' => 'ready']);
        $this->actingAs($auditor)->get('/audits/'.$audit->getKey())->assertNotFound();
        $admin = $this->admin('university', 'ustp');
        $this->actingAs($admin)->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(2, 'colleges');
        $this->postJson('/api/v1/organizations', ['level' => 'campus', 'code' => 'DENIED', 'name' => 'Denied'])->assertForbidden();
        $this->patchJson('/api/v1/users/'.$admin->getKey().'/organizational-scopes', ['administrativeScopes' => []])->assertForbidden();
        $this->actingAs($this->user(0));
        $new = $this->postJson('/api/v1/organizations', ['level' => 'college', 'parentId' => (string) $this->campuses[1]->getKey(),
            'name' => 'Synthetic Disabled Office', 'code' => 'SYN-OFFICE', 'kind' => 'administrative_office'])->assertCreated();
        $this->assertFalse($new->json('data.pilotEnabled'));
        $this->postJson('/api/v1/organizations', ['level' => 'college', 'parentId' => (string) $this->campuses[1]->getKey(),
            'name' => 'Duplicate', 'code' => 'SYN-OFFICE'])->assertUnprocessable();
    }

    public function test_backfill_is_additive_idempotent_and_recovery_preserves_existing_records(): void
    {
        $campus = Campus::create(['campusName' => 'Claveria', 'campusKey' => 'claveria', 'isActive' => true]);
        $college = College::create(['collegeCode' => 'CET', 'collegeName' => 'Existing Pilot', 'campusName' => 'Claveria', 'isActive' => true]);
        $unit = Department::create(['departmentCode' => 'EXISTING', 'departmentName' => 'Existing Unit', 'collegeId' => $college->getKey(), 'campusName' => 'Claveria']);
        $before = $unit->fresh()->getAttributes(); $count = Department::count();
        $service = app(OrganizationBackfill::class);
        $this->assertNotEmpty($service->run()['changes']);
        $this->assertNull($college->fresh()->pilotEnabled);
        $this->assertEmpty($service->run(true)['unresolved']);
        $this->assertSame((string) $campus->getKey(), (string) $unit->fresh()->campusId);
        $this->assertSame([], $service->run(true)['changes']);
        $service->run(true, true);
        $this->assertEquals($before, $unit->fresh()->getAttributes());
        $this->assertSame($count, Department::count());
        $this->assertNull($college->fresh()->pilotEnabled);
        $service->run(true);
        $college->update(['universityKey' => 'manually-reviewed-value']);
        $recovery = $service->run(true, true);
        $this->assertNotEmpty($recovery['unresolved']);
        $this->assertSame('manually-reviewed-value', $college->fresh()->universityKey);
    }

    public function test_audit_eligibility_blocks_deactivation_without_disabling_the_auditor(): void
    {
        $auditor = $this->user(2, ['assignedDepartmentIds' => [$this->units[2]->getKey(), $this->units[4]->getKey()]]);
        $this->actingAs($this->user(0))->deleteJson('/api/v1/departments/'.$this->units[4]->getKey())->assertUnprocessable()->assertJsonValidationErrors('isActive');
        $this->patchJson('/api/v1/organizations/unit/'.$this->units[4]->getKey(), ['isActive' => false])->assertUnprocessable();
        $this->assertTrue($auditor->fresh()->isActive);
        $this->assertTrue($this->units[4]->fresh()->isActive);
        $this->assertSame(2, count($auditor->fresh()->assignedDepartmentIds)); // Historical eligibility is preserved.
    }
}
