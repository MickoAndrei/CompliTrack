<?php

return [
    'universityKey' => 'ustp',
    'universityName' => 'University of Science and Technology of Southern Philippines',
    // Compatibility resolver for existing records only. Not an authorization rule.
    'pilotCollegeCode' => env('ORGANIZATION_PILOT_COLLEGE_CODE', 'CET'),
    'pilotCampusAliases' => ['Claveria', 'USTP Claveria', 'USTP Claveria Campus'],
];
