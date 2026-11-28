<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, AuditPlan, Department, Role, User};
use App\Services\{AuditAssignment, AuditPlanPermissions};
use Illuminate\Support\Facades\{DB, File, Hash};
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class AuditPlanApprovalMongoTest extends TestCase
{
    private ?string $database = null;
    private ?string $directory = null;
    private User $super;
    private User $atl;
    private User $auditor;
    private User $approver;
    private ArchiveDocument $archive;
    private Department $unit;
    private array $header;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') { $this->markTestSkipped('Uses an isolated MongoDB database.'); }
        $this->database = 'ct_plan_test_'.bin2hex(random_bytes(6));
        config(['database.connections.mongodb.database' => $this->database]);
        DB::purge('mongodb');
        $this->assertSame($this->database, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
        $this->directory = storage_path('framework/testing/'.$this->database);
        config(['system.path' => $this->directory.'/system']);
        $this->withoutVite();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $college = \App\Models\College::create(['collegeCode' => 'CET', 'collegeName' => 'CET', 'isActive' => true, 'campusName' => 'Claveria']);
        $this->unit = Department::create(['collegeId' => $college->getKey(),'collegeName' => 'CET', 'departmentCode' => 'CET-IT', 'departmentName' => 'Information Technology',
            'ownershipVerified' => true, 'isActive' => true, 'unitType' => 'academic_department']);
        $home = Department::create(['collegeName' => 'CET', 'departmentCode' => 'CET-ENV', 'departmentName' => 'Environmental Engineering',
            'ownershipVerified' => true, 'isActive' => true, 'unitType' => 'academic_department']);
        foreach (['super' => 0, 'atl' => 1, 'auditor' => 2, 'approver' => 3] as $property => $role) {
            $this->$property = User::create(['fullName' => 'Isolated '.$property, 'roleId' => $role, 'isActive' => true,
                'password' => Hash::make('IsolatedPassword123!'), 'departmentId' => $role === 2 ? $home->getKey() : $this->unit->getKey(),
                'assignedDepartmentIds' => $role === 2 ? [$this->unit->getKey()] : []]);
        }
        // Represents an existing ATL assignment; it must survive all approval operations.
        Audit::create(['title' => 'Preserved legacy assignment', 'auditCode' => 'LEGACY-PLAN-TEST', 'departmentId' => $this->unit->getKey(),
            'reviewerId' => $this->atl->getKey(), 'auditorId' => $this->auditor->getKey(), 'status' => 'draft', 'version' => 1]);
        $this->archive = ArchiveDocument::create(['title' => 'Controlled isolated audit plan', 'departmentId' => $this->unit->getKey(),
            'ownershipVerified' => true, 'uploadedByUserId' => $this->atl->getKey(), 'recordType' => 'physical-original',
            'documentReference' => 'ISOLATED-PLAN', 'physicalLocation' => 'Isolated test cabinet', 'visibility' => 'owner']);
        $this->header = ['unitIds' => [(string) $this->unit->getKey()], 'reviewerIds' => [(string) $this->atl->getKey()],
            'scope' => 'Process scope', 'criteria' => 'Controlled criteria', 'scheduleStart' => '2026-11-01', 'scheduleEnd' => '2026-12-31',
            'procedureReference' => 'Isolated independence procedure'];
    }

    protected function tearDown(): void
    {
        if ($this->database) {
            $db = DB::connection('mongodb')->getMongoDB();
            if ($db->getDatabaseName() === $this->database && str_starts_with($this->database, 'ct_plan_test_')) { $db->drop(); }
            DB::purge('mongodb');
        }
        if ($this->directory && is_dir($this->directory)) {
            $resolved = realpath($this->directory); $allowed = realpath(storage_path('framework/testing'));
            if ($resolved && $allowed && str_starts_with($resolved, $allowed.DIRECTORY_SEPARATOR)) { File::deleteDirectory($resolved); }
        }
        parent::tearDown();
    }

    private function permission(int $role, bool $enabled, int $version = 0, array $extra = [])
    {
        return $this->actingAs($this->super)->patchJson('/api/v1/roles/'.$role.'/permissions', array_replace([
            'permission' => AuditPlanPermissions::APPROVE, 'enabled' => $enabled, 'version' => $version,
            'password' => 'IsolatedPassword123!', 'remarks' => 'Explicit isolated role decision',
        ], $extra));
    }

    private function action(User $actor, string $action, array $extra = [])
    {
        return $this->actingAs($actor)->postJson('/api/v1/audit-plans/'.$this->archive->getKey(), array_replace([
            'action' => $action, 'confirmPlanDocument' => true, 'classificationReason' => 'Verified this controlled document against the audit-plan register', 'version' => $this->archive->fresh()->auditPlan['version'] ?? 0, 'remarks' => 'Recorded '.$action.' remarks',
        ], $extra));
    }

    private function submit(): void
    {
        $this->action($this->atl, 'save', $this->header)->assertOk()->assertJsonPath('status', 'draft');
        $this->action($this->atl, 'submit')->assertOk()->assertJsonPath('status', 'submitted');
    }

    private function modernHeader(): array
    {
        $referenceId = 'meta-'.hash('sha256', 'dpm-001|Data Management Procedure');
        return [
            'iqaNo' => 'IQA-CET-2026-001', 'auditType' => 'Regular / Full', 'campus' => 'Claveria', 'college' => 'CET',
            'unitIds' => [(string) $this->unit->getKey()], 'scheduleStart' => '2026-11-20', 'scheduleEnd' => '2026-11-20',
            'referenceStandards' => ['USTP Charter'], 'objectives' => ['Verify the selected process against approved requirements.'],
            'scopeItems' => ['Review the selected process and its controlled records.'],
            'auditTeamLeaderId' => (string) $this->atl->getKey(), 'reviewerIds' => [(string) $this->atl->getKey()],
            'teamMemberIds' => [(string) $this->auditor->getKey()],
            'scheduleDays' => [['date' => '2026-11-20', 'secretaryId' => (string) $this->atl->getKey()]],
            'scheduleEntries' => [[
                'id' => 'd14f8e98-55a4-4e31-bf09-dc0928b07a1e', 'type' => 'session', 'date' => '2026-11-20',
                'startTime' => '09:00', 'endTime' => '10:00', 'processArea' => 'Document control',
                'referenceDocumentIds' => [$referenceId],
                'referenceDocuments' => [['id' => $referenceId, 'code' => 'DPM-001', 'title' => 'Data Management Procedure', 'metadataOnly' => true]],
                'applicableReferenceStandards' => ['USTP Charter'], 'auditorIds' => [(string) $this->auditor->getKey()],
                'departmentIds' => [(string) $this->unit->getKey()],
            ]],
        ];
    }

    public function test_schedule_plan_approval_generates_idempotent_dpm_checklists_and_rejects_overlaps(): void
    {
        $header = $this->modernHeader();
        $this->action($this->atl, 'save', $header)->assertOk()->assertJsonPath('status', 'draft');
        $this->actingAs($this->atl)->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('teamMembers.0.name', $this->auditor->fullName);

        $overlap = $header;
        $overlap['scheduleEntries'][] = array_replace($header['scheduleEntries'][0], [
            'id' => 'e14f8e98-55a4-4e31-bf09-dc0928b07a1e', 'startTime' => '09:30', 'endTime' => '10:30',
        ]);
        $this->action($this->atl, 'save', $overlap)->assertUnprocessable()->assertJsonValidationErrors('scheduleEntries');
        $withoutSession = $header;
        $withoutSession['scheduleEntries'] = [];
        $this->action($this->atl, 'save', $withoutSession)->assertOk();
        $this->action($this->atl, 'submit')->assertUnprocessable()->assertJsonValidationErrors('scheduleEntries');
        $this->action($this->atl, 'save', $header)->assertOk();

        $duplicatePlan = ArchiveDocument::create(['title' => 'Second controlled audit plan', 'departmentId' => $this->unit->getKey(),
            'ownershipVerified' => true, 'uploadedByUserId' => $this->atl->getKey(), 'recordType' => 'physical-original',
            'documentReference' => 'ISOLATED-PLAN-SECOND', 'physicalLocation' => 'Isolated test cabinet', 'visibility' => 'owner']);
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$duplicatePlan->getKey(), $header + [
            'action' => 'save', 'version' => 0, 'confirmPlanDocument' => true,
            'classificationReason' => 'Verified this controlled document against the audit-plan register', 'remarks' => 'Duplicate reference check',
        ])->assertUnprocessable()->assertJsonPath('message', 'This IQA reference number is already in use.');

        $this->action($this->atl, 'submit')->assertOk()->assertJsonPath('status', 'submitted');
        $this->permission(3, true)->assertOk();
        $this->action($this->approver, 'approve')->assertOk()->assertJsonPath('status', 'accepted');

        $audit = Audit::where('planReference', 'IQA-CET-2026-001')->firstOrFail();
        $this->assertSame('IQA-CET-2026-001', $audit->planReference);
        $this->assertSame('d14f8e98-55a4-4e31-bf09-dc0928b07a1e', $audit->sourceScheduleEntryId);
        $this->assertCount(1, $audit->checklists);
        $this->assertTrue($audit->checklists[0]['metadataOnly']);
        $this->assertSame((string) $this->archive->getKey(), $audit->checklists[0]['originatingPlanId']);
        $this->assertSame($audit->sourceScheduleEntryId, $audit->checklists[0]['scheduleEntryId']);
        $this->assertCount(0, $audit->items, 'Approval seeds DPM groups but never invents checklist questions.');
        $this->assertSame(2, Audit::count(), 'The pre-existing legacy audit must remain unchanged.');

        $this->actingAs($this->approver)->postJson('/api/v1/audit-plans/'.$this->archive->getKey().'/assignments')
            ->assertOk()->assertJsonPath('created', 0);
        $this->assertSame(2, Audit::count());
        $this->assertCount(1, $audit->fresh()->checklists);

        $this->actingAs($this->approver)->get('/audit-plans/'.$this->archive->getKey().'/print')->assertOk()
            ->assertSee('FM-USTP-007-2')->assertSee('IQA-CET-2026-001')->assertSee('DPM-001');
        $auditee = User::create(['fullName' => 'Scheduled Unit Auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $this->unit->getKey()]);
        $this->actingAs($this->auditor)->post('/audits/'.$audit->getKey(), [
            'action' => 'add', 'version' => $audit->version, 'checklistId' => $audit->checklists[0]['id'],
            'auditeeId' => (string) $auditee->getKey(), 'question' => 'Verify controlled-document approval.',
            'reference' => 'USTP Charter',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $updated = $audit->fresh();
        $this->assertSame((string) $auditee->getKey(), $updated->items[0]['auditeeId']);
        $this->assertSame((string) $auditee->getKey(), $updated->checklists[0]['auditeeIds'][0]);
        $this->post('/audits/'.$audit->getKey(), [
            'action' => 'create_checklist', 'version' => $updated->version, 'documentCode' => 'DPM-EXTRA',
            'documentTitle' => 'Unscheduled procedure', 'auditeeIds' => [(string) $auditee->getKey()],
        ])->assertForbidden();
        $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee('DPM-001')
            ->assertSee('Data Management Procedure')->assertSee('Scheduled Unit Auditee')
            ->assertSee('Verify controlled-document approval.');

        $audit->fresh()->delete();
        $this->unit->update(['campusName' => 'Ozamiz']);
        $this->actingAs($this->approver)->postJson('/api/v1/audit-plans/'.$this->archive->getKey().'/assignments')
            ->assertUnprocessable()->assertJsonValidationErrors('scheduleEntries');
        $this->assertSame(0, Audit::where('planReference', 'IQA-CET-2026-001')->count());
        $this->unit->update(['campusName' => 'Claveria']);
        $this->actingAs($this->approver)->postJson('/api/v1/audit-plans/'.$this->archive->getKey().'/assignments')
            ->assertOk()->assertJsonPath('created', 1);
        $this->assertSame(1, Audit::where('planReference', 'IQA-CET-2026-001')->count());
    }

    public function test_draft_can_omit_secretary_and_use_scp_reference(): void
    {
        $header = $this->modernHeader();
        $header['scheduleDays'][0]['secretaryId'] = null;
        $id = 'meta-'.hash('sha256', 'scp-001|System Control Procedure');
        $header['scheduleEntries'][0]['referenceDocumentIds'] = [$id];
        $header['scheduleEntries'][0]['referenceDocuments'] = [['id' => $id, 'code' => 'SCP-001', 'title' => 'System Control Procedure', 'metadataOnly' => true]];
        $this->action($this->atl, 'save', $header)->assertOk();
        $this->action($this->atl, 'submit')->assertUnprocessable();
        $header['scheduleDays'][0]['secretaryId'] = (string) $this->atl->getKey();
        $this->action($this->atl, 'save', $header)->assertOk();
        $this->action($this->atl, 'submit')->assertOk();
    }

    public function test_document_classification_and_placeholder_procedures_are_enforced_by_api(): void
    {
        $this->action($this->atl, 'save', $this->header + ['confirmPlanDocument' => false])->assertUnprocessable();
        foreach (['none', 'N/A', '---', 'TBD'] as $placeholder) {
            $this->action($this->atl, 'save', array_replace($this->header, ['procedureReference' => $placeholder]))->assertUnprocessable();
        }
        $this->assertNull($this->archive->fresh()->auditPlan);
        $this->submit();
        $this->assertSame('audit-plan', $this->archive->fresh()->auditPlanClassification['purpose']);
        // Classification belongs to this controlled version, not all future uploads.
        $this->archive->update(['versionNumber' => 2]);
        $this->permission(3, true)->assertOk();
        $this->action($this->approver, 'approve')->assertUnprocessable();
        $this->assertSame('submitted', $this->archive->fresh()->auditPlan['status']);
        $this->assertCount(2, $this->archive->fresh()->auditPlan['history']);
    }

    public function test_all_roles_including_super_admin_wildcard_are_denied_without_explicit_permission(): void
    {
        $this->submit();
        foreach ([$this->super, $this->atl, $this->auditor, $this->approver] as $actor) {
            $this->assertFalse(app(AuditPlanPermissions::class)->allows($actor));
            $this->action($actor, 'approve')->assertForbidden();
            $this->action($actor, 'return')->assertForbidden();
        }
        $this->assertSame(['*'], Role::where('roleId', 0)->firstOrFail()->permissions);
        $this->assertSame('submitted', $this->archive->fresh()->auditPlan['status']);
        $this->assertCount(0, app(AuditAssignment::class)->plans($this->atl));
    }

    public function test_only_super_admin_can_manage_exact_permission_with_password_history_and_version_safeguards(): void
    {
        foreach ([$this->atl, $this->auditor, $this->approver] as $actor) {
            $this->actingAs($actor)->patchJson('/api/v1/roles/3/permissions', [])->assertForbidden();
        }
        $this->permission(3, true, 0, ['password' => 'Incorrect'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->permission(3, true, 0, ['permission' => '*'])->assertUnprocessable();
        $this->permission(3, true)->assertOk();
        $role = Role::where('roleId', 3)->firstOrFail();
        $this->assertSame([AuditPlanPermissions::APPROVE], $role->permissions);
        $this->assertSame('Isolated super', $role->permissionHistory[0]['actorName']);
        $this->assertInstanceOf(ObjectId::class, $role->permissionHistory[0]['actorId']);
        $this->permission(3, false, 0)->assertConflict();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->assertTrue(app(AuditPlanPermissions::class)->allows($this->approver));
        $this->permission(3, false, 1)->assertOk();
        $this->assertFalse(app(AuditPlanPermissions::class)->allows($this->approver));
        $this->assertCount(2, $role->fresh()->permissionHistory);
        $this->assertSame(['*'], Role::where('roleId', 0)->firstOrFail()->permissions);
    }

    public function test_car_permission_management_preserves_other_grants_and_records_selected_permission(): void
    {
        $this->permission(2, true, 0, ['permission' => 'cars.verify'])->assertOk()->assertJsonPath('permission', 'cars.verify');
        $this->permission(2, true, 1, ['permission' => 'cars.close'])->assertOk()->assertJsonPath('permission', 'cars.close');
        $role = Role::where('roleId', 2)->firstOrFail();
        $this->assertEqualsCanonicalizing(['cars.verify', 'cars.close'], $role->permissions);
        $this->assertTrue(app(\App\Services\CarPermissions::class)->allows($this->auditor, 'cars.close'));
        $this->permission(2, false, 2, ['permission' => 'cars.verify'])->assertOk();
        $this->assertSame(['cars.close'], $role->fresh()->permissions);
        $this->assertSame('cars.verify', $role->fresh()->permissionHistory[2]['permission']);
        $this->assertFalse(app(\App\Services\CarPermissions::class)->allows($this->auditor, 'cars.verify'));
        $this->assertFalse(app(AuditPlanPermissions::class)->allows($this->auditor));
        $this->actingAs($this->atl)->patchJson('/api/v1/roles/2/permissions', ['permission' => 'cars.verify'])->assertForbidden();
    }

    public function test_authorized_approval_records_decision_and_enables_only_in_scope_assignments(): void
    {
        $this->submit();
        $this->permission(3, true)->assertOk();
        $this->action($this->approver, 'approve', ['approvedBy' => (string) $this->super->getKey(), 'scope' => 'Forged criteria'])->assertOk()->assertJsonPath('status', 'accepted');
        $plan = $this->archive->fresh();
        $this->assertSame((string) $this->approver->getKey(), (string) $plan->auditPlan['approvedBy']);
        $this->assertInstanceOf(ObjectId::class, $plan->auditPlan['approvedBy']);
        $this->assertNotEmpty($plan->auditPlan['approvedAt']);
        $event = collect($plan->auditPlan['history'])->last();
        $this->assertSame('approve', $event['decision']);
        $this->assertSame('Recorded approve remarks', $event['remarks']);
        $this->assertSame('Process scope', $plan->assignmentAuthorization['scope']);
        $this->assertInstanceOf(ObjectId::class, $plan->assignmentAuthorization['unitIds'][0]);
        $this->assertCount(1, app(AuditAssignment::class)->plans($this->atl));
        $assignment = ['planId' => (string) $plan->getKey(), 'title' => 'Approved plan assignment', 'departmentId' => (string) $this->unit->getKey(),
            'auditorId' => (string) $this->auditor->getKey(), 'schedule' => '2026-11-20', 'independenceConfirmed' => '1', 'independenceNotes' => 'Procedure checked'];
        $this->actingAs($this->atl)->post('/audits', $assignment)->assertRedirect()->assertSessionHasNoErrors();
        $audit = Audit::where('title', 'Approved plan assignment')->firstOrFail();
        $this->assertSame('Controlled criteria', $audit->criteria);
        $this->assertInstanceOf(ObjectId::class, $audit->getRawOriginal('planId'));
        $this->actingAs($this->auditor)->get('/audits')->assertOk()->assertSee('Approved plan assignment');
        $this->assertSame(1, Audit::where('auditCode', 'LEGACY-PLAN-TEST')->count());
        $this->assertSame(4, User::count());
        $authorization = $plan->assignmentAuthorization;
        $plan->forceFill(['assignmentAuthorization' => array_replace($authorization, ['scope' => 'Unapproved extension'])])->save();
        $this->assertCount(0, app(AuditAssignment::class)->plans($this->atl));
        $plan->forceFill(['assignmentAuthorization' => $authorization, 'versionNumber' => 2])->save();
        $this->assertCount(0, app(AuditAssignment::class)->plans($this->atl), 'A changed document revision needs its own approval.');
        $this->assertSame('Process scope', $audit->fresh()->scope);
    }

    public function test_revocation_is_enforced_for_existing_sessions_and_preserves_historical_decisions(): void
    {
        $this->submit(); $this->permission(3, true)->assertOk();
        $this->action($this->approver, 'approve')->assertOk();
        $approved = $this->archive->fresh()->auditPlan['history'];
        $this->permission(3, false, 1)->assertOk();
        $this->assertCount(1, app(AuditAssignment::class)->plans($this->atl), 'Revocation does not erase an already-issued approval.');
        $this->action($this->atl, 'revise')->assertOk()->assertJsonPath('status', 'draft');
        $this->assertCount(0, app(AuditAssignment::class)->plans($this->atl));
        $this->action($this->atl, 'submit')->assertOk();
        $this->action($this->approver, 'approve')->assertForbidden();
        $this->action($this->approver, 'return')->assertForbidden();
        $this->assertEquals($approved, array_slice($this->archive->fresh()->auditPlan['history'], 0, 3));
    }

    public function test_return_revision_resubmission_and_stale_decisions_preserve_plan_history(): void
    {
        $this->submit(); $this->permission(2, true)->assertOk();
        $this->action($this->auditor, 'return')->assertOk()->assertJsonPath('status', 'returned');
        $this->assertCount(0, app(AuditAssignment::class)->plans($this->atl));
        $this->action($this->atl, 'save', array_replace($this->header, ['scope' => 'Revised scope']))->assertOk();
        $this->action($this->atl, 'submit')->assertOk();
        $version = $this->archive->fresh()->auditPlan['version'];
        $this->action($this->auditor, 'approve', ['version' => $version - 1])->assertConflict();
        $this->action($this->auditor, 'approve')->assertOk();
        $this->action($this->atl, 'save', $this->header)->assertForbidden();
        $this->assertSame('Revised scope', $this->archive->fresh()->assignmentAuthorization['scope']);
        $this->assertCount(6, $this->archive->fresh()->auditPlan['history']);
    }

    public function test_approval_metadata_access_does_not_grant_general_archives_or_preparation_and_legacy_records_are_not_autoapproved(): void
    {
        $legacy = $this->archive->toArray();
        $this->actingAs($this->atl)->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(0, 'plans')->assertJsonCount(0, 'archives');
        $this->assertSame($legacy, $this->archive->fresh()->toArray());
        $this->submit(); $this->permission(3, true)->assertOk();
        $this->actingAs($this->approver)->get('/audit-plans')->assertOk()->assertSee('Audit Plans');
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('plans.0.canDecide', true);
        $this->getJson('/api/v1/documents/'.$this->archive->getKey())->assertNotFound();
        $this->action($this->approver, 'save', $this->header)->assertForbidden();
        $this->action($this->atl, 'approve')->assertForbidden();
        $this->actingAs($this->super)->getJson('/api/v1/audit-plans')->assertForbidden();
        $this->actingAs($this->super)->get('/super-admin/roles')->assertOk()->assertSee('Workflow Permissions')->assertSee('CAR Verification');
    }

    public function test_scope_and_identity_validation_and_pending_edits_cannot_bypass_approval(): void
    {
        $outside = Department::create(['collegeName' => 'OTHER', 'departmentName' => 'Outside', 'ownershipVerified' => true, 'isActive' => true, 'unitType' => 'office']);
        $this->action($this->atl, 'save', array_replace($this->header, ['unitIds' => [(string) $outside->getKey()]]))->assertUnprocessable();
        $this->action($this->atl, 'save', array_replace($this->header, ['reviewerIds' => [(string) $this->auditor->getKey()]]))->assertUnprocessable();
        $this->action($this->atl, 'save', array_replace($this->header, ['scheduleEnd' => '2020-01-01']))->assertUnprocessable();
        $this->submit();
        $this->action($this->atl, 'save', $this->header)->assertForbidden();
        $this->assertCount(0, app(AuditAssignment::class)->plans($this->atl));
        $this->permission(3, true)->assertOk();
        $this->approver->update(['isActive' => false]);
        $this->action($this->approver, 'approve')->assertStatus(401);
    }

    public function test_super_admin_may_approve_only_after_an_explicit_grant_and_other_permissions_survive(): void
    {
        $this->submit();
        $this->action($this->super, 'approve')->assertForbidden();
        $this->permission(0, true)->assertOk();
        $this->action($this->super, 'approve')->assertOk();
        $this->assertSame(['*', AuditPlanPermissions::APPROVE], Role::where('roleId', 0)->firstOrFail()->permissions);
        $this->permission(0, false, 1)->assertOk();
        $this->assertSame(['*'], Role::where('roleId', 0)->firstOrFail()->permissions);
        $this->assertFalse(app(AuditPlanPermissions::class)->allows($this->super));
        $this->assertTrue(Audit::where('auditCode', 'LEGACY-PLAN-TEST')->exists());
    }

    public function test_plan_permission_and_workflow_views_render_without_changing_existing_roles_or_records(): void
    {
        $this->submit(); $this->permission(3, true)->assertOk();
        $roles = $this->actingAs($this->super)->get('/super-admin/roles')->assertOk()->assertSee('Role overview')->assertSee('Workflow Permissions');
        $roleData = $this->getJson('/api/v1/roles')->assertOk();
        $plans = $this->actingAs($this->atl)->get('/audit-plans')->assertOk()->assertSee('Prepare Audit Plan');
        $preparerData = $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('canPrepare', true)->assertJsonPath('canApprove', false);
        $this->permission(0, true)->assertOk();
        $approvals = $this->actingAs($this->super)->get('/audit-plans')->assertOk();
        $approvalData = $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('canPrepare', false)->assertJsonPath('canApprove', true);
        if (getenv('AUDIT_PLAN_BROWSER_FIXTURES') === '1') {
            $dir = storage_path('framework/testing/plan-ui'); File::ensureDirectoryExists($dir);
            foreach (['roles.html' => $roles, 'roles.json' => $roleData, 'plans.html' => $plans, 'preparer.json' => $preparerData,
                'approvals.html' => $approvals, 'approval.json' => $approvalData] as $file => $response) { file_put_contents($dir.'/'.$file, $response->getContent()); }
        }
        $this->assertSame(4, Role::count()); $this->assertSame(4, User::count());
        $this->assertSame(1, ArchiveDocument::count()); $this->assertSame(1, Audit::count());
    }

    private function createIndependent(array $extra = [])
    {
        return $this->actingAs($this->atl)->postJson('/api/v1/audit-plans', array_replace([
            'action' => 'save', 'remarks' => 'Independent draft saved',
        ], $this->modernHeader(), $extra));
    }

    public function test_atl_can_create_independent_plan_without_archive_document(): void
    {
        $beforeArchives = ArchiveDocument::count();
        $beforePlans = AuditPlan::count();
        $response = $this->createIndependent()->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonStructure(['id', 'version', 'status']);
        $planId = $response->json('id');
        $this->assertNotSame((string) $this->archive->getKey(), $planId);
        $this->assertSame($beforeArchives, ArchiveDocument::count());
        $this->assertSame($beforePlans + 1, AuditPlan::count());
        $this->assertNull($this->archive->fresh()->auditPlan);
        $plan = AuditPlan::find($planId);
        $this->assertSame('draft', $plan->status);
        $this->assertSame('IQA-CET-2026-001', $plan->iqaNo);
        $this->assertNull($plan->legacyArchiveId);
        $this->assertNull($plan->finalizedArchiveId);

        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$planId, array_replace($this->modernHeader(), [
            'action' => 'save', 'version' => 1, 'remarks' => 'Edited existing draft', 'objectives' => ['Updated objective'],
        ]))->assertOk()->assertJsonPath('id', $planId)->assertJsonPath('version', 2);
        $this->assertSame(1, AuditPlan::count());
        $this->assertSame('Updated objective', $plan->fresh()->header['objectives'][0]);
    }

    public function test_opening_wizard_does_not_create_orphan_and_incomplete_draft_is_allowed(): void
    {
        $this->actingAs($this->atl)->getJson('/api/v1/audit-plans')->assertOk();
        $this->assertSame(0, AuditPlan::count());
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans', [
            'action' => 'save', 'remarks' => 'Partial draft', 'iqaNo' => '', 'auditType' => 'Regular / Full',
            'campus' => 'Claveria', 'college' => 'CET', 'unitIds' => [], 'reviewerIds' => [(string) $this->atl->getKey()],
            'auditTeamLeaderId' => (string) $this->atl->getKey(), 'teamMemberIds' => [],
            'scheduleStart' => null, 'scheduleEnd' => null, 'referenceStandards' => [], 'objectives' => [],
            'scopeItems' => [], 'scheduleDays' => [], 'scheduleEntries' => [],
        ])->assertCreated()->assertJsonPath('status', 'draft');
        $this->assertSame(1, AuditPlan::count());
        $this->assertNull(AuditPlan::first()->iqaNoNormalized);
    }

    public function test_duplicate_incomplete_draft_creation_is_rejected(): void
    {
        $this->createIndependent(['iqaNo' => ''])->assertCreated();
        $this->createIndependent(['iqaNo' => ''])->assertConflict()
            ->assertJsonPath('message', 'An incomplete draft already exists. Continue it instead of creating another.');
        $this->assertSame(1, AuditPlan::count());
    }

    public function test_preparer_can_delete_only_an_unassigned_draft(): void
    {
        $planId = $this->createIndependent()->assertCreated()->json('id');

        $this->actingAs($this->auditor)->deleteJson('/api/v1/audit-plans/'.$planId, ['version' => 1])->assertForbidden();
        $this->actingAs($this->atl)->deleteJson('/api/v1/audit-plans/'.$planId, ['version' => 2])->assertConflict();
        $this->actingAs($this->atl)->deleteJson('/api/v1/audit-plans/'.$planId, ['version' => 1])
            ->assertOk()->assertJsonPath('message', 'Draft audit plan deleted.');
        $this->assertNull(AuditPlan::find($planId));

        $acceptedId = $this->createIndependent()->assertCreated()->json('id');
        $accepted = AuditPlan::find($acceptedId);
        $accepted->status = 'accepted';
        $accepted->save();
        $this->actingAs($this->atl)->deleteJson('/api/v1/audit-plans/'.$acceptedId, ['version' => 1])->assertConflict();
        $this->assertNotNull(AuditPlan::find($acceptedId));
    }

    public function test_independent_duplicate_iqa_and_unauthorized_create_are_rejected(): void
    {
        $this->createIndependent()->assertCreated();
        $this->createIndependent(['iqaNo' => 'IQA-CET-2026-001'])->assertUnprocessable()
            ->assertJsonPath('message', 'This IQA reference number is already in use.');
        $this->actingAs($this->auditor)->postJson('/api/v1/audit-plans', $this->modernHeader() + [
            'action' => 'save', 'remarks' => 'Unauthorized',
        ])->assertForbidden();
        $this->actingAs($this->approver)->postJson('/api/v1/audit-plans', $this->modernHeader() + [
            'action' => 'save', 'remarks' => 'Unauthorized',
        ])->assertForbidden();
    }

    public function test_independent_plan_approval_generates_assignments_and_print_without_archive(): void
    {
        $create = $this->createIndependent()->assertCreated();
        $planId = $create->json('id');
        $version = $create->json('version');
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$planId, [
            'action' => 'submit', 'version' => $version, 'remarks' => 'Submit independent plan',
        ])->assertOk()->assertJsonPath('status', 'submitted');
        $this->permission(3, true)->assertOk();
        $this->actingAs($this->approver)->postJson('/api/v1/audit-plans/'.$planId, [
            'action' => 'approve', 'version' => $version + 1, 'remarks' => 'Approve independent plan',
        ])->assertOk()->assertJsonPath('status', 'accepted');

        $audit = Audit::where('planReference', 'IQA-CET-2026-001')->firstOrFail();
        $this->assertSame($planId, (string) $audit->planId);
        $this->assertSame($planId, $audit->checklists[0]['originatingPlanId']);
        $this->assertCount(0, $audit->items);
        $this->assertSame(2, Audit::count());
        $this->actingAs($this->approver)->postJson('/api/v1/audit-plans/'.$planId.'/assignments')
            ->assertOk()->assertJsonPath('created', 0);
        $this->assertSame('complete', AuditPlan::find($planId)->generationStatus);
        $this->actingAs($this->approver)->get('/audit-plans/'.$planId.'/print')->assertOk()
            ->assertSee('FM-USTP-007-2')->assertSee('IQA-CET-2026-001')->assertSee('DPM-001');
        $this->assertNull(AuditPlan::find($planId)->finalizedArchiveId);
        $this->assertNull($this->archive->fresh()->auditPlan);

        $auditee = User::create(['fullName' => 'Independent Plan Auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $this->unit->getKey()]);
        $this->actingAs($this->auditor)->post('/audits/'.$audit->getKey(), [
            'action' => 'add', 'version' => $audit->version, 'checklistId' => $audit->checklists[0]['id'],
            'auditeeId' => (string) $auditee->getKey(), 'question' => 'Verify process controls.',
            'reference' => 'USTP Charter',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $updated = $audit->fresh();
        $this->post('/audits/'.$audit->getKey(), [
            'action' => 'create_checklist', 'version' => $updated->version, 'documentCode' => 'DPM-EXTRA',
            'documentTitle' => 'Unscheduled procedure', 'auditeeIds' => [(string) $auditee->getKey()],
        ])->assertForbidden();
    }

    public function test_independent_incomplete_submit_and_parallel_sessions_rules(): void
    {
        $header = $this->modernHeader();
        $header['scheduleDays'][0]['secretaryId'] = null;
        $create = $this->actingAs($this->atl)->postJson('/api/v1/audit-plans', $header + [
            'action' => 'save', 'remarks' => 'Draft without secretary',
        ])->assertCreated();
        $planId = $create->json('id');
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$planId, [
            'action' => 'submit', 'version' => 1, 'remarks' => 'Should fail secretary validation',
        ])->assertUnprocessable();

        $header['scheduleDays'][0]['secretaryId'] = (string) $this->atl->getKey();
        $overlap = $header;
        $overlap['scheduleEntries'][] = array_replace($header['scheduleEntries'][0], [
            'id' => 'e14f8e98-55a4-4e31-bf09-dc0928b07a1e', 'startTime' => '09:30', 'endTime' => '10:30',
        ]);
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$planId, $overlap + [
            'action' => 'save', 'version' => 1, 'remarks' => 'Same auditor overlap',
        ])->assertUnprocessable()->assertJsonValidationErrors('scheduleEntries');

        $secondAuditor = User::create(['fullName' => 'Second Eligible Auditor', 'roleId' => 2, 'isActive' => true,
            'departmentId' => Department::where('departmentCode', 'CET-ENV')->first()->getKey(),
            'assignedDepartmentIds' => [$this->unit->getKey()]]);
        $parallel = $header;
        $parallel['teamMemberIds'] = [(string) $this->auditor->getKey(), (string) $secondAuditor->getKey()];
        $parallel['scheduleEntries'][] = array_replace($header['scheduleEntries'][0], [
            'id' => 'f14f8e98-55a4-4e31-bf09-dc0928b07a1e', 'startTime' => '09:30', 'endTime' => '10:30',
            'auditorIds' => [(string) $secondAuditor->getKey()],
            'referenceDocumentIds' => ['meta-'.hash('sha256', 'dpm-002|Parallel Procedure')],
            'referenceDocuments' => [['id' => 'meta-'.hash('sha256', 'dpm-002|Parallel Procedure'),
                'code' => 'DPM-002', 'title' => 'Parallel Procedure', 'metadataOnly' => true]],
        ]);
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$planId, $parallel + [
            'action' => 'save', 'version' => 1, 'remarks' => 'Legitimate parallel sessions',
        ])->assertOk();
    }

    public function test_legacy_archive_linked_plans_remain_accessible_alongside_independent_plans(): void
    {
        $this->submit();
        $independent = $this->createIndependent(['iqaNo' => 'IQA-CET-2026-LEGACY-COMPARE'])->assertCreated();
        $list = $this->actingAs($this->atl)->getJson('/api/v1/audit-plans')->assertOk()->json('plans');
        $ids = collect($list)->pluck('id')->all();
        $this->assertContains((string) $this->archive->getKey(), $ids);
        $this->assertContains($independent->json('id'), $ids);
        $legacyRow = collect($list)->firstWhere('id', (string) $this->archive->getKey());
        $independentRow = collect($list)->firstWhere('id', $independent->json('id'));
        $this->assertTrue($legacyRow['legacyArchive']);
        $this->assertTrue($independentRow['independent']);
        $this->assertSame(1, Audit::where('auditCode', 'LEGACY-PLAN-TEST')->count());
    }
}
