<?php

namespace Tests\Unit;

use App\Services\AuditReviewQueue;
use PHPUnit\Framework\TestCase;

class AuditReviewConsolidationTest extends TestCase
{
    public function test_consolidation_sums_each_audit_in_its_group(): void
    {
        $base = ['cycle' => '2026', 'campus' => 'Main', 'unit' => 'Office', 'process' => 'Records'];
        $rows = collect([
            $base + ['audits' => 1, 'N' => 2, 'C' => 3, 'O' => 1],
            $base + ['audits' => 1, 'N' => 4, 'C' => 1, 'O' => 2],
            array_replace($base, ['unit' => 'Other']) + ['audits' => 1, 'N' => 0, 'C' => 5, 'O' => 0],
        ]);

        $result = AuditReviewQueue::consolidateRows($rows)->keyBy('unit');

        $this->assertSame(2, $result['Office']['audits']);
        $this->assertSame(6, $result['Office']['N']);
        $this->assertSame(4, $result['Office']['C']);
        $this->assertSame(3, $result['Office']['O']);
        $this->assertSame(1, $result['Other']['audits']);
        $this->assertSame(5, $result['Other']['C']);
    }

    public function test_group_names_containing_separator_characters_do_not_collide(): void
    {
        $rows = collect([
            ['cycle' => 'A|B', 'campus' => 'C', 'unit' => 'D', 'process' => 'E', 'audits' => 1, 'N' => 0, 'C' => 1, 'O' => 0],
            ['cycle' => 'A', 'campus' => 'B|C', 'unit' => 'D', 'process' => 'E', 'audits' => 1, 'N' => 0, 'C' => 1, 'O' => 0],
        ]);

        $this->assertCount(2, AuditReviewQueue::consolidateRows($rows));
    }
}
