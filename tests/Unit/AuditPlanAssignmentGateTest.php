<?php

namespace Tests\Unit;

use App\Services\AuditAssignment;
use App\Services\AuditPlanWorkflow;
use Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuditPlanAssignmentGateTest extends TestCase
{
    public function test_authorized_snapshot_must_match_proposed_assignments(): void
    {
        $service = new AuditAssignment();
        $assignment = [['unitId' => 'unit', 'auditorId' => 'auditor', 'schedule' => '2026-12-01']];
        self::assertTrue($service->assignmentSelectionsMatch(['assignments' => $assignment], ['assignments' => $assignment]));
        self::assertFalse($service->assignmentSelectionsMatch(['assignments' => $assignment], ['assignments' => []]));
        self::assertTrue($service->assignmentSelectionsMatch([], []));
    }

    public function test_existing_multi_auditor_mapping_is_retained_but_new_mapping_is_rejected(): void
    {
        $workflow = new AuditPlanWorkflow();
        $old = ['id' => 'legacy', 'type' => 'audit_session', 'unitId' => 'unit', 'auditorIds' => ['a', 'b']];
        $workflow->validateSingleAuditorEntries([$old], [$old]);
        $workflow->validateSingleAuditorEntries([array_replace($old, ['auditorIds' => ['a']])], [$old]);
        $this->expectException(HttpException::class);
        $workflow->validateSingleAuditorEntries([array_replace($old, ['unitId' => 'another'])], [$old]);
    }

    public function test_new_multi_auditor_session_is_rejected(): void
    {
        $this->expectException(HttpException::class);
        (new AuditPlanWorkflow())->validateSingleAuditorEntries([
            ['id' => 'new', 'type' => 'audit_session', 'unitId' => 'unit', 'auditorIds' => ['a', 'b']],
        ]);
    }

    public function test_schedule_allows_adjacent_and_existing_overlapping_entries(): void
    {
        $service = new AuditPlanWorkflow();
        $first = ['id' => 'a', 'type' => 'meeting', 'date' => '2026-12-07', 'startTime' => '08:00', 'endTime' => '09:00'];
        $second = ['id' => 'b', 'type' => 'meeting', 'date' => '2026-12-07', 'startTime' => '09:00', 'endTime' => '10:00'];
        $service->validateSingleAuditorEntries([$first, $second]);
        $overlap = array_replace($second, ['startTime' => '08:30']);
        $service->validateSingleAuditorEntries([$first, $overlap], [$first, $overlap]);
        $this->expectException(HttpException::class);
        $service->validateSingleAuditorEntries([$first, $overlap], [$first, $second]);
    }
}
