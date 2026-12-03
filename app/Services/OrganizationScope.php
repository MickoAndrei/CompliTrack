<?php

namespace App\Services;

use App\Models\{Campus, College, Department, User};
use App\Support\MongoId;

/** Registry IDs are the authorization boundary; display names never grant access. */
class OrganizationScope
{
    public function normalizeAdministrativeScopes(array $scopes): array
    {
        \Illuminate\Support\Facades\Validator::make(['administrativeScopes' => $scopes], [
            'administrativeScopes' => 'array|max:100',
            'administrativeScopes.*.level' => 'required|in:university,campus,college,unit',
            'administrativeScopes.*.organizationId' => 'required|string',
        ])->validate();
        $normalized = [];
        foreach ($scopes as $scope) {
            $level = $scope['level'];
            $id = $scope['organizationId'];
            $class = match ($level) { 'campus' => Campus::class, 'college' => College::class, 'unit' => Department::class, default => null };
            if ($class) {
                $organization = $class::where('isActive', true)->find(MongoId::parse($id));
                abort_unless($organization, 422, 'Select an active registered organization.');
                if ($level === 'unit' && !$this->units()->where('_id', $organization->getKey())->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'administrativeScopes' => 'Select an active, verified unit with an eligible active parent organization.',
                    ]);
                }
                $id = (string) $organization->getKey();
            } else { abort_unless($id === config('organization.universityKey'), 422); }
            $normalized[$level.':'.$id] = ['level' => $level, 'organizationId' => $id];
        }
        return array_values($normalized);
    }

    public function values(array $ids): array
    {
        $ids = app(QmsArchiveAccess::class)->ids($ids);
        return array_merge($ids, array_map('strval', $ids));
    }

    public function colleges()
    {
        $campusIds = $this->values(Campus::where('isActive', true)->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))->get(['_id'])->modelKeys());
        return College::where('isActive', true)->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))
            ->where(fn ($q) => $q->whereNull('campusId')->orWhereIn('campusId', $campusIds))->where(function ($q) {
            $q->where('pilotEnabled', true);
            // Resolve one pre-registry pilot, failing closed on ambiguous ownership.
            $legacy = College::where('collegeCode', config('organization.pilotCollegeCode'))
                ->whereIn('campusName', config('organization.pilotCampusAliases'))->get();
            if ($legacy->count() === 1 && $legacy->first()->pilotEnabled === null) { $q->orWhere('_id', $legacy->first()->getKey()); }
        });
    }

    public function units(bool $includeInactive = false)
    {
        $collegeIds = $this->values($this->colleges()->get(['_id'])->modelKeys());
        $campusIds = $this->values(Campus::where('isActive', true)
            ->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))
            ->get(['_id'])->modelKeys());
        $query = Department::where('ownershipVerified', true)
            ->where('unitType', '!=', 'legacy_unclassified')
            ->where(fn ($q) => $q->whereIn('collegeId', $collegeIds)->orWhere(function ($q) use ($campusIds) {
                $q->whereNull('collegeId')->where('unitType', 'office')->whereIn('campusId', $campusIds)
                    ->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')));
            }));
        return $includeInactive ? $query : $query->where('isActive', true);
    }

    public function administrativeIds(User $actor, bool $includeInactive = false): array
    {
        if (!$actor->isActive || !in_array((int) $actor->roleId, [0, 1], true)) { return []; }
        $scopes = $actor->administrativeScopes;
        if ((int) $actor->roleId === 1 && ($scopes === []
            || ($scopes === null && !$actor->departmentId && ($actor->archiveCollegeIds ?? []) === []))) { return []; }
        $units = $this->units($includeInactive)->get();
        if ((int) $actor->roleId === 0) { return $units->modelKeys(); }
        // Existing Admin accounts retain their actual college/home-unit scope.
        // An explicitly empty scope revokes that compatibility behavior.
        if ($scopes === null) {
            $collegeIds = array_map('strval', $actor->archiveCollegeIds ?? []);
            $home = Department::find($actor->departmentId);
            if ($home?->collegeId) { $collegeIds[] = (string) $home->collegeId; }
            return $units->filter(fn ($u) => in_array((string) $u->collegeId, $collegeIds, true))->modelKeys();
        }
        $colleges = $this->colleges()->get()->keyBy(fn ($c) => (string) $c->getKey());
        $campuses = Campus::where('isActive', true)->get(['_id'])->map(fn ($record) => (string) $record->getKey())->all();
        return $units->filter(function ($unit) use ($scopes, $colleges, $campuses) {
            foreach ($scopes as $scope) {
                $id = (string) ($scope['organizationId'] ?? '');
                if (($scope['level'] ?? '') === 'university' && $id === config('organization.universityKey')) { return true; }
                if (($scope['level'] ?? '') === 'unit' && $id === (string) $unit->getKey()) { return true; }
                if (($scope['level'] ?? '') === 'college' && $id === (string) $unit->collegeId) { return true; }
                $college = $colleges->get((string) $unit->collegeId);
                if (($scope['level'] ?? '') === 'campus' && in_array($id, $campuses, true) && $id === (string) ($college?->campusId ?: $unit->campusId)) { return true; }
            }
            return false;
        })->modelKeys();
    }

    public function manages(User $actor, mixed $unitId): bool
    {
        return in_array((string) $unitId, array_map('strval', $this->administrativeIds($actor)), true);
    }

    public function managesCollege(User $actor, mixed $collegeId): bool
    {
        $all = $this->units()->whereIn('collegeId', $this->values([$collegeId]))->get(['_id'])->modelKeys();
        return $all !== [] && array_diff(array_map('strval', $all), array_map('strval', $this->administrativeIds($actor))) === [];
    }

    public function membershipIds(User $actor): array
    {
        if ((int) $actor->roleId === 2 && $actor->archiveResponsibility !== 'department_head') { return []; }
        $ids = $actor->archiveResponsibility === 'department_head'
            ? (($actor->archiveUnitIds ?? []) ?: [$actor->departmentId]) : array_merge([$actor->departmentId], $actor->archiveUnitIds ?? []);
        if (in_array($actor->archiveResponsibility, ['college_dean', 'college_secretary'], true)) {
            $ids = array_merge($ids, $this->units()->whereIn('collegeId', $this->values($actor->archiveCollegeIds ?? []))->get(['_id'])->modelKeys());
        }
        if ($actor->archiveResponsibility === 'cluster_administrator') {
            $colleges = $this->colleges();
            if ($actor->archiveCluster) { $colleges->where('clusterId', $actor->archiveCluster); }
            else { $colleges->whereIn('_id', $this->values($actor->archiveCollegeIds ?? [])); }
            $ids = $this->units()->whereIn('collegeId', $this->values($colleges->get(['_id'])->modelKeys()))->get(['_id'])->modelKeys();
        }
        return $this->units()->whereIn('_id', $this->values($ids))->get(['_id'])->modelKeys();
    }
}
