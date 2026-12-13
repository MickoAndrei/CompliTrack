<?php

namespace App\Services;

use App\Models\{College, Department};
use Illuminate\Validation\ValidationException;

class UserOrganization
{
    public function validate(int $role, ?string $responsibility, array $unitIds, array $collegeIds, ?string $cluster = null): array
    {
        $fail = fn ($field, $message) => throw ValidationException::withMessages([$field => $message]);
        if ($responsibility !== null && !in_array($responsibility, config('qms.responsibilities'), true)) {
            $fail('archiveResponsibility', 'Select a valid position.');
        }
        $access = app(QmsArchiveAccess::class);
        $units = $access->ids($unitIds);
        $colleges = $access->ids($collegeIds);
        if (count($units) !== count($unitIds) || count($colleges) !== count($collegeIds)) {
            $fail('archiveUnitIds', 'Organizational assignments must contain unique valid IDs.');
        }
        if (app(OrganizationScope::class)->units()->whereIn('_id', $units)
            ->where('unitType', '!=', 'legacy_unclassified')->count() !== count($units)) {
            $fail('archiveUnitIds', 'Select active registered departments or offices.');
        }
        if (app(OrganizationScope::class)->colleges()->whereIn('_id', $colleges)->count() !== count($colleges)) {
            $fail('archiveCollegeIds', 'Select an enabled college or administrative office.');
        }
        if ($responsibility === 'cluster_administrator' && !app(IqaClusterRegistry::class)->cluster($cluster)?->isActive) {
            $fail('archiveCluster', 'Select an active registered cluster.');
        }
        if ($responsibility !== 'cluster_administrator' && $cluster !== null) {
            $fail('archiveCluster', 'A cluster can only be assigned to a Cluster Administrator.');
        }
        if ($responsibility === 'cluster_administrator' && ($units !== [] || $colleges !== [])) {
            $fail('archiveCluster', 'Cluster Administrators use a cluster assignment instead of a college or department.');
        }
        $collegeRole = in_array($responsibility, ['college_dean', 'college_secretary'], true);
        if ($collegeRole ? count($colleges) !== 1 || $units !== [] : $colleges !== []) {
            $fail('archiveCollegeIds', 'College positions require one college and no department assignment.');
        }
        if (in_array($responsibility, ['department_head'], true)) {
            $unit = count($units) === 1 ? app(OrganizationScope::class)->units()->whereIn('_id', $units)->first() : null;
            if (!$unit) {
                $fail('archiveUnitIds', 'Select one active registered organizational unit for this position.');
            }
        }
        if ($responsibility === null && ($units !== [] || $colleges !== [])) {
            $fail('archiveResponsibility', 'Select a position for the organizational assignment.');
        }
        return ['archiveResponsibility' => $responsibility, 'archiveUnitIds' => $units, 'archiveCollegeIds' => $colleges, 'archiveCluster' => $cluster];
    }
}
