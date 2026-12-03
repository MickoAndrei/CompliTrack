<?php

namespace Tests\Unit;

use App\Models\ArchiveDocument;
use App\Services\AuditAssignment;
use PHPUnit\Framework\TestCase;

class AuditPlanAssignmentGateTest extends TestCase
{
    public function test_proposed_assignments_cannot_use_the_legacy_manual_activation_path(): void
    {
        $plan = new ArchiveDocument();
        $plan->auditPlan = ['header' => ['assignments' => [['unitId' => 'unit', 'auditorId' => 'auditor']]]];
        self::assertFalse((new AuditAssignment())->legacyManualAssignmentAllowed($plan));
        $plan->auditPlan = ['header' => []];
        self::assertTrue((new AuditAssignment())->legacyManualAssignmentAllowed($plan));
        $plan->auditPlan = ['workflowSchema' => 2, 'header' => []];
        self::assertFalse((new AuditAssignment())->legacyManualAssignmentAllowed($plan));
    }

    public function test_authorized_snapshot_must_match_proposed_assignments(): void
    {
        $service = new AuditAssignment();
        $assignment = [['unitId' => 'unit', 'auditorId' => 'auditor', 'schedule' => '2026-12-01']];
        self::assertTrue($service->assignmentSelectionsMatch(['assignments' => $assignment], ['assignments' => $assignment]));
        self::assertFalse($service->assignmentSelectionsMatch(['assignments' => $assignment], ['assignments' => []]));
        self::assertTrue($service->assignmentSelectionsMatch([], []));
    }
}
