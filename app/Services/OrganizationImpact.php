<?php

namespace App\Services;

use App\Models\{Campus, College, Department, User, DesignationReference};

/** Technical dependency counts only: do not read or disclose audit or QMS records. */
class OrganizationImpact
{
    public function inspect(string $level, $record, array $clusterIds = []): array
    {
        $scope = app(OrganizationScope::class);
        $id = $record->getKey();
        $ids = $scope->values([$id]);
        $children = match ($level) {
            'cluster' => collect(Campus::where('isActive', true)->get()->map(fn ($r) => app(IqaClusterRegistry::class)->context('campus', $r)))
                ->merge(Department::where('isActive', true)->where('unitType','system_office')->get()->map(fn ($r) => app(IqaClusterRegistry::class)->context('unit', $r)))
                ->filter(fn ($context) => ($context['recorded']['clusterId'] ?? null) === (string) $id || (config('organization.institutionalGovernanceEnabled') && ($context['authorization']['clusterId'] ?? null) === (string) $id))->count(),
            'campus' => College::whereIn('campusId', $ids)->where('isActive', true)->count()
                + Department::whereIn('campusId', $ids)->where('isActive', true)->count(),
            'college' => Department::whereIn('collegeId', $ids)->where('isActive', true)->count(),
            default => 0,
        };
        $scopeBranches = [
            ['administrativeScopes' => ['$elemMatch' => ['level' => $level, 'organizationId' => ['$in' => $ids]]]],
            ['administrativeScopes' => ['$elemMatch' => ['level' => 'university', 'organizationId' => config('organization.universityKey')]]],
        ];
        $branches = $scopeBranches;
        if ($clusterIds) {
            $branches[] = ['archiveCluster' => ['$in' => $clusterIds]];
            $people = $scope->values(DesignationReference::whereIn('clusterId', $clusterIds)->pluck('personId')->all());
            if ($people) { $branches[] = ['_id' => ['$in' => $people]]; }
        }
        if ($level === 'campus') {
            $collegeIds = $scope->values(College::whereIn('campusId', $ids)->get(['_id'])->modelKeys());
            $unitIds = $scope->values(Department::where(function ($q) use ($ids, $collegeIds) {
                $q->whereIn('campusId', $ids)->orWhereIn('collegeId', $collegeIds);
            })->get(['_id'])->modelKeys());
            foreach (['departmentId', 'assignedDepartmentIds', 'archiveUnitIds'] as $field) { $branches[] = [$field => ['$in' => $unitIds]]; }
            $branches[] = ['archiveCollegeIds' => ['$in' => $collegeIds]];
            foreach (['college' => $collegeIds, 'unit' => $unitIds] as $childLevel => $childIds) {
                $branches[] = ['administrativeScopes' => ['$elemMatch' => ['level' => $childLevel, 'organizationId' => ['$in' => $childIds]]]];
            }
        }
        if ($level === 'unit') {
            foreach (['departmentId', 'assignedDepartmentIds', 'archiveUnitIds'] as $field) { $branches[] = [$field => ['$in' => $ids]]; }
            foreach (['campus' => $record->campusId, 'college' => $record->collegeId] as $parentLevel => $parentId) {
                if ($parentId) { $branches[] = ['administrativeScopes' => ['$elemMatch' => ['level' => $parentLevel, 'organizationId' => ['$in' => $scope->values([$parentId])]]]]; }
            }
            if ($record->collegeId) {
                $branches[] = ['roleId' => 1, 'administrativeScopes' => null, 'archiveCollegeIds' => ['$in' => $scope->values([$record->collegeId])]];
                $college = College::find($record->collegeId);
                if ($college?->clusterId) { $branches[] = ['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => $college->clusterId]; }
                $homeIds = Department::whereIn('collegeId', $scope->values([$record->collegeId]))->get(['_id'])->modelKeys();
                if ($homeIds) { $branches[] = ['roleId' => 1, 'administrativeScopes' => null, 'departmentId' => ['$in' => $scope->values($homeIds)]]; }
            }
        }
        if ($level === 'college') {
            $branches[] = ['archiveCollegeIds' => ['$in' => $ids]];
            if ($record->campusId) { $branches[] = ['administrativeScopes' => ['$elemMatch' => ['level' => 'campus', 'organizationId' => ['$in' => $scope->values([$record->campusId])]]]]; }
        }
        if ($level === 'cluster') {
            $branches[] = ['archiveCluster' => (string) $id];
            if (config('organization.institutionalGovernanceEnabled')) {
                $people = $scope->values(DesignationReference::where('clusterId', (string) $id)->pluck('personId')->all());
                if ($people) { $branches[] = ['_id' => ['$in' => $people]]; }
            }
        }
        // Multiple designation versions and overlapping references still identify one account.
        $accounts = User::whereRaw(['$or' => $branches])->get(['_id'])->map(fn ($user) => (string) $user->getKey())->sort()->values()->all();
        return ['dependentOrganizations' => $children, 'affectedAccounts' => count($accounts),
            'dependencyRevision' => hash('sha256', json_encode($accounts))];
    }

    public static function blocksDeactivation(array $impact): bool
    {
        return ($impact['dependentOrganizations'] ?? 0) > 0 || ($impact['affectedAccounts'] ?? 0) > 0;
    }
}
