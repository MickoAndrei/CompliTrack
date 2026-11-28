<?php

namespace App\Services;

use App\Models\{Audit, AuditCycle, ComplianceCheck, User};
use Illuminate\Http\Request;

/** An additional filter; callers must always supply their existing authorized query. */
class DashboardCycle
{
    private ?array $auditIds = null;
    public function __construct(public readonly string $id, public readonly ?AuditCycle $cycle = null) {}

    public static function fromRequest(Request $request, bool $required = false): ?self
    {
        if (!$request->has('auditCycleId') && !$required) return null;
        $id = $request->validate([
            'auditCycleId' => ['required', 'string', 'regex:/\A(all|none|[a-fA-F0-9]{24})\z/'],
        ])['auditCycleId'];
        $actor = $request->user();
        abort_unless($actor && $actor->isActive, 403);
        if ($id === 'all') { abort_unless((int) $actor->roleId === 0, 403, 'Consolidated audit cycles are unavailable for this account.'); return new self('all'); }
        if ($id === 'none') return new self('none');
        $cycle = app(AuditCycleCatalog::class)->available($actor)->first(fn ($cycle) => (string) $cycle->getKey() === strtolower($id));
        abort_unless($cycle, 403, 'This audit cycle is unavailable for your account.');
        return new self(strtolower($id), $cycle);
    }

    private function ids(iterable $values): array { return app(AuditCycleCatalog::class)->ids($values); }
    public function audits($query)
    {
        if ($this->id === 'all') return $query;
        if (!$this->cycle) return $query->whereRaw(['_id' => null]);
        return $query->where(function ($q) {
            $q->whereIn('auditCycleId', $this->ids([$this->id]));
            if ($this->cycle->sourcePlanId) $q->orWhere(fn ($q) => $q->whereNull('auditCycleId')->whereIn('planId', $this->ids([$this->cycle->sourcePlanId])));
        });
    }
    public function auditIds(): array
    {
        return $this->auditIds ??= $this->ids($this->audits(Audit::query())->get(['_id'])->modelKeys());
    }
    public function checks($query)
    {
        if ($this->id === 'all') return $query;
        if (!$this->cycle) return $query->whereRaw(['_id' => null]);
        return $query->where(fn ($q) => $q->whereIn('auditCycleId', $this->ids([$this->id]))
            ->orWhere(fn ($q) => $q->whereNull('auditCycleId')->whereIn('sourceAuditId', $this->auditIds())));
    }
    public function documents($query)
    {
        if ($this->id === 'all') return $query;
        if (!$this->cycle) return $query->whereRaw(['_id' => null]);
        $audits = $this->audits(Audit::query())->get();
        $filter = app(QmsAuditArchive::class)->evidenceFilter($audits->all());
        return $query->where(fn ($q) => $q->whereIn('auditCycleId', $this->ids([$this->id]))
            ->orWhere(fn ($q) => $q->whereNull('auditCycleId')->whereRaw($filter)));
    }
    public function notifications($query, User $actor)
    {
        if ($this->id === 'all') return $query;
        $checks = $this->checks(app(RoleScopeService::class)->checks($actor))->get(['_id'])->modelKeys();
        $audits = $this->audits(app(AuditCycleCatalog::class)->authorizedAudits($actor))->get(['evidenceRequests']);
        $keys = $audits->flatMap(fn ($audit) => collect($audit->evidenceRequests ?? [])->flatMap(fn ($entry) => ['request:'.$entry['id'], 'published:'.$entry['id']]));
        return $query->where(fn ($q) => $q->whereIn('relatedCheckId', $this->ids($checks))->orWhereIn('dedupeKey', $keys->all()));
    }
    public function metadata(): array { return ['auditCycleId' => $this->id, 'readOnly' => $this->cycle && in_array($this->cycle->status, ['closed', 'archived'], true)]; }
}
