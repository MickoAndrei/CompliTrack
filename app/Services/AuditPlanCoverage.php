<?php

namespace App\Services;

use App\Models\{Campus, User};

/** Discovery and writes share the saved ATL account scope and dated cluster restrictions. */
class AuditPlanCoverage
{
    public static function campusIds(array $header): array
    {
        return $header['campusIds'] ?? (!empty($header['campusId']) ? [$header['campusId']] : []);
    }
    public function units(User $actor, ?string $from = null, ?string $to = null)
    {
        $from = $from ?: now(config('system.timezone', 'Asia/Manila'))->toDateString();
        $to = $to ?: $from;
        $scope = app(OrganizationScope::class);
        return $scope->units()->whereIn('_id', $scope->values($scope->administrativeIds($actor)))->get()
            ->filter(function ($unit) use ($actor, $from, $to) {
                $context = app(IqaClusterRegistry::class)->context('unit', $unit, $from, $to);
                $eligibility = app(IqaTeamEligibility::class);
                if (!config('organization.institutionalGovernanceEnabled')) {
                    return (int) $actor->roleId === 1 && $actor->isActive && $eligibility->allows($actor, $unit, $from, $to);
                }
                return (int) $actor->roleId === 1 && $actor->isActive && (
                    ($actor->archiveResponsibility === 'cluster_administrator' && $actor->archiveCluster
                        && $eligibility->allows($actor, $unit, $from, $to))
                    || ($context['authorization'] && $eligibility->designation($actor, $unit, $context, $from, $to))
                );
            });
    }

    public function validate(User $actor, array $header): void
    {
        $units = $this->units($actor, $header['scheduleStart'] ?? null, $header['scheduleEnd'] ?? null);
        $campusIds = self::campusIds($header);
        $registry = app(IqaClusterRegistry::class);
        $allowed = $units->filter(fn ($u) => ($subject = $registry->subject('unit', $u))[0] === 'campus' && in_array($subject[1], $campusIds, true))
            ->map(fn ($u) => (string) $u->getKey())->all();
        abort_unless($allowed && !empty($header['unitIds']) && !array_diff($header['unitIds'], $allowed), 403,
            'The campus or covered units are outside your assigned ATL cluster or configured administrative coverage.');
        $campuses = Campus::where('isActive', true)->whereIn('_id', app(OrganizationScope::class)->values($campusIds))->get();
        $unitCampusIds = $units->map(fn ($unit) => $registry->subject('unit', $unit))->filter(fn ($subject) => $subject[0] === 'campus')->map(fn ($subject) => $subject[1])->all();
        $from = ($header['scheduleStart'] ?? null) ?: now(config('system.timezone', 'Asia/Manila'))->toDateString();
        $to = ($header['scheduleEnd'] ?? null) ?: $from;
        abort_unless($campuses->count() === count($campusIds) && $campuses->every(fn ($campus) =>
            in_array((string) $campus->getKey(), $unitCampusIds, true)
            || $registry->assignedMembership($actor, $registry->context('campus', $campus, $from, $to), $from, $to)), 403,
            'One or more selected campuses are outside your ATL preparation scope.');
    }
}
