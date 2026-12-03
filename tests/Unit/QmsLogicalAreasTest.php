<?php

namespace Tests\Unit;

use App\Services\QmsLogicalAreas;
use PHPUnit\Framework\TestCase;

class QmsLogicalAreasTest extends TestCase
{
    public function test_five_explicit_logical_areas_do_not_infer_unknown_values(): void
    {
        $areas = new QmsLogicalAreas();
        self::assertSame(['Reference Standards', 'Forms and Templates', 'Organizational Documents', 'Audit Cycles', 'Document Archives'], array_values(QmsLogicalAreas::AREAS));
        foreach (array_keys(QmsLogicalAreas::AREAS) as $key) { self::assertTrue($areas->valid($key)); }
        self::assertFalse($areas->valid(null));
        self::assertFalse($areas->valid('Approved Audit Plan'));
        self::assertFalse($areas->valid('audit_cycles/John Smith'));
    }
}
