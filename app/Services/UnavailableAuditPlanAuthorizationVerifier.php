<?php

namespace App\Services;

use App\Contracts\AuditPlanAuthorizationVerifier;
use App\Models\ArchiveDocument;
use App\Models\AuditPlanAuthorizationEvidence;

/** Production remains fail-closed until the institutional verification procedure is established. */
class UnavailableAuditPlanAuthorizationVerifier implements AuditPlanAuthorizationVerifier
{
    public function verified(ArchiveDocument $plan, AuditPlanAuthorizationEvidence $evidence): bool
    {
        return false;
    }
}
