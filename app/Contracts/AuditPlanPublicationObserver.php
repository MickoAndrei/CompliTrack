<?php

namespace App\Contracts;

use App\Models\ArchiveDocument;

interface AuditPlanPublicationObserver
{
    public function beforeCommit(ArchiveDocument $plan, array $createdAuditIds): void;
}
