<?php
namespace App\Services;
use App\Models\{Audit, ComplianceCheck, User};
class QmsOversightService
{
    public function summary(User $actor, ?DashboardCycle $cycle = null): ?array
    {
        if (!$actor->isActive || (int) $actor->roleId !== 3 || !in_array($actor->archiveResponsibility,
            ['department_head', 'college_dean', 'college_secretary', 'cluster_administrator'], true)) { return null; }
        $access = app(QmsArchiveAccess::class);
        $units = $access->organizationalUnits($actor, true)->get(['departmentName']);
        $ids = $access->ids($units->map(fn ($unit) => $unit->getKey())->all());
        $auditQuery = Audit::whereIn('departmentId', $ids);
        $checkQuery = ComplianceCheck::whereIn('departmentId', $ids);
        $audits = ($cycle ? $cycle->audits($auditQuery) : $auditQuery)->get(['auditCode', 'departmentName', 'status']);
        $checks = ($cycle ? $cycle->checks($checkQuery) : $checkQuery)->get(['correctiveStatus']);
        return ['responsibility' => ucwords(str_replace('_', ' ', $actor->archiveResponsibility)), 'units' => $units->count(), 'audits' => $audits->count(),
            'openCars' => $checks->whereIn('correctiveStatus', ['open', 'in_progress', 'awaiting_verification', 'returned_for_revision'])->count(),
            'records' => $audits->map(fn ($audit) => ['reference' => $audit->auditCode, 'department' => $audit->departmentName,
                'status' => \App\Support\AuditStatus::label($audit->status), 'statusValue' => $audit->status])->values()];
    }
}
