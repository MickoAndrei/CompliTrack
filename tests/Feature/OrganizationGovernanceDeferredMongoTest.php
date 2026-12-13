<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, AuditLog, Campus, College, Department, DesignationReference, IqaCluster, IqaClusterMembership, User};
use App\Services\{AuditPlanCoverage, IqaClusterRegistry, IqaTeamEligibility, OrganizationScope, QmsArchiveAccess, RoleScopeService};
use MongoDB\BSON\ObjectId;
use Tests\Support\UsesIsolatedMongo;
use Tests\TestCase;

class OrganizationGovernanceDeferredMongoTest extends TestCase
{
    use UsesIsolatedMongo;
    private ?string $database = null;
    private User $super;
    private IqaCluster $alpha;
    private IqaCluster $beta;
    private Campus $campus;
    private Department $unit;
    private User $atl;

    protected function setUp(): void
    {
        parent::setUp();
        config(['organization.institutionalGovernanceEnabled' => false]);
        $this->database = $this->connectToIsolatedMongo('ct_governance_deferred_');
        $this->super = User::create(['fullName' => 'Synthetic ICT', 'roleId' => 0, 'isActive' => true]);
        $this->actingAs($this->super);
        foreach (['alpha', 'beta'] as $key) {
            $this->postJson('/api/v1/organizations', ['level'=>'cluster', 'name'=>'Synthetic '.$key, 'code'=>'SYN-'.$key])->assertCreated();
            $this->$key = IqaCluster::where('code', 'SYN-'.strtoupper($key))->firstOrFail();
        }
        $this->postJson('/api/v1/organizations', ['level'=>'campus', 'name'=>'Synthetic campus', 'code'=>'SYN-CAMPUS', 'campusType'=>'major', 'clusterId'=>(string)$this->alpha->getKey()])->assertCreated();
        $this->campus = Campus::firstOrFail();
        $this->postJson('/api/v1/organizations', ['level'=>'college', 'name'=>'Synthetic college', 'code'=>'SYN-COLLEGE', 'parentId'=>(string)$this->campus->getKey()])->assertCreated();
        $college = College::firstOrFail();
        $this->postJson('/api/v1/organizations', ['level'=>'unit', 'name'=>'Synthetic unit', 'code'=>'SYN-UNIT', 'parentId'=>(string)$college->getKey(), 'kind'=>'academic_department'])->assertCreated();
        $this->unit = Department::firstOrFail();
        $this->atl = $this->leader($this->alpha);
    }

    protected function tearDown(): void
    {
        if ($this->database) { $this->dropIsolatedMongo($this->database, 'ct_governance_deferred_'); }
        parent::tearDown();
    }

    private function leader(IqaCluster $cluster): User
    {
        return User::create(['fullName'=>'Synthetic ATL', 'roleId'=>1, 'isActive'=>true,
            'archiveResponsibility'=>'cluster_administrator', 'archiveCluster'=>(string)$cluster->getKey(), 'administrativeScopes'=>[]]);
    }

    private function campusUrl(): string { return '/api/v1/organizations/campus/'.$this->campus->getKey(); }

    public function test_cluster_administrative_access_follows_all_linked_campuses_and_ignores_manual_scopes(): void
    {
        $makeCampus = function (string $code, IqaCluster $cluster): array {
            $this->postJson('/api/v1/organizations', [
                'level' => 'campus', 'name' => $code, 'code' => $code, 'campusType' => 'satellite',
                'clusterId' => (string) $cluster->getKey(),
            ])->assertCreated();
            $campus = (string) Campus::where('campusKey', strtolower($code))->sole()->getKey();
            $unitCode = $code.'-OFFICE';
            $this->postJson('/api/v1/organizations', [
                'level' => 'unit', 'name' => $code.' Office', 'code' => $unitCode, 'kind' => 'office',
                'parentLevel' => 'campus', 'parentId' => $campus,
            ])->assertCreated();

            return [$campus, (string) Department::where('departmentCode', $unitCode)->sole()->getKey()];
        };

        [$second, $secondUnit] = $makeCampus('SECOND', $this->alpha);
        [$other, $otherUnit] = $makeCampus('OTHER', $this->beta);
        $manual = ['administrativeScopes' => [['level' => 'unit', 'organizationId' => $otherUnit]]];
        $this->atl->update($manual);

        $scope = app(OrganizationScope::class);
        $this->assertEqualsCanonicalizing([(string) $this->unit->getKey(), $secondUnit],
            array_map('strval', $scope->administrativeIds($this->atl)));
        $this->patchJson('/api/v1/users/'.$this->atl->getKey(), $manual)->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$this->atl->getKey().'/organizational-scopes', $manual)->assertUnprocessable();
        $this->assertSame($manual['administrativeScopes'], $this->atl->fresh()->administrativeScopes);

