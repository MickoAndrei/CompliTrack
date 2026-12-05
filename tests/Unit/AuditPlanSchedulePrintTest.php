<?php

namespace Tests\Unit;

use App\Models\ArchiveDocument;
use Tests\TestCase;

class AuditPlanSchedulePrintTest extends TestCase
{
    public function test_edit_and_read_only_schedule_tables_render(): void
    {
        $edit = view('audit-plans.schedule-table', ['scheduleMode' => 'edit'])->render();
        $details = view('audit-plans.schedule-table', ['scheduleMode' => 'details'])->render();
        $this->assertStringContainsString('scheduleRows(day, scheduleHeader)', $edit);
        $this->assertStringNotContainsString('Select secretary', $edit);
        $this->assertStringNotContainsString('Secretary:', $edit);
        $this->assertStringContainsString('scheduleDaysFor(row.plan.header)', $details);
        $this->assertStringNotContainsString('Select secretary', $details);
        $this->assertSame(1, substr_count($details, 'Secretary:'));
        $this->assertStringNotContainsString('Not assigned', $details);
    }

    public function test_printed_schedule_groups_each_day_and_keeps_meeting_and_lunch_rows(): void
    {
        $header = [
            'scheduleStart' => '2026-12-07', 'scheduleEnd' => '2026-12-08',
            'unitIds' => ['unit'], 'secretaryId' => 'auditor', 'dailySecretaries' => [],
            'referenceRevisions' => [['revisionId' => 'revision', 'reference' => 'DPM-001', 'revisionNumber' => 2]],
            'scheduleEntries' => [
                ['id' => 'meeting', 'date' => '2026-12-07', 'startTime' => '08:00', 'endTime' => '09:00', 'type' => 'meeting', 'meetingTitle' => 'Opening meeting'],
                ['id' => 'audit', 'date' => '2026-12-07', 'startTime' => '09:00', 'endTime' => '10:00', 'type' => 'audit_session',
                    'unitId' => 'unit', 'auditorIds' => ['auditor'], 'controlledRevisionIds' => ['revision'], 'referenceStandards' => 'ISO 9001'],
            ],
        ];
        $snapshot = ['header' => $header, 'planVersion' => 1, 'planState' => 'draft', 'snapshotHash' => 'hash',
            'document' => ['canonicalId' => 'document', 'revisionId' => 'revision', 'revisionNumber' => 1, 'checksum' => 'checksum']];
        $html = view('audit-plans.export', ['document' => new ArchiveDocument(), 'snapshot' => $snapshot,
            'unitNames' => collect(['unit' => 'Dean Office']), 'reviewerNames' => collect(), 'campusName' => 'Campus',
            'personNames' => collect(['auditor' => 'Auditor Name']), 'groupNames' => collect(), 'preparedByName' => 'ATL'])->render();

        $this->assertStringContainsString('Day 1: December 7, 2026 Monday', $html);
        $this->assertStringContainsString('Secretary:</strong> Auditor Name', $html);
        $this->assertSame(1, substr_count($html, 'Secretary:'));
        $this->assertStringContainsString('Day 2: December 8, 2026 Tuesday', $html);
        $this->assertStringContainsString('colspan="3" style="text-align:center">Opening meeting', $html);
        $this->assertStringContainsString('12:00 NOON', $html);
        $this->assertStringContainsString('Lunch Break', $html);
        $this->assertStringContainsString('DPM-001 · R2', $html);
        $this->assertStringContainsString('ISO 9001', $html);
        $this->assertStringNotContainsString('Applicable standards:', $html);
        $this->assertStringNotContainsString('DPM / SCP:', $html);
    }
}
