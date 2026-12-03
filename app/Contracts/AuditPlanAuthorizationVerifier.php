<?php

namespace App\Contracts;

use App\Models\ArchiveDocument;
use App\Models\AuditPlanAuthorizationEvidence;

interface AuditPlanAuthorizationVerifier
{
    public function verified(ArchiveDocument $plan, AuditPlanAuthorizationEvidence $evidence): bool;
}
