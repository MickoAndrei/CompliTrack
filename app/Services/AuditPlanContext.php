<?php

namespace App\Services;

class AuditPlanContext
{
    public static function campusId(mixed $unitCampusId, mixed $collegeCampusId): ?string
    {
        $unit = (string) $unitCampusId;
        $college = (string) $collegeCampusId;
        if ($unit !== '' && $college !== '' && $unit !== $college) { return null; }
        return $unit !== '' ? $unit : ($college !== '' ? $college : null);
    }
}
