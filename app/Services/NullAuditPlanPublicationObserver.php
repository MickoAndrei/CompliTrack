<?php

namespace App\Services;

use App\Contracts\AuditPlanPublicationObserver;
use App\Models\ArchiveDocument;

class NullAuditPlanPublicationObserver implements AuditPlanPublicationObserver
{
    public function beforeCommit(ArchiveDocument $plan, array $createdAuditIds): void {}
}
