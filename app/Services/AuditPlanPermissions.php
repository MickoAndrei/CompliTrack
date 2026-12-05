<?php

namespace App\Services;

use App\Models\{Role, User};

class AuditPlanPermissions
{
    public const APPROVE = 'audit_plans.approve';

    /** Preparation depends on active scoped responsibility, never on an existing audit or approval permission. */
    public function canPrepare(User $actor, array $administrativeUnitIds): bool
    {
        return (bool) $actor->isActive && (int) $actor->roleId === 1 && $administrativeUnitIds !== [];
    }

    /** Explain the current scope decision without inferring authority from position. */
    public function preparationScopeStatus(User $actor, array $administrativeUnitIds): string
    {
        if (!$actor->isActive) { return 'The account is inactive.'; }
        if ((int) $actor->roleId !== 1) { return 'The account is not an Admin / Audit Team Leader.'; }
        if ($administrativeUnitIds !== []) { return 'The configured scope resolves to active administrative units.'; }
        if ($actor->archiveResponsibility === 'cluster_administrator') {
            return app(IqaClusterRegistry::class)->cluster($actor->archiveCluster)?->isActive
                ? 'The assigned cluster has no active eligible units. Review its campus memberships and organization status.'
                : 'Select an active registered cluster for this ATL account.';
        }
        if ($actor->administrativeScopes === null) {
            return 'Legacy scope does not resolve to an eligible unit. In Edit User, select only units covered by existing institutional authorization.';
        }
        if ($actor->administrativeScopes === []) {
            return 'No administrative units are configured. In Edit User, select only units covered by existing institutional authorization.';
        }
        return 'The configured scope resolves to no active units. Check the unit and parent organization records.';
    }

    public function allows(User $actor, bool $fresh = true): bool
    {
        if (!$actor->exists) { return false; }
        $user = $fresh ? User::find($actor->getKey(), ['roleId', 'isActive']) : $actor;
        if (!$user || !$user->isActive) { return false; }
        // Approval is opt-in. Even the existing Super Admin wildcard is insufficient.
        return in_array(self::APPROVE, Role::where('roleId', (int) $user->roleId)->first()?->permissions ?? [], true);
    }
}
