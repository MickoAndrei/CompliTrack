<?php

namespace App\Services;

use App\Models\{Campus, College, Department, User};
use App\Support\MongoId;

/** Registry IDs are the authorization boundary; display names never grant access. */
class OrganizationScope
{
    public function normalizeAdministrativeScopes(array $scopes, bool $designationMetadata = false): array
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
                if (!$designationMetadata && $level === 'unit' && !$this->units()->where('_id', $organization->getKey())->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'administrativeScopes' => 'Select an active unit with a valid active parent organization.',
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
        $campusIds = $this->activeCampusIds();
        $query = College::where('isActive', true)->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))
            ->where(fn ($q) => $q->whereNull('campusId')->orWhereIn('campusId', $campusIds));
        if (!config('organization.institutionalGovernanceEnabled')) { return $query; }
        return $query->where(function ($q) {
            $q->where('pilotEnabled', true);
            // Resolve one pre-registry pilot, failing closed on ambiguous ownership.
            $legacy = College::where('collegeCode', config('organization.pilotCollegeCode'))
                ->whereIn('campusName', config('organization.pilotCampusAliases'))->get();
            if ($legacy->count() === 1 && $legacy->first()->pilotEnabled === null) { $q->orWhere('_id', $legacy->first()->getKey()); }
        });
    }

    public function units(bool $includeInactive = false)
    {
        $colleges = $this->eligibleColleges();
        $collegeIds = $this->values($colleges->modelKeys());
        $campusIds = $this->activeCampusIds();
        $query = Department::where('unitType', '!=', 'legacy_unclassified')
            ->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))
            ->where(function ($q) use ($collegeIds, $campusIds, $colleges) {
                if (config('organization.institutionalGovernanceEnabled')) { $q->whereIn('collegeId', $collegeIds); }
                else {
                    // Deferring verification must not admit contradictory campus ownership.
                    $q->where(function ($parents) use ($colleges, $campusIds) {
                        if ($colleges->isEmpty()) { $parents->whereRaw(['_id' => null]); }
                        foreach ($colleges->groupBy(fn ($college) => (string) $college->campusId) as $campusId => $group) {
                            $parents->orWhere(function ($parent) use ($group, $campusId, $campusIds) {
                                $parent->whereIn('collegeId', $this->values($group->modelKeys()))
                                    ->where(fn ($campus) => $campus->whereNull('campusId')->orWhereIn('campusId', $campusId ? $this->values([$campusId]) : $campusIds));
                            });
                        }
                    });
                }
                $q->orWhere(function ($q) use ($campusIds) {
                $q->whereNull('collegeId')->where('unitType', 'office')->whereIn('campusId', $campusIds)
                    ->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')));
                });
                $satelliteIds = $this->values(Campus::where('isActive', true)->where('campusType', 'satellite')
                    ->where(fn ($campus) => $campus->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))->get(['_id'])->modelKeys());
                $q->orWhere(fn ($q) => $q->whereNull('collegeId')->whereIn('campusId', $satelliteIds)
                    ->whereIn('unitType', ['academic_department', 'office', 'organizational_unit']));
                if (!config('organization.institutionalGovernanceEnabled')) {
                    $q->orWhere(fn ($q) => $q->whereNull('collegeId')->whereNull('campusId')
                        ->where('unitType', 'system_office')->where('universityKey', config('organization.universityKey')));
                }
            });
        if (config('organization.institutionalGovernanceEnabled')) { $query->where('ownershipVerified', true); }
        return $includeInactive ? $query : $query->where('isActive', true);
    }

    public function eligibleColleges()
    {
        return $this->qmsReadCache('qms.scope.eligibleColleges', fn () => $this->colleges()->get(['_id', 'campusId']));
    }

    private function activeCampusIds(): array
    {
        return $this->qmsReadCache('qms.scope.activeCampuses', fn () => $this->values(Campus::where('isActive', true)
            ->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))
            ->get(['_id'])->modelKeys()));
    }

    private function qmsReadCache(string $key, \Closure $resolve): mixed
    {
        $attributes = request()->attributes;
        if (!$attributes->get('qms.cacheScopes', false)) { return $resolve(); }
        if (!$attributes->has($key)) { $attributes->set($key, $resolve()); }
        return $attributes->get($key);
    }

    public function administrativeIds(User $actor, bool $includeInactive = false): array
    {
        return $this->qmsTreeScope('administrative', $actor, $includeInactive,
            fn () => $this->resolveAdministrativeIds($actor, $includeInactive));
    }

    private function resolveAdministrativeIds(User $actor, bool $includeInactive): array
    {
        if (!$actor->isActive || !in_array((int) $actor->roleId, [0, 1], true)) { return []; }
        $scopes = $actor->administrativeScopes;
        $units = $this->units($includeInactive)->get();
        if ((int) $actor->roleId === 0) { return $units->modelKeys(); }
        // Registered cluster assignments replace manual scope. Legacy aliases retain their scope for conversion.
        if ($actor->archiveResponsibility === 'cluster_administrator' && preg_match('/^[a-f0-9]{24}$/i', $actor->archiveCluster ?? '')) {
            $registry = app(IqaClusterRegistry::class);
            if (!$registry->cluster($actor->archiveCluster)?->isActive) { return []; }
            $today = now(config('system.timezone', 'Asia/Manila'))->toDateString();
            return $units->filter(fn ($unit) => $registry->assignedMembership($actor, $registry->context('unit', $unit), $today, $today))->modelKeys();
        }
        if ($scopes === [] || ($scopes === null && !$actor->departmentId && ($actor->archiveCollegeIds ?? []) === [])) { return []; }
        // Existing Admin accounts retain their actual college/home-unit scope.
        // An explicitly empty scope revokes that compatibility behavior.
        if ($scopes === null) {
            $collegeIds = array_map('strval', $actor->archiveCollegeIds ?? []);
            $home = Department::find($actor->departmentId);
            if ($home?->collegeId) { $collegeIds[] = (string) $home->collegeId; }
            $unitIds = array_map('strval', array_merge(
                $actor->departmentId ? [$actor->departmentId] : [],
                $actor->assignedDepartmentIds ?? []
            ));
            return $units->filter(fn ($u) => in_array((string) $u->collegeId, $collegeIds, true) || in_array((string) $u->getKey(), $unitIds, true))->modelKeys();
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
        $attributes = request()->attributes;
        $key = 'qms.scope.college.'.(string) $actor->getKey().'.'.(string) $collegeId;
        if ($attributes->get('qms.cacheScopes', false) && $attributes->has($key)) { return $attributes->get($key); }
        $all = $this->units()->whereIn('collegeId', $this->values([$collegeId]))->get(['_id'])->modelKeys();
        $allowed = $all !== [] && array_diff(array_map('strval', $all), array_map('strval', $this->administrativeIds($actor))) === [];
        if ($attributes->get('qms.cacheScopes', false)) { $attributes->set($key, $allowed); }
        return $allowed;
    }

    public function membershipIds(User $actor): array
    {
        return $this->qmsTreeScope('membership', $actor, false, fn () => $this->resolveMembershipIds($actor));
    }

    /** Cache only within read-only QMS listing requests; mutation requests always resolve fresh scope. */
    private function qmsTreeScope(string $kind, User $actor, bool $includeInactive, \Closure $resolve): array
    {
        $attributes = request()->attributes;
        if (!$attributes->get('qms.cacheScopes', false)) { return $resolve(); }
        $key = 'qms.scope.'.$kind.'.'.(string) $actor->getKey().'.'.(int) $includeInactive;
        if (!$attributes->has($key)) { $attributes->set($key, $resolve()); }
        return $attributes->get($key);
    }

    private function resolveMembershipIds(User $actor): array
    {
        if ((int) $actor->roleId === 2 && $actor->archiveResponsibility !== 'department_head') { return []; }
        $ids = $actor->archiveResponsibility === 'department_head'
            ? (($actor->archiveUnitIds ?? []) ?: [$actor->departmentId]) : array_merge([$actor->departmentId], $actor->archiveUnitIds ?? []);
        if (in_array($actor->archiveResponsibility, ['college_dean', 'college_secretary'], true)) {
            $ids = array_merge($ids, $this->units()->whereIn('collegeId', $this->values($actor->archiveCollegeIds ?? []))->get(['_id'])->modelKeys());
        }
        if ($actor->archiveResponsibility === 'cluster_administrator') {
            $colleges = $this->colleges();
            if ($actor->archiveCluster) { $colleges->whereIn('_id', $this->values(app(IqaClusterRegistry::class)->archiveCollegeIds($actor))); }
            else { $colleges->whereIn('_id', $this->values($actor->archiveCollegeIds ?? [])); }
            $ids = $this->units()->whereIn('collegeId', $this->values($colleges->get(['_id'])->modelKeys()))->get(['_id'])->modelKeys();
        }
        return $this->units()->whereIn('_id', $this->values($ids))->get(['_id'])->modelKeys();
    }
}
