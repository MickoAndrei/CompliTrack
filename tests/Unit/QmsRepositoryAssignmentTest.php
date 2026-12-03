<?php

namespace Tests\Unit;

use App\Models\{Audit, User};
use App\Services\QmsRepositoryPolicy;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class QmsRepositoryAssignmentTest extends TestCase
{
    public function test_home_unit_assignment_does_not_grant_auditor_folder_access(): void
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
        $this->assertFalse($policy->assigned($actor, $audit));

        $audit->departmentId = $other;
        $this->assertTrue($policy->assigned($actor, $audit));
        $actor->isActive = false;
        $this->assertFalse($policy->assigned($actor, $audit));
    }
}
