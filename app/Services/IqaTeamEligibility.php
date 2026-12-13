<?php

namespace App\Services;

use App\Models\{Department, DesignationReference, User};

/** Additional plan-preparation restrictions; this service never creates a grant or assignment. */
class IqaTeamEligibility
{
    public function designation(User $person, Department $unit, array $context, string $from, string $to): ?array
    {
        if (!config('organization.institutionalGovernanceEnabled')) { return null; }
        $clusterId = $context['authorization']['clusterId'] ?? null;
        if (!$clusterId) { return null; }
        $capacity = (int) $person->roleId === 1 ? 'atl' : 'auditor';
        $records = DesignationReference::where('personId', (string) $person->getKey())
            ->where('responsibility', $capacity)->where('verificationStatus', 'verified')
            ->orderBy('createdAt', 'desc')->get();
        foreach ($records as $r) {
            if ($r->status === 'revoked' || $r->supersededBy || !$r->verifiedBy || !$r->verifiedAt || !$r->referenceNumber || !$r->documentId || !$r->revisionId
                || !$r->effectiveDate || $r->effectiveDate > $from || ($r->expirationDate && $r->expirationDate < $to)
                || !app(IqaClusterRegistry::class)->cluster($r->clusterId)?->isActive) { continue; }
            $exception = $r->clusterId !== $clusterId;
            if ($exception && (!in_array($clusterId, $r->crossClusterIds ?? [], true) || !$r->crossClusterReference)) { continue; }
            $covered = collect($r->authorizedScopes ?? [])->contains(function ($scope) use ($unit) {
                $id = (string) ($scope['organizationId'] ?? '');
                return match ($scope['level'] ?? '') {
                    'unit' => $id === (string) $unit->getKey(),
                    'college' => $id && $id === (string) $unit->collegeId,
                    'campus' => $id && $id === app(IqaClusterRegistry::class)->subject('unit', $unit)[1] && $unit->unitType !== 'system_office',
                    'university' => $id === config('organization.universityKey'),
                    default => false,
                };
            });
            if (!$covered) { continue; }
            return ['id' => (string) $r->getKey(), 'personId' => (string) $person->getKey(),
                'clusterId' => $r->clusterId, 'clusterName' => app(IqaClusterRegistry::class)->label($r->clusterId),
                'referenceNumber' => $r->referenceNumber, 'documentId' => $r->documentId, 'revisionId' => $r->revisionId,
                'effectiveDate' => $r->effectiveDate, 'expirationDate' => $r->expirationDate,
                'authorizedScopes' => $r->authorizedScopes, 'verificationStatus' => 'verified',
                'verifiedBy' => $r->verifiedBy, 'verifiedAt' => $r->verifiedAt, 'issuerLevel' => $r->issuerLevel, 'issuerId' => $r->issuerId,
                'crossClusterException' => $exception, 'crossClusterReference' => $exception ? $r->crossClusterReference : null];
        }
        return null;
    }

    public function allows(User $person, Department $unit, string $from, string $to): bool
    {
        if (!$person->isActive) { return false; }
        // Auditors are selected in the plan; affiliation and designation do not hide them.
        if ((int) $person->roleId === 2) { return true; }
        $base = (int) $person->roleId === 1
            ? app(OrganizationScope::class)->manages($person, $unit->getKey())
            : ((int) $person->roleId === 2 && app(AuditAssignment::class)->eligible($person, $unit));
        if (!$base || ($unit->campusId && app(IqaClusterRegistry::class)->subject('unit', $unit)[1] === '')) { return false; }
        $context = app(IqaClusterRegistry::class)->context('unit', $unit, $from, $to);
        if (!config('organization.institutionalGovernanceEnabled')) {
            return (int) $person->roleId !== 1 || $person->archiveResponsibility !== 'cluster_administrator'
                || app(IqaClusterRegistry::class)->assignedMembership($person, $context, $from, $to) !== null;
        }
        if ((int) $person->roleId === 1 && $person->archiveResponsibility === 'cluster_administrator' && $person->archiveCluster) {
            $registry = app(IqaClusterRegistry::class);
            if ($registry->assignedMembership($person, $context, $from, $to)) { return true; }
            return $this->designation($person, $unit, $context, $from, $to) !== null;
        }
        // Unverified grouping cannot revoke the existing legitimate pilot foundation.
        if (!$context['governed']) { return true; }
        return $this->designation($person, $unit, $context, $from, $to) !== null;
    }

    public function snapshot(array $fields, User $actor, $units): ?array
    {
        $registry = app(IqaClusterRegistry::class);
        $contexts = []; $designations = []; $accountAssignments = [];
        $ids = array_values(array_unique(array_merge([(string) $actor->getKey()], array_column($fields['teamMembers'] ?? [], 'auditorId'), array_column($fields['assignments'] ?? [], 'auditorId'))));
        $people = User::whereIn('_id', app(OrganizationScope::class)->values($ids))->get(['roleId','isActive','departmentId','assignedDepartmentIds','conflictDepartmentIds','administrativeScopes','archiveCollegeIds','archiveResponsibility','archiveCluster'])->keyBy(fn ($p) => (string) $p->getKey());
        foreach ($units as $unit) {
            $context = $registry->context('unit', $unit, $fields['scheduleStart'], $fields['scheduleEnd']);
            abort_unless($this->allows($actor, $unit, $fields['scheduleStart'], $fields['scheduleEnd']), 403,
                'The preparing ATL does not have access to this campus and covered unit.');
            $accountMembership = $registry->assignedMembership($actor, $context, $fields['scheduleStart'], $fields['scheduleEnd']);
            if ($accountMembership) {
                $accountAssignments[(string) $actor->getKey().':'.$unit->getKey()] = [
                    'personId' => (string) $actor->getKey(), 'clusterId' => $actor->archiveCluster,
                    'unitId' => (string) $unit->getKey(), 'membershipId' => $accountMembership['id'],
                    'source' => 'account_cluster_assignment',
                ];
            }
            $relation = config('organization.institutionalGovernanceEnabled')
                ? ($accountMembership ?? $context['authorization'] ?? $context['recorded']) : $context['recorded'];
            if ($relation) { $contexts[(string) $unit->getKey()] = $relation; }
            foreach ($people as $person) {
                $designation = $this->designation($person, $unit, $context, $fields['scheduleStart'], $fields['scheduleEnd']);
                if ($designation) { $designations[(string) $person->getKey().':'.$unit->getKey()] = $designation; }
            }
        }
        if ($contexts === [] && $designations === []) { return null; }
        ksort($contexts); ksort($designations);
        $snapshot = ['unitMemberships' => $contexts, 'designations' => $designations];
        if ($accountAssignments !== []) { ksort($accountAssignments); $snapshot['accountAssignments'] = $accountAssignments; }
        return $snapshot;
    }
}
