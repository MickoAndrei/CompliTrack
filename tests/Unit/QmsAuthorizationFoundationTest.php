<?php

namespace Tests\Unit;

use App\Models\{ArchiveDocument, Audit, User};
use App\Services\{QmsArchiveAccess, QmsRepositoryPolicy};
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\TestCase;

class QmsAuthorizationFoundationTest extends TestCase
{
    use \Tests\Support\UsesModelsWithoutDatabase;

    public function test_assignment_requires_an_active_auditor_and_is_revoked_with_the_audit(): void
    {
        $home = new ObjectId(); $other = new ObjectId(); $conflict = new ObjectId();
        $actor = new User(); $actor->_id = new ObjectId(); $actor->roleId = 2; $actor->isActive = true;
        $actor->departmentId = $home; $actor->assignedDepartmentIds = [];
        $actor->conflictDepartmentIds = [$conflict];
        $audit = new Audit(); $audit->auditorId = $actor->getKey(); $audit->departmentId = $other;
        $policy = new QmsRepositoryPolicy();
        self::assertTrue($policy->assigned($actor, $audit));
        self::assertTrue($policy->auditorEligibleForUnit($actor, (string) $other));
        $audit->departmentId = $home; self::assertTrue($policy->assigned($actor, $audit));
        $audit->departmentId = $conflict; self::assertTrue($policy->assigned($actor, $audit));
        $audit->departmentId = $other; $audit->status = 'cancelled'; self::assertFalse($policy->assigned($actor, $audit));
        $audit->status = 'revoked'; self::assertFalse($policy->assigned($actor, $audit));
        $audit->status = 'in_progress'; $audit->auditorId = new ObjectId(); self::assertFalse($policy->assigned($actor, $audit));
        $audit->auditorId = $actor->getKey(); $actor->isActive = false; self::assertFalse($policy->assigned($actor, $audit));
        $actor->isActive = true; $actor->roleId = 0; self::assertFalse($policy->assigned($actor, $audit));
    }

    public function test_department_head_responsibility_is_independent_of_auditor_conflict(): void
    {
        $home = new ObjectId();
        $actor = new User(); $actor->roleId = 2; $actor->isActive = true;
        $actor->departmentId = $home; $actor->assignedDepartmentIds = [$home];
        $actor->archiveResponsibility = 'department_head'; $actor->archiveUnitIds = [$home];
        $policy = new QmsRepositoryPolicy();
        self::assertTrue($policy->auditorEligibleForUnit($actor, (string) $home));
        self::assertTrue($policy->departmentMember($actor, (string) $home));
    }

    public function test_technical_or_inactive_account_cannot_manage_even_after_visibility_check(): void
    {
        $actor = new User(); $actor->roleId = 0; $actor->isActive = true;
        $document = new ArchiveDocument();
        $access = new QmsArchiveAccess();
        self::assertFalse($access->canManage($actor, $document, true));
        $actor->roleId = 1; $actor->isActive = false;
        self::assertFalse($access->canManage($actor, $document, true));
    }

}
