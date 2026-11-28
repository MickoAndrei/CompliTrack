<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, AuditCycle, AuditPlan, User};
use App\Support\MongoId;
use Illuminate\Support\Collection;

class AuditCycleCatalog
{
    public function ids(iterable $values): array
    {
        $strings = collect($values)->map(fn ($id) => strtolower((string) $id))
            ->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/', $id))->unique()->values();
        return $strings->concat($strings->map(fn ($id) => MongoId::parse($id)))->all();
    }

    public function authorizedAudits(User $actor)
    {
        abort_unless($actor->isActive && in_array((int) $actor->roleId, [0, 1, 2, 3], true), 403);
        if ((int) $actor->roleId === 0) return Audit::query();
        if (in_array((int) $actor->roleId, [1, 2], true)) return app(AtlWorkspace::class)->audits($actor);
        $units = [];
        if (in_array($actor->archiveResponsibility, ['department_head', 'college_dean', 'college_secretary', 'cluster_administrator'], true)) {
            $units = app(QmsArchiveAccess::class)->organizationalUnits($actor, true)->get(['_id'])->modelKeys();
        }
        return Audit::where(function ($query) use ($actor, $units) {
            $query->where(fn ($query) => $query->whereIn('departmentId', $this->ids([$actor->departmentId]))
                ->where('evidenceRequests.auditeeId', (string) $actor->getKey()));
            if ($units) $query->orWhereIn('departmentId', $this->ids($units));
        });
    }

    public function available(User $actor): Collection
    {
        $audits = $this->authorizedAudits($actor);
        $query = AuditCycle::query();
        if ((int) $actor->roleId !== 0) {
            $records = $audits->get(['planId', 'auditCycleId']);
            $planIds = $records->pluck('planId');
            // An ATL can select a plan they already own before assignments are generated.
            if ((int) $actor->roleId === 1) {
                $owned = AuditPlan::where(function ($query) use ($actor) {
                    $query->whereIn('createdBy', $this->ids([$actor->getKey()]))->orWhereIn('preparedBy', $this->ids([$actor->getKey()]))
                        ->orWhere('header.auditTeamLeaderId', (string) $actor->getKey());
                })->get(['_id']);
                $planIds = $planIds->concat($owned->modelKeys());
            }
            $direct = app(RoleScopeService::class)->checks($actor)->whereNotNull('auditCycleId')->get(['auditCycleId'])->pluck('auditCycleId');
            $query->where(fn ($q) => $q->whereIn('sourcePlanId', $this->ids($planIds))
                ->orWhereIn('_id', $this->ids($records->pluck('auditCycleId')->concat($direct))));
        }
        return $query->orderBy('startDate', 'desc')->orderBy('_id', 'desc')->get();
    }

    public function describe(AuditCycle $cycle): array
    {
        return ['id' => (string) $cycle->getKey(), 'name' => $cycle->cycleName, 'code' => $cycle->cycleCode,
            'startDate' => $cycle->startDate, 'endDate' => $cycle->endDate, 'status' => $cycle->status,
            'historical' => in_array($cycle->status, ['closed', 'archived'], true) || ($cycle->endDate && $cycle->endDate < now()->toDateString()),
            'readOnly' => in_array($cycle->status, ['closed', 'archived'], true)];
    }

    public function catalog(User $actor): array
    {
        $cycles = $this->available($actor);
        $default = $cycles->firstWhere('status', 'active') ?? $cycles->first();
        return ['cycles' => $cycles->map(fn ($cycle) => $this->describe($cycle))->values(),
            'allowAll' => (int) $actor->roleId === 0, 'defaultId' => $default ? (string) $default->getKey() : ((int) $actor->roleId === 0 ? 'all' : 'none')];
    }

    /** Import only explicit plan schedules; folder names and record timestamps are not relationships. */
    public function syncPlan(ArchiveDocument|AuditPlan $plan, bool $write = true): ?AuditCycle
    {
        $payload = app(AuditPlanWorkflow::class)->planData($plan);
        $header = $payload['header'] ?? [];
        $start = $header['scheduleStart'] ?? null; $end = $header['scheduleEnd'] ?? null;
        $validDate = function ($date) {
            if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            return $parsed && $parsed->format('Y-m-d') === $date;
        };
        if (!$validDate($start) || !$validDate($end) || $end < $start) return null;
        $name = trim((string) ($plan->title ?: ($header['iqaNo'] ?? $plan->originalName)));
        if ($name === '') return null;
        $sourceKey = ($plan instanceof AuditPlan ? 'plan:' : 'archive:').(string) $plan->getKey();
        $cycle = AuditCycle::firstOrNew(['sourceKey' => $sourceKey]);
        $cycle->fill(['sourcePlanId' => $plan->getKey(), 'cycleName' => $name, 'cycleCode' => $header['iqaNo'] ?? $plan->iqaNo ?? $plan->documentReference,
            'startDate' => $start, 'endDate' => $end]);
        if (!$cycle->exists) {
            $cycle->status = ($payload['status'] ?? '') === 'accepted' ? ($start > now()->toDateString() ? 'upcoming' : 'active') : 'upcoming';
            $cycle->createdBy = $plan->createdBy ?? $plan->uploadedByUserId;
        }
        if ($cycle->status === 'upcoming' && ($payload['status'] ?? '') === 'accepted' && $start <= now()->toDateString()) $cycle->status = 'active';
        if ($write) $cycle->save();
        return $cycle;
    }

    public function sync(bool $write = false): array
    {
        if ($write) {
            \DB::connection('mongodb')->getMongoDB()->selectCollection('audit_cycles')->createIndex(['sourceKey' => 1],
                ['unique' => true, 'partialFilterExpression' => ['sourceKey' => ['$type' => 'string']], 'name' => 'audit_cycle_source_unique']);
        }
        $counts = ['matchedPlans' => 0, 'skippedPlans' => 0];
        $plans = AuditPlan::get()->concat(ArchiveDocument::where('ownershipVerified', true)->whereNotNull('auditPlan')->get());
        foreach ($plans as $plan) $counts[$this->syncPlan($plan, $write) ? 'matchedPlans' : 'skippedPlans']++;
        $counts['unassignedAudits'] = Audit::whereNull('planId')->whereNull('auditCycleId')->count();
        return $counts;
    }
}
