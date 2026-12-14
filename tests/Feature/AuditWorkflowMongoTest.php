<?php

namespace Tests\Feature;

use App\Models\{Audit, Campus, College, ComplianceCheck, Department, IqaCluster, IqaClusterMembership, Role, User};
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class AuditWorkflowMongoTest extends TestCase
{
    use \Tests\Support\AuthorizesAuditPlan;
    use \Tests\Support\UsesIsolatedMongo;

    private ?string $testDatabase = null;
    private ?string $testStorage = null;

    public function test_legacy_and_returned_findings_accept_evidence_and_reject_reused_keys(): void
    {
        [, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Evidence Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        foreach (['In Progress', 'returned_for_revision', 'Returned for Revision'] as $status) {
            $check = \App\Models\ComplianceCheck::create(['departmentId' => $audit->departmentId, 'auditorId' => $auditor->getKey(),
                'auditeeId' => $person->getKey(), 'result' => 'non_compliant', 'correctiveStatus' => $status, 'checkCode' => 'REVIEW-FIX']);
            $data = ['submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'digital-reference', 'notes' => 'Evidence ready'];
            $url = '/auditee/finding-details/'.$check->getKey().'/response';
            $this->actingAs($person)->postJson($url, $data)->assertOk();
            $this->assertCount(1, $check->fresh()->evidenceResponses);
            $this->postJson($url, $data)->assertOk();
            $this->assertCount(1, $check->fresh()->evidenceResponses);
            $this->postJson($url, array_replace($data, ['notes' => 'Different submission']))->assertConflict();
            $this->assertCount(1, $check->fresh()->evidenceResponses);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDatabase = $this->connectToIsolatedMongo('complitrack_audit_test_');
        $this->withoutVite();
        Role::create(['roleId' => 2, 'permissions' => ['cars.verify']]);
        DB::connection('mongodb')->getMongoDB()->selectCollection('audits')->createIndex(['assignmentKey' => 1], ['unique' => true, 'sparse' => true]);
        DB::connection('mongodb')->getMongoDB()->selectCollection('notifications')->createIndex(['dedupeKey' => 1], ['unique' => true, 'sparse' => true]);
        $this->testStorage = storage_path('framework/testing/auditee-'.bin2hex(random_bytes(6)));
        \Illuminate\Support\Facades\File::ensureDirectoryExists($this->testStorage);
        config(['filesystems.disks.local.root' => $this->testStorage, 'services.complitrack.encryption_key' => base64_encode(str_repeat('t', 32))]);
    }

    protected function tearDown(): void
    {
        if ($this->testDatabase !== null) {
            $this->dropIsolatedMongo($this->testDatabase, 'complitrack_audit_test_');
        }
        if ($this->testStorage && is_dir($this->testStorage)) {
            $resolved = realpath($this->testStorage);
            $allowed = realpath(storage_path('framework/testing'));
            if ($resolved && $allowed && str_starts_with($resolved, $allowed.DIRECTORY_SEPARATOR)) {
                \Illuminate\Support\Facades\File::deleteDirectory($resolved);
            }
        }
        parent::tearDown();
    }

    public function test_historical_assignment_still_opens_only_for_its_independent_assigned_auditor(): void
    {
        [$admin,$auditor,$audit]=$this->fixture();
        $this->actingAs($admin)->get('/audits')->assertRedirect('/audit-plans');
        $this->actingAs($auditor)->get('/audits')->assertOk()->assertSee('Workflow test');
        $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee('Audit Workspace');
        foreach (['ready','submitted','returned','accepted'] as $state) {
            $audit->update(['status'=>$state]); $this->get('/audits')->assertOk()->assertSee('Workflow test');
        }
        $audit->update(['status'=>'revoked']);
        $this->actingAs($auditor)->get('/audits/'.$audit->getKey())->assertNotFound();
        $this->get('/audits/not-an-id')->assertRedirect()->assertSessionHasErrors();
    }


    public function test_mobile_evidence_and_car_release_preserve_original_decision(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $owner = User::create(['fullName' => 'Responsible auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $item = (string) \Illuminate\Support\Str::uuid();
        $audit->update(['items' => [['id' => $item, 'question' => 'Is it signed?', 'criteria' => 'Manual', 'evidence' => []]]]);
        $url = '/api/v1/auditor/audits/'.$audit->getKey();
        $this->actingAs($auditor)->getJson($url)->assertOk()->assertJsonPath('data.items.0.reviewed', false)
            ->assertJsonPath('data.items.0.owners.0.id', (string) $owner->getKey());
        $filesUrl = $url.'/items/'.$item.'/auditee-evidence';
        $this->getJson($filesUrl)->assertOk()->assertJsonPath('data.files', []);
        $this->getJson($filesUrl.'?knownVersion=1')->assertOk()->assertJsonPath('data.unchanged', true);
        $this->getJson($filesUrl.'?knownVersion=2')->assertOk()->assertJsonPath('data.files', []);
        $this->getJson($url.'/items/missing/auditee-evidence?knownVersion=1')->assertNotFound();
        $evaluation = ['action' => 'evaluate', 'item' => 0, 'result' => 'N', 'remarks' => 'Missing signatures',
            'finding' => 'Two approvals missing', 'shareEvaluation' => true, 'evaluationAuditeeId' => (string) $owner->getKey(),
            'carPart1' => ['auditDate' => '2026-11-06', 'scope' => 'Register', 'criterion' => 'Manual',
                'evidence' => 'Rows 1 and 2', 'proposedClassification' => 'minor']];
        $this->postJson($url, $evaluation + ['version' => 1])->assertUnprocessable();
        $this->postJson($url, ['action' => 'evidence', 'version' => 1, 'item' => 0, 'method' => 'physical-original',
            'signature' => 'missing-incomplete', 'notes' => 'Viewed register'])->assertOk();
        $this->postJson($url, $evaluation + ['version' => 2])->assertOk();
        $car = ComplianceCheck::firstOrFail();
        $this->getJson($url)->assertOk()->assertJsonPath('data.canSubmit', false)->assertJsonPath('data.hasPendingCar', true);
        $this->postJson($url, ['action' => 'submit', 'version' => 3])->assertUnprocessable()->assertJsonValidationErrors('car');
        $release = '/api/v1/auditor/cars/'.$car->getKey().'/release';
        $this->postJson($release, ['version' => 1])->assertConflict();
        $this->actingAs($admin)->postJson('/api/v1/admin/cars/'.$car->getKey().'/issue-part-1',
            ['version' => 1, 'classification' => 'major', 'dueDate' => now()->addWeek()->toDateString()])->assertOk();
        $this->assertSame('proposed', $car->fresh()->correctiveStatus);
        $this->actingAs($auditor)->getJson('/api/v1/compliance-checks?correctiveActions=1')->assertOk()->assertJsonPath('data.0.releasePending', true);
        $this->postJson($release, ['version' => 2])->assertOk();
        $this->postJson($release, ['version' => 2])->assertConflict();
        $this->assertSame('open', $car->fresh()->correctiveStatus);
        $this->getJson($url)->assertOk()->assertJsonPath('data.canSubmit', false);
        $this->postJson($url, ['action' => 'submit', 'version' => 3])->assertUnprocessable()->assertJsonValidationErrors('car');
        $car->refresh()->forceFill(['correctiveStatus' => 'officially_closed', 'verificationHistory' => [['result' => 'pass']],
            'officialClosure' => ['approvalReference' => 'TEST']])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.result', 'N')->assertJsonPath('data.items.0.car.resolved', true)->assertJsonPath('data.hasPendingCar', false)->assertJsonPath('data.canSubmit', true);
    }

    private function fixture(): array
    {
        $department = Department::create(['ownershipVerified' => true, 'departmentName' => 'Test IT', 'collegeName' => 'CET', 'isActive' => true]);
        $id = new ObjectId((string) $department->getKey());
        $admin = User::create(['fullName' => 'Reviewer', 'roleId' => 1, 'isActive' => true, 'departmentId' => $id]);
        $auditor = User::create(['fullName' => 'Auditor', 'roleId' => 2, 'isActive' => true, 'departmentId' => $id, 'assignedDepartmentIds' => [$id]]);
        $this->actingAs($auditor)->get('/audits')->assertOk()->assertSee('No Assigned Audits Yet');
        $planId = $this->authorizedPlan($admin, $auditor, $department, 'Process', 'Requirement');
        $data = ['planId' => $planId, 'independenceConfirmed' => '1', 'independenceNotes' => 'No own work or declared conflict', 'title' => 'Workflow test', 'scope' => 'Process', 'criteria' => 'Requirement', 'schedule' => '2026-11-06',
            'departmentId' => (string) $id, 'auditorId' => (string) $auditor->getKey()];
        // Existing historical record, not a second application creation workflow.
        $plan = \App\Models\ArchiveDocument::findOrFail($planId);
        Audit::create($data + ['auditCode'=>'SYN-HISTORICAL-WORKFLOW', 'reviewerId'=>$admin->getKey(),
            'departmentName'=>$department->departmentName, 'planTitle'=>$plan->title,
            'planAuthorizationSnapshot'=>$plan->assignmentAuthorization, 'status'=>'draft', 'version'=>1,
            'items'=>[], 'interviews'=>[], 'history'=>[['action'=>'assigned','actor'=>(string)$admin->getKey(),'at'=>now()->toIso8601String()]]]);
        $historical = Audit::firstOrFail();
        // Historical assignment notifications remain present and deduplicated after consolidation.
        app(\App\Services\NotificationDispatchService::class)->persist($auditor->getKey(),
            'audit:'.$historical->getKey().':assigned', 'audit_assigned', 'Historical audit assigned', $historical->auditCode);
        $admin->forceFill(['administrativeScopes'=>[['level'=>'unit','organizationId'=>(string)$id]]])->save();
        $this->actingAs($admin);
        $this->assertSame(1, Audit::count());
        return [$admin, $auditor, Audit::firstOrFail()];
    }

    private function saveAction(Audit $audit, string $action, array $data = [])
    {
        return $this->post('/audits/'.$audit->getKey(), ['action' => $action, 'version' => $audit->fresh()->version] + $data);
    }

    public function test_registered_atl_sees_and_reviews_cluster_cars_without_archive_college_grants(): void
    {
        config(['organization.institutionalGovernanceEnabled' => true]);
        $admin = User::create(['roleId' => 1, 'isActive' => true, 'fullName' => 'Cluster reviewer']);
        $cars = [];
        $clusters = [];
        $day = now(config('system.timezone', 'Asia/Manila'));
        foreach (['LOCAL', 'FOREIGN'] as $code) {
            $cluster = IqaCluster::create(['code' => $code, 'name' => $code.' cluster', 'isActive' => true]);
            $campus = Campus::create(['campusName' => $code.' campus', 'isActive' => true]);
            $college = College::create(['collegeName' => $code.' college', 'campusId' => $campus->getKey(),
                'isActive' => true, 'pilotEnabled' => true]);
            $unit = Department::create(['departmentName' => $code.' department', 'collegeId' => $college->getKey(),
                'campusId' => $campus->getKey(), 'unitType' => 'academic_department', 'isActive' => true, 'ownershipVerified' => true]);
            IqaClusterMembership::create(['subjectLevel' => 'campus', 'subjectId' => (string) $campus->getKey(),
                'clusterId' => (string) $cluster->getKey(), 'clusterName' => $cluster->name,
                'effectiveDate' => $day->copy()->subDay()->toDateString(), 'verificationStatus' => 'verified',
                'verifiedBy' => (string) new ObjectId(), 'verifiedAt' => $day->copy()->subDay()->toIso8601String()]);
            $owner = User::create(['fullName' => $code.' owner', 'roleId' => 3, 'isActive' => true, 'departmentId' => $unit->getKey()]);
            $cars[$code] = (new ComplianceCheck(['departmentId' => $unit->getKey(), 'auditeeId' => $owner->getKey(),
                'checkCode' => 'CAR-SYN-'.$code, 'result' => 'non_compliant', 'correctiveStatus' => 'closure_recommended']))
                ->forceFill(['atlReviewerId' => (string) $admin->getKey(), 'workflowVersion' => 2, 'recordVersion' => 1,
                    'issuedAt' => $day->copy()->subDay(), 'planReview' => ['decision' => 'approved'],
                    'verificationHistory' => [['id' => 'passing-verification', 'result' => 'pass', 'remarks' => 'Corrective action effectiveness verified.',
                        'verifiedAt' => $day->toIso8601String()]]]);
            $cars[$code]->save();
            $clusters[$code] = $cluster;
        }
        $local = $cars['LOCAL'];
        $foreign = $cars['FOREIGN'];
        $admin->forceFill(['archiveResponsibility' => 'cluster_administrator',
            'archiveCluster' => (string) $clusters['LOCAL']->getKey(), 'archiveCollegeIds' => []])->save();
        $open = ComplianceCheck::create(['departmentId' => $local->departmentId, 'result' => 'non_compliant',
            'correctiveStatus' => 'open', 'checkCode' => 'CAR-SYN-OPEN']);

        $path = '/admin/compliance-records';
        $register = $path.'?monitor=1';
        $closureDetail = $register.'&status=closure_review&car='.$local->getKey().'&carTab=verification';
        $this->actingAs($admin)->get('/audits?view=reviews')->assertOk()->assertSee($local->checkCode)->assertDontSee($foreign->checkCode);
        $this->get($register)->assertOk()->assertSee($local->checkCode)->assertSee($open->checkCode)->assertDontSee($foreign->checkCode);
        $this->get($register.'&status=closure_review')->assertOk()->assertSee($local->checkCode)
            ->assertSee('View details')->assertSee(e($closureDetail).'#car-history', false)->assertDontSee($open->checkCode)->assertDontSee($foreign->checkCode);
        $this->get($register.'&export=log')->assertOk()->assertSee($local->checkCode)->assertDontSee($foreign->checkCode);
        $this->get($register.'&car='.$foreign->getKey().'&history=1')->assertNotFound();
        $this->get($closureDetail.'&history=1')->assertOk()->assertSee('data-car-tab="verification" aria-selected="true"', false)
            ->assertSee('Corrective action effectiveness verified.')->assertSee('Record ATL concurrence');

        $mobile = '/api/v1/admin/cars';
        $this->getJson($mobile.'/export?status=closure_review')->assertOk()
            ->assertJsonCount(1, 'data.rows')->assertJsonCount(14, 'data.headings')
            ->assertJsonPath('data.rows.0.0', $local->checkCode);
        $this->getJson($mobile.'/'.$local->getKey())->assertOk()
            ->assertJsonPath('data.canConcur', true)->assertJsonPath('data.recordVersion', 1);
        $concurrence = ['version' => 1, 'decision' => 'concur', 'remarks' => 'The evidence supports official closure.'];
        $this->postJson($mobile.'/'.$foreign->getKey().'/concurrence', $concurrence)->assertNotFound();
        $this->postJson($mobile.'/'.$local->getKey().'/concurrence', $concurrence)->assertOk();
        $closure = ['version' => 2, 'approvalReference' => 'Signed CAR approval 2026-01', 'closedDate' => $day->toDateString(),
            'remarks' => 'The signed closure approval confirms that the action was effective.'];
        $this->get($closureDetail.'&history=1')->assertOk()->assertSee('Record official closure');
        $this->postJson($mobile.'/'.$local->getKey().'/closure', $closure)->assertOk();
        $this->assertSame('officially_closed', $local->fresh()->correctiveStatus);
        $this->get($register.'&status=closure_review')->assertOk()->assertDontSee($local->checkCode);

        $owner = User::findOrFail($local->auditeeId);
        $auditor = User::create(['roleId' => 2, 'isActive' => true, 'fullName' => 'Assigned verifier']);
        Audit::create(['auditCode' => 'LEGACY-VERIFIER-SCOPE', 'departmentId' => $local->departmentId,
            'auditorId' => $auditor->getKey(), 'reviewerId' => $admin->getKey(), 'status' => 'accepted']);
        $open->update(['auditeeId' => $owner->getKey(), 'auditorId' => $auditor->getKey()]);
        $legacyKey = $open->getKey();
        $legacyDetails = '/auditee/finding-details/'.$legacyKey;
        $this->actingAs($owner)->postJson($legacyDetails.'/response', ['method' => 'physical-original',
            'availability' => 'available', 'notes' => 'The corrected register is available for inspection.',
            'submissionKey' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->postJson($legacyDetails.'/corrective-action', ['version' => 0, 'action' => 'submit',
            'rootCause' => 'The register had no designated owner.', 'correction' => 'Updated the missing entries.',
            'correctiveAction' => 'Assigned ownership and introduced a review.', 'implementation' => 'The register owner completed the review.',
            'targetDate' => $day->toDateString()])->assertOk();
        $this->actingAs($auditor)->getJson('/api/v1/compliance-checks/'.$legacyKey.'?correctiveActions=1')->assertOk()
            ->assertJsonPath('data.canVerify', true);
        $this->postJson('/api/v1/compliance-checks/'.$legacyKey.'/verification', ['version' => 1, 'result' => 'pass',
            'method' => 'physical-original', 'remarks' => 'The completed register and its review were inspected.'])->assertOk();
        $unassigned = User::create(['roleId' => 1, 'isActive' => true, 'fullName' => 'Other administrator',
            'administrativeScopes' => [['level' => 'unit', 'organizationId' => (string) $local->departmentId]]]);
        $this->actingAs($unassigned)->postJson($path.'/'.$legacyKey.'/concurrence', array_replace($concurrence, ['version' => 2]))->assertForbidden();
        $this->actingAs($admin)->postJson($path.'/'.$legacyKey.'/concurrence', array_replace($concurrence, ['version' => 2]))->assertOk();
        $this->assertSame((string) $admin->getKey(), (string) $open->fresh()->atlReviewerId);
        $this->postJson($path.'/'.$legacyKey.'/closure', array_replace($closure, ['version' => 3]))->assertOk();
        $this->assertSame('officially_closed', $open->fresh()->correctiveStatus);

        $clusters['LOCAL']->update(['isActive' => false]);
        $this->get($register)->assertOk()->assertDontSee($local->checkCode)->assertDontSee($open->checkCode);
    }

    public function test_workspace_evaluation_shares_results_and_runs_corrective_action_resubmission(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $owner = User::create(['fullName' => 'Responsible auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $other = User::create(['fullName' => 'Other auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $itemId = (string) \Illuminate\Support\Str::uuid();
        $requestId = (string) \Illuminate\Support\Str::uuid();
        $audit->update(['status' => 'ready', 'items' => [
            ['id' => $itemId, 'question' => 'Are approvals recorded?', 'criteria' => 'Approval control',
                'evidence' => [['method' => 'interview-process', 'notes' => 'Reviewed the approval process']]],
            ['id' => (string) \Illuminate\Support\Str::uuid(), 'question' => 'Is the register available?',
                'evidence' => [['method' => 'interview-process', 'notes' => 'Confirmed availability']]],
        ], 'evidenceRequests' => [[
            'id' => $requestId, 'itemId' => $itemId, 'auditeeId' => (string) $owner->getKey(), 'status' => 'reviewed',
            'description' => 'Provide the approval register.',
            'responses' => [['method' => 'interview-process', 'reference' => 'Approval register interview', 'notes' => 'Reviewed together with the auditor.',
                'review' => ['decision' => 'reviewed', 'feedback' => 'Register reviewed.',
                    'author' => (string) $auditor->getKey(), 'at' => now()->toIso8601String()]]],
        ]]]);
        $part1 = ['auditDate' => '2026-11-06', 'scope' => 'Approval controls for the department register',
            'criterion' => 'DPM-04 section 3.2', 'evidence' => 'Entries 11 and 12 had no approving signature.', 'proposedClassification' => 'minor'];
        $evaluation = ['item' => 0, 'result' => 'N', 'remarks' => 'Approvals missing from the register.',
            'finding' => 'Two approvals were not recorded.', 'shareEvaluation' => '1', 'evaluationAuditeeId' => (string) $owner->getKey(),
            'carPart1' => $part1];

        $workspaceUrl = '/audits/'.$audit->getKey();
        $this->actingAs($auditor)->get('/audits?status=in_progress')->assertOk()
            ->assertSee('Continue Audit')->assertSee($workspaceUrl.'#checklist', false);
        $this->get($workspaceUrl)->assertOk()->assertSee('name="shareEvaluation" value="1"', false)
            ->assertSee('CAR Part 1 — Nonconformity')->assertSee('name="carPart1[evidence]"', false);
        $this->saveAction($audit, 'evaluate', array_replace($evaluation, ['evaluationAuditeeId' => (string) $other->getKey()]))
            ->assertSessionHasErrors('evaluationAuditeeId');
        $this->saveAction($audit, 'evaluate', array_replace_recursive($evaluation, ['carPart1' => ['evidence' => '']]))
            ->assertSessionHasErrors('carPart1.evidence');
        $this->assertSame(0, \App\Models\ComplianceCheck::count());
        $this->saveAction($audit, 'evaluate', $evaluation)->assertRedirect()->assertSessionHasNoErrors();
        $car = \App\Models\ComplianceCheck::where('sourceItemId', $itemId)->firstOrFail();
        $this->assertSame('proposed', $car->correctiveStatus);
        $this->assertNull($car->issuedAt);
        $this->assertNull($car->dueDate);
        $this->assertArrayNotHasKey('carNo', $car->carLog);
        $this->assertSame('ready', $audit->fresh()->status);
        $this->assertSame((string) $owner->getKey(), (string) $car->auditeeId);
        $this->assertSame($part1 + ['auditorName' => $auditor->fullName, 'auditeeName' => $owner->fullName], $car->carPart1);
        $this->assertSame($part1['criterion'], $car->referenceStandard);
        $this->saveAction($audit, 'evaluate', $evaluation)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\ComplianceCheck::count());
        $this->assertSame(0, \App\Models\Notification::where('type', 'audit_evaluation_shared')->count());
        $this->getJson('/api/v1/compliance-checks?correctiveActions=1')->assertOk()->assertJsonFragment(['checkCode' => $car->checkCode]);
        $this->getJson('/api/v1/compliance-checks/'.$car->getKey().'?correctiveActions=1')->assertOk()
            ->assertJsonPath('data.carPart1.evidence', $part1['evidence']);
        $this->saveAction($audit, 'evaluate', array_replace($evaluation, ['item' => 1, 'result' => 'O',
            'remarks' => 'Consider indexing the register.', 'finding' => null]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\ComplianceCheck::count());
        $this->assertArrayNotHasKey('carPart1', $audit->fresh()->items[1]);

        $detail = '/auditee/finding-details/'.$car->getKey();
        $monitor = '/admin/compliance-records';
        $issue = $monitor.'/'.$car->getKey().'/issue-part-1';
        $issueData = ['version' => $car->fresh()->recordVersion, 'classification' => 'major',
            'dueDate' => now(config('system.timezone', 'Asia/Manila'))->addWeek()->toDateString()];
        $this->postJson($issue, $issueData)->assertForbidden();
        $this->actingAs($owner)->get('/auditee/my-findings')->assertOk()->assertDontSee('Two approvals were not recorded.')
            ->assertSee('Consider indexing the register.');
        $this->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
        $this->postJson($issue, $issueData)->assertForbidden();
        $this->actingAs($admin)->get($monitor.'?monitor=1&car='.$car->getKey().'&history=1')->assertOk()
            ->assertSee($part1['evidence'])->assertSee('Pending ATL Approval')->assertSee('Issue CAR');
        $this->postJson($issue, array_replace($issueData, ['dueDate' => now()->subDays(2)->toDateString()]))->assertUnprocessable()
            ->assertJsonValidationErrors('dueDate');
        $this->postJson($issue, array_replace($issueData, ['version' => $issueData['version'] + 1]))->assertConflict();
        $this->postJson('/api/v1/admin/cars/'.$car->getKey().'/issue-part-1', $issueData)->assertOk();
        $this->postJson($issue, $issueData)->assertConflict();
        $car->refresh();
        $this->assertSame('open', $car->correctiveStatus);
        $this->assertSame('major', $car->carPart1['finalClassification']);
        $this->assertSame($car->checkCode, $car->carLog['carNo']);
        $this->assertSame((string) $admin->getKey(), (string) $car->issuedByUserId);
        $this->assertSame($issueData['dueDate'], $car->dueDate->copy()->timezone(config('system.timezone', 'Asia/Manila'))->toDateString());
        $this->actingAs($other)->postJson($detail.'/acknowledge-part-1', ['version' => $car->recordVersion])->assertNotFound();
        $this->actingAs($owner)->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('Acknowledge Part 1')->assertSee('Major NC')->assertDontSee('name="rootCause"', false);
        $this->postJson($detail.'/corrective-action', ['version' => $car->recordVersion, 'action' => 'draft'])->assertConflict();
        $this->postJson($detail.'/acknowledge-part-1', ['version' => $car->recordVersion - 1])->assertConflict();
        $this->postJson($detail.'/acknowledge-part-1', ['version' => $car->recordVersion])->assertOk();
        $this->postJson($detail.'/acknowledge-part-1', ['version' => $car->recordVersion])->assertConflict();
        $car->refresh();
        $this->assertSame('in_progress', $car->correctiveStatus);
        $notice = \App\Models\Notification::where('type', 'car_acknowledged')->sole();
        $this->assertSame((string) $auditor->getKey(), (string) $notice->recipientUserId);
        $this->assertSame((string) $car->getKey(), (string) $notice->relatedCheckId);
        $this->assertNotNull($car->acknowledgedAt);
        $this->assertSame((string) $owner->getKey(), (string) $car->acknowledgedByUserId);
        $acknowledgedVersion = $car->recordVersion;
        $this->actingAs($other)->get('/auditee/my-findings')->assertOk()->assertDontSee($car->checkCode)->assertDontSee('Consider indexing the register.');
        $this->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
        $this->actingAs($owner)->get('/auditee/my-findings')->assertOk()->assertSee('Two approvals were not recorded.')
            ->assertSee('Consider indexing the register.')->assertSee($car->checkCode)
            ->assertViewHas('summary', fn ($summary) => $summary === ['total' => 2, 'nonconformities' => 1, 'openCars' => 1]);
        $this->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Two approvals were not recorded.')
            ->assertSee('Nov 6, 2026')->assertSee($part1['scope'])->assertSee($part1['criterion'])->assertSee($part1['evidence'])
            ->assertSee('Root Cause Analysis (RCA)')->assertSee('Correction / Containment Action')->assertSee('Corrective Action Plan')
            ->assertSee('Submit plan for approval')->assertDontSee('Attach implementation evidence')
            ->assertSee('Reviewed checklist evidence')->assertSee('Approval register interview')->assertSee('Reviewed together with the auditor.')
            ->assertDontSee('Register reviewed.')->assertDontSee('Confirmed availability')->assertDontSee('No accessible files are linked to this result.');
        $plan = ['action' => 'submit_plan', 'rootCause' => 'Ownership was unclear.', 'correction' => 'Recorded the missing approvals.',
            'correctiveAction' => 'Assign an approval owner.',
            'targetDate' => now()->addDays(7)->toDateString()];
        $planUrl = $detail.'/corrective-action';
        $reviewPlan = '/auditor/corrective-actions/'.$car->getKey().'/plan-review';
        $evidence = ['submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'physical-original',
            'availability' => 'available', 'notes' => 'The revised register with both signatures is available.'];
        $this->postJson($detail.'/response', $evidence)->assertForbidden();
        $this->postJson($planUrl, ['action' => 'submit', 'version' => $acknowledgedVersion, 'implementation' => 'Updated the approval register.'])->assertConflict();
        $this->from('/auditee/my-findings?result=non_compliant')->post($planUrl, [
            'action' => 'draft', 'version' => $acknowledgedVersion, 'rootCause' => $plan['rootCause'],
        ])->assertRedirect('/auditee/my-findings?result=non_compliant&detail='.$car->getKey().'#corrective');
        $this->assertSame('in_progress', $car->fresh()->correctiveStatus);
        $this->assertSame($plan['rootCause'], $car->fresh()->part2['rootCause']);
        $this->assertSame(0, \App\Models\Notification::where('type', 'corrective_evidence_submitted')->count());
        $auditReviews = '/audits?view=reviews';
        $carMonitor = '/admin/compliance-records?monitor=1&car='.$car->getKey();
        $this->actingAs($admin)->get($auditReviews)->assertOk()->assertDontSee('Submitted CAR Plans')->assertDontSee('No active CAR plans')->assertDontSee($car->checkCode);
        $this->actingAs($owner)->postJson($planUrl, array_replace($plan, ['version' => $acknowledgedVersion + 1, 'correction' => '', 'correctiveAction' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors(['correction', 'correctiveAction']);
        $this->postJson($planUrl, $plan + ['version' => $acknowledgedVersion + 1])->assertOk();
        $this->actingAs($admin)->get($auditReviews)->assertOk()->assertSee($car->checkCode)->assertSee('Awaiting plan approval')
            ->assertSee(e($carMonitor).'#car-history', false);
        $this->get($carMonitor.'&history=1')->assertOk()->assertSee('Submitted CAR Part 2')->assertSee($plan['rootCause'])
            ->assertSee($plan['correctiveAction']);
        $outsideScope = User::create(['fullName' => 'Administrator outside scope', 'roleId' => 1, 'isActive' => true,
            'departmentId' => $audit->departmentId, 'administrativeScopes' => []]);
        $this->actingAs($outsideScope)->get($auditReviews)->assertOk()->assertDontSee($car->checkCode);
        $this->get($carMonitor)->assertNotFound();
        $this->actingAs($owner);
        $this->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee($plan['correction'])->assertSee($plan['correctiveAction'])->assertSee('Awaiting action plan approval')
            ->assertDontSee('name="rootCause"', false);
        $this->postJson($detail.'/response', $evidence)->assertForbidden();
        $this->postJson($reviewPlan, ['version' => $acknowledgedVersion + 2, 'decision' => 'approve'])->assertForbidden();

        $verify = '/api/v1/compliance-checks/'.$car->getKey().'/verification';
        $this->actingAs($auditor)->getJson('/api/v1/compliance-checks/'.$car->getKey().'?correctiveActions=1')->assertOk()
            ->assertJsonPath('data.part2.rootCause', $plan['rootCause'])->assertJsonPath('data.part2.correction', $plan['correction'])
            ->assertJsonPath('data.part2.correctiveAction', $plan['correctiveAction'])->assertJsonPath('data.canReviewPlan', true);
        $this->postJson($reviewPlan, ['version' => $acknowledgedVersion + 2, 'decision' => 'return', 'remarks' => 'Specify the new approval control.'])->assertOk();
        $this->actingAs($owner)->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Specify the new approval control.');
        $this->postJson($planUrl, array_replace($plan, ['version' => $acknowledgedVersion + 3, 'correctiveAction' => 'Assign an owner and require a signature on each entry.']))->assertOk();
        $this->actingAs($auditor)->postJson($reviewPlan, ['version' => $acknowledgedVersion + 4, 'decision' => 'approve'])->assertOk();
        $this->assertSame('approved', $car->fresh()->planReview['decision']);
        $completion = ['action' => 'submit', 'implementation' => 'Revised the approval register.'];
        $this->actingAs($owner)->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('Attach implementation evidence')->assertSee('Request verification');
        $this->postJson($planUrl, $completion + ['version' => $acknowledgedVersion + 5])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $proof = $this->post('/api/v1/documents/upload', [
            'purpose' => 'qms', 'unitId' => (string) $audit->departmentId, 'checkId' => (string) $car->getKey(),
            'recordType' => 'file', 'title' => 'Revised approvals register', 'visibility' => 'owner',
            'copyAuthorized' => '1', 'description' => 'Shows the approval control and the signed entries.',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('register.pdf', "%PDF-1.4\nApproval register"),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data._id');
        $this->assertSame([$proof], array_map('strval', $car->fresh()->linkedArchiveIds));
        $this->postJson($planUrl, $completion + ['version' => $acknowledgedVersion + 5, 'rootCause' => 'Attempted change to approved plan.'])->assertOk();
        $this->assertSame($plan['rootCause'], $car->fresh()->part2['rootCause']);
        $this->assertSame('awaiting_verification', $car->fresh()->correctiveStatus);
        $this->actingAs($admin)->get($auditReviews)->assertOk()->assertSee($car->checkCode)->assertSee('Awaiting Verification');
        $this->actingAs($auditor)->postJson($verify, ['version' => $acknowledgedVersion + 6, 'result' => 'fail', 'method' => 'documentary',
            'remarks' => 'The evidence does not cover both approvals.', 'additionalAction' => 'Provide both signed approvals.'])->assertOk();
        $this->assertSame('returned_for_revision', $car->fresh()->correctiveStatus);
        $this->actingAs($owner)->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Provide both signed approvals.');
        $this->postJson($detail.'/response', $evidence)->assertOk();
        $this->postJson($planUrl, $completion + ['version' => $acknowledgedVersion + 7])->assertOk();
        $this->actingAs($auditor)->postJson($verify, ['version' => $acknowledgedVersion + 8, 'result' => 'pass', 'method' => 'documentary',
            'remarks' => 'Both signed approvals were verified.'])->assertOk();
        $this->assertSame('closure_recommended', $car->fresh()->correctiveStatus);

        $this->saveAction($audit, 'evaluate', array_replace($evaluation, ['result' => 'C', 'remarks' => 'The approval process now complies.']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($owner)->get('/auditee/my-findings?result=compliant&search='.$car->checkCode)
            ->assertOk()->assertSee('The approval process now complies.')->assertSee($car->checkCode)
            ->assertViewHas('summary', fn ($summary) => $summary === ['total' => 2, 'nonconformities' => 0, 'openCars' => 1]);
        $this->actingAs($auditor);
        $this->saveAction($audit, 'evaluate', $evaluation)->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'submit')->assertRedirect()->assertSessionHasErrors('car');
        $this->actingAs($admin);
        $this->assertSame('closure_recommended', $car->fresh()->correctiveStatus);

        $closedDate = now(config('system.timezone', 'Asia/Manila'));
        $closure = ['version' => $acknowledgedVersion + 9, 'closedDate' => $closedDate->toDateString(),
            'approvalReference' => 'Signed close-out record IQA-42', 'remarks' => 'The effectiveness review and ATL concurrence were recorded.'];
        $monitor = '/admin/compliance-records';
        $closeUrl = $monitor.'/'.$car->getKey().'/closure';
        $verificationUrl = $monitor.'?monitor=1&car='.$car->getKey().'&carTab=verification';
        $this->postJson($closeUrl, $closure)->assertConflict();
        $otherAtl = User::create(['fullName' => 'Other scoped ATL', 'roleId' => 1, 'isActive' => true,
            'departmentId' => $audit->departmentId, 'administrativeScopes' => $admin->administrativeScopes]);
        $concurrence = [
            'version' => $acknowledgedVersion + 9, 'decision' => 'concur', 'remarks' => 'The work addressed the root cause and the evidence supports closure.',
        ];
        $this->actingAs($otherAtl)->postJson($monitor.'/'.$car->getKey().'/concurrence', $concurrence)->assertForbidden();
        $this->actingAs($admin)->post($monitor.'/'.$car->getKey().'/concurrence', $concurrence)
            ->assertRedirect($verificationUrl.'#car-history');
        $this->assertNull($car->fresh()->closedAt);
        $closure['version'] = $acknowledgedVersion + 10;
        $historyUrl = $verificationUrl.'&history=1';
        $this->actingAs($otherAtl)->get($historyUrl)->assertOk()->assertDontSee('Record official closure');
        $this->postJson($closeUrl, $closure)->assertForbidden();
        $superAdmin = User::create(['fullName' => 'Permission administrator', 'roleId' => 0, 'isActive' => true]);
        $this->actingAs($superAdmin)->get('/super-admin/roles')->assertOk()->assertDontSee('Official CAR closure');
        $this->patch('/super-admin/roles/1/car-closure', ['enabled' => '1'])->assertNotFound();
        $this->postJson($closeUrl, $closure)->assertForbidden();
        $this->actingAs($owner)->postJson($closeUrl, $closure)->assertForbidden();
        $this->actingAs($auditor)->getJson('/api/v1/compliance-checks/'.$car->getKey().'?correctiveActions=1')
            ->assertOk()->assertJsonPath('data.canRecordClosure', false);
        $this->get('/auditor/corrective-actions')->assertOk()->assertDontSee('Record official closure');
        $this->postJson($closeUrl, $closure)->assertForbidden();
        $this->postJson('/auditor/corrective-actions/'.$car->getKey().'/closure', $closure)->assertNotFound();
        $this->actingAs($admin)->get($historyUrl)->assertOk()->assertSee('Record official closure')->assertSee('Both signed approvals were verified.');
        $this->postJson($closeUrl, array_replace($closure, ['version' => $acknowledgedVersion + 9]))->assertConflict();
        $this->postJson($closeUrl, array_replace($closure, ['closedDate' => $closedDate->copy()->subDay()->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors('closedDate');
        $this->postJson($closeUrl, $closure)->assertOk()->assertJsonPath('data.correctiveStatus', 'officially_closed')
            ->assertJsonMissingPath('data.officialClosure');
        $car->refresh();
        $this->assertSame($closure['approvalReference'], $car->officialClosure['approvalReference']);
        $this->assertSame((string) $admin->getKey(), $car->officialClosure['recordedBy']);
        $this->assertSame($car->verificationHistory[1]['id'], $car->officialClosure['verificationId']);
        $this->assertSame($closure['closedDate'], $car->closedAt->setTimezone($closedDate->timezone)->toDateString());
        $this->postJson($closeUrl, $closure)->assertConflict();
        $this->get($auditReviews)->assertOk()->assertDontSee($car->checkCode);
        $this->actingAs($auditor);
        $this->saveAction($audit, 'submit')->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin);
        $this->saveAction($audit, 'accept')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\ComplianceCheck::count());
        $closedNotice = \App\Models\Notification::where('type', 'car_officially_closed')->sole();
        $this->assertSame((string) $owner->getKey(), (string) $closedNotice->recipientUserId);
        $this->actingAs($owner)->get($detail, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('CAR officially closed')->assertSee($closedDate->format('M j, Y'))
            ->assertDontSee('Document an immediate correction')->assertDontSee($closure['approvalReference']);
    }

    public function test_immediate_correction_can_be_documented_before_plan_approval(): void
    {
        [, $auditor, $audit] = $this->fixture();
        $owner = User::create(['fullName' => 'Responsible auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $check = \App\Models\ComplianceCheck::create(['checkCode' => 'IMMEDIATE-TEST', 'auditorId' => $auditor->getKey(),
            'auditeeId' => $owner->getKey(), 'departmentId' => $audit->departmentId, 'referenceStandard' => 'ISO9001-9.2',
            'result' => 'non_compliant', 'correctiveStatus' => 'open']);
        $check->forceFill(['sourceAuditId' => $audit->getKey(), 'workflowVersion' => 2, 'issuedAt' => now()->utc(), 'recordVersion' => 1])->save();
        $upload = [
            'purpose' => 'qms', 'unitId' => (string) $audit->departmentId, 'checkId' => (string) $check->getKey(),
            'recordType' => 'file', 'visibility' => 'owner',
            'copyAuthorized' => '1',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('correction.pdf', "%PDF-1.4\nImmediate correction"),
        ];
        $this->actingAs($owner)->post('/api/v1/documents/upload', $upload + ['title' => 'Implementation evidence'], ['Accept' => 'application/json'])->assertForbidden();
        $this->post('/api/v1/documents/upload', array_replace($upload, ['immediateCorrection' => true, 'copyAuthorized' => '0']), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('copyAuthorized');
        $file = $this->post('/api/v1/documents/upload', $upload + ['immediateCorrection' => '1'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.title', 'correction.pdf')->json('data._id');
        $this->assertSame([$file], array_map('strval', $check->fresh()->immediateCorrectionArchiveIds));
        $this->get('/auditee/finding-details/'.$check->getKey(), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('data-immediate-correction-upload', false)->assertSee('Attached evidence (1)')
            ->assertSee('Download correction.pdf')->assertDontSee('Document an immediate correction');
        $notice = \App\Models\Notification::where('relatedCheckId', new ObjectId((string) $check->getKey()))->where('type', 'evidence_uploaded')->sole();
        $this->actingAs($auditor)->get('/api/v1/notifications/'.$notice->getKey().'/open')
            ->assertRedirect('/auditor/corrective-actions?car='.$check->getKey());
        $this->getJson('/api/v1/compliance-checks/'.$check->getKey().'?correctiveActions=1')->assertOk()
            ->assertJsonFragment(['id' => $file, 'name' => 'correction.pdf', 'canDownload' => true]);
        $this->assertSame('open', $check->fresh()->correctiveStatus);
        $this->assertNull($check->fresh()->planReview);
    }

    public function test_my_assigned_audits_metrics_filters_actions_and_feedback_are_assignment_scoped(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        session()->forget(['errors', '_old_input', 'status']);
        $audit->update(['title' => 'Prepare recorded checklist']);
        foreach (['ready', 'active', 'submitted', 'returned', 'accepted'] as $index => $status) {
            Audit::create(['auditCode' => 'RECORDED-'.($index + 2), 'title' => $status === 'active' ? 'Control.* [sample]' : 'Recorded '.$status,
                'departmentId' => $audit->departmentId, 'departmentName' => $audit->departmentName, 'auditorId' => $auditor->getKey(), 'reviewerId' => $admin->getKey(),
                'status' => $status === 'active' ? 'ready' : $status, 'schedule' => '2026-11-13', 'version' => 1,
                'items' => $status === 'ready' ? [] : [['result' => 'N', 'evidence' => [['method' => 'physical-original', 'notes' => 'PRIVATE EVIDENCE']]]],
                'history' => [['action' => 'return', 'actor' => (string) $admin->getKey(), 'notes' => 'Clarify the verification sample', 'at' => '2026-11-13T01:00:00Z', 'previousItems' => [['remarks' => 'PRIVATE SNAPSHOT']]],
                    ['action' => 'interview', 'actor' => (string) $auditor->getKey(), 'notes' => 'PRIVATE INTERVIEW'],
                    ['action' => 'return', 'actor' => (string) new ObjectId(), 'notes' => 'UNAUTHORIZED FEEDBACK']]]);
        }
        $outsider = User::create(['fullName' => 'Other Assigned Auditor', 'roleId' => 2, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $private = Audit::create(['auditCode' => 'PRIVATE-REFERENCE', 'title' => 'PRIVATE AUDIT', 'departmentId' => $audit->departmentId,
            'departmentName' => 'PRIVATE UNIT LABEL', 'auditorId' => $outsider->getKey(), 'reviewerId' => $admin->getKey(), 'status' => 'submitted']);
        $this->actingAs($auditor);
        $full = $this->get('/audits')->assertOk()->assertViewHas('summary', ['total' => 6, 'inProgress' => 3, 'awaitingReview' => 1, 'completed' => 1])
            ->assertSee('Prepare Checklist')->assertSee('Open Audit')->assertSee('Continue Audit')->assertSee('View Submission')
            ->assertSee('Review Feedback &amp; Revise', false)->assertSee('View Final Results')->assertSee('Awaiting Audit Team Leader Review')
            ->assertSee('Clarify the verification sample')->assertDontSee('PRIVATE')->assertDontSee('UNAUTHORIZED')
            ->assertSee('Progress shows checklist items evaluated, not compliance percentage.');
        $this->get('/audits/'.$private->getKey())->assertNotFound();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $submitted = $this->get('/audits?status=submitted', $ajax)->assertOk()->assertDontSee('<!DOCTYPE html>', false)
            ->assertViewHas('audits', fn ($rows) => $rows->total() === 1)->assertViewHas('summary', fn ($counts) => $counts['total'] === 6);
        $this->get('/audits?status=ready', $ajax)->assertOk()->assertSee('Recorded ready')->assertDontSee('Control.* [sample]');
        $this->get('/audits?status=in_progress', $ajax)->assertOk()->assertSee('Control.* [sample]')->assertDontSee('Recorded ready');
        $this->get('/audits?search='.urlencode('.* [sample]'), $ajax)->assertOk()->assertViewHas('audits', fn ($rows) => $rows->total() === 1);
        $this->get('/audits?search=recorded&status=submitted&departmentId='.$audit->departmentId, $ajax)->assertOk()
            ->assertViewHas('audits', fn ($rows) => $rows->total() === 1);
        $none = $this->get('/audits?search=does-not-exist', $ajax)->assertOk()->assertSee('No matching audits')->assertDontSee('No Assigned Audits Yet');
        $this->get('/audits?departmentId='.(string) new ObjectId(), $ajax)->assertOk()->assertViewHas('audits', fn ($rows) => $rows->total() === 0);
        foreach (['status=invalid', 'search[]=invalid', 'departmentId=invalid', 'page=-1'] as $query) { $this->getJson('/audits?'.$query)->assertUnprocessable(); }
        Audit::where('auditorId', new ObjectId((string) $auditor->getKey()))->update(['status' => 'revoked']);
        $empty = $this->get('/audits')->assertOk()->assertSee('No Assigned Audits Yet')
            ->assertViewHas('summary', ['total' => 0, 'inProgress' => 0, 'awaitingReview' => 0, 'completed' => 0]);
        if (getenv('WRITE_MY_AUDITS_UI_FIXTURES') === '1') {
            $dir = storage_path('framework/testing/my-audits-ui');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            foreach (['full' => $full, 'submitted' => $submitted, 'none' => $none, 'empty' => $empty] as $key => $response) { file_put_contents($dir.'/'.$key.'.html', $response->getContent()); }
        }
    }

    public function test_workspace_sections_readiness_and_phase_actions_preserve_real_records(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $this->actingAs($auditor);
        $audit->update(['departmentName' => 'Recorded Audit Office']);
        $this->get('/audits/'.$audit->getKey())->assertOk()
            ->assertSee('<span>Auditee <strong>Recorded Audit Office</strong></span>', false);
        $audit->update(['departmentName' => null]);
        $this->saveAction($audit, 'add', ['question' => "Does the team's process follow standards?", 'reference' => 'ISO 9001:2015 9.2'])->assertSessionHasNoErrors();
        $this->saveAction($audit, 'add', ['question' => 'Are controlled records verified?', 'reference' => 'ISO 9001:2015 7.5'])->assertSessionHasNoErrors();
        $person = User::create(['fullName' => 'Workspace Auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => new ObjectId((string) $audit->departmentId)]);
        User::create(['fullName' => 'Additional Auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => new ObjectId((string) $audit->departmentId)]);
        $this->saveAction($audit, 'interview', ['auditeeId' => (string) $person->getKey(), 'process' => 'Records control', 'topics' => 'Verification process', 'responses' => 'Originals are verified', 'notes' => 'Internal factual interview note'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$audit->getKey().'/requests', ['version' => $audit->fresh()->version, 'itemId' => $audit->fresh()->items[1]['id'], 'auditeeId' => (string) $person->getKey(), 'description' => 'Please make the original available', 'referenceStandard' => 'ISO9001-9.2'])->assertRedirect()->assertSessionHasNoErrors();
        $draft = $this->get('/audits/'.$audit->getKey())->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('<span>Auditee <strong>Information Technology</strong></span>', false)
            ->assertSee('Audit Checklist')->assertSee('Auditee Interviews')->assertSee('Review &amp; Submit', false)
            ->assertSee('workspace-question-dialog')->assertDontSee('Mark checklist ready')->assertSee('name="result"', false)
            ->assertSee('Workspace Auditee')->assertSee('Internal factual interview note')->assertSee('Please make the original available')
            ->assertViewHas('readiness', fn ($value) => !$value['eligible'] && $value['decisions'] === 2);
        $this->saveAction($audit, 'ready')->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evidence', ['item' => 0, 'method' => 'physical-original', 'notes' => 'Original reviewed', 'signature' => 'verified'])->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'N', 'remarks' => 'Required record missing', 'finding' => 'Missing required record'])->assertSessionHasNoErrors();
        $ready = $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee('Save Evaluation')->assertSee('Original reviewed')->assertSee('Auditor')
            ->assertSee('workspace-question-dialog')->assertSee('Add Checklist Item')->assertDontSee('Mark checklist ready')->assertDontSee('Edit question')
            ->assertViewHas('readiness', fn ($value) => !$value['eligible'] && array_keys($value['incomplete']) === [1]);
        $this->saveAction($audit, 'add', ['question' => 'Are follow-up records complete?'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $audit->fresh()->status);
        $this->assertSame('Are follow-up records complete?', $audit->fresh()->items[2]['question']);
        $this->saveAction($audit, 'submit')->assertSessionHasErrors();
        $audit->refresh()->update(['status' => 'submitted']);
        $this->saveAction($audit, 'add', ['question' => 'Attempted after submission'])->assertForbidden();
        $locked = $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee('Results locked')->assertDontSee('Save Evaluation')
            ->assertSee('id="workspace-evidence-dialog"', false)->assertDontSee('id="workspace-interview-dialog"', false)
            ->assertDontSee('markEvidenceReviewed(file)', false)->assertDontSee('@elseThis workspace is read-only.', false);
        if (getenv('WRITE_WORKSPACE_UI_FIXTURES') === '1') {
            $dir = storage_path('framework/testing/workspace-ui');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            foreach (['draft' => $draft, 'ready' => $ready, 'submitted' => $locked] as $phase => $response) { file_put_contents($dir.'/'.$phase.'.html', $response->getContent()); }
        }
    }

    public function test_manual_initial_assignment_route_is_removed_even_for_legacy_authorized_plans(): void
    {
        [$admin,$auditor,$audit]=$this->fixture();
        $before=$audit->fresh()->getAttributes();
        foreach ([$admin,$auditor] as $actor) {
            $this->actingAs($actor)->postJson('/audits',['planId'=>(string)$audit->planId,'auditorId'=>(string)$auditor->getKey()])->assertStatus(405);
        }
        $this->assertSame(1,Audit::count()); $this->assertEquals($before,$audit->fresh()->getAttributes());
    }


    public function test_removed_manual_amendment_cannot_change_auditors_deadlines_or_submitted_work(): void
    {
        [$admin,$auditor,$audit]=$this->fixture();
        $original=$audit->fresh()->getAttributes();
        foreach (['draft','ready','submitted','accepted','returned'] as $status) {
            $audit->update(['status'=>$status]);
            $this->actingAs($admin)->postJson('/audits/'.$audit->getKey().'/assignment',[
                'version'=>$audit->fresh()->version,'auditorId'=>(string)new ObjectId(),'schedule'=>'2031-01-01',
                'changeReason'=>'Claimed tactical permission', 'delegatedAuthority'=>true,
            ])->assertNotFound();
            $this->assertSame((string)$auditor->getKey(),(string)$audit->fresh()->auditorId);
            $this->assertSame($original['schedule'],$audit->fresh()->schedule);
        }
        $this->assertSame(0,\App\Models\Notification::where('type','audit_assignment_changed')->count());
    }


    public function test_admin_assignment_and_review_views_are_separate_and_review_tabs_filter_records(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        session()->forget(['errors', '_old_input']);
        $this->actingAs($admin);
        $this->get('/audits')->assertRedirect('/audit-plans');
        $this->get('/audit-plans')->assertOk()->assertSee('Prepare Audit Plan')->assertDontSee('New Audit Assignment');
        $this->get('/audits?view=reviews')->assertOk()->assertViewIs('admin.audit-reviews')->assertSee('Submitted — Awaiting ATL Review')->assertDontSee('Workflow test')->assertDontSee('New Audit Assignment');
        $this->get('/audits?view=reviews&status=draft')->assertUnprocessable();
        $audit->update(['status' => 'submitted']);
        $review = $this->get('/audits?view=reviews')->assertOk()->assertSee('Workflow test');
        $this->get('/audits?view=reviews&status=returned')->assertOk()->assertDontSee('Workflow test');
        $detail = $this->get('/audits/'.$audit->getKey().'?review=1')->assertOk()->assertSee('Accept Results')->assertDontSee('name="result"', false);
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'N', 'remarks' => 'Overwrite'])->assertForbidden();
    }

    public function test_plan_assignment_register_search_pagination_and_legacy_identifiers_preserve_reviewer_scope(): void
    {
        [$admin,$auditor,$audit]=$this->fixture(); $this->actingAs($admin);
        $url='/api/v1/audit-plans/'.$audit->planId.'/assignments';
        $filters=['search'=>'workflow','departmentId'=>(string)$audit->departmentId,'auditorId'=>(string)$auditor->getKey(),'status'=>'draft'];
        $this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total',1);
        foreach (['search'=>'no match','departmentId'=>(string)new ObjectId(),'auditorId'=>(string)new ObjectId(),'status'=>'accepted'] as $field=>$value) {
            $this->getJson($url.'?'.http_build_query(array_replace($filters,[$field=>$value])))->assertOk()->assertJsonPath('meta.total',0);
        }
        DB::connection('mongodb')->getMongoDB()->selectCollection('audits')->updateOne(['_id'=>new ObjectId((string)$audit->getKey())],
            ['$set'=>['departmentId'=>(string)$audit->departmentId,'auditorId'=>(string)$auditor->getKey(),'planId'=>(string)$audit->planId]]);
        $this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total',1);
        $auditor->update(['isActive'=>false]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.auditor','Auditor');
        for($i=0;$i<10;$i++){ $copy=$audit->replicate(['assignmentKey']); $copy->save(); }
        $first=$this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total',11)->assertJsonCount(10,'data')->json('data');
        $last=$this->getJson($url.'?'.http_build_query($filters+['page'=>2]))->assertOk()->assertJsonCount(1,'data')->json('data');
        $this->assertEmpty(array_intersect(array_column($first,'id'),array_column($last,'id')));
        Audit::query()->update(['reviewerId'=>new ObjectId()]);
        $this->getJson($url)->assertOk()->assertJsonPath('summary.total',0)->assertJsonCount(0,'filters.auditors');
    }


    public function test_checklist_evidence_findings_metrics_submission_and_revision_persist(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $this->actingAs($auditor);
        foreach (['First', 'Second', 'Third', 'Remove me'] as $question) {
            $this->saveAction($audit, 'add', ['question' => $question, 'reference' => 'Permitted criterion'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->saveAction($audit, 'edit', ['item' => 0, 'question' => 'Edited'])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'move', ['item' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'remove', ['item' => 3])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Second', $audit->fresh()->items[0]['question']);
        $this->get('/audits/'.$audit->getKey())->assertOk()->assertSee('Edited');
        $this->saveAction($audit, 'ready')->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'submit')->assertRedirect()->assertSessionHasErrors();
        $this->saveAction($audit, 'edit', ['item' => 0, 'question' => 'Attempted rewrite of a prepared question'])->assertForbidden();
        foreach (['C', 'N', 'O'] as $index => $result) {
            $this->saveAction($audit, 'evidence', ['item' => $index, 'method' => 'digital', 'notes' => 'Record reviewed', 'reference' => 'Permitted reference'])->assertRedirect()->assertSessionHasNoErrors();
            $this->saveAction($audit, 'evaluate', ['item' => $index, 'result' => $result, 'remarks' => 'Factual remarks', 'finding' => $result === 'N' ? 'Required record absent' : null])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->saveAction($audit, 'evidence', ['item' => 1, 'method' => 'physical-original', 'notes' => 'Original reviewed', 'signature' => 'missing-incomplete'])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evidence', ['item' => 2, 'method' => 'restricted', 'notes' => 'Authorized verification only'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(2, $audit->fresh()->items[1]['evidence']);
        $this->assertSame('missing-incomplete', $audit->fresh()->items[1]['evidence'][1]['signature']);
        $this->assertSame('N', $audit->fresh()->items[1]['result']);
        $this->assertSame(0, \App\Models\ComplianceCheck::count());
        $request = \Illuminate\Http\Request::create('/api/v1/auditor/metrics');
        $request->setUserResolver(fn () => $auditor);
        $metrics = app(\App\Http\Controllers\Web\AuditController::class)->metrics($request)->getData(true);
        foreach (['totalChecks' => 3, 'compliantChecks' => 1, 'nonCompliantChecks' => 1, 'observations' => 1, 'pendingChecks' => 0, 'nonconformities' => 1, 'openCars' => 0] as $key => $value) {
            $this->assertSame($value, $metrics['data'][$key], $key);
        }
        $this->assertCount(1, $metrics['assignments']);
        $this->assertNotEmpty($metrics['changes']);
        $this->saveAction($audit, 'submit')->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'N', 'remarks' => 'Overwrite'])->assertForbidden();
        $this->actingAs($admin);
        $this->saveAction($audit, 'return', ['reviewNotes' => 'Clarify the remarks'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($auditor);
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'C', 'remarks' => 'Clarified review'])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'submit')->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin);
        $this->get('/audits/'.$audit->getKey().'?review=1')->assertOk()->assertSee('Accepting these results prepares a CAR draft');
        $this->saveAction($audit, 'accept', ['reviewNotes' => 'Accepted'])->assertRedirect()->assertSessionHasNoErrors();
        $nonconformityItem = collect($audit->fresh()->items)->firstWhere('result', 'N');
        $this->assertNotNull($nonconformityItem);
        $car = \App\Models\ComplianceCheck::where('sourceAuditId', $audit->getKey())->where('sourceItemId', $nonconformityItem['id'])->firstOrFail();
        $this->assertSame('proposed', $car->correctiveStatus);
        $this->get('/admin/compliance-records?monitor=1')->assertOk()->assertSee('Pending ATL Approval');
        $this->assertNull($car->auditeeId, 'An accepted but unpublished CAR is not visible in an auditee account.');
        $this->assertNull($car->dueDate);
        $this->assertSame('N', $car->sourceItemSnapshot['result']);
        $this->assertSame($nonconformityItem['id'], $car->sourceItemId, 'C and O items do not create CARs.');
        $this->assertSame(1, \App\Models\ComplianceCheck::count());
        $this->saveAction($audit, 'accept', ['reviewNotes' => 'Accepted'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\ComplianceCheck::count(), 'A retry reuses the CAR linked to the accepted result item.');
        $this->assertSame('accepted', $audit->fresh()->status);
        $this->assertNotEmpty($audit->fresh()->history);
        $this->assertSame(5, \App\Models\Notification::count());
        $this->assertSame(1, \App\Models\Notification::where('type', 'audit_assigned')->count());
        $this->assertSame(2, \App\Models\Notification::where('type', 'audit_submitted')->count());
        $this->assertSame(1, \App\Models\Notification::where('type', 'audit_accepted')->count());
        $this->assertSame(1, \App\Models\Notification::where('type', 'audit_returned')->count());
        app(\App\Services\NotificationDispatchService::class)->persist($auditor->getKey(), 'audit:'.$audit->getKey().':assigned', 'audit_assigned', 'Duplicate', 'Retry');
        $this->assertSame(5, \App\Models\Notification::count());
        $this->assertSame(2, app(\App\Services\RoleScopeService::class)->notifications($admin)->count());
    }

    public function test_scope_invalid_inputs_and_stale_updates_are_rejected(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $outside = Department::create(['departmentName' => 'Outside', 'collegeName' => 'OTHER', 'isActive' => true]);
        $this->actingAs($admin)->post('/audits', ['planId' => (string) $audit->planId, 'independenceConfirmed' => '1', 'independenceNotes' => 'Checked', 'title' => 'Outside', 'scope' => 'Test', 'criteria' => 'Test', 'schedule' => '2026-11-06',
            'departmentId' => (string) $outside->getKey(), 'auditorId' => (string) $auditor->getKey()])->assertStatus(405);
        $this->actingAs($auditor)->post('/audits', [])->assertStatus(405);
        $this->saveAction($audit, 'add', ['question' => 'Question'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$audit->getKey(), ['version' => 1, 'action' => 'add', 'question' => 'Stale'])->assertStatus(409);
        $this->saveAction($audit, 'ready')->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evidence', ['item' => 0, 'method' => 'digital', 'notes' => 'Permitted verification'])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'OFI', 'remarks' => 'Invalid'])->assertRedirect()->assertSessionHasErrors('result');
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'N', 'remarks' => 'Factual review'])->assertRedirect()->assertSessionHasErrors('finding');
        $this->saveAction($audit, 'evidence', ['item' => 0, 'method' => 'physical-original', 'notes' => 'Review'])->assertRedirect()->assertSessionHasErrors('signature');
        $other = User::create(['fullName' => 'Unassigned', 'roleId' => 2, 'isActive' => true, 'assignedDepartmentIds' => []]);
        $this->actingAs($other);
        $this->saveAction($audit, 'add', ['question' => 'Intrusion'])->assertNotFound();
        $this->saveAction($audit, 'submit')->assertNotFound();
        $this->assertSame(1, count($audit->fresh()->items));
    }

    public function test_legacy_records_notifications_and_private_evidence_remain_scoped(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $auditee = User::create(['fullName' => 'Auditee', 'roleId' => 3, 'isActive' => true,
            'departmentId' => new ObjectId((string) $audit->departmentId)]);
        $other = User::create(['fullName' => 'Other', 'roleId' => 2, 'isActive' => true, 'assignedDepartmentIds' => []]);
        $check = \App\Models\ComplianceCheck::create(['checkCode' => 'TEST-CAR', 'auditorId' => $auditor->getKey(),
            'auditeeId' => $auditee->getKey(), 'departmentId' => $audit->departmentId, 'result' => 'non_compliant',
            'correctiveStatus' => 'in_progress', 'statusHistory' => []]);
        $archive = \App\Models\ArchiveDocument::create(['ownershipVerified' => true, 'fileCode' => 'TEST-PRIVATE', 'departmentId' => $audit->departmentId,
            'uploadedByUserId' => $auditee->getKey(), 'originalName' => 'Private.pdf']);
        $this->actingAs($auditor)->getJson('/api/v1/compliance-checks')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 0);
        $check->update(['linkedArchiveIds' => [$archive->getKey()]]);
        $this->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 0);
        $check->forceFill(['sourceAuditId' => $audit->getKey()])->save();
        $this->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 1);
        $this->patchJson('/api/v1/compliance-checks/'.$check->getKey().'/status', ['correctiveStatus' => 'closed', 'remarks' => 'Corrective action verified'])->assertForbidden();
        $this->assertSame('in_progress', $check->fresh()->correctiveStatus);
        $this->saveAction($audit, 'interview', ['auditeeId' => (string) $auditee->getKey(), 'process' => 'Test process', 'topics' => 'Question', 'responses' => 'Factual response'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Factual response', $audit->fresh()->interviews[0]['responses']);
        $this->actingAs($other)->getJson('/api/v1/compliance-checks/'.$check->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$archive->getKey().'/download')->assertNotFound();
        $this->saveAction($audit, 'interview', ['auditeeId' => (string) $auditee->getKey(), 'process' => 'Test', 'topics' => 'Q', 'responses' => 'R'])->assertNotFound();
        $this->actingAs($admin)->get('/audits')->assertRedirect('/audit-plans');
        $this->actingAs($auditor)->get('/auditor/checks')->assertRedirect('/auditor/historical-records');
        $this->get('/auditor/historical-records')->assertOk()->assertDontSee('New Compliance Check');
        $this->get('/auditor/documents')->assertOk();
        $this->get('/auditor/corrective-actions')->assertOk();
        $this->get('/auditor/notifications')->assertOk();
    }

    public function test_car_timeline_preserves_historical_closure_and_reopening(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'CAR Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $other = User::create(['fullName' => 'Other Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $created = $this->actingAs($auditor)->postJson('/api/v1/compliance-checks', ['departmentId' => (string) $audit->departmentId,
            'auditeeId' => (string) $person->getKey(), 'referenceStandard' => 'ISO9001-9.2', 'result' => 'non_compliant'])->assertCreated();
        $id = $created->json('data._id');
        $statusUrl = '/api/v1/compliance-checks/'.$id.'/status';
        $this->patchJson($statusUrl, ['correctiveStatus' => 'closed', 'remarks' => 'Skip review'])->assertForbidden();
        $this->actingAs($person)->patchJson($statusUrl, ['correctiveStatus' => 'closed', 'remarks' => 'Self closure'])->assertForbidden();
        $this->actingAs($admin)->patchJson($statusUrl, ['correctiveStatus' => 'in_progress'])->assertForbidden();
        $this->travel(1)->minutes();
        $this->actingAs($auditor)->patchJson($statusUrl, ['correctiveStatus' => 'in_progress'])->assertOk();
        $respond = function () use ($person, $id) {
            $this->actingAs($person)->postJson('/auditee/finding-details/'.$id.'/response', [
                'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'digital-reference', 'notes' => 'Authorized corrective evidence'])->assertOk();
        };
        $respond();
        $this->assertSame('in_progress', \App\Models\ComplianceCheck::findOrFail($id)->correctiveStatus);
        $this->travel(1)->minutes();
        $check = ComplianceCheck::findOrFail($id);
        $check->update(['correctiveStatus' => 'closed', 'closedAt' => now(), 'statusHistory' => [...$check->statusHistory, [
            'status' => 'closed', 'previousStatus' => 'in_progress', 'timestamp' => now(), 'changedByUserId' => $auditor->getKey(),
            'remarks' => 'Recorded historical legacy closure.',
        ]]]);
        $this->actingAs($person)->postJson('/auditee/finding-details/'.$id.'/response', [
            'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'digital-reference', 'notes' => 'Attempt after closure'])->assertForbidden();
        $this->travel(1)->minutes();
        $this->actingAs($auditor)->patchJson($statusUrl, ['correctiveStatus' => 'open', 'remarks' => 'Returned for further corrective evidence'])->assertOk();
        $respond();
        $respond();
        $check = \App\Models\ComplianceCheck::findOrFail($id);
        $this->assertSame('open', $check->correctiveStatus);
        $this->assertNull($check->closedAt);
        $this->assertCount(4, $check->statusHistory);
        $this->assertCount(3, $check->evidenceResponses);
        $notificationCount = \App\Models\Notification::count();
        $detailUrl = '/auditee/finding-details/'.$id;
        $response = $this->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('Status Timeline')->assertSee('Corrective evidence resubmitted')->assertSee('Responsible role: Auditor')
            ->assertSee('Responsible role: Auditee')->assertSee('Next action: prepare corrective action and evidence')->assertDontSee('This corrective action is closed.');
        $timeline = collect($response->viewData('carTimeline'));
        $this->assertSame(['open'], $timeline->where('state', 'current')->pluck('status')->all());
        $this->assertSame('completed', $timeline->where('kind', 'status')->firstWhere('status', 'closed')['state']);
        $this->assertSame($notificationCount, \App\Models\Notification::count());
        $this->actingAs($other)->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
        $this->patchJson($statusUrl, ['correctiveStatus' => 'closed', 'remarks' => 'Unauthorized'])->assertForbidden();
    }

    public function test_evidence_cards_count_requests_filter_and_guard_popup_access(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Card Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $other = User::create(['fullName' => 'Other Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $entries = [];
        foreach (['requested', 'needs_information', 'response_submitted', 'reviewed'] as $number => $status) {
            $entries[] = ['id' => (string) \Illuminate\Support\Str::uuid(), 'auditeeId' => (string) $person->getKey(),
                'title' => 'Permitted request '.$number, 'description' => 'Evidence description '.$number,
                'status' => $status, 'referenceStandard' => 'ISO9001-9.2', 'allowUpload' => false, 'responses' => [],
                'dueDate' => $number === 0 ? '2026-12-20' : null, 'createdAt' => now()->toIso8601String()];
        }
        $private = array_merge($entries[0], ['id' => (string) \Illuminate\Support\Str::uuid(), 'auditeeId' => (string) $other->getKey(), 'description' => 'PRIVATE REQUEST TEXT']);
        $audit->update(['evidenceRequests' => [...$entries, $private], 'reviewNotes' => 'PRIVATE AUDITOR NOTES',
            'items' => [['question' => 'PRIVATE CHECKLIST DRAFT']]]);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->actingAs($person)->get('/auditee/evidence-requests')->assertOk()
            ->assertViewHas('summary', ['active' => 3, 'awaiting' => 2, 'submitted' => 1, 'completed' => 1])
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 4)
            ->assertSee('Dec 20, 2026')->assertSee('Awaiting Response')->assertSee('Response Submitted')->assertSee('Response Reviewed')
            ->assertDontSee('PRIVATE')->assertSee('data-evidence-open', false)->assertSee('id="evidence-request-modal"', false);
        $this->get('/auditee/evidence-requests?requestStatus=requested')->assertOk()->assertViewHas('requests', fn ($requests) => $requests->total() === 2);
        $this->get('/auditee/evidence-requests?requestStatus=reviewed')->assertOk()->assertViewHas('requests', fn ($requests) => $requests->total() === 1);
        foreach ([$audit->auditCode, 'Evidence description 0', 'Auditor', 'Information Technology'] as $term) {
            $this->get('/auditee/evidence-requests?search='.urlencode($term))->assertOk()->assertSee('Permitted request 0')->assertDontSee('PRIVATE');
        }
        $this->get('/auditee/evidence-requests?search=no-match')->assertOk()->assertSee('No matching requests')
            ->assertViewHas('summary', fn ($summary) => $summary['active'] === 3);
        $detailUrl = '/auditee/evidence-requests?auditId='.$audit->getKey().'&requestId='.$entries[0]['id'];
        $this->get($detailUrl, $ajax)->assertOk()->assertViewIs('auditee.evidence-request-detail')->assertDontSee('<html', false)
            ->assertSee('Evidence requirements')->assertSee('Submission history')->assertSee('Digital document reference')
            ->assertSee('Physical original')->assertSee('File copying is not authorized')->assertDontSee('type="file"', false)->assertDontSee('PRIVATE');
        $this->get('/auditee/evidence-requests?requestId='.$private['id'], $ajax)->assertNotFound();
        $this->actingAs($other)->get($detailUrl, $ajax)->assertNotFound();
        $this->actingAs($auditor)->get($detailUrl, $ajax)->assertForbidden();
        $this->actingAs($person);
        $audit->update(['status' => 'submitted']);
        $this->get('/auditee/evidence-requests?requestStatus=under_review')->assertOk()->assertSee('Response Submitted')
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1);
        $this->get($detailUrl, $ajax)->assertOk()->assertDontSee('name="submissionKey"', false)->assertSee('read-only');
        $this->postJson('/auditee/evidence-requests/'.$audit->getKey().'/'.$entries[0]['id'], [
            'version' => $audit->version, 'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'action' => 'submit',
            'method' => 'digital-reference', 'notes' => 'Locked attempt'])->assertForbidden();
        $audit->update(['departmentId' => new ObjectId()]);
        $this->get($detailUrl, $ajax)->assertNotFound();
        $this->get('/auditee/evidence-requests')->assertOk()->assertViewHas('summary', ['active' => 0, 'awaiting' => 0, 'submitted' => 0, 'completed' => 0]);
        $person->update(['isActive' => false]);
        $this->actingAs($person)->get('/auditee/evidence-requests')->assertRedirect('/login')->assertSessionHasErrors();
    }

    public function test_evidence_popup_json_drafts_submission_validation_and_pagination(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Popup Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $entries = collect(range(1, 13))->map(fn ($i) => ['id' => (string) \Illuminate\Support\Str::uuid(),
            'auditeeId' => (string) $person->getKey(), 'description' => 'Request '.$i, 'status' => 'requested',
            'referenceStandard' => 'ISO9001-9.2', 'responses' => [], 'allowUpload' => false])->all();
        $audit->update(['evidenceRequests' => $entries]);
        $this->actingAs($person)->get('/auditee/evidence-requests')->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 13 && $requests->count() === 4 && $requests->perPage() === 4 && $requests->lastPage() === 4);
        $this->get('/auditee/evidence-requests?page=2')->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->count() === 4 && $requests->firstItem() === 5);
        $this->get('/auditee/evidence-requests?page=4')->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->count() === 1 && $requests->firstItem() === 13);
        $url = '/auditee/evidence-requests/'.$audit->getKey().'/'.$entries[0]['id'];
        $data = ['version' => $audit->version, 'submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'method' => 'digital-reference', 'notes' => 'Permitted response', 'action' => 'draft'];
        $this->postJson($url, $data)->assertOk()->assertJsonPath('message', 'Draft saved. You can return to finish your response.');
        $this->assertSame('requested', $audit->fresh()->evidenceRequests[0]['status']);
        $detailUrl = '/auditee/evidence-requests?requestId='.$entries[0]['id'];
        $this->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Permitted response');
        $this->postJson($url, array_merge($data, ['action' => 'submit']))->assertConflict();
        $data['version'] = $audit->fresh()->version;
        $this->postJson($url, array_merge($data, ['method' => 'file']))->assertForbidden();
        $this->postJson($url, array_merge($data, ['notes' => '']))->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->postJson($url, array_merge($data, ['action' => 'submit']))->assertOk()->assertJsonPath('message', 'Evidence submitted for auditor review.');
        $this->postJson($url, array_merge($data, ['action' => 'submit']))->assertOk()->assertJsonPath('message', 'Response already saved.');
        $this->assertCount(1, $audit->fresh()->evidenceRequests[0]['responses']);
        $this->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Permitted response')->assertDontSee('name="submissionKey"', false);
        $this->getJson('/auditee/evidence-requests?search[]=invalid')->assertUnprocessable();
        $this->getJson('/auditee/evidence-requests?requestId=invalid')->assertUnprocessable();
    }

    public function test_auditee_requests_drafts_reviews_and_private_notes_are_scoped(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Request Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $other = User::create(['fullName' => 'Not Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $this->actingAs($auditor);
        $this->saveAction($audit, 'add', ['question' => 'CONFIDENTIAL internal checklist text'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$audit->getKey().'/requests', ['version' => $audit->fresh()->version, 'itemId' => $audit->fresh()->items[0]['id'],
            'auditeeId' => (string) $person->getKey(), 'description' => 'Permitted record request', 'referenceStandard' => 'ISO9001-9.2'])->assertRedirect()->assertSessionHasNoErrors();
        $entry = $audit->fresh()->evidenceRequests[0];
        $url = '/auditee/evidence-requests/'.$audit->getKey().'/'.$entry['id'];
        $this->actingAs($other)->get('/auditee/evidence-requests')->assertOk()->assertDontSee('Permitted record request');
        $key = (string) \Illuminate\Support\Str::uuid();
        $this->post($url, ['version' => $audit->fresh()->version, 'submissionKey' => $key, 'action' => 'submit', 'method' => 'digital-reference', 'notes' => 'Intrusion'])->assertNotFound();
        $this->actingAs($person)->get('/auditee/evidence-requests')->assertOk()->assertSee('Permitted record request')->assertDontSee('CONFIDENTIAL');
        $this->get('/auditee/evidence-requests?requestStatus=requested')->assertOk()->assertSee('Permitted record request');
        $this->get('/audits/'.$audit->getKey())->assertForbidden();
        $payload = ['submissionKey' => $key, 'method' => 'digital-reference', 'notes' => 'Factual response', 'reference' => 'Permitted code'];
        $this->post($url, $payload + ['version' => $audit->fresh()->version, 'action' => 'draft'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/auditee/evidence-requests?requestId='.$entry['id'], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Factual response');
        $this->assertSame('requested', $audit->fresh()->evidenceRequests[0]['status']);
        $this->post($url, $payload + ['version' => $audit->fresh()->version, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $payload + ['version' => 1, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(1, $audit->fresh()->evidenceRequests[0]['responses']);
        $this->assertNull($audit->fresh()->items[0]['result']);
        $this->actingAs($auditor)->post('/audits/'.$audit->getKey().'/requests/'.$entry['id'].'/review', ['version' => $audit->fresh()->version,
            'decision' => 'needs_information', 'feedback' => 'Arrange the original'])->assertRedirect()->assertSessionHasNoErrors();
        $physical = ['submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'method' => 'physical-original', 'notes' => 'Original available', 'availability' => 'available', 'signature' => 'verified'];
        $this->actingAs($person)->post($url, $physical + ['version' => $audit->fresh()->version, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('signature', $audit->fresh()->evidenceRequests[0]['responses'][1]);
        $this->actingAs($auditor)->post('/audits/'.$audit->getKey().'/requests/'.$entry['id'].'/review', ['version' => $audit->fresh()->version,
            'decision' => 'reviewed', 'feedback' => 'Original signature inspected', 'signature' => 'verified'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('verified', $audit->fresh()->items[0]['evidence'][0]['signature']);
        $this->saveAction($audit, 'ready')->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'evaluate', ['item' => 0, 'result' => 'N', 'remarks' => 'Private internal auditor remarks',
            'finding' => 'Private internal finding', 'carPart1' => ['auditDate' => '2026-11-06', 'scope' => 'Approval register',
                'criterion' => 'Auditee-safe criterion', 'evidence' => 'Entries 11 and 12 lacked signatures.']])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'submit')->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin);
        $this->saveAction($audit, 'accept', ['reviewNotes' => 'Accepted'])->assertRedirect()->assertSessionHasNoErrors();
        $car = \App\Models\ComplianceCheck::where('sourceAuditId', $audit->getKey())->where('sourceItemId', $audit->fresh()->items[0]['id'])->firstOrFail();
        $this->assertNull($car->auditeeId, 'Acceptance creates the CAR, while auditee visibility starts at publication.');
        $this->actingAs($person)->get('/auditee/evidence-requests?requestId='.$entry['id'], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Original signature inspected')->assertDontSee('CONFIDENTIAL');
        $this->get('/auditee/my-findings')->assertOk()->assertDontSee('Private internal auditor remarks')->assertDontSee('Private internal finding')
            ->assertDontSee('SYN-HISTORICAL-WORKFLOW')
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 0 && $summary['openCars'] === 0);
        $publishUrl = '/audits/'.$audit->getKey().'/requests/'.$entry['id'].'/publish';
        $this->post($publishUrl, ['version' => $audit->fresh()->version, 'publicSummary' => 'Not authorized'])->assertForbidden();
        $itemsBeforeSharing = $audit->fresh()->items;
        $this->actingAs($auditor)->post($publishUrl, ['version' => $audit->fresh()->version, 'publicSummary' => 'Permitted accepted result',
            'publicQuestion' => 'Auditee-safe checklist wording', 'publicCriterion' => 'Auditee-safe criterion',
            'publicFinding' => 'Authorized finding description'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($itemsBeforeSharing, $audit->fresh()->items);
        $this->actingAs($person)->get('/auditee/my-findings')->assertOk()->assertDontSee('Permitted accepted result');
        $this->actingAs($admin)->postJson('/admin/compliance-records/'.$car->getKey().'/issue-part-1', [
            'version' => $car->fresh()->recordVersion, 'classification' => 'minor',
            'dueDate' => now(config('system.timezone', 'Asia/Manila'))->addWeek()->toDateString(),
        ])->assertOk();
        $this->actingAs($person)->get('/auditee/my-findings')->assertOk()->assertSee('Permitted accepted result')
            ->assertSee('Auditee-safe checklist wording')->assertSee('Auditee-safe criterion')
            ->assertSee('Authorized finding description')->assertSee('SYN-HISTORICAL-WORKFLOW')->assertSee('N — Non-Conformance')
            ->assertDontSee('CONFIDENTIAL')->assertDontSee('Private internal auditor remarks')->assertDontSee('Private internal finding')
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 1 && $summary['nonconformities'] === 1 && $summary['openCars'] === 1)
            ->assertViewHas('resultRows', fn ($rows) => $rows->total() === 1 && $rows->first()['data']['result'] === 'N');
        $this->assertSame(1, \App\Models\ComplianceCheck::count(), 'Acceptance creates one persistent Open CAR for the N result item.');
        $this->assertSame((string) $person->getKey(), (string) $car->fresh()->auditeeId);
        $this->assertSame('open', $car->fresh()->correctiveStatus);
        $this->assertSame('Permitted accepted result', $car->fresh()->remarks, 'Auditee-visible CAR text uses the approved publication.');
        $this->assertSame('Authorized finding description', $car->fresh()->carLog['issue']);
        $this->get('/auditee/finding-details/'.$car->getKey(), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('Permitted accepted result')
            ->assertDontSee('Private internal auditor remarks')->assertDontSee('Private internal finding');
        $this->actingAs($auditor)->post($publishUrl, [])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\ComplianceCheck::count(), 'Publishing retry reuses the CAR for this audit item.');
        $this->actingAs($other)->get('/auditee/my-findings')->assertOk()->assertDontSee('Permitted accepted result');
        $this->actingAs($person);
        foreach (['dashboard','my-findings','documents','notifications','help'] as $page) { $this->get('/auditee/'.$page)->assertOk(); }
        $this->get('/auditee/upload')->assertRedirect('/auditee/documents');
        $this->get('/profile')->assertRedirect('/auditee/profile');
        $this->get('/auditee/profile')->assertOk();
        $this->getJson('/api/v1/notifications?unread=1&type=evidence_requested')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_auditor_evidence_viewer_joins_uploaded_files_to_the_exact_item_and_acknowledges_once(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Evidence Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $other = User::create(['fullName' => 'Other Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);

        $this->actingAs($auditor);
        $this->saveAction($audit, 'add', ['question' => 'Checklist item A', 'reference' => 'ISO9001-9.2'])->assertRedirect()->assertSessionHasNoErrors();
        $this->saveAction($audit, 'add', ['question' => 'Checklist item B', 'reference' => 'ISO9001-9.3'])->assertRedirect()->assertSessionHasNoErrors();
        $items = $audit->fresh()->items;
        $auditUrl = '/audits/'.$audit->getKey();
        $itemAUrl = $auditUrl.'/items/'.$items[0]['id'].'/auditee-evidence';
        $this->get($auditUrl)->assertOk()->assertSee('Go to Evidence Requests');
        $this->getJson($itemAUrl)->assertOk()->assertJsonCount(0, 'data.responses')->assertJsonCount(0, 'data.files');

        $this->post($auditUrl.'/requests', ['version' => $audit->fresh()->version, 'itemId' => $items[0]['id'],
            'auditeeId' => (string) $person->getKey(), 'title' => 'Item A supporting records', 'description' => 'Upload the two records for item A.',
            'allowUpload' => '1', 'referenceStandard' => 'ISO9001-9.2'])->assertRedirect()->assertSessionHasNoErrors();
        $entry = $audit->fresh()->evidenceRequests[0];
        $respondUrl = '/auditee/evidence-requests/'.$audit->getKey().'/'.$entry['id'];
        $fileNames = ['item-a-first.pdf', 'item-a-second.docx'];
        $firstContent = "%PDF-1.4\nfirst test file";
        $wordPath = $this->testStorage.DIRECTORY_SEPARATOR.$fileNames[1];
        $word = new \ZipArchive();
        $this->assertTrue($word->open($wordPath, \ZipArchive::CREATE));
        $word->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $word->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
        $word->close();
        $wordContent = file_get_contents($wordPath);

        $this->actingAs($person);
        $this->post($respondUrl, ['version' => $audit->fresh()->version, 'submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'action' => 'submit', 'method' => 'file', 'notes' => 'First item A file', 'copyAuthorized' => '1', 'referenceStandard' => 'ISO9001-9.2',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent($fileNames[0], $firstContent)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $submittedFile = $this->actingAs($auditor)->getJson($itemAUrl)->assertOk()->assertJsonCount(1, 'data.files')
            ->assertJsonPath('data.files.0.filename', $fileNames[0])->json('data.files.0');
        $this->get($submittedFile['previewUrl'])->assertOk()->assertContent($firstContent);
        $this->get($submittedFile['downloadUrl'])->assertOk()->assertContent($firstContent);

        $this->post($auditUrl.'/requests/'.$entry['id'].'/review', [
            'version' => $audit->fresh()->version, 'decision' => 'needs_information', 'feedback' => 'Please include the second record.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($person)->post($respondUrl, ['version' => $audit->fresh()->version, 'submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'action' => 'submit', 'method' => 'file', 'notes' => 'Second item A file', 'copyAuthorized' => '1', 'referenceStandard' => 'ISO9001-9.2',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent($fileNames[1], $wordContent)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($auditor)->post('/audits/'.$audit->getKey().'/requests/'.$entry['id'].'/review', [
            'version' => $audit->fresh()->version, 'decision' => 'reviewed', 'feedback' => 'Both records were checked.'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $response = $this->getJson($itemAUrl)->assertOk()->assertJsonCount(2, 'data.files')
            ->assertJsonPath('data.pendingReviewCount', 2)
            ->assertJsonPath('data.files.0.uploader', 'Evidence Recipient')
            ->assertJsonPath('data.files.0.requestTitle', 'Item A supporting records');
        $this->assertSame($fileNames, collect($response->json('data.files'))->pluck('filename')->all());
        $wordFile = $response->json('data.files.1');
        $this->assertSame($wordFile['downloadUrl'], $wordFile['previewUrl']);
        $this->get($wordFile['previewUrl'])->assertOk()->assertContent($wordContent);
        $this->assertFalse(\App\Services\AuditChecklist::hasEvidenceReview($audit->fresh()->items[0], $audit->fresh()->evidenceRequests, (string) $auditor->getKey()));
        $itemBUrl = '/audits/'.$audit->getKey().'/items/'.$items[1]['id'].'/auditee-evidence';
        $this->getJson($itemBUrl)->assertOk()->assertJsonCount(0, 'data.files')->assertJsonPath('data.pendingReviewCount', 0);

        $file = $response->json('data.files.0');
        $ack = ['version' => $response->json('data.version'), 'attachmentId' => $file['id'], 'requestId' => $entry['id']];
        $this->postJson($itemAUrl.'/review', $ack)->assertOk()->assertJsonPath('added', true);
        $this->postJson($itemAUrl.'/review', $ack)->assertOk()->assertJsonPath('added', false);
        $this->assertCount(1, $audit->fresh()->items[0]['auditeeEvidenceReviews']);
        $this->getJson($itemAUrl)->assertOk()->assertJsonPath('data.pendingReviewCount', 1);
        $this->assertFalse(\App\Services\AuditChecklist::hasEvidenceReview($audit->fresh()->items[0], $audit->fresh()->evidenceRequests, (string) $auditor->getKey()));
        $latest = $this->getJson($itemAUrl)->assertOk();
        $secondFile = $latest->json('data.files.1');
        $this->postJson($itemAUrl.'/review', ['version' => $latest->json('data.version'), 'attachmentId' => $secondFile['id'], 'requestId' => $entry['id']])
            ->assertOk()->assertJsonPath('added', true);
        $this->getJson($itemAUrl)->assertOk()->assertJsonPath('data.pendingReviewCount', 0);
        $this->assertTrue(\App\Services\AuditChecklist::hasEvidenceReview($audit->fresh()->items[0], $audit->fresh()->evidenceRequests, (string) $auditor->getKey()));

        $this->actingAs($other)->getJson($itemAUrl)->assertForbidden();
        $this->getJson('/api/v1/documents/'.$file['id'].'/download')->assertNotFound();
        $this->actingAs($admin)->getJson($itemAUrl)->assertForbidden();
    }

    public function test_auditor_header_shows_all_assigned_dpm_revisions_from_the_archive_records(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $this->actingAs($auditor)->get('/audits/'.$audit->getKey())->assertOk()->assertSee('DPM not assigned');
        $departmentId = $audit->departmentId;
        $first = \App\Models\ArchiveDocument::create(['fileCode' => 'DPM-TEST-1', 'departmentId' => $departmentId,
            'ownershipVerified' => true, 'recordType' => 'digital-reference', 'referenceKind' => 'dpm', 'title' => 'Security DPM',
            'documentReference' => 'DPM-SEC-001', 'versionNumber' => 2]);
        $second = \App\Models\ArchiveDocument::create(['fileCode' => 'DPM-TEST-2', 'departmentId' => $departmentId,
            'ownershipVerified' => true, 'recordType' => 'digital-reference', 'referenceKind' => 'dpm', 'title' => 'Privacy DPM',
            'documentReference' => 'DPM-PRV-004', 'versionNumber' => 1]);
        $audit->forceFill(['referenceRevisions' => [
            ['revisionId' => (string) $first->getKey()], ['revisionId' => (string) $second->getKey()],
        ]])->save();

        $this->actingAs($auditor)->get('/audits/'.$audit->getKey())->assertOk()
            ->assertSee('DPM-SEC-001')->assertSee('Security DPM')->assertSee('Rev R2')
            ->assertSee('DPM-PRV-004')->assertSee('Privacy DPM')->assertSee('Rev R1')
            ->assertDontSee('DPM not assigned');

        $audit->forceFill(['status' => 'submitted'])->save();
        $this->actingAs($admin)->get('/audits?view=reviews')->assertOk()
            ->assertSee('DPM-SEC-001')->assertSee('Security DPM · R2')
            ->assertSee('DPM-PRV-004')->assertSee('Privacy DPM · R1');
    }

    public function test_corrective_references_and_encrypted_uploads_do_not_close_cars(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $other = User::create(['fullName' => 'Other', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $check = \App\Models\ComplianceCheck::create(['checkCode' => 'TEST-EVIDENCE', 'auditorId' => $auditor->getKey(), 'auditeeId' => $person->getKey(),
            'departmentId' => $audit->departmentId, 'referenceStandard' => 'ISO9001-9.2', 'result' => 'non_compliant', 'correctiveStatus' => 'open', 'linkedArchiveIds' => []]);
        $this->actingAs($person)->get('/auditee/finding-details/'.$check->getKey())
            ->assertRedirect('/auditee/my-findings?detail='.$check->getKey());
        $key = (string) \Illuminate\Support\Str::uuid();
        $this->post('/auditee/finding-details/'.$check->getKey().'/response', ['submissionKey' => $key, 'method' => 'physical-original', 'notes' => 'Ready for inspection', 'availability' => 'available'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('open', $check->fresh()->correctiveStatus);
        $this->assertSame('non_compliant', $check->fresh()->result);
        $this->assertArrayNotHasKey('signature', $check->fresh()->evidenceResponses[0]);
        $plaintext = "%PDF-1.4\nAuthorized test evidence";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('evidence.pdf', $plaintext);
        $upload = $this->post('/api/v1/documents/upload', ['file' => $file, 'checkId' => (string) $check->getKey(), 'referenceStandard' => 'ISO9001-9.2'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonMissingPath('data.encryptedPath');
        $id = $upload->json('data._id');
        $archive = \App\Models\ArchiveDocument::findOrFail($id);
        $ciphertext = file_get_contents($this->testStorage.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $archive->encryptedPath));
        $this->assertNotSame($plaintext, $ciphertext);
        $this->assertSame(hash('sha256', $plaintext), $archive->checksum);
        $this->get('/api/v1/documents/'.$id.'/download')->assertOk()->assertContent($plaintext);
        $this->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertCount(1, $check->fresh()->linkedArchiveIds);
        $this->assertSame('open', $check->fresh()->correctiveStatus);
        $this->actingAs($auditor)->getJson('/api/v1/compliance-checks/'.$check->getKey().'?correctiveActions=1')->assertOk()
            ->assertJsonPath('data.displayStatus', 'open');
        $this->actingAs($person);
        $this->post('/api/v1/documents/upload', ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('bad.docx', 'PK-not-a-document'), 'checkId' => (string) $check->getKey(), 'referenceStandard' => 'ISO9001-9.2'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/v1/documents/upload', ['file' => \Illuminate\Http\UploadedFile::fake()->create('large.pdf', 20481), 'checkId' => (string) $check->getKey(), 'referenceStandard' => 'ISO9001-9.2'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs($other)->get('/auditee/finding-details/'.$check->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$id.'/download')->assertNotFound();
    }

    public function test_results_summary_filters_and_details_use_only_authorized_legacy_records(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Results Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $other = User::create(['fullName' => 'Other Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $base = ['auditorId' => $auditor->getKey(), 'auditeeId' => $person->getKey(), 'departmentId' => $audit->departmentId,
            'referenceStandard' => 'ISO9001-9.2', 'linkedArchiveIds' => []];
        $open = \App\Models\ComplianceCheck::create($base + ['checkCode' => 'RESULT-OPEN', 'result' => 'non_compliant', 'correctiveStatus' => 'open', 'remarks' => 'Released explanation']);
        \App\Models\ComplianceCheck::create($base + ['checkCode' => 'RESULT-CLOSED', 'result' => 'non_compliant', 'correctiveStatus' => 'closed']);
        \App\Models\ComplianceCheck::create($base + ['checkCode' => 'RESULT-COMPLIANT', 'result' => 'compliant']);
        \App\Models\ComplianceCheck::create(array_merge($base, ['auditeeId' => $other->getKey(), 'checkCode' => 'PRIVATE-RESULT', 'result' => 'non_compliant', 'correctiveStatus' => 'open']));
        $this->actingAs($person)->get('/auditee/my-findings')->assertOk()->assertViewHas('summary', ['total' => 3, 'nonconformities' => 2, 'openCars' => 1])->assertDontSee('PRIVATE-RESULT');
        $this->get('/auditee/my-findings?search=RESULT-OPEN&result=non_compliant&actionable=1')->assertOk()
            ->assertViewHas('checks', fn ($checks) => $checks->total() === 1)->assertSee('RESULT-OPEN')->assertDontSee('RESULT-CLOSED')
            ->assertViewHas('summary', fn ($summary) => $summary['total'] === 3);
        $this->get('/auditee/my-findings?archived=1')->assertOk()->assertSee('RESULT-CLOSED')->assertDontSee('RESULT-OPEN');
        $this->get('/auditee/my-findings?result=observation')->assertOk()->assertViewHas('checks', fn ($checks) => $checks->total() === 0);
        $this->get('/auditee/finding-details/'.$open->getKey())->assertRedirect('/auditee/my-findings?detail='.$open->getKey());
        $this->get('/auditee/finding-details/'.$open->getKey(), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertViewIs('auditee.result-detail-content')->assertDontSee('<html', false)
            ->assertSee('Released explanation')->assertSee('Check item / requirement')->assertSee('Provide Corrective Evidence')
            ->assertSee('data-result-detail', false)->assertSee('Evidence Reviewed')->assertSee('Review date: Not recorded');
        $this->postJson('/auditee/finding-details/'.$open->getKey().'/response', ['submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'method' => 'physical-original', 'availability' => 'available', 'notes' => 'Permitted original ready for review'])->assertOk()
            ->assertJsonPath('message', 'Corrective evidence saved; the CAR remains subject to authorized verification.');
        $this->assertSame('open', $open->fresh()->correctiveStatus);
        $this->postJson('/auditee/finding-details/'.$open->getKey().'/response', ['method' => 'physical-original'])->assertUnprocessable();
        $this->actingAs($other)->get('/auditee/finding-details/'.$open->getKey())->assertNotFound();
        $this->get('/auditee/finding-details/'.$open->getKey(), ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
        $this->postJson('/auditee/finding-details/'.$open->getKey().'/response', ['submissionKey' => (string) \Illuminate\Support\Str::uuid(),
            'method' => 'digital-reference', 'notes' => 'Unauthorized attempt'])->assertNotFound();
        $this->actingAs($person)->from('/auditee/my-findings')->get('/auditee/my-findings?search[]=bad')->assertRedirect('/auditee/my-findings')->assertSessionHasErrors('search');

        foreach (range(1, 3) as $number) {
            \App\Models\ComplianceCheck::create($base + ['checkCode' => 'RESULT-EXTRA-'.$number, 'result' => 'compliant']);
        }
        $this->get('/auditee/my-findings')->assertOk()
            ->assertViewHas('resultRows', fn ($rows) => $rows->perPage() === 5 && $rows->count() === 5 && $rows->total() === 6)
            ->assertSee('6 records')
            ->assertSee('Page 1 of 2');
        $this->get('/auditee/my-findings?page=2')->assertOk()
            ->assertViewHas('resultRows', fn ($rows) => $rows->count() === 1 && $rows->currentPage() === 2)
            ->assertSee('Page 2 of 2');
    }

    public function test_during_audit_authorized_file_uses_existing_private_storage(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'File Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => (string) $audit->departmentId]);
        $this->actingAs($auditor);
        $this->saveAction($audit, 'add', ['question' => 'File test'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/audits/'.$audit->getKey().'/requests', ['version' => $audit->fresh()->version, 'itemId' => $audit->fresh()->items[0]['id'], 'auditeeId' => (string) $person->getKey(),
            'description' => 'Authorized sample file', 'allowUpload' => '1', 'referenceStandard' => 'ISO9001-9.2'])->assertRedirect()->assertSessionHasNoErrors();
        $entry = $audit->fresh()->evidenceRequests[0];
        $archiveCountBeforeConflict = \App\Models\ArchiveDocument::count();
        $this->actingAs($person)->postJson('/auditee/evidence-requests/'.$audit->getKey().'/'.$entry['id'], ['version' => $audit->fresh()->version - 1,
            'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'action' => 'submit', 'method' => 'file', 'notes' => 'Keep this file response', 'copyAuthorized' => '1',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('stale.pdf', "%PDF-1.4\nStale")])->assertConflict();
        $this->assertSame($archiveCountBeforeConflict, \App\Models\ArchiveDocument::count(), 'Stale submissions are rejected before storing a file.');
        $this->actingAs($person)->post('/auditee/evidence-requests/'.$audit->getKey().'/'.$entry['id'], ['version' => $audit->fresh()->version,
            'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'action' => 'draft', 'method' => 'file', 'notes' => 'Permitted sample', 'copyAuthorized' => '1',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\nSample")])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotEmpty($audit->fresh()->evidenceRequests[0]['draft']['archiveId']);
        $this->post('/auditee/evidence-requests/'.$audit->getKey().'/'.$entry['id'], ['version' => $audit->fresh()->version,
            'submissionKey' => (string) \Illuminate\Support\Str::uuid(), 'action' => 'submit', 'method' => 'file', 'notes' => 'Submit saved file', 'copyAuthorized' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\ArchiveDocument::where('recordType', '!=', 'physical_reference')->count());
        $this->assertNotEmpty($audit->fresh()->evidenceRequests[0]['responses'][0]['archiveId']);
        $detailUrl = '/auditee/evidence-requests?requestId='.$entry['id'];
        $archiveId = $audit->fresh()->evidenceRequests[0]['responses'][0]['archiveId'];
        $this->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('/api/v1/documents/'.$archiveId.'/download')->assertDontSee('encryptedPath');
        // Even a stored link cannot expose an archive after its ownership changes.
        $archive = \App\Models\ArchiveDocument::findOrFail($archiveId);
        $archive->update(['uploadedByUserId' => $auditor->getKey()]);
        $this->get($detailUrl, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertDontSee('/api/v1/documents/'.$archiveId.'/download');
        $this->getJson('/api/v1/documents/'.$archiveId.'/download')->assertNotFound();
        $this->assertNull($audit->fresh()->items[0]['result']);
        $this->assertSame(0, \App\Models\ComplianceCheck::count());
    }

    public function test_stale_evidence_request_returns_to_the_form_with_entries_instead_of_an_error_page(): void
    {
        [$admin, $auditor, $audit] = $this->fixture();
        $person = User::create(['fullName' => 'Conflict Recipient', 'roleId' => 3, 'isActive' => true, 'departmentId' => $audit->departmentId]);
        $this->actingAs($auditor);
        $this->saveAction($audit, 'add', ['question' => 'Inspect the original record'])->assertRedirect()->assertSessionHasNoErrors();
        $workspace = '/audits/'.$audit->getKey();
        $data = ['version' => 1, 'workspaceAction' => 'request', 'itemId' => $audit->fresh()->items[0]['id'], 'auditeeId' => (string) $person->getKey(),
            'description' => 'Keep this authorized upload request', 'allowUpload' => '1', 'referenceStandard' => 'ISO9001-9.2'];
        $this->from($workspace)->post($workspace.'/requests', $data)->assertRedirect($workspace)->assertSessionHasErrors('version')
            ->assertSessionHasInput('description', $data['description'])->assertSessionHasInput('allowUpload', '1');
        $this->assertEmpty($audit->fresh()->evidenceRequests ?? []);
        $this->get($workspace)->assertOk()->assertSee('data-recovery="request"', false)->assertSee($data['description'])
            ->assertSee('value="1" checked', false);
        $this->postJson($workspace.'/requests', $data)->assertConflict();
        $data['version'] = $audit->fresh()->version;
        $this->post($workspace.'/requests', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(1, $audit->fresh()->evidenceRequests);
        $this->assertTrue((bool) $audit->fresh()->evidenceRequests[0]['allowUpload']);
    }
}
