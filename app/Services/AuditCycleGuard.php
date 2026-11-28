<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, AuditCycle, AuditPlan, ComplianceCheck};

class AuditCycleGuard
{
    public function readOnly(Audit|ComplianceCheck|AuditPlan|ArchiveDocument $record): bool
    {
        $catalog = app(AuditCycleCatalog::class);
        $cycleIds = $catalog->ids([$record->auditCycleId]);
        $planIds = [];
        if ($record instanceof Audit) $planIds = $catalog->ids([$record->planId]);
        elseif ($record instanceof AuditPlan) $planIds = $catalog->ids([$record->getKey()]);
        elseif ($record instanceof ComplianceCheck && $record->sourceAuditId) {
            $audit = Audit::whereIn('_id', $catalog->ids([$record->sourceAuditId]))->first();
            if ($audit && $this->readOnly($audit)) return true;
        } elseif ($record instanceof ArchiveDocument) {
            $planIds = $catalog->ids([$record->getKey()]);
            $audits = Audit::whereIn('_id', $catalog->ids([$record->auditId, ...($record->sharedAuditIds ?? [])]))->get();
            foreach ($audits as $audit) if ($this->readOnly($audit)) return true;
        }
        return AuditCycle::whereIn('status', ['closed', 'archived'])->where(fn ($q) => $q->whereIn('_id', $cycleIds)->orWhereIn('sourcePlanId', $planIds))->exists();
    }
    public function ensureWritable(Audit|ComplianceCheck|AuditPlan|ArchiveDocument $record): void
    {
        abort_if($this->readOnly($record), 403, 'This audit cycle is closed or archived and is read-only.');
    }
}
