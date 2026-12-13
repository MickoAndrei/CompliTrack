<?php

namespace App\Services;

class AuditPlanSchedule
{
    public static function isFutureStart(string $start, string $today): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 && $start > $today;
    }
}