        $this->patchJson('/api/v1/organizations/campus/'.$second, ['clusterId' => (string) $this->beta->getKey()])->assertOk();
        $this->patchJson('/api/v1/organizations/campus/'.$other, ['clusterId' => (string) $this->alpha->getKey()])->assertOk();
        $this->assertEqualsCanonicalizing([(string) $this->unit->getKey(), $otherUnit],
            array_map('strval', $scope->administrativeIds($this->atl->fresh())));
    }

    public function test_initial_assignment_is_immediately_usable_without_fabricating_verification_or_dates(): void
    {
        $relation = IqaClusterMembership::firstOrFail();
        $this->assertSame('unverified', $relation->verificationStatus);
        $this->assertNull($relation->effectiveDate);
        $this->assertNull($relation->expirationDate);
        $this->assertNull($relation->verifiedBy);
        $this->assertNotNull($relation->createdAt);
        $this->assertSame(false, College::firstOrFail()->pilotEnabled);
        $this->unit->update(['ownershipVerified'=>false]);
        $scope = app(OrganizationScope::class);
        $this->assertTrue($scope->manages($this->atl, $this->unit->getKey()));
        $this->assertCount(1, app(AuditPlanCoverage::class)->units($this->atl));
        $this->assertCount(1, app(RoleScopeService::class)->departments($this->atl)->get());
        $this->actingAs($this->atl)->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(1, 'campuses')->assertJsonPath('governanceEnforced', false);
        $this->getJson('/api/v1/audit-plans')->assertOk()->assertJsonCount(1, 'campuses');
        $day = now()->addDay()->toDateString();
        $this->getJson('/api/v1/audit-plans/team-options?'.http_build_query(['campusId'=>(string)$this->campus->getKey(), 'unitIds'=>[(string)$this->unit->getKey()], 'scheduleStart'=>$day, 'scheduleEnd'=>$day]))
            ->assertOk()->assertJsonPath('preparerUnitIds.0', (string)$this->unit->getKey())->assertJsonPath('iqaContext.designations', []);
        $this->assertSame(5, AuditLog::count());
    }

    public function test_membership_changes_transfer_scope_immediately_preserve_history_and_allow_name_only_edits(): void
    {
        $old = IqaClusterMembership::firstOrFail();
        $old->forceFill(['verificationStatus'=>'verified', 'verifiedBy'=>(string)$this->super->getKey(), 'verifiedAt'=>now(),
            'effectiveDate'=>'2020-01-01', 'expirationDate'=>'2020-12-31', 'sourceReference'=>'Preserved synthetic source'])->save();
        $preserved = $old->fresh()->toArray();
        $betaAtl = $this->leader($this->beta);
        $this->patchJson($this->campusUrl(), ['clusterId'=>(string)$this->beta->getKey()])->assertOk();
        $this->assertFalse(app(OrganizationScope::class)->manages($this->atl, $this->unit->getKey()));
        $this->assertTrue(app(OrganizationScope::class)->manages($betaAtl, $this->unit->getKey()));
        $this->assertEquals($preserved, $old->fresh()->toArray());
        $latest = IqaClusterMembership::findOrFail($this->campus->fresh()->iqaMembershipId);
        $this->assertSame((string)$old->getKey(), $latest->supersedesId);
        $this->assertSame('unverified', $latest->verificationStatus);
        $this->assertNull($latest->effectiveDate);
        $this->patchJson($this->campusUrl(), ['name'=>'Renamed', 'clusterId'=>(string)$this->beta->getKey(), 'effectiveDate'=>'bad-date', 'justification'=>'x'])->assertOk();
        $this->patchJson($this->campusUrl(), ['name'=>'Name only'])->assertOk();
        $this->assertSame(2, IqaClusterMembership::count());
        $this->assertEquals($preserved, $old->fresh()->toArray());
        $this->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(2, 'campuses.0.iqaCluster.history');
        $this->patchJson($this->campusUrl(), ['clusterId'=>null])->assertOk();
        $this->assertFalse(app(OrganizationScope::class)->manages($betaAtl, $this->unit->getKey()));
        $this->assertSame(3, IqaClusterMembership::count());
        $this->assertSame(1, Department::count());
    }

    public function test_deferred_metadata_cannot_escalate_privileges_and_assignment_conflicts_remain_enforced(): void
    {
        $url = $this->campusUrl();
        foreach ([1,2,3] as $role) {
            $actor = User::create(['roleId'=>$role,'isActive'=>true,'fullName'=>'Synthetic ordinary account']);
            $this->actingAs($actor)->patchJson($url, ['clusterId'=>(string)$this->beta->getKey(), 'governanceEnforced'=>false])->assertForbidden();
            $this->postJson('/api/v1/organizations', ['level'=>'campus','name'=>'Denied','code'=>'DENIED'])->assertForbidden();
            $this->patchJson('/api/v1/users/'.$actor->getKey(), ['roleId'=>0])->assertForbidden();
            $this->assertSame($role, (int)$actor->fresh()->roleId);
        }
        $this->actingAs($this->super)->patchJson($url, ['clusterId'=>(string)$this->beta->getKey(),'verificationStatus'=>'verified'])->assertUnprocessable();
        $this->patchJson($url, ['clusterId'=>(string)new ObjectId()])->assertUnprocessable();
        $auditor = User::create(['roleId'=>2,'isActive'=>true,'departmentId'=>new ObjectId(),'assignedDepartmentIds'=>[$this->unit->getKey()]]);
        $eligibility = app(IqaTeamEligibility::class); $day = now()->toDateString();
        $this->assertTrue($eligibility->allows($auditor, $this->unit, $day, $day));
        $auditor->conflictDepartmentIds = [$this->unit->getKey()];
        $this->assertTrue($eligibility->allows($auditor, $this->unit, $day, $day));
        $auditor->conflictDepartmentIds=[]; $auditor->departmentId=$this->unit->getKey();
        $this->assertTrue($eligibility->allows($auditor, $this->unit, $day, $day));
        $auditor->departmentId=new ObjectId(); $auditor->assignedDepartmentIds=[];
        $this->assertTrue($eligibility->allows($auditor, $this->unit, $day, $day));
        $this->atl->isActive=false;
        $this->assertSame([], app(OrganizationScope::class)->administrativeIds($this->atl));
        $document = ArchiveDocument::create(['departmentId'=>$this->unit->getKey(), 'ownershipVerified'=>true, 'recordType'=>'file']);
        $this->assertFalse(app(QmsArchiveAccess::class)->documents($this->super)->where('_id',$document->getKey())->exists());
        $this->assertSame(1, IqaClusterMembership::count());
    }

    public function test_archiving_and_duplicates_retain_referential_guards_without_approval_requirements(): void
    {
        $this->patchJson($this->campusUrl(), ['isActive'=>false])->assertUnprocessable();
        $this->patchJson('/api/v1/organizations/cluster/'.$this->alpha->getKey(), ['isActive'=>false])->assertUnprocessable();
        $this->postJson('/api/v1/organizations', ['level'=>'cluster','name'=>'Duplicate','code'=>'SYN-alpha'])->assertUnprocessable();
        $this->postJson('/api/v1/organizations', ['level'=>'campus','name'=>'Duplicate','code'=>'SYN-CAMPUS','campusType'=>'major'])->assertUnprocessable();
        $this->postJson('/api/v1/organizations', ['level'=>'campus','name'=>'Empty campus','code'=>'EMPTY','campusType'=>'major'])->assertCreated();
        $empty = Campus::where('campusKey','empty')->firstOrFail();
        $this->patchJson('/api/v1/organizations/campus/'.$empty->getKey(), ['isActive'=>false])->assertOk();
        $this->assertFalse($empty->fresh()->isActive);
        $this->patchJson('/api/v1/organizations/campus/'.$empty->getKey(), ['isActive'=>true])->assertOk();
        $this->assertTrue($empty->fresh()->isActive);
        $this->assertSame(2, Campus::count());
        $reference = DesignationReference::create(['personId'=>(string)$this->atl->getKey(), 'clusterId'=>(string)$this->beta->getKey(), 'verificationStatus'=>'verified']);
        $this->getJson('/api/v1/organizations/cluster/'.$this->beta->getKey().'/impact')->assertOk()->assertJsonPath('data.affectedAccounts',0);
        $this->patchJson('/api/v1/organizations/cluster/'.$this->beta->getKey(), ['isActive'=>false])->assertOk();
        $this->assertNotNull($reference->fresh(), 'Archiving retains historical designation records.');
    }

    public function test_system_office_and_scoped_atl_need_no_designation_but_invalid_or_foreign_units_remain_excluded(): void
    {
        $this->postJson('/api/v1/organizations', ['level'=>'unit','name'=>'Synthetic System office','code'=>'SYSTEM-OFFICE','parentLevel'=>'university','kind'=>'system_office','clusterId'=>(string)$this->beta->getKey()])->assertCreated();
        $office=Department::where('departmentCode','SYSTEM-OFFICE')->firstOrFail();
        $betaAtl=$this->leader($this->beta);
        $scope=app(OrganizationScope::class);
        $this->assertTrue($scope->manages($betaAtl,$office->getKey()));
        $this->assertFalse($scope->manages($this->atl,$office->getKey()));
        $scoped=User::create(['roleId'=>1,'isActive'=>true,'administrativeScopes'=>[['level'=>'unit','organizationId'=>(string)$this->unit->getKey()]]]);
        $this->assertCount(1,app(AuditPlanCoverage::class)->units($scoped));
        foreach ([['collegeId'=>new ObjectId()],['campusId'=>new ObjectId()],['universityKey'=>'foreign'],['unitType'=>'legacy_unclassified']] as $invalid) {
            $copy=$this->unit->replicate();$copy->forceFill($invalid)->save();
            $this->assertFalse($scope->units()->where('_id',$copy->getKey())->exists());
        }
    }

    public function test_document_visibility_follows_current_cluster_scope_without_granting_auditors_or_ict_repository_access(): void
    {
        $document=ArchiveDocument::create(['title'=>'Synthetic scoped file', 'departmentId'=>$this->unit->getKey(),
            'ownershipVerified'=>true, 'recordType'=>'file', 'documentClass'=>'audit_working_document', 'visibility'=>'owner']);
        $unknown=ArchiveDocument::create(['title'=>'Synthetic unresolved file', 'departmentId'=>$this->unit->getKey(),
            'ownershipVerified'=>false, 'recordType'=>'file']);
        $access=app(QmsArchiveAccess::class);
        $visible=fn (User $actor) => $access->documents($actor)->where('_id',$document->getKey())->exists();
        $betaAtl=$this->leader($this->beta);
        $auditor=User::create(['roleId'=>2,'isActive'=>true,'departmentId'=>new ObjectId(),'assignedDepartmentIds'=>[$this->unit->getKey()]]);
        $this->assertTrue($visible($this->atl));
        $this->assertFalse($visible($betaAtl));
        $this->assertFalse($visible($auditor), 'Assignment eligibility alone is not a document grant.');
        $this->assertFalse($visible($this->super));
        $this->assertFalse($access->documents($this->atl)->where('_id',$unknown->getKey())->exists());
        $this->patchJson($this->campusUrl(), ['clusterId'=>(string)$this->beta->getKey()])->assertOk();
        $this->assertFalse($visible($this->atl));
        $this->assertTrue($visible($betaAtl));
        $this->assertSame((string)$this->unit->getKey(),(string)$document->fresh()->departmentId);
    }

    public function test_preserved_governance_can_be_reactivated_and_recording_does_not_modify_supporting_evidence(): void
    {
        $document=ArchiveDocument::create(['title'=>'Synthetic institutional evidence','checksum'=>'unchanged']);
        $reference=DesignationReference::create(['personId'=>(string)$this->atl->getKey(),'documentId'=>(string)$document->getKey(),'verificationStatus'=>'verified','effectiveDate'=>'2020-01-01']);
        $before=$reference->toArray();$evidence=$document->toArray();
        $this->postJson('/api/v1/designation-references', [])->assertConflict();
        $this->patchJson($this->campusUrl(), ['name'=>'Renamed without approval'])->assertOk();
        $this->assertEquals($before,$reference->fresh()->toArray());
        $this->assertEquals($evidence,$document->fresh()->toArray());
        config(['organization.institutionalGovernanceEnabled'=>true]);
        $this->assertCount(0,app(AuditPlanCoverage::class)->units($this->atl));
        $this->patchJson($this->campusUrl(), ['clusterId'=>(string)$this->beta->getKey()])->assertConflict()->assertJsonStructure(['membershipImpact'=>['reviewToken']]);
        $this->assertSame(1,IqaClusterMembership::count());
    }
}
