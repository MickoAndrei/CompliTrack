<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, Campus, College, Department, DesignationReference, IqaCluster, IqaClusterMembership, User};
use App\Services\{ArchiveFileStorage, AuditPlanExport, QmsDocumentIdentity, QmsRepositoryPolicy};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use MongoDB\BSON\ObjectId;
use Tests\Support\UsesIsolatedMongo;
use Tests\TestCase;

class AuditPlanDetailsMongoTest extends TestCase
{
    use UsesIsolatedMongo;
    private ?string $database = null;
    private User $atl;
    private User $auditor;
    private Campus $campus;
    private Department $unit;
    private Department $office;
    private IqaCluster $cluster;
    private DesignationReference $designation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['organization.institutionalGovernanceEnabled'=>true]);
        $this->database = $this->connectToIsolatedMongo('ct_plan_details_');
        config(['services.complitrack.encryption_key' => base64_encode(random_bytes(32)),
            'filesystems.disks.local.root' => storage_path('framework/testing/'.$this->database)]);
        $this->cluster = IqaCluster::create(['name' => 'Synthetic Alpha', 'code' => 'SYN-A', 'isActive' => true]);
        $this->campus = Campus::create(['campusName' => 'Synthetic Campus', 'isActive' => true]);
        $college = College::create(['collegeName' => 'Synthetic Other College', 'collegeCode' => 'OTHER', 'campusId' => $this->campus->getKey(), 'pilotEnabled' => true, 'isActive' => true]);
        $this->unit = Department::create(['departmentName' => 'Synthetic Department', 'collegeId' => $college->getKey(), 'campusId' => $this->campus->getKey(), 'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]);
        $this->office = Department::create(['departmentName' => 'Synthetic Standalone Office', 'campusId' => $this->campus->getKey(), 'collegeId' => null, 'unitType' => 'office', 'ownershipVerified' => true, 'isActive' => true]);
        $this->atl = User::create(['fullName' => 'Synthetic ATL', 'roleId' => 1, 'isActive' => true,
            'administrativeScopes' => [['level' => 'campus', 'organizationId' => (string) $this->campus->getKey()]]]);
        $this->auditor = User::create(['fullName' => 'Synthetic Auditor', 'roleId' => 2, 'isActive' => true, 'departmentId' => new ObjectId(), 'assignedDepartmentIds' => [$this->unit->getKey(), $this->office->getKey()]]);
        $this->membership($this->campus, $this->cluster);
        $this->designation = $this->designate($this->atl);
        $this->designate($this->auditor);
        $this->actingAs($this->atl);
    }

    protected function tearDown(): void
    {
        if ($this->database) { $this->dropIsolatedMongo($this->database, 'ct_plan_details_'); }
        parent::tearDown();
    }

    private function membership(Campus $campus, IqaCluster $cluster): void
    {
        IqaClusterMembership::create(['subjectLevel' => 'campus', 'subjectId' => (string) $campus->getKey(),
            'clusterId' => (string) $cluster->getKey(), 'clusterName' => $cluster->name, 'effectiveDate' => now()->subDay()->toDateString(),
            'verificationStatus' => 'verified', 'verifiedBy' => 'synthetic-fixture', 'verifiedAt' => now()->toIso8601String()]);
    }

    private function designate(User $user): DesignationReference
    {
        $record = DesignationReference::create(['personId' => (string) $user->getKey(), 'responsibility' => $user->roleId === 1 ? 'atl' : 'auditor',
            'clusterId' => (string) $this->cluster->getKey(), 'referenceNumber' => 'SYNTHETIC-ONLY', 'documentId' => (string) new ObjectId(), 'revisionId' => (string) new ObjectId(),
            'effectiveDate' => now()->subDay()->toDateString(), 'verificationStatus' => 'verified',
            'authorizedScopes' => [['level' => 'campus', 'organizationId' => (string) $this->campus->getKey()]]]);
        $record->forceFill(['verifiedBy' => 'synthetic-fixture', 'verifiedAt' => now()->toIso8601String()])->save();
        return $record;
    }

    private function header(bool $complete = false): array
    {
        $day = now('Asia/Manila')->addDays(10)->toDateString();
        $base = ['requestId' => (string) Str::uuid(), 'campusId' => (string) $this->campus->getKey(), 'unitIds' => [(string) $this->office->getKey()],
            'reviewerIds' => [(string) $this->atl->getKey()], 'preparationSchema' => 2, 'organizationGroupIds' => [],
            'scheduleStart' => '', 'scheduleEnd' => '', 'iqaNumber' => '', 'objectiveItems' => [], 'scopeItems' => []];
        return $complete ? array_replace($base, ['iqaNumber' => 'SYN-76', 'auditType' => 'regular_full', 'cycle' => 'Synthetic cycle',
            'scheduleStart' => $day, 'scheduleEnd' => $day, 'objectiveItems' => ['Synthetic objective'], 'scopeItems' => ['Synthetic office scope'],
            'criteria' => 'Synthetic criteria', 'procedureReference' => 'Synthetic independence procedure',
            'teamMembers' => [['auditorId' => (string) $this->auditor->getKey(), 'independenceNotes' => 'Synthetic independent reviewer']],
            'scheduleEntries' => [['id' => 'stable-session-76', 'date' => $day, 'startTime' => '08:00', 'endTime' => '09:00', 'type' => 'audit_session',
                'unitId' => (string) $this->office->getKey(), 'processArea' => 'Synthetic process', 'auditorIds' => [(string) $this->auditor->getKey()]]]]) : $base;
    }

    private function file(string $text = 'first'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('support.pdf', '%PDF-1.4 synthetic '.$text);
    }

    public function test_changing_one_plan_team_does_not_change_another_plan(): void
    {
        $firstHeader = $this->header(true);
        $first = $this->postJson('/api/v1/audit-plans', $firstHeader)->assertCreated();
        $secondHeader = $this->header(true);
        $second = $this->postJson('/api/v1/audit-plans', $secondHeader)->assertCreated();
        $secondId = $second->json('id');
        $before = ArchiveDocument::findOrFail($secondId)->auditPlan;

        $firstHeader['teamMembers'] = [];
        $firstHeader['scheduleEntries'] = [];
        $this->postJson('/api/v1/audit-plans/'.$first->json('id'), $firstHeader + [
            'action' => 'save', 'version' => $first->json('version'), 'remarks' => 'Change this plan only.',
        ])->assertOk();

        $this->assertSame([], ArchiveDocument::findOrFail($first->json('id'))->auditPlan['header']['teamMembers']);
        $this->assertEquals($before, ArchiveDocument::findOrFail($secondId)->auditPlan);
        $this->assertSame((string) $this->auditor->getKey(), $before['header']['teamMembers'][0]['auditorId']);
        $this->assertSame((string) $this->auditor->getKey(), $before['header']['scheduleEntries'][0]['auditorIds'][0]);
    }

    public function test_auditor_is_available_without_account_unit_assignments_and_access_follows_audit(): void
    {
        $this->auditor->update(['assignedDepartmentIds' => [], 'departmentId' => $this->office->getKey(),
            'conflictDepartmentIds' => [$this->office->getKey()]]);
        DesignationReference::where('personId', (string) $this->auditor->getKey())->delete();
        $header = $this->header(true);
        $header['teamMembers'][0]['independenceNotes'] = '';
        $query = http_build_query(array_intersect_key($header, array_flip(['campusId', 'unitIds', 'scheduleStart', 'scheduleEnd'])));
        $this->getJson('/api/v1/audit-plans/team-options?'.$query)->assertOk()
            ->assertJsonPath('auditors.0.id', (string) $this->auditor->getKey());
        $this->postJson('/api/v1/audit-plans', $header)->assertCreated()
            ->assertJsonPath('plan.header.assignments.0.auditorId', (string) $this->auditor->getKey());

        $policy = app(QmsRepositoryPolicy::class);
        $unitId = (string) $this->office->getKey();
        $this->assertFalse($policy->auditorUnitAllowed($this->auditor, $unitId));
        $audit = Audit::create(['auditorId' => $this->auditor->getKey(), 'departmentId' => $this->office->getKey(), 'status' => 'draft']);
        $this->assertTrue($policy->assigned($this->auditor, $audit));
        $this->assertTrue($policy->auditorUnitAllowed($this->auditor, $unitId));
        $audit->update(['status' => 'revoked']);
        $this->assertFalse($policy->assigned($this->auditor, $audit));
        $this->assertFalse($policy->auditorUnitAllowed($this->auditor, $unitId));
    }

    public function test_audit_session_can_save_without_process_text(): void
    {
        $header = $this->header(true);
        unset($header['scheduleEntries'][0]['processArea']);
        $header['scheduleEntries'][0]['referenceStandards'] = 'ISO 9001:2015';
        $created = $this->postJson('/api/v1/audit-plans', $header)->assertCreated();
        $this->assertNull($created->json('plan.header.assignments.0.process'));
        $this->assertSame((string) $this->office->getKey(), $created->json('plan.header.assignments.0.unitId'));
        $this->assertSame('ISO 9001:2015', $created->json('plan.header.scheduleEntries.0.referenceStandards'));
        $header['requestId'] = (string) Str::uuid();
        $header['scheduleEntries'][0]['auditorIds'][] = (string) new ObjectId();
        $this->postJson('/api/v1/audit-plans', $header)->assertUnprocessable();
    }

    public function test_meeting_title_is_saved_with_the_schedule_entry(): void
    {
        $header = $this->header(true);
        $header['scheduleEntries'][] = ['id' => 'opening-meeting', 'date' => $header['scheduleStart'],
            'startTime' => '07:00', 'endTime' => '08:00', 'type' => 'meeting', 'meetingTitle' => 'Opening meeting'];
        $created = $this->postJson('/api/v1/audit-plans', $header)->assertCreated();
        $this->assertSame('Opening meeting', $created->json('plan.header.scheduleEntries.1.meetingTitle'));
        $this->assertCount(1, $created->json('plan.header.assignments'));
    }

    public function test_one_secretary_is_stored_for_the_whole_plan(): void
    {
        $header = $this->header(true);
        $header['scheduleEnd'] = now('Asia/Manila')->addDays(11)->toDateString();
        $header['secretaryId'] = (string) $this->auditor->getKey();
        $header['dailySecretaries'] = [];
        $created = $this->postJson('/api/v1/audit-plans', $header)->assertCreated();
        $this->assertSame((string) $this->auditor->getKey(), $created->json('plan.header.secretaryId'));
        $this->assertSame([], $created->json('plan.header.dailySecretaries'));
        $this->getJson('/api/v1/audit-plans/'.$created->json('id').'/export')->assertOk()
            ->assertJsonPath('header.secretaryId', (string) $this->auditor->getKey());
    }

    public function test_deferred_governance_supports_draft_upload_save_and_reopen_with_undated_unverified_membership(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->atl->update(['archiveResponsibility'=>'cluster_administrator', 'archiveCluster'=>(string)$this->cluster->getKey(), 'administrativeScopes'=>[]]);
        DesignationReference::query()->delete();
        IqaClusterMembership::query()->update(['verificationStatus'=>'unverified','recordingSchema'=>2,'effectiveDate'=>null,'verifiedBy'=>null,'verifiedAt'=>null]);
        College::query()->update(['pilotEnabled'=>false]);
        Department::query()->update(['ownershipVerified'=>false]);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(1,'campuses')->assertJsonPath('governanceEnforced',false);
        $id=$this->postJson('/api/v1/audit-plans',$this->header())->assertCreated()->json('id');
        $upload=$this->postJson('/api/v1/audit-plans/'.$id.'/attachment', ['version'=>1,'requestId'=>(string)Str::uuid(),'file'=>$this->file()])->assertOk();
        $text = ['objectiveItems' => ['Review covered processes', 'Verify supporting records'],
            'scopeItems' => ['Selected department and supporting offices'], 'criteria' => 'Documented audit criteria'];
        $this->postJson('/api/v1/audit-plans/'.$id, $text + $this->header(true) + [
            'action' => 'save', 'version' => $upload->json('version'), 'remarks' => 'Synthetic operational draft',
        ])->assertOk();
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('plans.0.canEdit',true)->assertJsonPath('plans.0.canPublish',false)
            ->assertJsonPath('plans.0.attachment.revisionId',$upload->json('attachment.revisionId'))
            ->assertJsonPath('plans.0.plan.header.objectiveItems', $text['objectiveItems'])
            ->assertJsonPath('plans.0.plan.header.scopeItems', $text['scopeItems'])
            ->assertJsonPath('plans.0.plan.header.criteria', $text['criteria']);
        $header=ArchiveDocument::findOrFail($id)->auditPlan['header'];
        $this->assertSame([], $header['iqaContext']['designations']);
        $this->assertSame('unverified',array_values($header['iqaContext']['unitMemberships'])[0]['verificationStatus']);
        $this->assertNull(array_values($header['iqaContext']['unitMemberships'])[0]['effectiveDate']);
    }

    public function test_registered_account_cluster_authorizes_discovery_draft_upload_and_team_without_a_second_designation(): void
    {
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(), 'administrativeScopes' => []]);
        DesignationReference::query()->delete();
        IqaClusterMembership::query()->update(['verificationStatus' => 'unverified']);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('canPrepare', true)
            ->assertJsonCount(1, 'campuses')->assertJsonCount(2, 'units')->assertJsonPath('campusDiscoveryMessage', null);
        $payload = $this->header();
        $id = $this->postJson('/api/v1/audit-plans', $payload)->assertCreated()->json('id');
        $upload = $this->postJson('/api/v1/audit-plans/'.$id.'/attachment', ['version' => 1, 'requestId' => (string) Str::uuid(), 'file' => $this->file()])->assertOk();
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('plans.0.canEdit', true)->assertJsonPath('plans.0.attachment.revisionId', $upload->json('attachment.revisionId'));
        $plan = ArchiveDocument::find($id)->auditPlan;
        $this->assertSame('account_cluster_assignment', array_values($plan['header']['iqaContext']['accountAssignments'])[0]['source']);
        $this->assertSame('unverified', array_values($plan['header']['iqaContext']['unitMemberships'])[0]['verificationStatus']);
        $this->assertSame([], $plan['header']['iqaContext']['designations']);
        $header = $this->header(true);
        $query = http_build_query(array_intersect_key($header, array_flip(['campusId', 'unitIds', 'scheduleStart', 'scheduleEnd'])));
        $this->getJson('/api/v1/audit-plans/team-options?'.$query)->assertOk()->assertJsonCount(1, 'preparerUnitIds')->assertJsonCount(1, 'auditors');
        $this->postJson('/api/v1/audit-plans/'.$id, $header + ['action' => 'save', 'version' => $upload->json('version'), 'remarks' => 'Synthetic account-assigned draft save'])->assertOk();
    }

    public function test_account_cluster_cannot_cross_clusters_or_retain_access_after_reassignment_or_expiry(): void
    {
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(), 'administrativeScopes' => []]);
        DesignationReference::query()->delete();
        IqaClusterMembership::query()->update(['verificationStatus' => 'unverified']);
        $foreign = Campus::create(['campusName' => 'Synthetic Foreign', 'isActive' => true]);
        $beta = IqaCluster::create(['name' => 'Synthetic Beta', 'code' => 'SYN-B', 'isActive' => true]);
        $this->membership($foreign, $beta);
        $office = Department::create(['departmentName' => 'Foreign Office', 'campusId' => $foreign->getKey(), 'unitType' => 'office', 'ownershipVerified' => true, 'isActive' => true]);
        $this->atl->update(['administrativeScopes' => [['level' => 'campus', 'organizationId' => (string) $foreign->getKey()]]]);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(1, 'campuses')->assertJsonPath('campuses.0.id', (string) $this->campus->getKey());
        $this->postJson('/api/v1/audit-plans', array_replace($this->header(), ['campusId' => (string) $foreign->getKey(), 'unitIds' => [(string) $office->getKey()]]))->assertForbidden();
        $this->atl->update(['archiveCluster' => (string) $beta->getKey(), 'administrativeScopes' => []]);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(1, 'campuses')->assertJsonPath('campuses.0.id', (string) $foreign->getKey());
        $this->postJson('/api/v1/audit-plans', $this->header())->assertStatus(422);
        IqaClusterMembership::where('clusterId', (string) $beta->getKey())->update(['expirationDate' => now()->subDays(2)->toDateString()]);
        $this->assertSame([], app(\App\Services\OrganizationScope::class)->administrativeIds($this->atl));
        $this->atl->update(['archiveCluster' => (string) $this->cluster->getKey()]);
        $this->cluster->update(['isActive' => false]);
        $this->assertSame([], app(\App\Services\OrganizationScope::class)->administrativeIds($this->atl));
    }

    public function test_cluster_campus_discovery_includes_empty_campuses_without_granting_other_coverage(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(), 'administrativeScopes' => []]);
        $empty = Campus::create(['campusName' => 'Synthetic Empty Campus', 'isActive' => true]);
        $foreign = Campus::create(['campusName' => 'Synthetic Foreign Campus', 'isActive' => true]);
        $inactive = Campus::create(['campusName' => 'Synthetic Inactive Campus', 'isActive' => false]);
        $otherCluster = IqaCluster::create(['name' => 'Synthetic Other Cluster', 'code' => 'SYN-OTHER', 'isActive' => true]);
        $this->membership($empty, $this->cluster);
        $this->membership($foreign, $otherCluster);
        $this->membership($inactive, $this->cluster);

        $response = $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(2, 'campuses')->assertJsonCount(2, 'units');
        $this->assertEqualsCanonicalizing([(string) $this->campus->getKey(), (string) $empty->getKey()], array_column($response->json('campuses'), 'id'));
        $this->postJson('/api/v1/audit-plans', array_replace($this->header(), ['campusId' => (string) $empty->getKey()]))->assertUnprocessable();
    }

    public function test_multi_campus_draft_and_team_options_enforce_each_campus_and_unit(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(), 'administrativeScopes' => []]);
        $second = Campus::create(['campusName' => 'Synthetic Second Campus', 'isActive' => true]);
        $this->membership($second, $this->cluster);
        $secondOffice = Department::create(['departmentName' => 'Second Office', 'campusId' => $second->getKey(), 'unitType' => 'office', 'isActive' => true]);
        $campusIds = [(string) $this->campus->getKey(), (string) $second->getKey()];
        $payload = array_replace($this->header(), ['campusIds' => $campusIds, 'unitIds' => [(string) $this->office->getKey(), (string) $secondOffice->getKey()]]);
        $created = $this->postJson('/api/v1/audit-plans', $payload)->assertCreated();
        $created->assertJsonPath('plan.header.campusIds', $campusIds);
        $day = now('Asia/Manila')->addDays(10)->toDateString();
        $query = http_build_query(array_intersect_key($payload, array_flip(['campusId', 'campusIds', 'unitIds'])) + ['scheduleStart' => $day, 'scheduleEnd' => $day]);
        $this->getJson('/api/v1/audit-plans/team-options?'.$query)->assertOk()->assertJsonCount(2, 'preparerUnitIds');
        $foreign = Campus::create(['campusName' => 'Synthetic Out of Scope', 'isActive' => true]);
        $this->postJson('/api/v1/audit-plans', array_replace($payload, ['requestId' => (string) Str::uuid(), 'campusIds' => [$campusIds[0], (string) $foreign->getKey()]]))->assertUnprocessable();
        $this->postJson('/api/v1/audit-plans', array_replace($payload, ['requestId' => (string) Str::uuid(), 'campusIds' => [$campusIds[0], (string) $foreign->getKey()], 'unitIds' => [(string) $this->office->getKey()]]))->assertForbidden();
    }

    public function test_unregistered_cluster_keys_no_longer_authorize_active_preparation(): void
    {
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => 'cluster_a']);
        DesignationReference::query()->delete(); IqaClusterMembership::query()->delete();
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(0, 'campuses');
        $this->postJson('/api/v1/audit-plans', $this->header())->assertForbidden();
        $this->assertSame([], app(\App\Services\IqaClusterRegistry::class)->archiveCollegeIds($this->atl));
    }

    public function test_explicit_cluster_registration_is_exact_scope_atomic_and_idempotent(): void
    {
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => 'cluster_a']);
        DesignationReference::query()->delete(); IqaClusterMembership::query()->delete();
        $data = ['sourceKey' => 'cluster_a', 'code' => 'SYN-REGISTERED', 'name' => 'Synthetic registered cluster',
            'campusId' => (string) $this->campus->getKey(), 'reference' => 'Synthetic explicit coverage confirmation'];
        $registration = app(\App\Services\ClusterAssignmentRegistration::class);
        $preview = $registration->run($data);
        $this->assertFalse($preview['applied']); $this->assertCount(2, $preview['unitIds']);
        $this->assertSame('cluster_a', $this->atl->fresh()->archiveCluster);
        $this->assertSame(0, IqaClusterMembership::count());
        $result = $registration->run($data, true);
        $this->assertTrue($result['applied']);
        $this->assertSame($result['clusterId'], $this->atl->fresh()->archiveCluster);
        $this->assertSame([], $this->atl->fresh()->administrativeScopes, 'Canonical cluster coverage replaces the redundant unit-scope copy.');
        $this->assertSame('unverified', IqaClusterMembership::first()->verificationStatus);
        $this->assertTrue($registration->run($data, true)['alreadyRegistered']);
        $this->assertSame(1, IqaClusterMembership::count());
        $this->actingAs($this->atl->fresh())->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(1, 'campuses')->assertJsonCount(2, 'units');
    }

    public function test_cluster_registration_failure_rolls_back_the_account_campus_and_registry(): void
    {
        $this->atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => 'cluster_a']);
        IqaClusterMembership::query()->delete();
        $count = IqaCluster::count();
        $this->mock(\App\Services\AuditLogService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('Synthetic registration failure')));
        try {
            app(\App\Services\ClusterAssignmentRegistration::class)->run(['sourceKey' => 'cluster_a', 'code' => 'SYN-ROLLBACK',
                'name' => 'Synthetic rollback', 'campusId' => (string) $this->campus->getKey(), 'reference' => 'Synthetic explicit coverage confirmation'], true);
            $this->fail('Expected the transaction failure.');
        } catch (\RuntimeException $error) { $this->assertSame('Synthetic registration failure', $error->getMessage()); }
        $this->assertSame($count, IqaCluster::count()); $this->assertSame(0, IqaClusterMembership::count());
        $this->assertNull($this->campus->fresh()->iqaMembershipId);
        $this->assertSame('cluster_a', $this->atl->fresh()->archiveCluster);
        $this->assertSame([['level' => 'campus', 'organizationId' => (string) $this->campus->getKey()]], $this->atl->fresh()->administrativeScopes);
    }

    public function test_discovery_intersects_cluster_and_scope_and_retains_standalone_offices(): void
    {
        $foreign = Campus::create(['campusName' => 'Synthetic Foreign', 'isActive' => true]);
        $beta = IqaCluster::create(['name' => 'Synthetic Beta', 'code' => 'SYN-B', 'isActive' => true]);
        $this->membership($foreign, $beta);
        $foreignOffice = Department::create(['departmentName' => 'Foreign Office', 'campusId' => $foreign->getKey(), 'unitType' => 'office', 'ownershipVerified' => true, 'isActive' => true]);
        $scopes = array_merge($this->atl->administrativeScopes, [['level' => 'campus', 'organizationId' => (string) $foreign->getKey()]]);
        $this->atl->update(['administrativeScopes' => $scopes]);
        $this->designation->update(['authorizedScopes' => $scopes]);
        $result = $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(1, 'campuses')->assertJsonCount(2, 'units')->assertJsonCount(1, 'organizationGroups');
        $this->assertContains((string) $this->office->getKey(), array_column($result->json('units'), 'id'));
        $this->postJson('/api/v1/audit-plans', array_replace($this->header(), ['campusId' => (string) $foreign->getKey(), 'unitIds' => [(string) $foreignOffice->getKey()]]))->assertForbidden();
        $this->postJson('/api/v1/audit-plans', array_replace($this->header(), ['campusId' => (string) new ObjectId()]))->assertUnprocessable();
        $this->designation->update(['crossClusterIds' => [(string) $beta->getKey()], 'crossClusterReference' => 'Synthetic verified exception']);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(2, 'campuses')->assertJsonCount(3, 'units');
        $this->designation->update(['verificationStatus' => 'unverified']);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(0, 'campuses')->assertJsonCount(0, 'units');
        $this->postJson('/api/v1/audit-plans', $this->header())->assertForbidden();
    }

    public function test_incomplete_draft_upload_retry_replace_remove_and_reopen_preserve_exact_identity(): void
    {
        $payload = $this->header();
        $created = $this->postJson('/api/v1/audit-plans', $payload)->assertCreated(); $id = $created->json('id');
        $this->postJson('/api/v1/audit-plans', $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->assertSame(1, ArchiveDocument::count());
        $this->postJson('/api/v1/audit-plans/'.$id, ['action' => 'submit', 'version' => 1, 'remarks' => 'Synthetic submit'])->assertUnprocessable();
        $attempt = ['version' => 1, 'requestId' => (string) Str::uuid(), 'file' => $this->file()];
        $uploaded = $this->post('/api/v1/audit-plans/'.$id.'/attachment', $attempt, ['Accept' => 'application/json'])->assertOk();
        $link = $uploaded->json('attachment');
        $this->assertSame('unverified', $link['verificationStatus']); $this->assertSame(hash('sha256', '%PDF-1.4 synthetic first'), $link['checksum']);
        $this->post('/api/v1/audit-plans/'.$id.'/attachment', $attempt, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('version', 2);
        $this->assertSame(2, ArchiveDocument::count());
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonPath('plans.0.attachment.revisionId', $link['revisionId']);
        $this->get('/api/v1/audit-plans/'.$id.'/attachment/preview')->assertOk()->assertSee('%PDF-1.4 synthetic first');
        $second = $this->post('/api/v1/audit-plans/'.$id.'/attachment', ['version' => 2, 'requestId' => (string) Str::uuid(), 'file' => $this->file('second')], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($link['documentId'], $second->json('attachment.documentId'));
        $this->assertNotSame($link['revisionId'], $second->json('attachment.revisionId'));
        $this->assertSame(2, $second->json('attachment.revisionNumber'));
        $this->assertFalse(app(QmsDocumentIdentity::class)->ordinaryMutationAllowed(ArchiveDocument::find($link['revisionId'])));
        $this->deleteJson('/api/v1/audit-plans/'.$id.'/attachment', ['version' => 3])->assertOk()->assertJsonPath('attachment', null);
        $this->assertSame(3, ArchiveDocument::count(), 'Removed and replaced exact files are historical records, not temporary or abandoned uploads.');
        $this->assertSame($link['revisionId'], ArchiveDocument::find($id)->auditPlan['history'][1]['previousHeader']['supportingAttachment']['revisionId']);
    }

    public function test_failure_cleanup_forged_uploads_and_retry_after_storage_failure(): void
    {
        $created = $this->postJson('/api/v1/audit-plans', $this->header())->assertCreated(); $id = $created->json('id');
        $url = '/api/v1/audit-plans/'.$id.'/attachment';
        $attempt = ['version' => 1, 'requestId' => (string) Str::uuid(), 'file' => $this->file()];
        $this->post($url, array_replace($attempt, ['file' => UploadedFile::fake()->createWithContent('wrong.pdf', 'invalid')]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->mock(ArchiveFileStorage::class, function ($mock) { $mock->makePartial()->shouldReceive('writeEncryptedFile')->once()->andReturn(false); });
        $this->post($url, $attempt, ['Accept' => 'application/json'])->assertStatus(500);
        $this->assertSame(1, ArchiveDocument::count());
        $this->app->forgetInstance(ArchiveFileStorage::class);
        $this->post($url, $attempt, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, ArchiveDocument::count());
        $this->actingAs(User::create(['roleId' => 0, 'isActive' => true]));
        $this->post($url, $attempt, ['Accept' => 'application/json'])->assertForbidden();
        $this->get('/api/v1/audit-plans/'.$id.'/attachment/preview')->assertNotFound();
    }

    public function test_submission_pins_attachment_and_protects_submitted_snapshot_and_publication_gate(): void
    {
        $created = $this->postJson('/api/v1/audit-plans', $this->header(true))->assertCreated(); $id = $created->json('id');
        $this->postJson('/api/v1/audit-plans/'.$id, ['action' => 'submit', 'version' => 1, 'remarks' => 'Synthetic submit'])->assertUnprocessable();
        $upload = $this->post('/api/v1/audit-plans/'.$id.'/attachment', ['version' => 1, 'requestId' => (string) Str::uuid(), 'file' => $this->file()], ['Accept' => 'application/json'])->assertOk();
        $this->postJson('/api/v1/audit-plans/'.$id, ['action' => 'submit', 'version' => 2, 'remarks' => 'Synthetic submit'])->assertOk();
        $snapshot = app(AuditPlanExport::class)->payload(ArchiveDocument::find($id));
        $this->assertSame($upload->json('attachment.revisionId'), $snapshot['header']['supportingAttachment']['revisionId']);
        $this->assertSame(3, $snapshot['header']['supportingAttachment']['planVersion']);
        $this->assertSame('stable-session-76', $snapshot['header']['assignments'][0]['scheduleEntryId']);
        $this->deleteJson('/api/v1/audit-plans/'.$id.'/attachment', ['version' => 3])->assertForbidden();
        $this->post('/api/v1/audit-plans/'.$id.'/attachment', ['version' => 3, 'requestId' => (string) Str::uuid(), 'file' => $this->file()], ['Accept' => 'application/json'])->assertForbidden();
        $this->postJson('/api/v1/audit-plans/'.$id, ['action' => 'approve', 'version' => 3, 'remarks' => 'No authority'])->assertForbidden();
        $this->assertSame($snapshot, app(AuditPlanExport::class)->payload(ArchiveDocument::find($id)));
        $this->assertSame(0, \App\Models\Audit::count());
    }

    public function test_server_rejects_invalid_dates_and_forged_attachment_metadata_and_cleans_failed_transaction(): void
    {
        foreach (['2028-02-30', '2027-02-29', '2028-13-01', '02/29/2028'] as $invalid) {
            $this->postJson('/api/v1/audit-plans', array_replace($this->header(), ['scheduleStart' => $invalid]))->assertUnprocessable();
        }
        $this->postJson('/api/v1/audit-plans', array_replace($this->header(), ['scheduleStart' => now('Asia/Manila')->toDateString()]))->assertUnprocessable();
        $payload = $this->header(true);
        $created = $this->postJson('/api/v1/audit-plans', $payload + ['supportingAttachment' => ['revisionId' => (string) new ObjectId(), 'verificationStatus' => 'verified']])->assertCreated();
        $id = $created->json('id');
        $this->assertNull($created->json('attachment'));
        $attempt = ['version' => 1, 'requestId' => (string) Str::uuid(), 'file' => $this->file()];
        config(['qms.planAttachment.maxKilobytes' => 1]);
        $this->post('/api/v1/audit-plans/'.$id.'/attachment', array_replace($attempt, ['file' => UploadedFile::fake()->create('large.pdf', 2)]), ['Accept' => 'application/json'])->assertUnprocessable();
        config(['qms.planAttachment.maxKilobytes' => 20480]);
        $this->mock(\App\Services\AuditLogService::class, fn ($mock) => $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('Synthetic transaction failure')));
        $this->post('/api/v1/audit-plans/'.$id.'/attachment', $attempt, ['Accept' => 'application/json'])->assertStatus(500);
        $this->assertSame(1, ArchiveDocument::count());
        $this->assertSame([], glob(config('filesystems.disks.local.root').'/archives/*.enc') ?: []);
        $this->app->forgetInstance(\App\Services\AuditLogService::class);
        $uploaded = $this->post('/api/v1/audit-plans/'.$id.'/attachment', $attempt, ['Accept' => 'application/json'])->assertOk();
        $save = $this->postJson('/api/v1/audit-plans/'.$id, array_replace($payload, ['action' => 'save', 'version' => 2, 'remarks' => 'Synthetic forgery denied',
            'supportingAttachment' => ['revisionId' => (string) new ObjectId(), 'verificationStatus' => 'verified']]))->assertOk();
        $this->assertSame($uploaded->json('attachment.revisionId'), $save->json('attachment.revisionId'));
        $this->assertSame('unverified', $save->json('attachment.verificationStatus'));
        $this->assertSame((string) $this->campus->getKey(), $save->json('attachment.campusId'));
        $this->assertSame((string) $this->cluster->getKey(), $save->json('attachment.iqaMemberships.'.$this->office->getKey().'.clusterId'));
        $this->atl->update(['administrativeScopes' => []]);
        $this->post('/api/v1/audit-plans/'.$id.'/attachment', array_replace($attempt, ['version' => 3]), ['Accept' => 'application/json'])->assertForbidden();
        $this->get('/api/v1/audit-plans/'.$id.'/attachment/preview')->assertNotFound();
    }
}
