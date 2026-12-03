<?php

namespace Tests\Support;

use App\Models\{College, Department};

/** Explicit organization links for isolated legacy CET workflow fixtures. */
trait ConfiguresPilotRegistry
{
    private function configurePilotRegistry(iterable $units): College
    {
        if (!app()->environment('testing') || getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') {
            throw new \LogicException('Synthetic fixture configuration is test-only.');
        }
        $college = College::firstOrCreate(['collegeCode' => 'CET', 'campusName' => 'Claveria'],
            ['collegeName' => 'College of Engineering and Technology', 'isActive' => true, 'pilotEnabled' => true]);
        foreach ($units as $unit) {
            $unit->update(['collegeId' => $college->getKey(), 'ownershipVerified' => $unit->ownershipVerified ?? true,
                'isActive' => $unit->isActive ?? true]);
        }
        return $college;
    }
}
