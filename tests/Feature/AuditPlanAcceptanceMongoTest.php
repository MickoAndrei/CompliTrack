<?php

namespace Tests\Feature;

use App\Contracts\{AuditPlanAuthorizationVerifier, AuditPlanPublicationObserver};
use App\Models\{ArchiveDocument, Audit, AuditPlanAuthorizationEvidence, Campus, College, Department, Notification, User};
use App\Services\AuditPlanPublisher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use MongoDB\BSON\ObjectId;
use Tests\Support\UsesIsolatedMongo;
use Tests\TestCase;

class AuditPlanAcceptanceMongoTest extends TestCase
{
    use UsesIsolatedMongo;

    private const DATABASE_PREFIX = 'ct_plan_acceptance_';

    private ?string $database = null;
    private User $atl;
    private User $auditor;
    private User $auditee;
    private User $otherAuditee;
    private Department $unit;
    private ArchiveDocument $planDocument;
    private ArchiveDocument $referenceDocument;
    private ArchiveDocument $authorizationDocument;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = $this->connectToIsolatedMongo(self::DATABASE_PREFIX);
        $this->withoutVite();

        $universityKey = config('organization.universityKey');
        $campus = Campus::create([
            'campusCode' => 'SYN-V61', 'campusName' => 'Synthetic V61 Campus',
            'universityKey' => $universityKey, 'isActive' => true,
        ]);
        $college = College::create([
            'collegeCode' => 'SYN-COL', 'collegeName' => 'Synthetic College',
            'campusId' => $campus->getKey(), 'universityKey' => $universityKey,
            'pilotEnabled' => true, 'isActive' => true,
        ]);
        $this->unit = Department::create([
            'departmentCode' => 'SYN-UNIT', 'departmentName' => 'Synthetic Audited Unit',
            'collegeId' => $college->getKey(), 'campusId' => $campus->getKey(),
            'universityKey' => $universityKey, 'unitType' => 'academic_department',
            'ownershipVerified' => true, 'isActive' => true,
        ]);
        $auditorHome = Department::create([
            'departmentCode' => 'SYN-HOME', 'departmentName' => 'Synthetic Auditor Home',
            'collegeId' => $college->getKey(), 'campusId' => $campus->getKey(),
            'universityKey' => $universityKey, 'unitType' => 'academic_department',
            'ownershipVerified' => true, 'isActive' => true,
        ]);
        $this->atl = User::create([
            'fullName' => 'Synthetic Scoped ATL', 'email' => 'synthetic-atl@example.invalid',
            'password' => Hash::make('SyntheticPassword123!'), 'roleId' => 1, 'isActive' => true,
            'departmentId' => $this->unit->getKey(),
            'administrativeScopes' => [['level' => 'unit', 'organizationId' => (string) $this->unit->getKey()]],
        ]);
        $this->auditor = User::create([
            'fullName' => 'Synthetic Eligible Auditor', 'email' => 'synthetic-auditor@example.invalid',
            'password' => Hash::make('SyntheticPassword123!'), 'roleId' => 2, 'isActive' => true,
            'departmentId' => $auditorHome->getKey(), 'assignedDepartmentIds' => [$this->unit->getKey()],
        ]);
        $this->auditor->forceFill(['conflictDepartmentIds' => []])->save();
        $this->auditee = User::create([
            'fullName' => 'Synthetic Unit Auditee', 'email' => 'synthetic-auditee@example.invalid',
            'password' => Hash::make('SyntheticPassword123!'), 'roleId' => 3, 'isActive' => true,
            'departmentId' => $this->unit->getKey(),
        ]);
        $this->otherAuditee = User::create([
            'fullName' => 'Synthetic Other Unit Auditee', 'email' => 'synthetic-other-auditee@example.invalid',
            'password' => Hash::make('SyntheticPassword123!'), 'roleId' => 3, 'isActive' => true,
            'departmentId' => $auditorHome->getKey(),
        ]);

        $this->planDocument = ArchiveDocument::create([
            'title' => 'Synthetic Working Audit Plan', 'documentReference' => 'SYN-PLAN-V61',
            'departmentId' => $this->unit->getKey(), 'uploadedByUserId' => $this->atl->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department',
            'versionGroupId' => new ObjectId(), 'versionNumber' => 1, 'checksum' => 'sha256:synthetic-plan-v1',
            'documentClass' => 'audit_working_document', 'revisionKind' => 'working', 'revisionState' => 'draft',
        ]);
        $this->planDocument->forceFill(['auditPlanClassification' => [
            'purpose' => 'audit-plan', 'verifiedBy' => (string) $this->atl->getKey(),
            'reason' => 'Synthetic acceptance fixture explicitly identifies the working audit-plan document.',
            'documentVersion' => 1, 'checksum' => 'sha256:synthetic-plan-v1',
        ]])->save();
        $this->referenceDocument = ArchiveDocument::create([
            'title' => 'Synthetic Authorized DPM', 'documentReference' => 'SYN-DPM-V61',
            'departmentId' => $this->unit->getKey(), 'uploadedByUserId' => $this->atl->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department',
            'versionGroupId' => new ObjectId(), 'versionNumber' => 3, 'checksum' => 'sha256:synthetic-dpm-r3',
            'documentClass' => 'controlled_reference', 'revisionKind' => 'official', 'revisionState' => 'active',
        ]);
        $this->authorizationDocument = ArchiveDocument::create([
            'title' => 'Synthetic Returned Authorization Evidence', 'documentReference' => 'SYN-AUTH-V62',
            'departmentId' => $this->unit->getKey(), 'uploadedByUserId' => $this->atl->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department',
            'versionGroupId' => new ObjectId(), 'versionNumber' => 1, 'checksum' => 'sha256:synthetic-authorization-v1',
            'documentClass' => 'organizational_record', 'revisionKind' => 'working', 'revisionState' => 'draft',
        ]);
        $db = DB::connection('mongodb')->getMongoDB();
        $db->selectCollection('audit_plan_authorization_evidence')->createIndex(['evidenceKey' => 1], [
            'unique' => true, 'partialFilterExpression' => ['evidenceKey' => ['$type' => 'string']],
        ]);
        $db->selectCollection('audits')->createIndex(['publicationAssignmentKey' => 1], [
            'unique' => true, 'partialFilterExpression' => ['publicationAssignmentKey' => ['$type' => 'string']],
        ]);
        $db->selectCollection('notifications')->createIndex(['dedupeKey' => 1], [
            'unique' => true, 'partialFilterExpression' => ['dedupeKey' => ['$type' => 'string']],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->database !== null) {
            $this->dropIsolatedMongo($this->database, self::DATABASE_PREFIX);
        }
        parent::tearDown();
    }

