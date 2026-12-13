<?php

namespace Tests\Unit;

use App\Services\AuditPlanSchedule;
use PHPUnit\Framework\TestCase;

class AuditPlanScheduleTest extends TestCase
{
    public function test_only_dates_after_today_are_allowed_as_new_start_dates(): void
    {
        self::assertFalse(AuditPlanSchedule::isFutureStart('2026-12-01', '2026-12-02'));
        self::assertFalse(AuditPlanSchedule::isFutureStart('2026-12-02', '2026-12-02'));
        self::assertTrue(AuditPlanSchedule::isFutureStart('2026-12-03', '2026-12-02'));
        self::assertTrue(AuditPlanSchedule::isFutureStart('2027-01-01', '2026-12-31'));
        self::assertFalse(AuditPlanSchedule::isFutureStart('12/03/2026', '2026-12-02'));
    }
}
