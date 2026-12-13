<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, Campus, College, Department, DesignationReference, IqaCluster, IqaClusterMembership, QmsCategory, User};
use App\Services\{IqaClusterRegistry, IqaTeamEligibility};
use Illuminate\Support\Facades\File;
use MongoDB\BSON\ObjectId;
use Tests\Support\UsesIsolatedMongo;
use Tests\TestCase;

class IqaClusterMongoTest extends TestCase
{
    use UsesIsolatedMongo;
    private ?string $database = null;
    private User $super;
    private User $atl;
    private User $auditor;
    private Campus $campus;
    private Department $unit;
    private IqaCluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        config(['organization.institutionalGovernanceEnabled'=>true]);
        $this->database = $this->connectToIsolatedMongo('ct_iqa_cluster_');
        $this->withoutVite();
        $views = storage_path('framework/testing/'.$this->database.'/views'); File::ensureDirectoryExists($views); config(['view.compiled'=>$views]);
        $this->super = User::create(['fullName'=>'Synthetic ICT','roleId'=>0,'isActive'=>true]);
        $this->cluster = IqaCluster::create(['code'=>'SYN-ALPHA','name'=>'Synthetic Alpha','isActive'=>true,'sourceReference'=>'Synthetic source; no institutional authority']);
        $this->campus = Campus::create(['campusName'=>'Synthetic Campus','campusKey'=>'synthetic','isActive'=>true,'universityKey'=>config('organization.universityKey')]);
        $college = College::create(['collegeCode'=>'SYN','collegeName'=>'Synthetic College','campusId'=>$this->campus->getKey(),'isActive'=>true,'pilotEnabled'=>true]);
        $this->unit = Department::create(['departmentCode'=>'SYN-U','departmentName'=>'Synthetic Unit','collegeId'=>$college->getKey(),'campusId'=>$this->campus->getKey(),'isActive'=>true,'ownershipVerified'=>true,'unitType'=>'academic_department']);
        $this->atl = User::create(['fullName'=>'Synthetic ATL','roleId'=>1,'isActive'=>true,'departmentId'=>$this->unit->getKey(),
            'administrativeScopes'=>[['level'=>'unit','organizationId'=>(string)$this->unit->getKey()]]]);
        $this->auditor = User::create(['fullName'=>'Synthetic Auditor','roleId'=>2,'isActive'=>true,'departmentId'=>new ObjectId(),'assignedDepartmentIds'=>[$this->unit->getKey()]]);
    }

    protected function tearDown(): void
    {
        if ($this->database) { $this->dropIsolatedMongo($this->database,'ct_iqa_cluster_'); }
        parent::tearDown();
    }

    private function relation(IqaCluster $cluster, string $status='verified', ?string $effective=null): IqaClusterMembership
    {
        $r = IqaClusterMembership::create(['subjectLevel'=>'campus','subjectId'=>(string)$this->campus->getKey(),
            'clusterId'=>(string)$cluster->getKey(),'clusterName'=>$cluster->name,'effectiveDate'=>$effective ?: now()->subDay()->toDateString(),
            'expirationDate'=>null,'verificationStatus'=>$status,'sourceReference'=>'Synthetic institutional fixture only',
            'verifiedBy'=>(string)$this->super->getKey(),'verifiedAt'=>now()->toIso8601String()]);
        $this->campus->forceFill(['iqaMembershipId'=>(string)$r->getKey()])->save();
        return $r;
    }

    private function designation(User $person, ?IqaCluster $cluster=null, array $extra=[]): DesignationReference
    {
        $r = DesignationReference::create(array_replace(['personId'=>(string)$person->getKey(),
            'responsibility'=>(int)$person->roleId===1?'atl':'auditor','clusterId'=>(string)($cluster ?: $this->cluster)->getKey(),
            'referenceNumber'=>'SYN-DESIGNATION','title'=>'Synthetic designation fixture','documentId'=>(string)new ObjectId(),'revisionId'=>(string)new ObjectId(),
            'effectiveDate'=>now()->subDay()->toDateString(),'expirationDate'=>now()->addMonth()->toDateString(),'verificationStatus'=>'verified',
            'authorizedScopes'=>[['level'=>'unit','organizationId'=>(string)$this->unit->getKey()]]],$extra));
        $r->forceFill(['verifiedBy'=>(string)$this->super->getKey(),'verifiedAt'=>now()->toIso8601String()])->save();
        return $r;
    }

    private function teamOptionsUrl(): string
    {
        return '/api/v1/audit-plans/team-options?'.http_build_query(['campusId'=>(string)$this->campus->getKey(),
            'unitIds'=>[(string)$this->unit->getKey()],'scheduleStart'=>now()->addDays(2)->toDateString(),'scheduleEnd'=>now()->addDays(3)->toDateString()]);
    }

    public function test_qms_tree_keeps_cluster_administrator_scope_without_requerying_it_per_category(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->relation($this->cluster, 'unverified');
        $this->atl->forceFill(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(),
            'administrativeScopes' => []])->save();
        $doc = ArchiveDocument::create(['title' => 'Cluster file', 'departmentId' => $this->unit->getKey(),
            'collegeId' => $this->unit->collegeId, 'uploadedByUserId' => $this->auditor->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department']);
        $this->actingAs($this->atl);
        $probe = new \Tests\Support\QmsQueryProbe();
        \MongoDB\Driver\Monitoring\addSubscriber($probe);
        try { $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('total', 1)->assertJsonCount(1, 'units'); }
        finally { \MongoDB\Driver\Monitoring\removeSubscriber($probe); }
        $baseline = $probe->count;
        for ($i = 0; $i < 20; $i++) {
            QmsCategory::create(['collegeId' => $this->unit->collegeId, 'unitType' => $this->unit->unitType,
                'code' => 'SYN-'.$i, 'name' => 'Category '.$i, 'isActive' => true, 'userManaged' => false]);
        }
        $probe = new \Tests\Support\QmsQueryProbe();
        \MongoDB\Driver\Monitoring\addSubscriber($probe);
        try { $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('total', 1)->assertJsonCount(1, 'units'); }
        finally { \MongoDB\Driver\Monitoring\removeSubscriber($probe); }
        $this->assertLessThanOrEqual($baseline + 5, $probe->count, 'Adding categories must not repeatedly resolve the cluster scope.');
        $this->getJson('/api/v1/documents?view=my&scope=current&unitId='.$this->unit->getKey())
            ->assertOk()->assertJsonFragment(['_id' => (string) $doc->getKey()]);
        $other = IqaCluster::create(['code' => 'SYN-OTHER', 'name' => 'Other cluster', 'isActive' => true]);
        $this->atl->forceFill(['archiveCluster' => (string) $other->getKey()])->save();
        $this->actingAs($this->atl->fresh())->getJson('/api/v1/documents/tree')->assertOk()
            ->assertJsonPath('total', 0)->assertJsonCount(0, 'units');
        $this->getJson('/api/v1/documents/'.$doc->getKey())->assertNotFound();
    }

    public function test_assigned_audits_only_include_the_current_auditors_live_assignments(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->relation($this->cluster, 'unverified');
        $this->atl->forceFill(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(),
            'administrativeScopes' => []])->save();
        $own = Audit::create(['departmentId' => $this->unit->getKey(), 'auditorId' => $this->atl->getKey(), 'status' => 'draft']);
        $other = Audit::create(['departmentId' => $this->unit->getKey(), 'auditorId' => $this->auditor->getKey(), 'reviewerId' => $this->atl->getKey(), 'status' => 'draft']);
        $revoked = Audit::create(['departmentId' => $this->unit->getKey(), 'auditorId' => $this->atl->getKey(), 'status' => 'revoked']);
        $folders = [];
        foreach ([$own, $other, $revoked] as $audit) {
            $folder = QmsCategory::create(['collegeId' => $this->unit->collegeId, 'departmentId' => $this->unit->getKey(),
                'unitType' => $this->unit->unitType, 'name' => 'Assignment '.$audit->getKey(), 'code' => (string) $audit->getKey(),
                'folderPolicy' => 'evidence', 'auditAssignmentId' => $audit->getKey(), 'auditorId' => $audit->auditorId, 'isActive' => true]);
            $document = ArchiveDocument::create(['title' => 'Evidence '.$audit->getKey(), 'departmentId' => $this->unit->getKey(),
                'collegeId' => $this->unit->collegeId, 'categoryId' => $folder->getKey(), 'uploadedByUserId' => $this->auditor->getKey(),
                'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department']);
            $folders[] = [$folder, $document];
        }
        $this->actingAs($this->atl)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(1, 'assignedAudits')
            ->assertJsonPath('assignedAudits.0._id', (string) $own->getKey());
        foreach ($folders as $index => [$folder, $document]) {
            $result = $this->getJson('/api/v1/documents?view=assigned&scope=current&categoryId='.$folder->getKey())->assertOk();
            $result->assertJsonPath('meta.total', $index === 0 ? 1 : 0);
        }
    }

    public function test_atl_auditor_workspace_view_uses_scoped_assignments_and_existing_permissions(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->relation($this->cluster, 'unverified');
        $this->atl->forceFill(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => (string) $this->cluster->getKey(),
            'administrativeScopes' => []])->save();
        $member = User::create(['fullName' => 'Cluster auditor without assignment', 'roleId' => 2, 'isActive' => true, 'archiveCluster' => (string) $this->cluster->getKey()]);
        $otherCluster = IqaCluster::create(['code' => 'OTHER', 'name' => 'Other cluster', 'isActive' => true]);
        $outsider = User::create(['fullName' => 'Outside auditor', 'roleId' => 2, 'isActive' => true, 'archiveCluster' => (string) $otherCluster->getKey()]);
        $audit = Audit::create(['departmentId' => $this->unit->getKey(), 'auditorId' => $this->auditor->getKey(), 'status' => 'draft']);
        $workspace = QmsCategory::create(['collegeId' => $this->unit->collegeId, 'departmentId' => $this->unit->getKey(),
            'unitType' => $this->unit->unitType, 'name' => 'Synthetic Auditor', 'folderPolicy' => 'administration', 'workspaceArea' => true,
            'auditorId' => $this->auditor->getKey(), 'isActive' => true]);
        $folder = QmsCategory::create(['collegeId' => $this->unit->collegeId, 'departmentId' => $this->unit->getKey(),
            'unitType' => $this->unit->unitType, 'name' => 'Assigned workspace', 'folderPolicy' => 'notes',
            'auditAssignmentId' => $audit->getKey(), 'auditorId' => $this->auditor->getKey(), 'isActive' => true]);
        $document = ArchiveDocument::create(['title' => 'Scoped auditor file', 'departmentId' => $this->unit->getKey(),
            'collegeId' => $this->unit->collegeId, 'categoryId' => $folder->getKey(), 'uploadedByUserId' => $this->auditor->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department']);
        $this->actingAs($this->atl)->getJson('/api/v1/documents/tree')->assertOk()
            ->assertJsonFragment(['_id' => (string) $this->auditor->getKey(), 'name' => 'Synthetic Auditor', 'assignmentIds' => [(string) $audit->getKey()]])
            ->assertJsonFragment(['_id' => (string) $member->getKey(), 'name' => 'Cluster auditor without assignment', 'assignmentIds' => []])
            ->assertJsonMissing(['name' => 'Outside auditor']);
        $url = '/api/v1/documents?view=auditors&scope=current&workspaceAuditorId=';
        $this->getJson($url.$this->auditor->getKey().'&categoryId='.$folder->getKey())->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonFragment(['_id' => (string) $document->getKey()]);
        $rootDocument = ArchiveDocument::create(['title' => 'Auditor root file', 'departmentId' => $this->unit->getKey(),
            'collegeId' => $this->unit->collegeId, 'categoryId' => $workspace->getKey(), 'uploadedByUserId' => $this->auditor->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department']);
        $secondWorkspace = QmsCategory::create(['collegeId' => $this->unit->collegeId, 'departmentId' => $this->unit->getKey(),
            'unitType' => $this->unit->unitType, 'name' => 'Synthetic Auditor earlier cycle', 'folderPolicy' => 'administration', 'workspaceArea' => true,
            'auditorId' => $this->auditor->getKey(), 'isActive' => true]);
        $olderDocument = ArchiveDocument::create(['title' => 'Auditor earlier cycle file', 'departmentId' => $this->unit->getKey(),
            'collegeId' => $this->unit->collegeId, 'categoryId' => $secondWorkspace->getKey(), 'uploadedByUserId' => $this->auditor->getKey(),
            'ownershipVerified' => true, 'recordType' => 'file', 'visibility' => 'department']);
        $this->getJson($url.$this->auditor->getKey().'&categoryId='.$workspace->getKey())->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonFragment(['_id' => (string) $rootDocument->getKey()]);
        $this->getJson($url.$this->auditor->getKey())->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['_id' => (string) $rootDocument->getKey()])->assertJsonFragment(['_id' => (string) $olderDocument->getKey()])
            ->assertJsonMissing(['_id' => (string) $document->getKey()]);
        $this->getJson($url.$member->getKey())->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($url.$member->getKey().'&categoryId='.$folder->getKey())->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($url.$outsider->getKey().'&categoryId='.$folder->getKey())->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->auditor)->getJson($url.$this->auditor->getKey())->assertForbidden();
    }

    public function test_registry_records_versioned_unverified_relationships_inherits_children_and_supports_system_offices(): void
    {
        $this->actingAs($this->super);
        $payload=['level'=>'cluster','name'=>'Synthetic New Cluster','code'=>'new-74','description'=>'Synthetic configurable group','sourceReference'=>'Synthetic registry authority assertion'];
        $created=$this->postJson('/api/v1/organizations',$payload)->assertCreated(); $id=$created->json('data.id') ?: $created->json('data._id');
        $this->assertNotEmpty($id);
        $this->postJson('/api/v1/organizations',array_replace($payload,['code'=>' NEW-74 ']))->assertUnprocessable();
        $this->postJson('/api/v1/organizations',$payload+['verificationStatus'=>'verified'])->assertUnprocessable();
        $campusUrl='/api/v1/organizations/campus/'.$this->campus->getKey();
        $membership=['clusterId'=>$id,'sourceReference'=>'Synthetic relationship source','effectiveDate'=>now()->toDateString(),'justification'=>'Synthetic relationship recorded for review.'];
        $this->patchJson($campusUrl,$membership)->assertConflict();
        $token=$this->patchJson($campusUrl,$membership)->assertConflict()->json('membershipImpact.reviewToken');
        $this->patchJson($campusUrl,$membership+['membershipReviewToken'=>$token])->assertOk();
        $head=IqaClusterMembership::firstOrFail(); $this->assertSame('unverified',$head->verificationStatus);
        $registry=$this->getJson('/api/v1/organizations')->assertOk();
        $this->assertSame($id,$registry->json('campuses.0.iqaCluster.recorded.clusterId'));
        $this->assertSame($id,$registry->json('colleges.0.iqaCluster.recorded.clusterId'));
        $this->assertSame($id,$registry->json('units.0.iqaCluster.recorded.clusterId'));
        $this->patchJson('/api/v1/organizations/college/'.$this->unit->collegeId,$membership)->assertUnprocessable();
        $this->patchJson($campusUrl,array_replace($membership,['clusterId'=>(string)new ObjectId(),'membershipReviewToken'=>$token]))->assertUnprocessable();
        $this->patchJson('/api/v1/organizations/cluster/'.$id,['isActive'=>false])->assertUnprocessable();
        $token2=$this->patchJson($campusUrl,array_replace($membership,['clusterId'=>null]))->assertConflict()->json('membershipImpact.reviewToken');
        $this->patchJson($campusUrl,array_replace($membership,['clusterId'=>null,'membershipReviewToken'=>$token2]))->assertOk();
        $this->assertSame(2,IqaClusterMembership::count()); $this->assertSame($id,$head->fresh()->clusterId);
        $this->assertCount(2,app(IqaClusterRegistry::class)->context('campus',$this->campus->fresh())['history']);

        $system=$this->postJson('/api/v1/organizations',['level'=>'unit','kind'=>'system_office','parentLevel'=>'university','name'=>'Synthetic System Office','code'=>'SYN-SYSTEM']+$membership)->assertCreated();
        $office=Department::findOrFail($system->json('data.id') ?: $system->json('data._id'));
        $this->assertNull($office->campusId);$this->assertNull($office->collegeId);
        $this->assertSame('system_office',app(IqaClusterRegistry::class)->context('unit',$office)['recorded']['subjectLevel']);
        $this->assertFalse(app(\App\Services\OrganizationScope::class)->units()->where('_id',$office->getKey())->exists(),'Registering a System office does not enable operational pilot access.');
        $this->actingAs($this->atl)->postJson('/api/v1/organizations',$payload)->assertForbidden();
    }

    public function test_simple_assignment_records_time_without_inventing_dates_or_authority_and_unchanged_edits_do_not_version(): void
    {
        $this->actingAs($this->super);
        $response=$this->postJson('/api/v1/organizations', ['level'=>'campus','name'=>'Simple Campus','code'=>'SIMPLE','campusType'=>'major','clusterId'=>(string)$this->cluster->getKey()])->assertCreated();
        $campus=Campus::findOrFail($response->json('data.id') ?: $response->json('data._id'));
        $membership=IqaClusterMembership::findOrFail($campus->iqaMembershipId);
        $this->assertNull($membership->effectiveDate);
        $this->assertNull($membership->expirationDate);
        $this->assertNotNull($membership->createdAt);
        $this->assertSame('unverified',$membership->verificationStatus);
        $this->atl->forceFill(['archiveResponsibility'=>'cluster_administrator','archiveCluster'=>(string)$this->cluster->getKey()])->save();
        $registry=app(IqaClusterRegistry::class);$day=now()->addDay()->toDateString();
        $this->assertNull($registry->assignedMembership($this->atl,$registry->context('campus',$campus),$day,$day));
        $url='/api/v1/organizations/campus/'.$campus->getKey();
        $this->patchJson($url,['name'=>'Renamed only'])->assertOk();
        $this->patchJson($url,['name'=>'Renamed again','clusterId'=>(string)$this->cluster->getKey()])->assertOk();
        $this->assertSame(1,IqaClusterMembership::count());
        $this->assertSame((string)$membership->getKey(),$campus->fresh()->iqaMembershipId);
        // Even explicitly supplied dates on a new assertion are not an authorization grant.
        $this->patchJson($url,['clusterId'=>(string)$this->cluster->getKey(),'effectiveDate'=>now()->toDateString()])->assertConflict();
        $fields=['clusterId'=>(string)$this->cluster->getKey(),'effectiveDate'=>now()->toDateString()];
        $fields['membershipReviewToken']=$this->patchJson($url,$fields)->json('membershipImpact.reviewToken');
        $this->patchJson($url,$fields+['justification'=>'Record supplied source date.'])->assertOk();
        $this->assertNull($registry->assignedMembership($this->atl,$registry->context('campus',$campus->fresh()),$day,$day));
    }

    public function test_changes_require_current_impact_confirmation_preserve_verified_history_and_cannot_expand_authority(): void
    {
        $old=$this->relation($this->cluster);
        $other=IqaCluster::create(['code'=>'OTHER','name'=>'Other cluster','isActive'=>true]);
        $this->actingAs($this->super);
        $url='/api/v1/organizations/campus/'.$this->campus->getKey();
        $this->patchJson($url,['name'=>'Verified campus renamed','clusterId'=>(string)$this->cluster->getKey()])->assertOk();
        $this->assertSame(1,IqaClusterMembership::count());
        $fields=['clusterId'=>(string)$other->getKey(),'effectiveDate'=>now()->toDateString()];
        $review=$this->patchJson($url,$fields)->assertConflict();
        $this->assertGreaterThan(0,$review->json('membershipImpact.affectedAccounts'));
        $token=$review->json('membershipImpact.reviewToken');
        $this->patchJson($url,$fields+['membershipReviewToken'=>$token])->assertUnprocessable();
        $this->patchJson($url,array_replace($fields,['clusterId'=>null,'membershipReviewToken'=>$token,'justification'=>'Changed proposed destination.']))->assertConflict();
        User::create(['roleId'=>1,'archiveCluster'=>(string)$other->getKey(),'isActive'=>true]);
        $stale=$this->patchJson($url,$fields+['membershipReviewToken'=>$token,'justification'=>'Review current dependencies.'])->assertConflict();
        $token=$stale->json('membershipImpact.reviewToken');
        $this->patchJson($url,$fields+['membershipReviewToken'=>$token,'justification'=>'Confirmed recorded reassignment.'])->assertOk();
        $this->assertSame(2,IqaClusterMembership::count());
        $context=app(IqaClusterRegistry::class)->context('campus',$this->campus->fresh());
        $this->assertSame((string)$old->getKey(),$context['authorization']['id']);
        $this->assertSame('verified',$old->fresh()->verificationStatus);
        $this->assertSame('unverified',$context['recorded']['verificationStatus']);
        $this->atl->forceFill(['archiveResponsibility'=>'cluster_administrator','archiveCluster'=>(string)$other->getKey()])->save();
        $day=now()->toDateString();
        $this->assertNull(app(IqaClusterRegistry::class)->assignedMembership($this->atl,$context,$day,$day));
        $this->assertCount(0,app(\App\Services\AuditPlanCoverage::class)->units($this->atl));
        $this->patchJson($url,['name'=>'Name only','clusterId'=>(string)$other->getKey()])->assertOk();
        $this->assertSame(2,IqaClusterMembership::count());
        $this->patchJson($url,['clusterId'=>(string)$other->getKey(),'verificationStatus'=>'verified'])->assertUnprocessable();
    }

    public function test_initial_assignment_to_an_empty_campus_needs_no_review_and_dated_assertions_cannot_grant_scope(): void
    {
        $this->actingAs($this->super);
        $empty=Campus::create(['campusName'=>'Empty campus','campusKey'=>'EMPTY','isActive'=>true]);
        $url='/api/v1/organizations/campus/'.$empty->getKey();
        $this->patchJson($url,['clusterId'=>(string)$this->cluster->getKey(),'effectiveDate'=>now()->toDateString(),
            'createdAt'=>'2000-01-01T00:00:00Z','recordingSchema'=>1])->assertOk();
        $membership=IqaClusterMembership::findOrFail($empty->fresh()->iqaMembershipId);
        $this->assertSame(2,$membership->recordingSchema);
        $this->assertTrue($membership->createdAt->greaterThan(now()->subMinute()));
        $office=Department::create(['departmentCode'=>'EMPTY-OFFICE','departmentName'=>'Campus office','campusId'=>$empty->getKey(),
            'collegeId'=>null,'isActive'=>true,'ownershipVerified'=>true,'unitType'=>'office']);
        $this->atl->forceFill(['archiveResponsibility'=>'cluster_administrator','archiveCluster'=>(string)$this->cluster->getKey(),
            'administrativeScopes'=>[['level'=>'unit','organizationId'=>(string)$office->getKey()]]])->save();
        $this->assertCount(0,app(\App\Services\AuditPlanCoverage::class)->units($this->atl));
        $this->assertFalse(app(IqaTeamEligibility::class)->allows($this->atl,$office,now()->toDateString(),now()->toDateString()));
        $this->assertNull(app(IqaClusterRegistry::class)->context('unit',$office)['authorization']);
        $this->patchJson($url,['clusterId'=>(string)$this->cluster->getKey(),'effectiveDate'=>'2026-12-10','expirationDate'=>'2026-12-09'])->assertUnprocessable();
        $this->assertSame(1,IqaClusterMembership::count());
    }

    public function test_undated_verified_history_fails_closed_instead_of_using_unverified_account_coverage(): void
    {
        $this->relation($this->cluster,'unverified');
        $verified=$this->relation($this->cluster);
        $verified->forceFill(['effectiveDate'=>null])->save();
        $this->atl->forceFill(['archiveResponsibility'=>'cluster_administrator','archiveCluster'=>(string)$this->cluster->getKey()])->save();
        $registry=app(IqaClusterRegistry::class);$day=now()->toDateString();
        $context=$registry->context('campus',$this->campus->fresh());
        $this->assertTrue($context['governed']);
        $this->assertNull($context['authorization']);
        $this->assertNull($registry->assignedMembership($this->atl,$context,$day,$day));
        $this->assertCount(0,app(\App\Services\AuditPlanCoverage::class)->units($this->atl));
    }

    public function test_cluster_impact_counts_distinct_accounts_and_keeps_deactivation_protected(): void
    {
        $this->auditor->forceFill(['archiveCluster'=>(string)$this->cluster->getKey()])->save();
        $this->designation($this->auditor);$this->designation($this->auditor);
        $this->actingAs($this->super)->getJson('/api/v1/organizations/cluster/'.$this->cluster->getKey().'/impact')->assertOk()
            ->assertJsonPath('data.affectedAccounts',1)->assertJsonPath('data.dependentOrganizations',0);
        $this->patchJson('/api/v1/organizations/cluster/'.$this->cluster->getKey(),['isActive'=>false])->assertUnprocessable();
        $this->assertTrue($this->cluster->fresh()->isActive);$this->assertSame(2,DesignationReference::count());
    }

    public function test_failed_or_dependency_blocked_membership_update_rolls_back_its_record_and_pointer(): void
    {
        $this->actingAs($this->super);$old=$this->relation($this->cluster,'unverified');
        $url='/api/v1/organizations/campus/'.$this->campus->getKey();
        $fields=['clusterId'=>null,'sourceReference'=>'Synthetic updated assertion','effectiveDate'=>now()->toDateString(),'justification'=>'Synthetic change with dependent organization review.',
            ];
        $fields['membershipReviewToken']=$this->patchJson($url,$fields)->assertConflict()->json('membershipImpact.reviewToken');
        $this->patchJson($url,$fields+['isActive'=>false])->assertUnprocessable();
        $this->assertSame(1,IqaClusterMembership::count());$this->assertSame((string)$old->getKey(),$this->campus->fresh()->iqaMembershipId);
        $this->mock(\App\Services\AuditLogService::class,function($mock){$mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('Synthetic post-write log failure'));});
        $this->patchJson($url,$fields)->assertStatus(500);
        $this->assertSame(1,IqaClusterMembership::count());$this->assertSame((string)$old->getKey(),$this->campus->fresh()->iqaMembershipId);
        $this->assertTrue($this->campus->fresh()->isActive);
    }

    public function test_team_pool_requires_both_existing_scope_and_verified_cluster_designation_and_explicit_exception(): void
    {
        $this->actingAs($this->atl)->getJson($this->teamOptionsUrl())->assertForbidden(); // New discovery requires resolved cluster context.
        $this->relation($this->cluster,'unverified');
        $this->getJson($this->teamOptionsUrl())->assertForbidden();
        $this->relation($this->cluster);
        $this->getJson($this->teamOptionsUrl())->assertForbidden();
        $this->designation($this->atl);
        $unverified=$this->designation($this->auditor,null,['verificationStatus'=>'unverified']);
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonCount(0,'auditors');
        $unverified->forceFill(['verificationStatus'=>'verified'])->save();
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonPath('auditors.0.id',(string)$this->auditor->getKey())
            ->assertJsonPath('auditors.0.designations.0.clusterId',(string)$this->cluster->getKey());
        $this->auditor->forceFill(['conflictDepartmentIds'=>[$this->unit->getKey()]])->save();
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonCount(0,'auditors');
        $this->auditor->forceFill(['conflictDepartmentIds'=>[]])->save();
        $unverified->forceFill(['expirationDate'=>now()->toDateString()])->save();
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonCount(0,'auditors');
        $other=IqaCluster::create(['code'=>'SYN-BETA','name'=>'Synthetic Beta','isActive'=>true]);
        $cross=$this->designation($this->auditor,$other);
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonCount(0,'auditors');
        $cross->update(['crossClusterIds'=>[(string)$this->cluster->getKey()],'crossClusterReference'=>'Synthetic explicitly verified exception']);
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonCount(1,'auditors')->assertJsonPath('auditors.0.designations.0.crossClusterException',true);
        $this->auditor->forceFill(['assignedDepartmentIds'=>[]])->save();
        $this->getJson($this->teamOptionsUrl())->assertOk()->assertJsonCount(0,'auditors');
        $foreign=User::create(['roleId'=>1,'isActive'=>true,'administrativeScopes'=>[]]);
        $this->designation($foreign);
        $this->actingAs($foreign)->getJson($this->teamOptionsUrl())->assertForbidden();
        $this->actingAs($this->auditor)->getJson($this->teamOptionsUrl())->assertForbidden();
        $this->actingAs($this->atl)->getJson(str_replace((string)$this->campus->getKey(), (string)new ObjectId(), $this->teamOptionsUrl()))->assertForbidden();
        $this->actingAs($this->atl)->getJson($this->teamOptionsUrl().'&clusterId='.(string)$other->getKey())->assertUnprocessable();
        $this->atl->update(['administrativeScopes'=>[]]);
        $this->getJson($this->teamOptionsUrl())->assertForbidden();
    }

    public function test_membership_validity_and_inconsistent_campus_links_fail_closed_without_revoking_the_unconfigured_pilot(): void
    {
        $registry=app(IqaClusterRegistry::class);$eligibility=app(IqaTeamEligibility::class);
        $today=now()->toDateString();$future=now()->addDays(5)->toDateString();
        $this->relation($this->cluster,'verified',$future);
        $this->assertFalse($registry->context('unit',$this->unit,$today,$today)['governed']);
        $this->assertTrue($eligibility->allows($this->atl,$this->unit,$today,$today));
        $this->assertFalse($eligibility->allows($this->atl,$this->unit,$today,$future));
        $this->designation($this->atl);$this->designation($this->auditor);
        $this->assertTrue($eligibility->allows($this->auditor,$this->unit,$future,$future));
        $this->unit->forceFill(['campusId'=>new ObjectId()])->save();
        $this->assertSame(['campus',''],$registry->subject('unit',$this->unit));
        $this->assertFalse($eligibility->allows($this->atl,$this->unit,$future,$future));
        $this->assertFalse($eligibility->allows($this->auditor,$this->unit,$future,$future));
    }

    public function test_system_office_designation_metadata_does_not_require_a_campus_or_enable_operational_access(): void
    {
        $this->actingAs($this->super);
        $created=$this->postJson('/api/v1/organizations',['level'=>'unit','kind'=>'system_office','parentLevel'=>'university','name'=>'Synthetic System Issuer','code'=>'SYN-ISSUER'])->assertCreated();
        $id=$created->json('data.id') ?: $created->json('data._id');
        $this->postJson('/api/v1/designation-references',['personId'=>(string)$this->auditor->getKey(),'responsibility'=>'auditor','clusterId'=>(string)$this->cluster->getKey(),
            'referenceNumber'=>'SYN-SYSTEM-REF','title'=>'Synthetic unverified System metadata','documentId'=>(string)new ObjectId(),'revisionId'=>(string)new ObjectId(),
            'issuerLevel'=>'unit','issuerId'=>$id,'effectiveDate'=>now()->toDateString(),'authorizedScopes'=>[['level'=>'unit','organizationId'=>$id]]])->assertCreated()->assertJsonPath('verificationStatus','unverified');
        $office=Department::findOrFail($id);$this->assertNull($office->campusId);
        $this->assertFalse(app(\App\Services\OrganizationScope::class)->manages($this->atl,$id));
        $this->assertFalse(app(IqaTeamEligibility::class)->allows($this->auditor,$office,now()->toDateString(),now()->toDateString()));
        $this->assertSame(0,Audit::count());
    }

    public function test_personnel_metadata_is_append_only_unverified_and_never_changes_existing_grants(): void
    {
        $this->actingAs($this->super);
        $payload=['personId'=>(string)$this->auditor->getKey(),'responsibility'=>'auditor','clusterId'=>(string)$this->cluster->getKey(),
            'referenceNumber'=>'SYN-REC','title'=>'Synthetic metadata only','documentId'=>(string)new ObjectId(),'revisionId'=>(string)new ObjectId(),
            'issuerLevel'=>'university','issuerId'=>config('organization.universityKey'),'effectiveDate'=>now()->toDateString(),
            'authorizedScopes'=>[['level'=>'unit','organizationId'=>(string)$this->unit->getKey()]]];
        $before=$this->auditor->fresh()->toArray();
        $this->postJson('/api/v1/designation-references',$payload+['verificationStatus'=>'verified'])->assertUnprocessable();
        $this->postJson('/api/v1/designation-references',array_replace($payload,['clusterId'=>(string)new ObjectId()]))->assertUnprocessable();
        $this->postJson('/api/v1/designation-references',array_replace($payload,['responsibility'=>'atl']))->assertUnprocessable();
        $this->postJson('/api/v1/designation-references',$payload)->assertCreated()->assertJsonPath('verificationStatus','unverified');
        $this->assertEquals($before,$this->auditor->fresh()->toArray());
        $this->getJson('/api/v1/designation-references?personId='.$this->auditor->getKey())->assertOk()->assertJsonPath('data.0.clusterId',(string)$this->cluster->getKey())->assertJsonPath('data.0.verificationStatus','unverified');
        $this->getJson('/api/v1/users/'.$this->auditor->getKey())->assertOk()->assertJsonPath('data.iqaDesignations.0.verificationStatus','unverified');
        $this->assertSame(0,Audit::count());
    }

    public function test_plan_membership_snapshots_are_exact_and_stale_or_forged_changes_do_not_mutate_submitted_records(): void
    {
        $first=$this->relation($this->cluster);$this->designation($this->atl);$this->designation($this->auditor);
        $document=ArchiveDocument::create(['title'=>'Synthetic V74 Plan','documentReference'=>'SYN-PLAN-74','departmentId'=>$this->unit->getKey(),
            'uploadedByUserId'=>$this->atl->getKey(),'ownershipVerified'=>true,'recordType'=>'file','visibility'=>'department','versionGroupId'=>new ObjectId(),
            'versionNumber'=>1,'checksum'=>'synthetic-74','documentClass'=>'audit_working_document','revisionKind'=>'working','revisionState'=>'draft']);
        $document->forceFill(['auditPlanClassification'=>['purpose'=>'audit-plan','verifiedBy'=>(string)$this->atl->getKey(),'reason'=>'Synthetic explicit plan fixture','documentVersion'=>1,'checksum'=>'synthetic-74']])->save();
        $day=now()->addDays(2)->toDateString();$unit=(string)$this->unit->getKey();$auditor=(string)$this->auditor->getKey();
        $header=['preparationSchema'=>2,'iqaNumber'=>'SYN-IQA-74','auditType'=>'regular_full','cycle'=>'Synthetic','campusId'=>(string)$this->campus->getKey(),
            'unitIds'=>[$unit],'reviewerIds'=>[(string)$this->atl->getKey()],'objectives'=>'Synthetic exact snapshot verification.','scope'=>'Synthetic test scope','criteria'=>'Synthetic criteria',
            'scheduleStart'=>$day,'scheduleEnd'=>$day,'procedureReference'=>'SYN-INDEPENDENCE-PROCEDURE','teamMembers'=>[['auditorId'=>$auditor,'independenceNotes'=>'Synthetic verified independent auditor.']],
            'scheduleEntries'=>[['id'=>'stable-v74-session','date'=>$day,'startTime'=>'08:00','endTime'=>'09:00','type'=>'audit_session','unitId'=>$unit,'auditorIds'=>[$auditor],'processArea'=>'Synthetic process']]];
        $url='/api/v1/audit-plans/'.$document->getKey();$this->actingAs($this->atl);
        $this->postJson($url,$header+['action'=>'save','version'=>0,'remarks'=>'Synthetic V74 draft.'])->assertOk();
        $saved=$document->fresh()->auditPlan['header'];
        $this->assertSame((string)$first->getKey(),$saved['iqaContext']['unitMemberships'][$unit]['id']);
        $this->assertSame(2,count($saved['iqaContext']['designations']));
        $this->postJson($url,array_replace($saved,['clusterId'=>(string)new ObjectId(),'action'=>'save','version'=>1,'remarks'=>'Forged cluster assertion.']))->assertUnprocessable();
        $this->postJson($url,array_replace($saved,['iqaContext'=>['unitMemberships'=>[]],'action'=>'save','version'=>1,'remarks'=>'Forged relationship snapshot.']))->assertConflict();
        $this->postJson($url,['action'=>'submit','version'=>1,'remarks'=>'Submit exact synthetic membership snapshot.'])->assertOk();
        $submitted=$document->fresh()->auditPlan;
        $next=$this->relation($this->cluster,'verified',now()->toDateString());
        $this->postJson($url,array_replace($saved,['action'=>'save','version'=>2,'remarks'=>'Attempt to change submitted plan.']))->assertForbidden();
        $this->assertEquals($submitted,$document->fresh()->auditPlan);
        try { app(\App\Services\AuditPlanWorkflow::class)->header($saved,$this->atl,false);$this->fail('Stale snapshot was accepted.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(409,$error->getStatusCode()); }
        $this->assertSame((string)$first->getKey(),$document->fresh()->auditPlan['header']['iqaContext']['unitMemberships'][$unit]['id']);
        $this->assertNotSame((string)$first->getKey(),(string)$next->getKey());$this->assertSame(0,Audit::count());
        $this->assertSame('stable-v74-session',$document->fresh()->auditPlan['header']['scheduleEntries'][0]['id']);
        $this->actingAs($this->atl)->postJson('/audits',['planId'=>(string)$document->getKey()])->assertStatus(405);
    }
}