    public function test_uploaded_reference_is_selectable_in_a_draft_but_cannot_be_submitted_as_official(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false,
            'filesystems.disks.local.root' => storage_path('framework/testing/'.$this->database.'/reference-files'),
            'services.complitrack.encryption_key' => base64_encode(str_repeat('q', 32))]);
        \Illuminate\Support\Facades\Storage::forgetDisk('local');
        $payload = ['purpose' => 'qms', 'unitId' => (string) $this->unit->getKey(), 'title' => 'Synthetic DPM',
            'documentReference' => 'SYN-DPM-UPLOAD', 'referenceKind' => 'dpm', 'documentClass' => 'controlled_reference',
            'repositoryArea' => 'reference_standards', 'recordType' => 'file', 'visibility' => 'department', 'copyAuthorized' => true];
        $makeFile = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('dpm.pdf', "%PDF-1.4\nSynthetic reference");
        $this->actingAs($this->otherAuditee)->post('/api/v1/documents/upload', $payload + ['file' => $makeFile()], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->atl)->post('/api/v1/documents/upload', array_replace($payload, ['documentClass' => 'organizational_record', 'file' => $makeFile()]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->get('/admin/documents')->assertOk()->assertSee('Upload DPM or reference standard');
        $this->get('/audit-plans')->assertOk()->assertSee('DPM / SCP and reference revisions')
            ->assertDontSee('Upload reference standard or DPM');
        $id = $this->post('/api/v1/documents/upload', $payload + ['file' => $makeFile()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.referenceKind', 'dpm')->assertJsonPath('data.revisionKind', 'working')
            ->assertJsonPath('data.revisionState', 'draft')->json('data._id');
        $reference = ArchiveDocument::findOrFail($id);
        $this->assertSame('SYN-DPM-UPLOAD', $reference->documentReference);
        $this->assertSame('reference_standards', $reference->repositoryArea);
        $this->post('/api/v1/documents/upload', array_replace($payload, ['referenceKind' => 'standard',
            'documentReference' => 'SYN-ISO-UPLOAD', 'title' => 'Synthetic standard', 'file' => $makeFile()]), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.referenceKind', 'standard');
        $references = '/api/v1/documents?repositoryArea=reference_standards&scope=authorized';
        $this->getJson($references)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['title' => 'Synthetic DPM'])->assertJsonFragment(['title' => 'Synthetic standard']);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonFragment(['revisionId' => $id]);
        $this->actingAs($this->otherAuditee)->getJson('/api/v1/documents/'.$id)->assertNotFound();
        $this->getJson($references)->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->atl);
        $start = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $header = ['cycle' => 'Reference draft test', 'objectives' => 'Verify synthetic reference selection.',
            'campusId' => (string) $this->unit->campusId, 'unitIds' => [(string) $this->unit->getKey()],
            'reviewerIds' => [(string) $this->atl->getKey()], 'scope' => 'Synthetic scope', 'criteria' => 'Synthetic criteria',
            'scheduleStart' => $start, 'scheduleEnd' => $start, 'procedureReference' => 'SYN-INDEPENDENCE-PROCEDURE',
            'referenceRevisionIds' => [$id], 'assignments' => []];
        $plan = (string) $this->planDocument->getKey();
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 0, 'remarks' => 'Save working reference.'])->assertOk();
        $this->assertSame('draft', $this->planDocument->fresh()->auditPlan['header']['referenceRevisions'][0]['revisionState']);
        $this->postJson('/api/v1/audit-plans/'.$plan, ['action' => 'submit', 'version' => 1, 'remarks' => 'Submit working reference.'])
            ->assertUnprocessable()->assertJsonPath('message', 'Replace working reference drafts with accessible active official controlled revisions before submission.');
        \Illuminate\Support\Facades\File::deleteDirectory(storage_path('framework/testing/'.$this->database.'/reference-files'));
    }

    public function test_scoped_atl_registers_external_approval_and_uses_exact_revision_in_submitted_plan(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false,
            'filesystems.disks.local.root' => storage_path('framework/testing/'.$this->database.'/reference-files'),
            'services.complitrack.encryption_key' => base64_encode(str_repeat('q', 32))]);
        \Illuminate\Support\Facades\Storage::forgetDisk('local');
        $contents = "%PDF-1.4\nExternal standard";
        $file = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('standard.pdf', $contents);
        $payload = ['purpose' => 'qms', 'unitId' => (string) $this->unit->getKey(), 'title' => 'External standard',
            'documentReference' => 'EXT-001', 'referenceKind' => 'standard', 'documentClass' => 'controlled_reference',
            'repositoryArea' => 'reference_standards', 'recordType' => 'file', 'visibility' => 'department', 'copyAuthorized' => true,
            'registrationMode' => 'external_approved', 'source' => 'Issuing organization', 'sourceRevision' => '2025 edition',
            'approvalAuthority' => 'Approving authority', 'approvalReference' => 'APP-123', 'approvalDate' => '2025-01-01',
            'effectiveDate' => '2025-01-02', 'approvalAttested' => true];
        $this->actingAs($this->atl)->post('/api/v1/documents/upload', array_replace($payload, ['approvalAttested' => false, 'file' => $file()]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/v1/documents/upload', array_replace($payload, ['approvalReference' => '', 'file' => $file()]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/v1/documents/upload', array_replace($payload, ['effectiveDate' => now()->addYear()->toDateString(), 'file' => $file()]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs($this->auditee)->post('/api/v1/documents/upload', $payload + ['file' => $file()], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->atl);
        $this->post('/api/v1/documents/upload', array_replace($payload, ['unitId' => (string) $this->otherAuditee->departmentId, 'file' => $file()]), ['Accept' => 'application/json'])->assertForbidden();
        $id = $this->post('/api/v1/documents/upload', $payload + ['file' => $file()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.revisionKind', 'official')->assertJsonPath('data.revisionState', 'active')
            ->assertJsonPath('data.externalReferenceRegistration.status', 'atl_attested')->json('data._id');
        $reference = ArchiveDocument::findOrFail($id);
        $this->assertSame(hash('sha256', $contents), $reference->externalReferenceRegistration['checksum']);
        $this->assertSame((string) $this->atl->getKey(), $reference->externalReferenceRegistration['attestedByUserId']);
        $this->assertSame('APP-123', $reference->externalReferenceRegistration['approvalReference']);
        $this->assertFalse(app(\App\Services\QmsDocumentIdentity::class)->ordinaryMutationAllowed($reference));
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonFragment(['revisionId' => $id]);
        $start = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $header = ['cycle' => 'External reference test', 'objectives' => 'Verify external reference selection.',
            'campusId' => (string) $this->unit->campusId, 'unitIds' => [(string) $this->unit->getKey()],
            'reviewerIds' => [(string) $this->atl->getKey()], 'scope' => 'Synthetic scope', 'criteria' => 'Synthetic criteria',
            'scheduleStart' => $start, 'scheduleEnd' => $start, 'procedureReference' => 'SYN-INDEPENDENCE-PROCEDURE',
            'referenceRevisionIds' => [$id], 'assignments' => [[
                'unitId' => (string) $this->unit->getKey(), 'auditorId' => (string) $this->auditor->getKey(),
                'schedule' => $start, 'process' => 'Synthetic process', 'independenceNotes' => 'Different home unit.',
            ]]];
        $plan = (string) $this->planDocument->getKey();
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 0, 'remarks' => 'Save external reference.'])->assertOk();
        $this->postJson('/api/v1/audit-plans/'.$plan, ['action' => 'submit', 'version' => 1, 'remarks' => 'Submit plan.'])->assertOk();
        $this->getJson('/api/v1/audit-plans/'.$plan.'/export')->assertOk()
            ->assertJsonPath('header.referenceRevisions.0.revisionId', $id)
            ->assertJsonPath('header.referenceRevisions.0.externalReferenceRegistration.approvalReference', 'APP-123');
        $this->get('/api/v1/audit-plans/'.$plan.'/export/print')->assertOk()->assertSee('ATL-attested external approval')->assertSee('APP-123');
        \Illuminate\Support\Facades\File::deleteDirectory(storage_path('framework/testing/'.$this->database.'/reference-files'));
    }

    public function test_scoped_atl_prepares_reopens_edits_submits_and_exports_without_activating_assignments(): void
    {
        $campusId = (string) $this->unit->campusId;
        $unitId = (string) $this->unit->getKey();
        $auditorId = (string) $this->auditor->getKey();
        $planId = (string) $this->planDocument->getKey();
        $referenceRevisionId = (string) $this->referenceDocument->getKey();
        $start = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $end = now(config('system.timezone', 'Asia/Manila'))->addDays(5)->toDateString();

        $this->actingAs($this->atl)->get('/audit-plans')->assertOk()->assertSee('Prepare Audit Plan');
        $this->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('canPrepare', true)
            ->assertJsonMissingPath('archives')
            ->assertJsonPath('references.0.revisionId', $referenceRevisionId)
            ->assertJsonCount(0, 'auditors')
            ->assertJsonCount(0, 'units'); // Historical pilot records remain accessible; new discovery needs verified registry context.

        $header = [
            'cycle' => 'Synthetic Cycle V61', 'objectives' => 'Verify the persisted audit-plan preparation workflow.',
            'campusId' => $campusId, 'unitIds' => [$unitId], 'reviewerIds' => [(string) $this->atl->getKey()],
            'scope' => 'Synthetic unit process scope', 'criteria' => 'Synthetic controlled criteria',
            'scheduleStart' => $start, 'scheduleEnd' => $end,
            'procedureReference' => 'SYN-INDEPENDENCE-PROCEDURE-V61',
            'referenceRevisionIds' => [$referenceRevisionId],
            'assignments' => [[
                'unitId' => $unitId, 'auditorId' => $auditorId, 'schedule' => $start,
                'process' => 'Synthetic process', 'independenceNotes' => 'Home unit differs and no conflict is recorded.',
            ]],
        ];
        $this->postJson('/api/v1/audit-plans/'.$planId, $header + [
            'action' => 'save', 'version' => 0, 'remarks' => 'Save the synthetic first draft.',
        ])->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('version', 1);

        $this->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('plans.0.id', $planId)
            ->assertJsonPath('plans.0.plan.header.referenceRevisions.0.revisionId', $referenceRevisionId)
            ->assertJsonPath('plans.0.plan.header.assignments.0.auditorId', $auditorId);

        $header['objectives'] = 'Verify save, reopen, edit, submission and exact-revision export persistence.';
        $this->postJson('/api/v1/audit-plans/'.$planId, $header + [
            'action' => 'save', 'version' => 1, 'remarks' => 'Edit the reopened synthetic draft.',
        ])->assertOk()->assertJsonPath('version', 2);
        $this->postJson('/api/v1/audit-plans/'.$planId, [
            'action' => 'submit', 'version' => 2, 'remarks' => 'Submit for external authorization preparation.',
        ])->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('version', 3);

        $json = $this->getJson('/api/v1/audit-plans/'.$planId.'/export')->assertOk()
            ->assertJsonPath('format', 'complitrack-audit-plan-preparation-v1')
            ->assertJsonPath('planVersion', 3)
            ->assertJsonPath('header.referenceRevisions.0.revisionId', $referenceRevisionId)
            ->assertJsonPath('header.assignments.0.auditorId', $auditorId);
        $this->assertStringStartsWith('sha256:', $json->json('snapshotHash'));
        $this->get('/api/v1/audit-plans/'.$planId.'/export/print')->assertOk()
            ->assertSee('Audit Plan Preparation Draft')
            ->assertSee('This is not institutional authorization')
            ->assertSee('Synthetic Audited Unit')
            ->assertSee('SYN-DPM-V61')
            ->assertSee((string) $this->referenceDocument->versionGroupId)
            ->assertSee('PHT')
            ->assertSee($json->json('snapshotHash'));

        $this->assertSame(0, Audit::count(), 'Submission must not create or activate an audit assignment.');
        $this->actingAs($this->auditor)->get('/audits')->assertOk()
            ->assertSee('No Assigned Audits Yet')->assertDontSee('Synthetic Working Audit Plan');
    }

    public function test_v66_schedule_persists_exact_sessions_exports_and_publishes_without_collapsing_pairs(): void
    {
        $start = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $unit = (string) $this->unit->getKey(); $auditor = (string) $this->auditor->getKey();
        $reference = (string) $this->referenceDocument->getKey(); $plan = (string) $this->planDocument->getKey();
        $entry = ['id' => 'session_v66_one', 'date' => $start, 'startTime' => '08:00', 'endTime' => '09:00',
            'type' => 'audit_session', 'processArea' => 'Synthetic V66 process one', 'unitId' => $unit,
            'auditorIds' => [$auditor], 'controlledRevisionIds' => [$reference], 'standardRevisionIds' => []];
        $second = array_replace($entry, ['id' => 'session_v66_two', 'startTime' => '10:00', 'endTime' => '11:00', 'processArea' => 'Synthetic V66 process two']);
        $header = ['preparationSchema' => 2, 'iqaNumber' => 'SYN-IQA-V66', 'auditType' => 'special', 'cycle' => 'Synthetic V66',
            'campusId' => (string) $this->unit->campusId, 'unitIds' => [$unit], 'reviewerIds' => [(string) $this->atl->getKey()],
            'objectiveItems' => ['Synthetic objective one', 'Synthetic objective two'], 'scopeItems' => ['Synthetic scope one', 'Synthetic scope two'],
            'applicableProcesses' => ['Synthetic V66 process one', 'Synthetic V66 process two'], 'criteria' => 'Synthetic controlled criteria',
            'scheduleStart' => $start, 'scheduleEnd' => $start, 'procedureReference' => 'SYN-INDEPENDENCE-PROCEDURE-V66',
            'referenceRevisionIds' => [$reference], 'teamMembers' => [['auditorId' => $auditor, 'independenceNotes' => 'Synthetic independent eligible auditor.']],
            'dailySecretaries' => [['date' => $start, 'userId' => (string) $this->atl->getKey()]],
            'scheduleEntries' => [$entry, $second, ['id' => 'meeting_v66', 'date' => $start, 'startTime' => '07:30', 'endTime' => '08:00', 'type' => 'meeting', 'processArea' => 'Opening meeting'],
                ['id' => 'break_v66', 'date' => $start, 'startTime' => '09:00', 'endTime' => '09:15', 'type' => 'break', 'processArea' => 'Break']]];
        $this->actingAs($this->atl);
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 0, 'remarks' => 'Synthetic V66 first draft.'])->assertOk();
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('plans.0.plan.header.iqaNumber', 'SYN-IQA-V66')
            ->assertJsonCount(4, 'plans.0.plan.header.scheduleEntries')->assertJsonCount(2, 'plans.0.plan.header.assignments');
        $invalid = $header; $invalid['scheduleEntries'][1]['startTime'] = '08:30';
        $this->postJson('/api/v1/audit-plans/'.$plan, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject overlapping auditor sessions.'])->assertStatus(422);
        $invalid = $header; $invalid['scheduleEntries'][0]['controlledRevisionIds'] = [(string) new \MongoDB\BSON\ObjectId()];
        $this->postJson('/api/v1/audit-plans/'.$plan, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject unselected exact revision.'])->assertStatus(422);
        $invalid = $header; $invalid['scheduleEntries'][0]['unitId'] = (string) new \MongoDB\BSON\ObjectId();
        $this->postJson('/api/v1/audit-plans/'.$plan, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject uncovered unit.'])->assertStatus(422);
        $invalid = $header; $invalid['scheduleEntries'][0]['date'] = now()->toDateString();
        $this->postJson('/api/v1/audit-plans/'.$plan, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject date outside schedule.'])->assertStatus(422);
        $parallelAuditor = User::create(['fullName' => 'Synthetic Concurrent Auditor', 'roleId' => 2, 'isActive' => true,
            'departmentId' => $this->auditor->departmentId, 'assignedDepartmentIds' => [$this->unit->getKey()], 'conflictDepartmentIds' => []]);
        $concurrent = $header;
        $concurrent['teamMembers'][] = ['auditorId' => (string) $parallelAuditor->getKey(), 'independenceNotes' => 'Independent concurrent session.'];
        $concurrent['scheduleEntries'][1]['startTime'] = '08:30';
        $concurrent['scheduleEntries'][1]['auditorIds'] = [(string) $parallelAuditor->getKey()];
        $this->assertCount(2, app(\App\Services\AuditPlanWorkflow::class)->header($concurrent, $this->atl)['assignments']);
        $this->auditor->forceFill(['conflictDepartmentIds' => [$this->unit->getKey()]])->save();
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject recorded home-unit conflict.'])->assertStatus(422);
        $this->auditor->forceFill(['conflictDepartmentIds' => []])->save();
        $header['objectiveItems'][1] = 'Synthetic edited objective';
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 1, 'remarks' => 'Reopen and edit synthetic schedule.'])->assertOk();
        $this->postJson('/api/v1/audit-plans/'.$plan, ['action' => 'submit', 'version' => 2, 'remarks' => 'Submit synthetic V66 plan.'])->assertOk();
        $snapshot = $this->getJson('/api/v1/audit-plans/'.$plan.'/export')->assertOk()->assertJsonPath('header.objectiveItems.1', 'Synthetic edited objective')
            ->assertJsonCount(4, 'header.scheduleEntries')->assertJsonCount(2, 'header.assignments')->json();
        $this->get('/api/v1/audit-plans/'.$plan.'/export/print')->assertOk()->assertSee('SYN-IQA-V66')->assertSee('session_v66_one')->assertSee('session_v66_two')->assertSee('Opening meeting')->assertSee('Synthetic edited objective');
        $this->assertSame(0, Audit::count());
        $this->postJson('/api/v1/audit-plans/'.$plan.'/authorization-evidence', [
            'planVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
            'evidenceDocumentId' => (string) $this->authorizationDocument->getKey(), 'authorizationReference' => 'SYN-V66-ONLY',
            'issuerOrganizationType' => 'unit', 'issuerOrganizationId' => $unit,
            'authorizationDate' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
        ])->assertCreated();
        AuditPlanAuthorizationEvidence::firstOrFail()->forceFill(['verificationStatus' => 'verified', 'verificationProcedure' => 'synthetic-isolated-v66-fixture'])->save();
        $this->app->bind(AuditPlanAuthorizationVerifier::class, fn () => new class implements AuditPlanAuthorizationVerifier {
            public function verified(ArchiveDocument $plan, AuditPlanAuthorizationEvidence $evidence): bool {
                return $evidence->verificationStatus === 'verified' && $evidence->verificationProcedure === 'synthetic-isolated-v66-fixture';
            }
        });
        $published = app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh());
        $this->assertCount(2, $published);
        $this->assertCount(2, app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh()));
        $this->assertSame(2, Audit::count());
        $this->assertNotSame($published[0]->publicationAssignmentKey, $published[1]->publicationAssignmentKey);
        $this->actingAs($this->auditor)->get('/audits')->assertOk()->assertSee('08:00')->assertSee('10:00')->assertSee('Synthetic V66 process one')->assertSee('Synthetic V66 process two');
        foreach ($published as $audit) {
            $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee($audit->sessionStartTime)->assertSee($audit->process);
            $this->assertSame($audit->scheduleEntryId, $audit->planScheduleEntry['id']);
        }
        $directory = storage_path('framework/testing/audit-plan-v66');
        if (!is_dir($directory)) { mkdir($directory, 0777, true); }
        $this->actingAs($this->atl);
        file_put_contents($directory.'/page.html', $this->get('/audit-plans')->assertOk()->getContent());
        file_put_contents($directory.'/context.json', json_encode($this->getJson('/api/v1/audit-plans')->assertOk()->json(), JSON_THROW_ON_ERROR));
        file_put_contents($directory.'/assignments.json', json_encode($this->getJson('/api/v1/audit-plans/'.$this->planDocument->getKey().'/assignments')
            ->assertOk()->assertJsonPath('summary.total', 2)->json(), JSON_THROW_ON_ERROR));
    }

    public function test_v67_joint_mappings_meeting_audiences_and_point_break_preserve_scope_and_identity(): void
    {
        $office = Department::create(['departmentCode' => 'SYN-V67-OFFICE', 'departmentName' => 'Synthetic Joint Office',
            'campusId' => $this->unit->campusId, 'universityKey' => config('organization.universityKey'),
            'unitType' => 'office', 'ownershipVerified' => true, 'isActive' => true]);
        $this->atl->forceFill(['administrativeScopes' => [
            ['level' => 'unit', 'organizationId' => (string) $this->unit->getKey()],
            ['level' => 'unit', 'organizationId' => (string) $office->getKey()],
        ]])->save();
        $this->auditor->forceFill(['assignedDepartmentIds' => [$this->unit->getKey(), $office->getKey()]])->save();
        $day = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $auditor = (string) $this->auditor->getKey(); $unit = (string) $this->unit->getKey();
        $entry = ['id' => 'joint_v67', 'type' => 'audit_session', 'date' => $day, 'startTime' => '10:00', 'endTime' => '11:00',
            'processArea' => 'Synthetic joint process', 'unitId' => $unit, 'auditorIds' => [$auditor],
            'additionalUnitMappings' => [['unitId' => (string) $office->getKey(), 'auditorIds' => [$auditor]]],
            'controlledRevisionIds' => [(string) $this->referenceDocument->getKey()]];
        $header = ['preparationSchema' => 2, 'iqaNumber' => 'SYN-V67', 'auditType' => 'regular_full', 'cycle' => 'Synthetic V67',
            'campusId' => (string) $this->unit->campusId, 'unitIds' => [$unit, (string) $office->getKey()],
            'reviewerIds' => [(string) $this->atl->getKey()], 'objectives' => 'Synthetic direct reference validation',
            'scope' => 'Synthetic joint units', 'criteria' => 'Synthetic controlled criteria', 'procedureReference' => 'SYN-INDEPENDENCE-V67',
            'scheduleStart' => $day, 'scheduleEnd' => $day, 'referenceRevisionIds' => [(string) $this->referenceDocument->getKey()],
            'teamMembers' => [['auditorId' => $auditor, 'independenceNotes' => 'Independent of both explicitly scoped units.']],
            'scheduleEntries' => [$entry,
                ['id' => 'opening_v67', 'type' => 'meeting', 'date' => $day, 'startTime' => '09:00', 'endTime' => '10:00',
                    'processArea' => 'Opening meeting', 'participantGroups' => ['all_auditors', 'top_management', 'process_owners'],
                    'participantNotes' => 'Synthetic planned audience only.'],
                ['id' => 'lunch_v67', 'type' => 'break', 'date' => $day, 'startTime' => '12:00', 'processArea' => 'Lunch break']]];
        $id = (string) $this->planDocument->getKey();
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$id, $header + ['action' => 'save', 'version' => 0, 'remarks' => 'Synthetic V67 joint draft.'])->assertOk();
        $saved = $this->planDocument->fresh()->auditPlan['header'];
        $this->assertCount(2, $saved['assignments']);
        $this->assertNotSame($saved['assignments'][0]['assignmentId'], $saved['assignments'][1]['assignmentId']);
        $this->assertSame('joint_v67', $saved['assignments'][1]['scheduleEntryId']);
        $this->assertEmpty($saved['scheduleEntries'][2]['endTime'] ?? null);
        $this->assertSame(0, Audit::count());
        $invalid = $header; $invalid['scheduleEntries'][0]['additionalUnitMappings'][0]['unitId'] = $unit;
        $this->postJson('/api/v1/audit-plans/'.$id, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject duplicate unit mapping.'])->assertStatus(422);
        $invalid = $header; $invalid['scheduleEntries'][0]['additionalUnitMappings'][0]['unitId'] = (string) new ObjectId();
        $this->postJson('/api/v1/audit-plans/'.$id, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject unauthorized extra mapping.'])->assertStatus(422);
        $invalid = $header; unset($invalid['scheduleEntries'][0]['endTime']);
        $this->postJson('/api/v1/audit-plans/'.$id, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Audit session still needs end time.'])->assertStatus(422);
        $invalid = $header; unset($invalid['scheduleEntries'][1]['endTime']);
        $this->postJson('/api/v1/audit-plans/'.$id, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Meeting still needs end time.'])->assertStatus(422);
        $invalid = $header; $invalid['scheduleEntries'][1]['participantGroups'] = ['institutional_approver'];
        $this->postJson('/api/v1/audit-plans/'.$id, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject invented audience role.'])->assertStatus(422);
        $this->auditor->forceFill(['conflictDepartmentIds' => [$office->getKey()]])->save();
        $this->postJson('/api/v1/audit-plans/'.$id, $header + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject conflict on additional unit.'])->assertStatus(422);
        $this->auditor->forceFill(['conflictDepartmentIds' => []])->save();
        $this->postJson('/api/v1/audit-plans/'.$id, ['action' => 'submit', 'version' => 1, 'remarks' => 'Synthetic external authorization package.'])->assertOk();
        $snapshot = $this->getJson('/api/v1/audit-plans/'.$id.'/export')->assertOk()->assertJsonCount(2, 'header.assignments')
            ->assertJsonPath('header.scheduleEntries.1.participantGroups.1', 'top_management')->json();
        $print = $this->get('/api/v1/audit-plans/'.$id.'/export/print')->assertOk()->assertSee('FM-USTP-007-2')->assertSee('10.01.21')
            ->assertSee('Synthetic Joint Office')->assertSee('Top management')->assertSee('Process owners')->assertSee('end not specified')
            ->assertSee('IQA Coordinator / QMR')->assertSee('Campus Director / Chancellor')->assertSee('Synthetic Scoped ATL');
        $printDirectory = storage_path('framework/testing/audit-plan-v66');
        if (!is_dir($printDirectory)) { mkdir($printDirectory, 0777, true); }
        file_put_contents($printDirectory.'/v67-print.html', $print->getContent());
        $this->postJson('/api/v1/audit-plans/'.$id.'/authorization-evidence', [
            'planVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
            'evidenceDocumentId' => (string) $this->authorizationDocument->getKey(), 'authorizationReference' => 'SYN-V67-ONLY',
            'issuerOrganizationType' => 'unit', 'issuerOrganizationId' => $unit,
            'authorizationDate' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
        ])->assertCreated();
        AuditPlanAuthorizationEvidence::firstOrFail()->forceFill(['verificationStatus' => 'verified', 'verificationProcedure' => 'synthetic-isolated-v67'])->save();
        $this->app->bind(AuditPlanAuthorizationVerifier::class, fn () => new class implements AuditPlanAuthorizationVerifier {
            public function verified(ArchiveDocument $plan, AuditPlanAuthorizationEvidence $evidence): bool {
                return $evidence->verificationStatus === 'verified' && $evidence->verificationProcedure === 'synthetic-isolated-v67';
            }
        });
        $this->assertCount(2, app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh()));
        $this->assertCount(2, app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh()));
        $this->assertSame(2, Audit::count(), 'A joint session produces only explicit pairs; meetings and breaks produce no tasks.');
    }

    public function test_only_super_admin_can_verify_and_publish_exact_evidence_and_notify_active_users_once(): void
    {
        [, $snapshot] = $this->submitSyntheticPlan();
        $planId = $this->planDocument->getKey();
        $this->postJson("/api/v1/audit-plans/{$planId}/authorization-evidence", [
            'planVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
            'evidenceDocumentId' => (string) $this->authorizationDocument->getKey(),
            'authorizationReference' => 'SYN-EXTERNAL-AUTH', 'issuerOrganizationType' => 'unit',
            'issuerOrganizationId' => (string) $this->unit->getKey(),
            'authorizationDate' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
        ])->assertCreated();
        $evidence = AuditPlanAuthorizationEvidence::firstOrFail();
        $super = User::create(['fullName' => 'Synthetic Super Admin', 'roleId' => 0, 'isActive' => true]);
        $inactive = User::create(['fullName' => 'Synthetic Inactive Account', 'roleId' => 3, 'isActive' => false]);
        $request = [
            'planVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
            'evidenceId' => (string) $evidence->getKey(), 'confirmed' => true, 'remarks' => 'Compared the signed approval to the submitted version.',
        ];
        $route = "/api/v1/audit-plans/{$planId}/publish";
        $this->postJson($route, $request)->assertForbidden();
        $this->actingAs($super)->get('/audit-plans')->assertOk();
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('plans.0.canPublish', true);
        $this->postJson($route, array_replace($request, ['confirmed' => false]))->assertUnprocessable();
        $this->postJson($route, array_replace($request, ['planVersion' => $snapshot['planVersion'] + 1]))->assertConflict();
        $this->assertSame('unverified', $evidence->fresh()->verificationStatus);
        $this->assertSame(0, Audit::count());

        $this->postJson($route, $request)->assertOk();
        $this->postJson($route, $request)->assertOk();
        $this->assertSame('verified', $evidence->fresh()->verificationStatus);
        $this->assertSame((string) $super->getKey(), (string) $evidence->fresh()->verifiedByUserId);
        $this->assertSame('published', $this->planDocument->fresh()->auditPlan['status']);
        $this->assertSame(1, Audit::count());
        $this->assertSame((string) $this->atl->getKey(), (string) Audit::firstOrFail()->reviewerId);
        foreach ([$this->auditor, $this->atl, $this->auditee, $this->otherAuditee, $super] as $recipient) {
            $this->assertSame(1, Notification::where('recipientUserId', new ObjectId((string) $recipient->getKey()))
                ->whereIn('type', ['audit_plan_published', 'audit_plan_published_assignment'])->count(), $recipient->fullName);
        }
        $this->assertSame(0, Notification::where('recipientUserId', new ObjectId((string) $inactive->getKey()))->count());
    }

    public function test_exact_evidence_and_verified_synthetic_publication_are_atomic_idempotent_and_visible(): void
    {
        [$header, $snapshot] = $this->submitSyntheticPlan();
        $planId = (string) $this->planDocument->getKey();
        $evidencePayload = [
            'planVersion' => $snapshot['planVersion'], 'snapshotHash' => str_repeat('0', 64),
            'evidenceDocumentId' => (string) $this->authorizationDocument->getKey(),
            'authorizationReference' => 'SYN-QML-AUTH-V62',
            'issuerOrganizationType' => 'unit', 'issuerOrganizationId' => (string) $this->unit->getKey(),
            'authorizationDate' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
        ];
        $evidencePayload['snapshotHash'] = 'sha256:'.str_repeat('0', 64);
        $this->postJson('/api/v1/audit-plans/'.$planId.'/authorization-evidence', $evidencePayload)
            ->assertStatus(409);
        $this->assertSame(0, AuditPlanAuthorizationEvidence::count());
        $this->assertSame(0, Audit::count());

        $evidencePayload['snapshotHash'] = $snapshot['snapshotHash'];
        $this->postJson('/api/v1/audit-plans/'.$planId.'/authorization-evidence', $evidencePayload)
            ->assertCreated()->assertJsonPath('evidence.0.verificationStatus', 'unverified');
        $this->postJson('/api/v1/audit-plans/'.$planId.'/authorization-evidence', $evidencePayload)
            ->assertOk();
        $this->assertSame(1, AuditPlanAuthorizationEvidence::count(), 'An exact duplicate attachment must be idempotent.');
        $this->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('plans.0.stateLabel', 'Evidence Recorded — Verification Pending')
            ->assertJsonPath('plans.0.canPublish', false);
        $this->assertFalse(app(\App\Services\QmsDocumentActions::class)->capabilities($this->atl, $this->authorizationDocument)['canDelete']);
        $this->assertFalse(app(\App\Services\DocumentEditorAccess::class)->canEdit($this->atl, $this->authorizationDocument));

        try {
            app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh());
            $this->fail('The production verifier must reject unverified evidence.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, Audit::count());

        $evidence = AuditPlanAuthorizationEvidence::firstOrFail();
        $mismatched = $evidence->replicate();
        $mismatched->forceFill([
            'evidenceKey' => hash('sha256', 'synthetic-mismatch-v62'),
            'snapshotHash' => 'sha256:'.str_repeat('f', 64),
            'verificationStatus' => 'verified', 'verificationProcedure' => 'synthetic-isolated-v62-fixture',
        ])->save();
        $this->app->bind(AuditPlanAuthorizationVerifier::class, fn () => new class implements AuditPlanAuthorizationVerifier {
            public function verified(ArchiveDocument $plan, AuditPlanAuthorizationEvidence $evidence): bool
            {
                return $evidence->verificationStatus === 'verified'
                    && $evidence->verificationProcedure === 'synthetic-isolated-v62-fixture';
            }
        });
        try {
            app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh());
            $this->fail('Mismatched verified evidence must not publish another plan snapshot.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, Audit::count());

        $evidence->forceFill([
            'verificationStatus' => 'verified', 'verificationProcedure' => 'synthetic-isolated-v62-fixture',
            'verifiedByUserId' => $this->atl->getKey(), 'verifiedAt' => now()->utc()->toIso8601String(),
        ])->save();
        $audits = app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh());
        $this->assertCount(1, $audits);
        $audit = Audit::firstOrFail();
        $this->assertSame($snapshot['snapshotHash'], $audit->planSnapshotHash);
        $this->assertSame((string) $this->referenceDocument->getKey(), $audit->planAuthorizationSnapshot['referenceRevisions'][0]['revisionId']);
        $this->assertSame('published', $this->planDocument->fresh()->auditPlan['status']);
        $this->assertSame(1, Notification::where('type', 'audit_plan_published_assignment')->count());

        $retried = app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh());
        $this->assertCount(1, $retried);
        $this->assertSame(1, Audit::count(), 'A publication retry must not create another assignment.');
        $this->assertSame(1, Notification::where('type', 'audit_plan_published_assignment')->count(), 'A retry must not duplicate notifications.');

        $this->actingAs($this->auditor)->get('/auditor/dashboard')->assertOk();
        $this->getJson('/api/v1/auditor/metrics')->assertOk()->assertJsonPath('data.assignedAudits', 1);
        $this->get('/audits')->assertOk()->assertSee($audit->auditCode)->assertSee('Synthetic Working Audit Plan');
        $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee($audit->auditCode);

        $rollbackPlan = ArchiveDocument::create([
            'title' => 'Synthetic Rollback Audit Plan', 'documentReference' => 'SYN-ROLLBACK-V62',
            'departmentId' => $this->unit->getKey(), 'uploadedByUserId' => $this->atl->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department',
            'versionGroupId' => new ObjectId(), 'versionNumber' => 1, 'checksum' => 'sha256:synthetic-rollback-v1',
            'documentClass' => 'audit_working_document', 'revisionKind' => 'working', 'revisionState' => 'draft',
        ]);
        $rollbackPlan->forceFill([
            'auditPlanClassification' => $this->planDocument->auditPlanClassification,
            'auditPlan' => ['status' => 'submitted', 'version' => 3, 'workflowSchema' => 2, 'header' => $header,
                'history' => [], 'preparedBy' => $this->atl->getKey(), 'updatedAt' => now()->utc()->toIso8601String(),
                'documentVersion' => 1, 'documentChecksum' => 'sha256:synthetic-rollback-v1'],
        ])->save();
        $rollbackSnapshot = app(\App\Services\AuditPlanExport::class)->payload($rollbackPlan);
        $rollbackPayload = $evidencePayload + ['planVersion' => 3];
        $rollbackPayload['planVersion'] = 3;
        $rollbackPayload['snapshotHash'] = $rollbackSnapshot['snapshotHash'];
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$rollbackPlan->getKey().'/authorization-evidence', $rollbackPayload)->assertCreated();
        $rollbackEvidence = AuditPlanAuthorizationEvidence::where('planRevisionId', (string) $rollbackPlan->getKey())->firstOrFail();
        $rollbackEvidence->forceFill(['verificationStatus' => 'verified', 'verificationProcedure' => 'synthetic-isolated-v62-fixture'])->save();
        $this->app->bind(AuditPlanPublicationObserver::class, fn () => new class implements AuditPlanPublicationObserver {
            public function beforeCommit(ArchiveDocument $plan, array $createdAuditIds): void
            {
                throw new \RuntimeException('Synthetic failure before commit.');
            }
        });
        try {
            app(AuditPlanPublisher::class)->publish($this->atl, $rollbackPlan->fresh());
            $this->fail('The synthetic observer must interrupt publication.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic failure before commit.', $exception->getMessage());
        }
        $this->assertSame(0, Audit::whereIn('planId', [$rollbackPlan->getKey(), (string) $rollbackPlan->getKey()])->count());
        $this->assertSame('submitted', $rollbackPlan->fresh()->auditPlan['status']);
        $this->assertSame(1, Notification::where('type', 'audit_plan_published_assignment')->count(), 'Rolled-back notifications must not become visible.');
    }

    public function test_published_auditor_prepares_checklist_and_completes_scoped_evidence_review(): void
    {
        $audit = $this->publishSyntheticAssignment();
        $auditId = (string) $audit->getKey();
        $referenceId = (string) $this->referenceDocument->getKey();

        $this->actingAs($this->auditor)->get('/audits')->assertOk()
            ->assertSee($audit->auditCode)->assertSee('Synthetic Publication Cycle V62')
            ->assertSee('Synthetic publication process')->assertSee('1 pinned revision');
        $this->get('/audits/'.$auditId)->assertOk()
            ->assertSee('Verify exact authorization and atomic publication.')
            ->assertSee('Synthetic publication scope')->assertSee('SYN-DPM-V61')
            ->assertSee($referenceId);

        $otherAuditor = User::create([
            'fullName' => 'Synthetic Other Auditor', 'roleId' => 2, 'isActive' => true,
            'departmentId' => $this->otherAuditee->departmentId,
            'assignedDepartmentIds' => [$this->unit->getKey()], 'conflictDepartmentIds' => [],
        ]);
        $this->actingAs($otherAuditor)->get('/audits/'.$auditId)->assertNotFound();
        $this->actingAs($this->atl)->get('/audits/'.$auditId)->assertRedirect('/audit-plans?'.http_build_query([
            'plan'=>(string)$this->planDocument->getKey(),'tab'=>'assignments','assignment'=>$auditId,
        ]));
        $superAdmin = User::create(['fullName' => 'Synthetic Technical Admin', 'roleId' => 0, 'isActive' => true]);
        $this->actingAs($superAdmin)->get('/audits/'.$auditId)->assertForbidden();

        $this->auditor->forceFill(['conflictDepartmentIds' => [$this->unit->getKey()]])->save();
        $this->actingAs($this->auditor)->get('/audits/'.$auditId)->assertNotFound();
        $this->auditor->forceFill(['conflictDepartmentIds' => []])->save();

        $this->actingAs($this->auditor)->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'add',
            'question' => 'Invalid exact revision must be rejected.', 'criteria' => 'DPM 1',
            'referenceRevisionIds' => [(string) new ObjectId()],
        ])->assertRedirect()->assertSessionHasErrors('referenceRevisionIds');

        foreach ([
            ['Verify the controlled process.', 'DPM section 4.2', 'Approved log and physical original'],
            ['Verify retained records.', 'DPM section 7.5', 'Registered exact digital record'],
            ['Verify implementation in practice.', 'DPM section 8.1', 'Interview and observed process'],
            ['Temporary preparation item.', 'DPM section 9.1', 'Temporary sample'],
        ] as [$question, $criteria, $expected]) {
            $this->actingAs($this->auditor)->post('/audits/'.$auditId, [
                'version' => $audit->fresh()->version, 'action' => 'add', 'question' => $question,
                'criteria' => $criteria, 'expectedEvidence' => $expected,
                'referenceRevisionIds' => [$referenceId],
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'edit', 'item' => 0,
            'question' => 'Verify the controlled process and authorized record.', 'criteria' => 'DPM section 4.2',
            'expectedEvidence' => 'Approved log and physical original', 'referenceRevisionIds' => [$referenceId],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'move', 'item' => 2, 'direction' => 'up',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'remove', 'item' => 3,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(3, $audit->fresh()->items);
        $this->assertNull($audit->fresh()->items[0]['result']);

        $this->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'ready',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ready', $audit->fresh()->preparationStatus);

        $item = $audit->fresh()->items[0];
        $this->post('/audits/'.$auditId.'/requests', [
            'version' => $audit->fresh()->version, 'itemId' => $item['id'],
            'auditeeId' => (string) $this->auditee->getKey(), 'title' => 'Controlled process evidence',
            'description' => 'Present the approved record or arrange the physical original.',
            'dueDate' => now(config('system.timezone', 'Asia/Manila'))->addDays(3)->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $requestEntry = $audit->fresh()->evidenceRequests[0];
        $this->assertSame([$referenceId], $requestEntry['referenceRevisionIds']);
        $this->assertSame('DPM section 4.2', $requestEntry['criteria']);

        $detailUrl = '/auditee/evidence-requests?auditId='.$auditId.'&requestId='.$requestEntry['id'];
        $this->actingAs($this->otherAuditee)->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
        $this->actingAs($this->auditee)->get('/auditee/evidence-requests')->assertOk()->assertSee('Controlled process evidence');
        $this->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('DPM section 4.2')->assertSee($referenceId)->assertSee('Physical original');

        $responseUrl = '/auditee/evidence-requests/'.$auditId.'/'.$requestEntry['id'];
        $this->post($responseUrl, [
            'version' => $audit->fresh()->version, 'submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'action' => 'submit', 'method' => 'physical-original', 'reference' => 'Original register cabinet A',
            'notes' => 'Wet-signed original is available for inspection.', 'availability' => 'available',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('archiveId', $audit->fresh()->evidenceRequests[0]['responses'][0]);

        $this->actingAs($this->auditor)->post('/audits/'.$auditId.'/requests/'.$requestEntry['id'].'/review', [
            'version' => $audit->fresh()->version, 'decision' => 'needs_information',
            'feedback' => 'Please also identify the exact registered digital revision.', 'signature' => 'verified',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->auditee)->post($responseUrl, [
            'version' => $audit->fresh()->version, 'submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'action' => 'submit', 'method' => 'digital-reference',
            'documentRevisionId' => $referenceId, 'reference' => 'SYN-DPM-V61',
            'notes' => 'The exact permitted registered revision is presented without another copy.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post('/audits/'.$auditId.'/requests/'.$requestEntry['id'].'/review', [
            'version' => $audit->fresh()->version, 'decision' => 'reviewed',
            'feedback' => 'Exact registered revision and physical original reviewed.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($referenceId, $audit->fresh()->evidenceRequests[0]['responses'][1]['documentRevisionId']);
        $this->assertSame(['requested', 'response_submitted', 'needs_information', 'response_submitted', 'reviewed'],
            array_column($audit->fresh()->evidenceRequests[0]['history'], 'status'));

        $this->actingAs($this->auditor)->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'evidence', 'item' => 1,
            'method' => 'digital', 'notes' => 'A free-text digital reference must not replace an exact revision.',
        ])->assertRedirect()->assertSessionHasErrors('documentRevisionId');

        foreach ([
            [1, 'physical-original', 'Physical record reviewed in person.', 'verified'],
            [2, 'interview-process', 'Process demonstration observed.', null],
        ] as [$index, $method, $notes, $signature]) {
            $payload = ['version' => $audit->fresh()->version, 'action' => 'evidence', 'item' => $index,
                'method' => $method, 'notes' => $notes];
            if ($signature) { $payload['signature'] = $signature; }
            $this->actingAs($this->auditor)->post('/audits/'.$auditId, $payload)->assertRedirect()->assertSessionHasNoErrors();
        }
        foreach ([
            [0, 'N', 'Required control was not consistently demonstrated.', 'Required record was incomplete.'],
            [1, 'C', 'Retained records met the applicable criterion.', null],
            [2, 'O', 'Implementation was observed with an improvement opportunity.', 'Observation recorded without treating it as a nonconformity.'],
        ] as [$index, $result, $remarks, $finding]) {
            $this->post('/audits/'.$auditId, ['version' => $audit->fresh()->version, 'action' => 'evaluate',
                'item' => $index, 'result' => $result, 'remarks' => $remarks, 'finding' => $finding])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->get('/audits/'.$auditId)->assertOk()->assertSee('3 / 3')->assertSee('Exact registered revision');
        $this->assertSame(['N', 'C', 'O'], array_column($audit->fresh()->items, 'result'));

        $audit->forceFill(['status' => 'revoked'])->save();
        $this->get('/audits/'.$auditId)->assertNotFound();
        $this->actingAs($this->auditee)->get('/auditee/evidence-requests')->assertOk()->assertDontSee('Controlled process evidence');
    }

    public function test_versioned_findings_deliberation_and_corrective_action_remain_separated_from_official_closure(): void
    {
        $audit = $this->publishSyntheticAssignment();
        $auditId = (string) $audit->getKey();
        $referenceId = (string) $this->referenceDocument->getKey();
        $this->actingAs($this->auditor)->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'add',
            'question' => 'Is the required control consistently implemented?', 'criteria' => 'DPM section 8.1',
            'expectedEvidence' => 'Approved record and process demonstration', 'referenceRevisionIds' => [$referenceId],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'evidence', 'item' => 0,
            'method' => 'physical-original', 'notes' => 'Wet-signed original inspected on site.', 'signature' => 'verified',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'evaluate', 'item' => 0, 'result' => 'N',
            'remarks' => 'Required control was not consistently demonstrated.', 'finding' => 'The required approval record was incomplete.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$auditId, ['version' => $audit->fresh()->version, 'action' => 'submit'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $first = $audit->fresh()->resultSubmissions[0];
        $this->assertSame('submitted', $audit->fresh()->status);
        $this->assertSame('N', $first['items'][0]['result']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first['hash']);

        $this->actingAs($this->atl)->postJson('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'return',
            'reviewNotes' => 'Clarify the factual wording against the physical record.',
        ])->assertOk();
        $this->actingAs($this->auditor)->post('/audits/'.$auditId, [
            'version' => $audit->fresh()->version, 'action' => 'evaluate', 'item' => 0, 'result' => 'N',
            'remarks' => 'Physical record and responsible process were rechecked.', 'finding' => 'One required approval entry was absent from the inspected record.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $staleVersion = $audit->fresh()->version - 1;
        $this->postJson('/audits/'.$auditId, ['version' => $staleVersion, 'action' => 'submit'])->assertConflict();
        $this->post('/audits/'.$auditId, ['version' => $audit->fresh()->version, 'action' => 'submit'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $audit = $audit->fresh();
        $this->assertCount(2, $audit->resultSubmissions);
        $this->assertNotSame($first['hash'], $audit->resultSubmissions[1]['hash']);
        $this->assertSame('returned_for_correction', $audit->reviewHistory[0]['decision']);

        $this->actingAs($this->atl)->postJson('/audits/'.$auditId, [
            'version' => $audit->version, 'action' => 'accept', 'reviewNotes' => 'Accepted for confidential team deliberation.',
        ])->assertOk();
        $audit = $audit->fresh();
        $current = app(\App\Services\AuditResultWorkflow::class)->current($audit);
        $this->get('/audits/'.$auditId.'?review=1')->assertOk()->assertSee($current['id'])->assertSee($current['hash']);
        $this->get('/audits/'.$auditId.'/draft-report')->assertOk()->assertSee('DRAFT — FOR DELIBERATION ONLY')->assertSee($current['hash']);
        $itemId = $current['items'][0]['id'];
        $this->postJson('/audits/'.$auditId.'/deliberation', [
            'version' => $audit->version, 'submissionId' => $current['id'], 'status' => 'draft',
            'summary' => 'The assigned team confirmed the factual nonconformity after reviewing the exact evidence.',
            'decisions' => [['itemId' => $itemId, 'decision' => 'confirmed',
                'consensusWording' => 'A required approval entry was absent from the inspected record.',
                'rationale' => 'The exact record and responsible process were rechecked during deliberation.']],
        ])->assertOk();
        $audit = $audit->fresh();
        $carRequest = ['version' => $audit->version, 'submissionId' => $current['id'], 'itemId' => $itemId,
            'auditeeId' => (string) $this->auditee->getKey()];
        $firstCar = $this->postJson('/audits/'.$auditId.'/cars', $carRequest)->assertOk()->json('id');
        $secondCar = $this->postJson('/audits/'.$auditId.'/cars', $carRequest)->assertOk()->json('id');
        $this->assertSame($firstCar, $secondCar);
        $this->assertSame(1, \App\Models\ComplianceCheck::where('sourceItemId', $itemId)->count());
        $car = \App\Models\ComplianceCheck::findOrFail($firstCar);
        $this->assertSame('proposed', $car->correctiveStatus);
        $this->actingAs($this->auditee)->get('/auditee/my-findings')->assertOk()->assertDontSee($car->checkCode);

        // Synthetic issuance represents external evidence only inside this isolated acceptance database.
        $car->forceFill(['issuedAt' => now()->utc()->toIso8601String(), 'verifierId' => $this->auditor->getKey(),
            'atlReviewerId' => $this->atl->getKey(), 'correctiveStatus' => 'open', 'recordVersion' => 1,
            'dueDate' => now()->addDays(14), 'carLog' => ['carNo' => 'SYN-CAR-V64-001', 'dateSubmitted' => now()->toDateString(),
                'source' => 'Synthetic Internal Quality Audit', 'process' => $audit->process, 'submittedByName' => $this->auditor->fullName,
                'issue' => $car->remarks, 'assignedTo' => $this->auditee->fullName]])->save();
        $this->actingAs($this->auditee)->get('/auditee/my-findings')->assertOk()->assertSee($car->checkCode);
        $this->postJson('/auditee/finding-details/'.$car->getKey().'/response', [
            'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'physical-original',
            'availability' => 'available', 'notes' => 'The corrected wet-signed register is available for on-site verification.',
        ])->assertOk();
        $plan = ['version' => 1, 'rootCause' => 'Approval responsibility was not assigned at the process step.',
            'correction' => 'The missing approval entry was completed and independently checked.',
            'correctiveAction' => 'The process now assigns an approver and records a required completion check.',
            'implementation' => 'The revised control was implemented and the physical register was updated.',
            'targetDate' => now()->addDays(10)->toDateString()];
        $this->postJson('/auditee/finding-details/'.$car->getKey().'/corrective-action', $plan + ['action' => 'draft'])->assertOk();
        $this->postJson('/auditee/finding-details/'.$car->getKey().'/corrective-action', array_merge($plan, ['version' => 2, 'action' => 'submit']))->assertOk();
        $this->assertSame('awaiting_verification', $car->fresh()->correctiveStatus);

        $otherAuditor = User::create(['fullName' => 'Synthetic Unauthorized Verifier', 'roleId' => 2, 'isActive' => true,
            'departmentId' => $this->otherAuditee->departmentId, 'assignedDepartmentIds' => [$this->unit->getKey()], 'conflictDepartmentIds' => []]);
        $verifyUrl = '/api/v1/compliance-checks/'.$car->getKey().'/verification';
        $this->actingAs($otherAuditor)->postJson($verifyUrl, ['version' => 3, 'result' => 'pass', 'method' => 'documentary',
            'remarks' => 'Unauthorized verifier must be denied.'])->assertForbidden();
        $this->actingAs($this->auditor)->postJson($verifyUrl, ['version' => 3, 'result' => 'fail', 'method' => 'on-site',
            'remarks' => 'Implementation exists but effectiveness is not yet established.',
            'additionalAction' => 'Provide a second completed cycle demonstrating the approval check.'])->assertOk();
        $this->assertSame('returned_for_revision', $car->fresh()->correctiveStatus);
        $this->actingAs($this->auditee)->postJson('/auditee/finding-details/'.$car->getKey().'/corrective-action', array_merge($plan, [
            'version' => 4, 'action' => 'submit', 'implementation' => 'Two completed cycles now demonstrate the approval and completion checks.',
        ]))->assertOk();
        $this->actingAs($this->auditor)->postJson($verifyUrl, ['version' => 5, 'result' => 'pass', 'method' => 'physical-original',
            'remarks' => 'Two completed cycles were inspected and the corrective action was effective.'])->assertOk();
        $this->assertSame('closure_recommended', $car->fresh()->correctiveStatus);
        $this->patchJson('/api/v1/compliance-checks/'.$car->getKey().'/status', [
            'correctiveStatus' => 'closed', 'remarks' => 'Direct close must remain unavailable.',
        ])->assertConflict();
        $this->actingAs($this->atl)->postJson('/admin/compliance-records/'.$car->getKey().'/concurrence', [
            'version' => 6, 'decision' => 'concur', 'remarks' => 'Verification history is complete for external QA/QML review.',
        ])->assertOk();
        $car = $car->fresh();
        $this->assertSame('atl_endorsed', $car->correctiveStatus);
        $this->assertNull($car->closedAt);
        $this->assertCount(2, $car->verificationHistory);
        $this->assertCount(1, $car->atlReviewHistory);
        $this->assertGreaterThanOrEqual(5, Notification::count());
    }

    public function test_v72_searchable_selector_ids_restore_and_invalid_choices_never_persist_or_activate(): void
    {
        $this->actingAs($this->atl);
        $unit = (string) $this->unit->getKey(); $auditor = (string) $this->auditor->getKey();
        $reference = (string) $this->referenceDocument->getKey(); $plan = (string) $this->planDocument->getKey();
        $day = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $this->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('references.0.revisionId', $reference)
            ->assertJsonPath('references.0.documentId', (string) $this->referenceDocument->versionGroupId)
            ->assertJsonPath('references.0.revisionKind', 'official')->assertJsonPath('references.0.revisionState', 'active');
        $header = [
            'preparationSchema' => 2, 'iqaNumber' => 'SYN-SELECTORS-V72', 'auditType' => 'regular_full', 'cycle' => 'Synthetic V72 selector roundtrip',
            'campusId' => (string) $this->unit->campusId, 'organizationGroupIds' => [(string) $this->unit->collegeId],
            'unitIds' => [$unit], 'reviewerIds' => [(string) $this->atl->getKey()],
            'objectiveItems' => ['Verify exact registered selections'], 'scopeItems' => ['Synthetic controlled scope'],
            'criteria' => 'Synthetic registered reference criteria', 'applicableProcesses' => ['Descriptive process text remains descriptive'],
            'scheduleStart' => $day, 'scheduleEnd' => $day, 'procedureReference' => 'SYN-INDEPENDENCE-V72',
            'referenceRevisionIds' => [$reference],
            'teamMembers' => [['auditorId' => $auditor, 'independenceNotes' => 'Independent eligible selected auditor.']],
            'dailySecretaries' => [['date' => $day, 'userId' => $auditor]],
            'scheduleEntries' => [['id' => 'stable_selector_session_v72', 'date' => $day, 'startTime' => '08:00', 'endTime' => '09:00',
                'type' => 'audit_session', 'processArea' => 'Descriptive process text remains descriptive', 'unitId' => $unit,
                'auditorIds' => [$auditor], 'controlledRevisionIds' => [$reference], 'standardRevisionIds' => [$reference], 'additionalUnitMappings' => []]],
        ];
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 0, 'remarks' => 'Synthetic V72 initial draft.'])->assertOk();
        $stored = $this->planDocument->fresh()->auditPlan['header'];
        $this->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('plans.0.plan.header.organizationGroupIds.0', (string) $this->unit->collegeId)
            ->assertJsonPath('plans.0.plan.header.unitIds.0', $unit)->assertJsonPath('plans.0.plan.header.referenceRevisionIds.0', $reference)
            ->assertJsonPath('plans.0.plan.header.teamMembers.0.auditorId', $auditor)
            ->assertJsonPath('plans.0.plan.header.dailySecretaries.0.userId', $auditor)
            ->assertJsonPath('plans.0.plan.header.scheduleEntries.0.id', 'stable_selector_session_v72')
            ->assertJsonPath('plans.0.plan.header.scheduleEntries.0.controlledRevisionIds.0', $reference)
            ->assertJsonPath('plans.0.plan.header.scheduleEntries.0.standardRevisionIds.0', $reference);
        $cases = [];
        $invalid = $header; $invalid['unitIds'] = ['Manually typed department']; $cases[] = $invalid;
        $invalid = $header; $invalid['organizationGroupIds'] = [(string) new ObjectId()]; $cases[] = $invalid;
        $invalid = $header; $invalid['referenceRevisionIds'] = [(string) $this->referenceDocument->versionGroupId]; $cases[] = $invalid;
        $invalid = $header; $invalid['teamMembers'][0]['auditorId'] = (string) new ObjectId(); $cases[] = $invalid;
        $invalid = $header; $invalid['dailySecretaries'][0]['userId'] = (string) $this->auditee->getKey(); $cases[] = $invalid;
        $invalid = $header; $invalid['unitIds'] = [$unit, $unit]; $cases[] = $invalid;
        $invalid = $header; $invalid['referenceRevisionIds'] = [$reference, $reference]; $cases[] = $invalid;
        $invalid = $header; $invalid['scheduleEntries'][0]['auditorIds'] = [$auditor, $auditor]; $cases[] = $invalid;
        $invalid = $header; $invalid['scheduleEntries'][0]['controlledRevisionIds'] = [(string) new ObjectId()]; $cases[] = $invalid;
        $invalid = $header; $invalid['scheduleEntries'][0]['additionalUnitMappings'] = [['unitId' => $unit, 'auditorIds' => [$auditor]]]; $cases[] = $invalid;
        foreach ($cases as $index => $invalid) {
            $this->postJson('/api/v1/audit-plans/'.$plan, $invalid + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject invalid selector case '.$index])->assertStatus(422);
            $this->assertSame(1, $this->planDocument->fresh()->auditPlan['version']);
            $this->assertSame($stored, $this->planDocument->fresh()->auditPlan['header']);
            $this->assertSame(0, Audit::count());
        }
        $this->auditor->forceFill(['conflictDepartmentIds' => [$this->unit->getKey()]])->save();
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 1, 'remarks' => 'Revalidate recorded conflict.'])->assertStatus(422);
        $this->auditor->forceFill(['conflictDepartmentIds' => []])->save();
        $this->referenceDocument->forceFill(['revisionState' => 'superseded'])->save();
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 1, 'remarks' => 'Reject stale exact reference.'])->assertStatus(422);
        $this->referenceDocument->forceFill(['revisionState' => 'active'])->save();
        $this->postJson('/api/v1/audit-plans/'.$plan, $header + ['action' => 'save', 'version' => 1, 'remarks' => 'Reopen valid exact selections.'])->assertOk();
        $this->assertSame('stable_selector_session_v72', $this->planDocument->fresh()->auditPlan['header']['scheduleEntries'][0]['id']);
        $this->assertSame('draft', $this->planDocument->fresh()->auditPlan['status']);
        $this->assertSame(0, Audit::count());
    }

    public function test_v71_navigation_redirects_and_drafts_have_no_active_assignments(): void
    {
        $this->submitSyntheticPlan();
        $id = (string) $this->planDocument->getKey();
        $this->actingAs($this->atl)->get('/audits?_tab=0123456789abcdef0123456789abcdef')->assertRedirect('/audit-plans?_tab=0123456789abcdef0123456789abcdef');
        $this->get('/audit-plans')->assertOk()->assertSee('Audit Schedule')->assertDontSee('Historical assignments without a plan')
            ->assertDontSee('New Audit Assignment')->assertDontSee('>Audit Assignments<', false);
        $this->getJson('/api/v1/audit-plans/'.$id.'/assignments')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('summary.total', 0)->assertJsonPath('meta.total', 0);
        $this->postJson('/audits', ['planId' => $id])->assertStatus(405);
        $this->assertSame(0, Audit::count());
        $this->actingAs($this->auditor)->get('/audits')->assertOk()->assertSee('No Assigned Audits Yet');
        $this->getJson('/api/v1/audit-plans/'.$id.'/assignments')->assertForbidden();
        $this->actingAs($this->auditee)->getJson('/api/v1/audit-plans/historical-assignments')->assertForbidden();
        $super = User::create(['roleId' => 0, 'isActive' => true]);
        $this->actingAs($super)->getJson('/api/v1/audit-plans/'.$id.'/assignments')->assertForbidden();
    }

    public function test_v71_persisted_register_filters_scope_and_protected_amendments(): void
    {
        $audit = $this->publishSyntheticAssignment();
        $id = (string) $this->planDocument->getKey(); $url = '/api/v1/audit-plans/'.$id.'/assignments';
        $before = $audit->fresh()->getAttributes();
        $outside = $audit->replicate(['publicationAssignmentKey','assignmentKey']);
        $outside->forceFill(['departmentId'=>$this->otherAuditee->departmentId,'departmentName'=>'OUTSIDE-SCOPE-UNIT'])->save();
        $this->actingAs($this->atl)->getJson($url)->assertOk()->assertJsonPath('summary.total', 1)
            ->assertJsonPath('data.0.id', (string) $audit->getKey())->assertJsonPath('data.0.auditor', $this->auditor->fullName)
            ->assertJsonPath('data.0.process', 'Synthetic publication process')->assertJsonPath('data.0.canReassign', false)
            ->assertJsonPath('data.0.planSnapshotHash', $audit->planSnapshotHash)->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($url.'?search=&status=&departmentId=&auditorId=&perPage=')->assertOk()->assertJsonPath('meta.total',1)->assertJsonPath('meta.perPage',10);
        $this->get('/audits/'.$audit->getKey().'?_tab=0123456789abcdef0123456789abcdef')->assertRedirect('/audit-plans?'.http_build_query([
            'plan'=>$id, 'tab'=>'assignments', 'assignment'=>(string)$audit->getKey(), '_tab'=>'0123456789abcdef0123456789abcdef',
        ]));
        foreach (['Synthetic Eligible Auditor', 'publication process', 'publication scope'] as $search) {
            $this->getJson($url.'?'.http_build_query(['search'=>$search]))->assertOk()->assertJsonPath('meta.total', 1);
        }
        foreach (['search'=>'No match', 'status'=>'accepted', 'auditorId'=>(string)new ObjectId(), 'departmentId'=>(string)new ObjectId()] as $key=>$value) {
            $this->getJson($url.'?'.http_build_query([$key=>$value]))->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('summary.total', 1);
        }
        foreach (['draft','submitted','accepted','returned'] as $status) {
            $audit->forceFill(['status'=>$status, 'history'=>[['action'=>'submit','actor'=>(string)$this->auditor->getKey(),
                'at'=>now()->toIso8601String(),'previousItems'=>[['question'=>'PRIVATE-CHECKLIST-PAYLOAD']]]]])->save();
            $response = $this->getJson($url)->assertOk()->assertJsonPath('data.0.readOnly', true)->assertJsonPath('data.0.canReassign', false);
            $this->assertStringNotContainsString('PRIVATE-CHECKLIST-PAYLOAD', $response->getContent());
            $this->assertStringNotContainsString('OUTSIDE-SCOPE-UNIT', $response->getContent());
            $this->postJson('/audits/'.$audit->getKey().'/assignment', ['version'=>$audit->version,'auditorId'=>(string)$this->auditee->getKey(),'changeReason'=>'Forged delegated authority'])->assertNotFound();
            $this->assertSame((string)$this->auditor->getKey(), (string)$audit->fresh()->auditorId);
            $this->assertSame($before['planSnapshotHash'], $audit->fresh()->planSnapshotHash);
        }
        $foreign = User::create(['roleId'=>1,'isActive'=>true,'departmentId'=>$this->unit->getKey(),
            'administrativeScopes'=>[['level'=>'unit','organizationId'=>(string)$this->unit->getKey()]]]);
        $this->actingAs($foreign)->getJson($url)->assertOk()->assertJsonPath('summary.total', 0)->assertJsonCount(0,'filters.auditors');
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$id, [
            'action'=>'revise','version'=>$this->planDocument->fresh()->auditPlan['version'],
            'remarks'=>'Material amendment requires a revised plan and external authorization.',
        ])->assertOk()->assertJsonPath('status','draft');
        $this->getJson($url)->assertOk()->assertJsonPath('summary.total',1)->assertJsonPath('data.0.planSnapshotHash',$audit->planSnapshotHash);
        $this->assertSame(2,Audit::count(), 'Revision does not create or replace persisted assignments.');
        $this->assertEquals($before['planAuthorizationSnapshot'],$audit->fresh()->getAttributes()['planAuthorizationSnapshot']);
        $this->atl->update(['administrativeScopes'=>[],'isActive'=>false]);
        $this->actingAs($this->atl)->getJson($url)->assertUnauthorized();
    }

    public function test_explicit_plan_approvers_can_read_retained_assignments_for_returned_plans(): void
    {
        $audit = $this->publishSyntheticAssignment();
        $plan = $this->planDocument->fresh();
        $planData = $plan->auditPlan;
        $planData['status'] = 'returned';
        $plan->forceFill(['auditPlan' => $planData])->save();
        $id = (string) $plan->getKey();

        // Approval permission is explicit; the built-in Super Admin role alone is not enough.
        \App\Models\Role::create(['roleId' => 0, 'permissions' => [\App\Services\AuditPlanPermissions::APPROVE]]);
        $approver = User::create(['fullName' => 'Synthetic Plan Approver', 'roleId' => 0, 'isActive' => true]);
        $this->actingAs($approver)->getJson('/api/v1/audit-plans/'.$id.'/assignments')->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('data.0.id', (string) $audit->getKey())
            ->assertJsonPath('planContext.status', 'returned')
            ->assertJsonPath('planContext.hasPublishedAssignments', true)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_approver_assignment_reads_remain_within_the_approvers_current_unit_scope(): void
    {
        $audit = $this->publishSyntheticAssignment();
        $outside = $audit->replicate(['publicationAssignmentKey', 'assignmentKey']);
        $outside->forceFill(['departmentId' => $this->otherAuditee->departmentId, 'departmentName' => 'OUTSIDE-APPROVAL-SCOPE',
            'auditorId' => $this->otherAuditee->getKey(), 'auditCode' => 'SYN-OUTSIDE-APPROVAL-SCOPE'])->save();
        \App\Models\Role::create(['roleId' => 2, 'permissions' => [\App\Services\AuditPlanPermissions::APPROVE]]);
        $url = '/api/v1/audit-plans/'.$this->planDocument->getKey().'/assignments';

        $response = $this->actingAs($this->auditor)->getJson($url)->assertOk()
            ->assertJsonPath('summary.total', 1)->assertJsonPath('data.0.id', (string) $audit->getKey());
        $this->assertStringNotContainsString('OUTSIDE-APPROVAL-SCOPE', $response->getContent());
    }

    public function test_v71_unlinked_history_is_scoped_read_only_and_never_fabricates_relationships(): void
    {
        $audit = $this->publishSyntheticAssignment();
        $legacy = $audit->replicate(['publicationAssignmentKey','assignmentKey']);
        $legacy->forceFill(['planId'=>null,'auditCode'=>'SYN-LEGACY-V71','status'=>'accepted'])->save();
        $other = $legacy->replicate(); $other->forceFill(['reviewerId'=>new ObjectId(),'auditorId'=>new ObjectId(),'auditCode'=>'FOREIGN-HISTORY'])->save();
        $this->actingAs($this->atl)->getJson('/api/v1/audit-plans/historical-assignments')->assertOk()
            ->assertJsonPath('summary.total',1)->assertJsonPath('data.0.code','SYN-LEGACY-V71')
            ->assertJsonPath('data.0.planId',null)->assertJsonPath('data.0.readOnly',true)->assertJsonPath('data.0.canReassign',false);
        $this->get('/audits/'.$legacy->getKey())->assertRedirect('/audit-plans?'.http_build_query(['history'=>'1','assignment'=>(string)$legacy->getKey()]));
        $this->actingAs($this->auditor)->get('/audits')->assertOk()->assertSee('SYN-LEGACY-V71')->assertDontSee('FOREIGN-HISTORY');
        $this->get('/audits/'.$legacy->getKey())->assertOk();
        $this->assertNull($legacy->fresh()->planId);
        $this->assertSame(3,Audit::count());
    }

    public function test_v74_published_assignments_keep_exact_membership_and_designation_snapshots(): void
    {
        $cluster = \App\Models\IqaCluster::create(['code'=>'SYN-PUB-74','name'=>'Synthetic Publication Cluster','isActive'=>true]);
        $membership = \App\Models\IqaClusterMembership::create(['subjectLevel'=>'campus','subjectId'=>(string)$this->unit->campusId,
            'clusterId'=>(string)$cluster->getKey(),'clusterName'=>$cluster->name,'sourceReference'=>'Synthetic publication fixture',
            'effectiveDate'=>now()->subDay()->toDateString(),'verificationStatus'=>'verified','verifiedBy'=>(string)$this->atl->getKey(),'verifiedAt'=>now()->toIso8601String()]);
        foreach ([$this->atl,$this->auditor] as $person) {
            $designation = \App\Models\DesignationReference::create(['personId'=>(string)$person->getKey(),'responsibility'=>(int)$person->roleId===1?'atl':'auditor',
                'clusterId'=>(string)$cluster->getKey(),'referenceNumber'=>'SYN-PUB-DES-74','documentId'=>(string)new ObjectId(),'revisionId'=>(string)new ObjectId(),
                'effectiveDate'=>now()->subDay()->toDateString(),'expirationDate'=>now()->addMonth()->toDateString(),'verificationStatus'=>'verified',
                'authorizedScopes'=>[['level'=>'unit','organizationId'=>(string)$this->unit->getKey()]]]);
            $designation->forceFill(['verifiedBy'=>(string)$this->atl->getKey(),'verifiedAt'=>now()->toIso8601String()])->save();
        }
        $audit = $this->publishSyntheticAssignment();
        $before = $audit->fresh()->getAttributes()['planAuthorizationSnapshot'];
        $unit = (string)$this->unit->getKey();
        $this->assertSame((string)$membership->getKey(),$before['iqaContext']['unitMemberships'][$unit]['id']);
        $this->assertCount(2,$before['iqaContext']['designations']);
        $planBefore = $this->planDocument->fresh()->auditPlan;
        \App\Models\IqaClusterMembership::create(['subjectLevel'=>'campus','subjectId'=>(string)$this->unit->campusId,
            'clusterId'=>null,'clusterName'=>null,'sourceReference'=>'Synthetic later unresolved metadata','effectiveDate'=>now()->toDateString(),'verificationStatus'=>'unverified']);
        $this->actingAs($this->auditor)->get('/audits/'.$audit->getKey())->assertOk();
        $this->assertEquals($before,$audit->fresh()->getAttributes()['planAuthorizationSnapshot']);
        $this->assertEquals($planBefore,$this->planDocument->fresh()->auditPlan);
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$this->planDocument->getKey(),[
            'action'=>'save','version'=>$planBefore['version'],'remarks'=>'Forbidden direct signed-plan mutation.'])->assertForbidden();
        $this->assertSame(1,Audit::count());
    }

    private function publishSyntheticAssignment(): Audit
    {
        [, $snapshot] = $this->submitSyntheticPlan();
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$this->planDocument->getKey().'/authorization-evidence', [
            'planVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
            'evidenceDocumentId' => (string) $this->authorizationDocument->getKey(),
            'authorizationReference' => 'SYN-QML-AUTH-V63',
            'issuerOrganizationType' => 'unit', 'issuerOrganizationId' => (string) $this->unit->getKey(),
            'authorizationDate' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
        ])->assertCreated();
        AuditPlanAuthorizationEvidence::firstOrFail()->forceFill([
            'verificationStatus' => 'verified', 'verificationProcedure' => 'synthetic-isolated-v62-fixture',
            'verifiedByUserId' => $this->atl->getKey(), 'verifiedAt' => now()->utc()->toIso8601String(),
        ])->save();
        $this->app->bind(AuditPlanAuthorizationVerifier::class, fn () => new class implements AuditPlanAuthorizationVerifier {
            public function verified(ArchiveDocument $plan, AuditPlanAuthorizationEvidence $evidence): bool
            {
                return $evidence->verificationStatus === 'verified'
                    && $evidence->verificationProcedure === 'synthetic-isolated-v62-fixture';
            }
        });
        app(AuditPlanPublisher::class)->publish($this->atl, $this->planDocument->fresh());

        return Audit::firstOrFail();
    }

    /** @return array{0: array, 1: array} */
    private function submitSyntheticPlan(): array
    {
        $start = now(config('system.timezone', 'Asia/Manila'))->addDays(2)->toDateString();
        $header = [
            'cycle' => 'Synthetic Publication Cycle V62', 'objectives' => 'Verify exact authorization and atomic publication.',
            'campusId' => (string) $this->unit->campusId, 'unitIds' => [(string) $this->unit->getKey()],
            'reviewerIds' => [(string) $this->atl->getKey()], 'scope' => 'Synthetic publication scope',
            'criteria' => 'Synthetic publication criteria', 'scheduleStart' => $start,
            'scheduleEnd' => now(config('system.timezone', 'Asia/Manila'))->addDays(5)->toDateString(),
            'procedureReference' => 'SYN-INDEPENDENCE-PROCEDURE-V62',
            'referenceRevisionIds' => [(string) $this->referenceDocument->getKey()],
            'assignments' => [[
                'unitId' => (string) $this->unit->getKey(), 'auditorId' => (string) $this->auditor->getKey(),
                'schedule' => $start, 'process' => 'Synthetic publication process',
                'independenceNotes' => 'Synthetic auditor has a different home unit and no recorded conflict.',
            ]],
        ];
        $this->actingAs($this->atl)->postJson('/api/v1/audit-plans/'.$this->planDocument->getKey(), $header + [
            'action' => 'save', 'version' => 0, 'remarks' => 'Save synthetic publication draft.',
        ])->assertOk();
        $this->postJson('/api/v1/audit-plans/'.$this->planDocument->getKey(), [
            'action' => 'submit', 'version' => 1, 'remarks' => 'Submit synthetic plan for external authorization.',
        ])->assertOk();
        $snapshot = $this->getJson('/api/v1/audit-plans/'.$this->planDocument->getKey().'/export')->assertOk()->json();

        return [$header, $snapshot];
    }
}
