<?php

namespace App\Services;

use App\Models\{Audit, ComplianceCheck, User};
use App\Support\MongoId;
use Illuminate\Support\Carbon;

class AtlWorkspace
{
    public function __construct(private RoleScopeService $scopes, private QmsArchiveAccess $archives) {}

    // The same assignment boundary is used by dashboards, review reads and review writes.
    public function audits(User $actor)
    {
        abort_unless($actor->isActive && in_array((int) $actor->roleId, [1, 2], true), 403);
        $ids = (int) $actor->roleId === 2 ? app(OrganizationScope::class)->units(true)->whereIn('_id', app(OrganizationScope::class)->values(app(QmsRepositoryPolicy::class)->auditorUnitIds($actor)))->get(['_id'])->modelKeys()
            : app(OrganizationScope::class)->units(true)->get(['_id'])->modelKeys();
        $query = Audit::whereIn((int) $actor->roleId === 2 ? 'auditorId' : 'reviewerId', [MongoId::parse((string) $actor->getKey()), (string) $actor->getKey()])
            ->whereIn('departmentId', app(OrganizationScope::class)->values($ids));
        if ((int) $actor->roleId === 2) { $query->whereNotIn('status', ['cancelled', 'revoked']); }
        return $query;
    }

    public function cars(User $actor)
    {
        $this->authorize($actor);
        return $this->scopes->checks($actor)->where('result', 'non_compliant')
            ->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues([
                'open', 'in_progress', 'awaiting_verification', 'returned_for_revision',
                'closure_recommended', 'atl_endorsed', 'pending_official_closure', 'officially_closed', 'closed',
            ]));
    }

    public function dashboard(User $actor, int $page = 1, int $perPage = 5, string $cycle = 'all'): array
    {
        $this->authorize($actor);
        $audits = $this->audits($actor)->get(['auditCode', 'title', 'departmentId', 'departmentName', 'auditorId',
            'cycle', 'iqaNumber', 'scheduleStart', 'schedule', 'status', 'items.result', 'updatedAt']);
        $cars = $this->cars($actor)->get(['checkCode', 'departmentId', 'correctiveStatus', 'dueDate', 'sourceAuditId']);
        ['audits' => $audits, 'checks' => $cars, 'filter' => $filter] = app(DashboardAuditFilter::class)->apply($audits, $cars, $cycle);
        $departments = $this->scopes->departments($actor)->orderBy('departmentName')->get(['departmentName', 'unitType']);
        $names = $departments->mapWithKeys(fn ($d) => [(string) $d->getKey() => $d->departmentName]);
        $people = User::whereIn('_id', $this->archives->ids($audits->pluck('auditorId')->all()))->get(['fullName'])
            ->mapWithKeys(fn ($u) => [(string) $u->getKey() => $u->fullName]);
        $assignments = $audits->sortByDesc('updatedAt')->map(fn ($audit) => [
            'id' => (string) $audit->getKey(), 'reference' => $audit->auditCode, 'title' => $audit->title,
            'department' => $names[(string) $audit->departmentId] ?? $audit->departmentName ?? 'Department unavailable',
            'auditor' => $people[(string) $audit->auditorId] ?? 'Account unavailable', 'status' => $audit->status,
            'schedule' => $audit->schedule, 'progress' => AuditChecklist::progress($audit->items ?? []),
        ])->values();
        $openCars = $cars->whereIn('correctiveStatus', ['open', 'in_progress', 'awaiting_verification',
            'returned_for_revision', 'closure_recommended', 'atl_endorsed', 'pending_official_closure']);
        $overdue = $openCars->filter(fn ($car) => $this->isOverdue($car));
        $attention = $assignments->whereIn('status', ['submitted', 'returned'])->sortBy(fn ($a) => $a['status'] === 'submitted' ? 0 : 1)
            ->take(10)->map(fn ($audit) => ['kind' => 'audit', 'id' => $audit['id'], 'reference' => $audit['reference'],
                'department' => $audit['department'], 'reason' => $audit['status'] === 'submitted' ? 'Pending audit review' : 'Returned submission — follow up with auditor', 'status' => $audit['status']]);
        $attention = $attention->concat($overdue->sortBy('dueDate')->take(10)->map(fn ($car) => [
            'kind' => 'car', 'id' => (string) $car->getKey(), 'reference' => $car->checkCode,
            'department' => $names[(string) $car->departmentId] ?? 'Department unavailable',
            'reason' => 'Overdue corrective action', 'status' => $car->correctiveStatus,
        ]))->values();
        $acceptedByUnit = $audits->where('status', 'accepted')->groupBy(fn ($audit) => (string) $audit->departmentId);
        $comparison = $departments->whereIn('unitType', ['academic_department', 'office', 'system_office'])->map(function ($department) use ($acceptedByUnit) {
            $completed = $acceptedByUnit->get((string) $department->getKey(), collect());
            $counts = ['N' => 0, 'C' => 0, 'O' => 0];
            foreach ($completed as $audit) {
                foreach ($audit->items ?? [] as $item) { if (isset($counts[$item['result'] ?? ''])) { $counts[$item['result']]++; } }
            }
            $applicable = $counts['C'] + $counts['N'];
            return ['id' => (string) $department->getKey(), 'name' => $department->departmentName, 'counts' => $counts,
                'completedAudits' => $completed->count(), 'percentage' => $applicable ? round(100 * $counts['C'] / $applicable, 1) : null];
        })->values();
        $perPage = in_array($perPage, [5, 10, 20, 50, 100], true) ? $perPage : 5;
        $pages = max(1, (int) ceil($assignments->count() / $perPage));
        $page = max(1, min($page, $pages));
        return ['stats' => ['activeAudits' => $audits->whereIn('status', ['draft', 'ready', 'submitted', 'returned'])->count(),
            'pendingReviews' => $audits->where('status', 'submitted')->count(), 'openCars' => $openCars->count(), 'overdueCars' => $overdue->count()],
            'people' => ['auditors' => $this->scopes->users($actor)->where('roleId', 2)->where('isActive', true)->count(),
                'auditees' => $this->scopes->users($actor)->where('roleId', 3)->where('isActive', true)->count()],
            'attention' => $attention, 'assignments' => $assignments->slice(($page - 1) * $perPage, $perPage)->values(),
            'assignmentPages' => $pages, 'assignmentPage' => $page, 'assignmentTotal' => $assignments->count(),
            'assignmentPerPage' => $perPage, 'departmentCompliance' => $comparison,
            'auditFilter' => $filter, 'generatedAt' => now()->toIso8601String()];
    }

    public function isOverdue(ComplianceCheck $car): bool
    {
        return in_array($car->correctiveStatus, ['open', 'in_progress', 'awaiting_verification', 'returned_for_revision',
            'closure_recommended', 'atl_endorsed', 'pending_official_closure'], true) && $car->dueDate
            && $car->dueDate->copy()->timezone(config('system.timezone', config('app.timezone')))->endOfDay()->isPast();
    }

    public function verification(ComplianceCheck $car): string
    {
        if (!in_array($car->correctiveStatus, ['officially_closed', 'closed'], true)) {
            return match ($car->correctiveStatus) {
                'awaiting_verification' => 'Awaiting independent verification',
                'closure_recommended' => 'Verification passed; closure recommended',
                'atl_endorsed' => 'ATL concurrence recorded; official closure pending',
                'pending_official_closure' => 'Official closure evidence pending',
                default => 'Action pending',
            };
        }
        $closure = collect($car->statusHistory ?? [])->whereIn('status', ['officially_closed', 'closed'])->last();
        return $car->correctiveStatus === 'closed'
            ? (trim($closure['remarks'] ?? '') !== '' ? 'Legacy closure record' : 'Legacy closure; verification not recorded')
            : 'Official closure evidence recorded';
    }

    public function evidence(User $actor, array $ids): array
    {
        $ids = $this->archives->ids($ids);
        if (!$ids) { return []; }
        $downloadable = $this->archives->documents($actor, true)->whereIn('_id', $ids)->get(['_id'])->map(fn ($a) => (string) $a->getKey())->all();
        return $this->archives->documents($actor)->whereIn('_id', $ids)->get(['title', 'originalName', 'fileCode'])
            ->map(fn ($a) => ['id' => (string) $a->getKey(), 'name' => $a->title ?: $a->originalName ?: $a->fileCode,
                'fileName' => in_array((string) $a->getKey(), $downloadable, true) ? $a->originalName : null,
                'canDownload' => in_array((string) $a->getKey(), $downloadable, true)])->all();
    }

    public static function date(mixed $value): string
    {
        return \App\Support\PortalDate::format($value);
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 1, 403);
    }
}
