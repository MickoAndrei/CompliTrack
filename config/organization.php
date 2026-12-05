<?php

return [
    // Deferred — Pending Institutional Validation. Deployment configuration only;
    // never accept this switch from an account or API payload.
    'institutionalGovernanceEnabled' => env('ORGANIZATION_INSTITUTIONAL_GOVERNANCE_ENABLED', false),
    'universityKey' => 'ustp',
    'universityName' => 'University of Science and Technology of Southern Philippines',
    // Compatibility resolver for existing records only. Not an authorization rule.
    'pilotCollegeCode' => env('ORGANIZATION_PILOT_COLLEGE_CODE', 'CET'),
    'pilotCampusAliases' => ['Claveria', 'USTP Claveria', 'USTP Claveria Campus'],
];
