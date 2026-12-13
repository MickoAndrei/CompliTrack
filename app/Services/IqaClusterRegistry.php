<?php

namespace App\Services;

use App\Models\{College, IqaCluster, IqaClusterMembership, User};
use App\Support\MongoId;
use Illuminate\Support\Facades\Validator;

/** One registry resolver; names and historical configuration keys never establish relationships. */
class IqaClusterRegistry
{
    public function cluster(?string $id): ?IqaCluster
    {
        return preg_match('/^[a-f0-9]{24}$/i', $id ?? '') ? IqaCluster::find(MongoId::parse($id)) : null;
    }

    public function label(?string $id): string
    {
        return $this->cluster($id)?->name ?? ($id ? 'Cluster assignment requires registration' : 'Cluster not recorded');
    }

    public function options(): array
    {
        return IqaCluster::where('isActive', true)->orderBy('name')->get()->map(fn ($c) => [
            'id' => (string) $c->getKey(), 'name' => $c->name, 'code' => $c->code,
        ])->all();
    }

    public function subject(string $level, $record): array
    {
        if ($level === 'campus') { return ['campus', (string) $record->getKey()]; }
        if ($level === 'unit' && $record->unitType === 'system_office') { return ['system_office', (string) $record->getKey()]; }
        $college = $level === 'unit' && $record->collegeId ? College::find($record->collegeId) : null;
        $campusId = $level === 'unit' ? (AuditPlanContext::campusId($record->campusId, $college?->campusId) ?? '') : (string) $record->campusId;
        return ['campus', $campusId];
    }

    public function context(string $level, $record, ?string $from = null, ?string $to = null): array
    {
        [$subjectLevel, $subjectId] = $this->subject($level, $record);
        $from ??= now(config('system.timezone', 'Asia/Manila'))->toDateString(); $to ??= $from;
        $rows = $subjectId ? IqaClusterMembership::where('subjectLevel', $subjectLevel)->where('subjectId', $subjectId)
            ->orderBy('createdAt', 'desc')->orderBy('_id', 'desc')->get() : collect();
        $recorded = $rows->first();
        // An unverified replacement cannot erase an established restriction. Only a verified
        // institutionally dated successor can replace a verified relationship.
        $verified = $rows->filter(fn ($r) => $r->verificationStatus === 'verified');
        $undated = $verified->contains(fn ($r) => !$r->effectiveDate);
        $effective = $verified->filter(fn ($r) => $r->effectiveDate && $r->effectiveDate <= $from)
            ->sortByDesc('effectiveDate')->first();
        $changesWithinPeriod = $verified->contains(fn ($r) => $r->effectiveDate > $from && $r->effectiveDate <= $to);
        $authorized = !$undated && !$changesWithinPeriod && $effective && $effective->verifiedBy && $effective->verifiedAt && (!$effective->expirationDate || $effective->expirationDate >= $to)
            && $this->cluster($effective->clusterId)?->isActive ? $effective : null;
        return ['recorded' => $recorded ? $this->card($recorded) : null,
            'governanceEnforced' => (bool) config('organization.institutionalGovernanceEnabled'),
            'authorization' => $authorized ? $this->card($authorized) : null,
            'governed' => $undated || $verified->contains(fn ($r) => $r->effectiveDate <= $to), 'history' => $rows->map(fn ($r) => $this->card($r))->values()->all(),
            'legacyLabel' => $record->clusterId && !$this->cluster((string) $record->clusterId) ? (string) $record->clusterId : null];
    }

    public function card(IqaClusterMembership $r): array
    {
        $cluster = $this->cluster($r->clusterId);
        return ['id' => (string) $r->getKey(), 'clusterId' => $r->clusterId, 'clusterName' => $r->clusterName,
            'clusterActive' => (bool) $cluster?->isActive, 'verificationStatus' => $r->verificationStatus,
            'sourceReference' => $r->sourceReference, 'effectiveDate' => $r->effectiveDate,
            'expirationDate' => $r->expirationDate, 'supersedesId' => $r->supersedesId,
            'subjectLevel' => $r->subjectLevel, 'subjectId' => $r->subjectId,
            'recordingSchema' => $r->recordingSchema, 'justification' => $r->justification,
            'verifiedBy' => $r->verifiedBy, 'verifiedAt' => $r->verifiedAt,
            'recordedAt' => $r->createdAt?->toIso8601String()];
    }

    /** The saved ATL account assignment is authority; membership describes its dated coverage. */
    public function assignedMembership(User $actor, array $context, string $from, string $to): ?array
    {
        if (!$actor->isActive || (int) $actor->roleId !== 1 || $actor->archiveResponsibility !== 'cluster_administrator'
            || !$this->cluster($actor->archiveCluster)?->isActive) { return null; }
        if (!config('organization.institutionalGovernanceEnabled')) {
            $membership = $context['recorded'];
            return $membership && $membership['clusterId'] === $actor->archiveCluster && $membership['clusterActive'] ? $membership : null;
        }
        // Preserve established verified restrictions, including expiry and changes within a schedule.
        if ($context['governed']) { $membership = $context['authorization']; }
        else {
            // Registry assertions are metadata, even when someone supplies a date. Preserve
            // pre-existing account coverage without turning a new assertion into a grant.
            $history = collect($context['history'])->reject(fn ($row) => ($row['recordingSchema'] ?? 0) >= 2 && $row['verificationStatus'] !== 'verified');
            if ($history->contains(fn ($row) => $row['effectiveDate'] > $from && $row['effectiveDate'] <= $to)) { return null; }
            $membership = $history->filter(fn ($row) => $row['effectiveDate'] && $row['effectiveDate'] <= $from)
                ->sortByDesc('effectiveDate')->first();
        }
        return $membership && $membership['clusterId'] === $actor->archiveCluster && $membership['clusterActive']
            && (!$membership['expirationDate'] || $membership['expirationDate'] >= $to) ? $membership : null;
    }

