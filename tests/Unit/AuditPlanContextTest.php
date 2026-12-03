<?php

namespace Tests\Unit;

use App\Services\AuditPlanContext;
use PHPUnit\Framework\TestCase;

class AuditPlanContextTest extends TestCase
{
    public function test_campus_requires_consistent_recorded_relationships(): void
    {
        self::assertSame('campus', AuditPlanContext::campusId('campus', 'campus'));
        self::assertSame('campus', AuditPlanContext::campusId(null, 'campus'));
        self::assertNull(AuditPlanContext::campusId('a', 'b'));
        self::assertNull(AuditPlanContext::campusId(null, null));
    }
}
