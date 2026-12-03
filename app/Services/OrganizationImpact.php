<?php

namespace App\Services;

use App\Models\{College, Department, User};

/** Technical dependency counts only: do not read or disclose audit or QMS records. */
class OrganizationImpact
{
    public function inspect(string $level, $record): array
    {
        $scope = app(OrganizationScope::class);
        $id = $record->getKey();
        $ids = $scope->values([$id]);
        $children = match ($level) {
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
        $accounts = User::whereRaw(['$or' => $branches])->count();
        return ['dependentOrganizations' => $children, 'affectedAccounts' => $accounts];
    }

    public static function blocksDeactivation(array $impact): bool
    {
        return ($impact['dependentOrganizations'] ?? 0) > 0 || ($impact['affectedAccounts'] ?? 0) > 0;
    }
}