    public function impact(string $level, $record, ?string $proposedCluster = null): array
    {
        $context = $this->context($level, $record);
        $clusters = array_values(array_unique(array_filter([$context['recorded']['clusterId'] ?? null,
            $context['authorization']['clusterId'] ?? null, $proposedCluster])));
        $technical = app(OrganizationImpact::class)->inspect($level, $record, $clusters);
        $technical['membershipId'] = $record->iqaMembershipId ?: null;
        $technical['reviewToken'] = hash('sha256', json_encode([$level, (string) $record->getKey(), $technical]));
        return $technical;
    }

    public function record(string $level, $record, array $data, User $actor, bool $new = false): void
    {
        abort_unless($level === 'campus' || ($level === 'unit' && $record->unitType === 'system_office'), 422,
            'Cluster relationships belong to campuses or registered System offices; child organizations inherit their campus.');
        $data = Validator::make($data, [
            'clusterId' => 'present|nullable|string|regex:/^[a-f0-9]{24}$/i',
            'sourceReference' => 'nullable|string|max:1000', 'effectiveDate' => 'nullable|date_format:Y-m-d',
            'expirationDate' => 'nullable|date_format:Y-m-d',
            'justification' => 'nullable|string|min:10|max:1000', 'membershipReviewToken' => 'nullable|string',
        ])->validate();
        $previous = $record->iqaMembershipId;
        $prior = $previous ? IqaClusterMembership::find($previous) : null;
        $sameCluster = ($data['clusterId'] ?: null) === ($prior?->clusterId ?: null);
        $assertion = ['clusterId' => $data['clusterId'] ?: null];
        foreach (['sourceReference', 'effectiveDate', 'expirationDate'] as $field) {
            $value = array_key_exists($field, $data) ? $data[$field] : ($sameCluster ? $prior?->$field : null);
            $assertion[$field] = filled($value) ? trim($value) : null;
        }
        // A name-only edit, repeated save or unchanged selector never versions a relationship.
        if ($sameCluster && collect($assertion)->every(fn ($value, $field) => $value === ($prior?->$field ?: null))) { return; }
        abort_if($assertion['effectiveDate'] && $assertion['expirationDate'] && $assertion['expirationDate'] < $assertion['effectiveDate'], 422,
            'Expiration date must be on or after the institutional effective date.');
        $cluster = $data['clusterId'] ? $this->cluster($data['clusterId']) : null;
        abort_if($data['clusterId'] && !$cluster?->isActive, 422, 'Choose an active registered IQA cluster.');
        if (!$new && config('organization.institutionalGovernanceEnabled')) {
            $impact = $this->impact($level, $record, $assertion['clusterId']);
            $impact['reviewToken'] = hash('sha256', json_encode([$impact['reviewToken'], $assertion]));
            $consequential = ($prior && (!$sameCluster || $prior->verificationStatus === 'verified'))
                || OrganizationImpact::blocksDeactivation($impact);
            if ($consequential) {
                if (!hash_equals($impact['reviewToken'], $data['membershipReviewToken'] ?? '')) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                        'message' => 'Review the affected dependencies and confirm this relationship change.', 'membershipImpact' => $impact,
                    ], 409));
                }
                Validator::make($data, ['justification' => 'required|string|min:10|max:1000'])->validate();
            }
        }
        [$subjectLevel, $subjectId] = $this->subject($level, $record);
        $membership = IqaClusterMembership::create([
            'subjectLevel' => $subjectLevel, 'subjectId' => $subjectId,
            'clusterId' => $cluster ? (string) $cluster->getKey() : null, 'clusterName' => $cluster?->name,
            'sourceReference' => $assertion['sourceReference'], 'effectiveDate' => $assertion['effectiveDate'],
            'expirationDate' => $assertion['expirationDate'], 'justification' => $data['justification'] ?? null,
            'recordingSchema' => 2,
            'verificationStatus' => 'unverified', 'recordedBy' => (string) $actor->getKey(), 'supersedesId' => $previous ?: null,
        ]);
        $query = $record->newQuery()->where('_id', $record->getKey())->where('iqaMembershipId', $previous ?: null);
        abort_unless($query->update(['iqaMembershipId' => (string) $membership->getKey()]) === 1, 409,
            'The relationship changed during recording. Reload and review the impact.');
    }

    /** Existing archive grants use only their persisted college IDs, never a newly selected cluster. */
    public function archiveCollegeIds(User $actor): array
    {
        if (!$actor->archiveCluster) { return array_map('strval', $actor->archiveCollegeIds ?? []); }
        if ($this->cluster($actor->archiveCluster)) {
            return College::whereIn('_id', app(OrganizationScope::class)->values($actor->archiveCollegeIds ?? []))->get()
                ->filter(fn ($c) => ($this->context('college', $c)[config('organization.institutionalGovernanceEnabled') ? 'authorization' : 'recorded']['clusterId'] ?? null) === $actor->archiveCluster)
                ->map(fn ($c) => (string) $c->getKey())->all();
        }
        return [];
    }
}
