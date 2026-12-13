<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\AuditPlanPermissions;
use PHPUnit\Framework\TestCase;

class AuditPlanPreparationPermissionTest extends TestCase
{
    public function test_active_scoped_atl_can_prepare_without_prior_audits_or_approval_permission(): void
    {
        $actor = new User(); $actor->isActive = true; $actor->roleId = 1;
        self::assertTrue((new AuditPlanPermissions())->canPrepare($actor, ['verified-unit']));
    }

    public function test_unscoped_inactive_and_other_roles_are_denied_preparation(): void
    {
        $permission = new AuditPlanPermissions();
        $actor = new User(); $actor->isActive = true; $actor->roleId = 1;
        self::assertFalse($permission->canPrepare($actor, []));
        $actor->isActive = false;
        self::assertFalse($permission->canPrepare($actor, ['verified-unit']));
        $actor->isActive = true;
        foreach ([0, 2, 3] as $role) {
            $actor->roleId = $role;
            self::assertFalse($permission->canPrepare($actor, ['verified-unit']));
        }
    }
    public function test_scope_diagnostics_distinguish_legacy_empty_and_inactive_without_granting_access(): void
    {
        $permission = new AuditPlanPermissions();
        $actor = new User(); $actor->isActive = true; $actor->roleId = 1;
        self::assertStringContainsString('Legacy scope', $permission->preparationScopeStatus($actor, []));
        self::assertFalse($permission->canPrepare($actor, []));
        $actor->administrativeScopes = [];
        self::assertStringContainsString('No administrative units', $permission->preparationScopeStatus($actor, []));
        $actor->administrativeScopes = [['level' => 'unit', 'organizationId' => 'unavailable']];
        self::assertStringContainsString('no active, verified units', $permission->preparationScopeStatus($actor, []));
        self::assertTrue($permission->canPrepare($actor, ['authorized-unit']));
        $actor->isActive = false;
        self::assertStringContainsString('inactive', $permission->preparationScopeStatus($actor, ['authorized-unit']));
        self::assertFalse($permission->canPrepare($actor, ['authorized-unit']));
    }

}
