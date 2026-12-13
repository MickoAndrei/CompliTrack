<?php

namespace Tests\Feature;

use App\Models\{ComplianceCheck, User};
use App\Services\CorrectiveActionWorkflow as Workflow;
use Illuminate\Http\Request;
use Tests\TestCase;

class MobileCarWorkflowTest extends TestCase
{
    public function test_auditee_header_and_timeline_use_the_register_labels_and_recorded_actions(): void
    {
        $owner = new User();
        $owner->roleId = 3;
        $owner->isActive = true;
        $id = str_repeat('a', 24);
        $owner->setAttribute('_id', $id);
        $check = new ComplianceCheck(['result' => 'non_compliant', 'correctiveStatus' => 'open',
            'checkCode' => 'CAR-2026-0001', 'auditeeId' => $id,
            'carLog' => ['issue' => 'Missing record', 'assignedTo' => 'Test owner', 'remarks' => 'Other register field'],
            'statusHistory' => [
                ['status' => 'proposed', 'changedByUserId' => 'reviewer', 'remarks' => 'Submitted for approval.'],
                ['status' => 'open', 'changedByUserId' => 'reviewer', 'remarks' => 'Issued.'],
            ]]);
        $check->verificationHistory = [['result' => 'fail', 'remarks' => 'Incomplete', 'additionalAction' => 'Revise']];
        $presenter = new class(app(\App\Services\RoleScopeService::class), app(\App\Services\QmsArchiveAccess::class))
            extends \App\Services\CorrectiveActionPresenter {
            protected function context(\Illuminate\Support\Collection $checks, User $actor): array
            {
                $reviewer = new User();
                $reviewer->setAttribute('_id', 'reviewer');
                $reviewer->fullName = 'Test reviewer';
                $reviewer->roleId = 2;

                return ['people' => collect(['reviewer' => $reviewer]), 'audits' => collect(),
                    'archives' => collect(), 'departments' => collect()];
            }
        };
        $result = $presenter->auditeePresentation($owner, $check);
        $this->assertSame('Fail / Action', $result['carSummary']['verification']);
        $this->assertSame('Missing record', $result['carSummary']['official']['Issue']);
        $this->assertArrayNotHasKey('Remarks', $result['carSummary']['official']);
        $this->assertSame('Pending ATL Approval', $result['timeline'][0]['label']);
        $this->assertSame('Test reviewer', $result['timeline'][0]['actor']);
        $this->assertSame('Submitted for approval.', $result['timeline'][0]['remarks']);
        $this->assertSame('Issued / Open', $result['timeline'][1]['label']);
        $this->assertSame('upcoming', $result['timeline'][2]['state']);
    }

    public function test_mobile_actions_use_portal_role_boundaries(): void
    {
        $id = str_repeat('a', 24);
        foreach ([
            "auditee/finding-details/$id/acknowledge-part-1" => 3,
            "auditee/finding-details/$id/corrective-action" => 3,
            "auditor/cars/$id/plan-review" => 2,
            "auditor/cars/$id/release" => 2,
            "admin/cars/$id/issue-part-1" => 1,
        ] as $path => $role) {
            $route = app('router')->getRoutes()->match(Request::create('/api/v1/'.$path, 'POST'));
            $this->assertContains('role:'.$role, $route->middleware());
            $this->assertContains('auth:sanctum,api', $route->middleware());
        }
    }

    public function test_only_an_active_owner_can_progress_an_issued_car(): void
    {
        $id = str_repeat('a', 24);
        $dept = str_repeat('b', 24);
        $user = (new User)->forceFill(['_id' => $id, 'departmentId' => $dept, 'isActive' => true, 'roleId' => 3]);
        $check = (new ComplianceCheck)->forceFill(['auditeeId' => $id, 'departmentId' => $dept, 'workflowVersion' => 3,
            'result' => 'non_compliant', 'correctiveStatus' => 'open']);
        $stage = fn () => Workflow::auditeeStage($user, $check);
        $this->assertSame('read_only', $stage());
        $check->issuedAt = now();
        $this->assertSame('acknowledge', $stage());
        $check->acknowledgedAt = now();
        $check->correctiveStatus = 'in_progress';
        $this->assertSame('plan', $stage());
        foreach (['pending' => 'pending', 'returned' => 'plan', 'approved' => 'approved'] as $decision => $expected) {
            $check->planReview = compact('decision');
            $this->assertSame($expected, $stage());
            $this->assertSame($decision === 'approved', Workflow::acceptsEvidence($check));
        }
        foreach ([0, 1, 2] as $role) {
            $user->roleId = $role;
            $this->assertSame('read_only', $stage());
        }
        $user->roleId = 3;
        $user->isActive = false;
        $this->assertSame('read_only', $stage());
        $user->isActive = true;
        $user->departmentId = $id;
        $this->assertSame('read_only', $stage());
        $user->departmentId = $dept;
        $check->auditeeId = $dept;
        $this->assertSame('read_only', $stage());
        $check->auditeeId = $id;
        foreach (['awaiting_verification', 'officially_closed'] as $status) {
            $check->correctiveStatus = $status;
            $this->assertSame('read_only', $stage());
        }
    }
}
