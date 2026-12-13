<?php

namespace Tests\Unit;

use App\Models\{Audit, User};
use App\Services\QmsRepositoryPolicy;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class QmsRepositoryAssignmentTest extends TestCase
{
    public function test_explicit_audit_assignment_grants_access_including_home_unit(): void
    {
        $home = new ObjectId();
        $other = new ObjectId();
        $actor = new User();
        $actor->_id = new ObjectId();
        $actor->isActive = true;
        $actor->roleId = 2;
        $actor->departmentId = $home;
        $actor->assignedDepartmentIds = [$home, $other];

        $audit = new Audit();
        $audit->auditorId = $actor->getKey();
        $audit->departmentId = $home;
        $policy = new QmsRepositoryPolicy();
        $this->assertTrue($policy->assigned($actor, $audit));

        $audit->departmentId = $other;
        $this->assertTrue($policy->assigned($actor, $audit));
        $actor->isActive = false;
        $this->assertFalse($policy->assigned($actor, $audit));
    }
}
