<?php

namespace Tests\Feature;

use App\Services\UserManagementPresenter;
use App\Support\AuditLogFields;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class UserDetailsTechnicalActivityTest extends TestCase
{
    public function test_account_activity_query_is_limited_to_allowlisted_technical_domains(): void
    {
        $query = app(UserManagementPresenter::class)->technicalAccountActivityQuery([new ObjectId()]);
        $wheres = $query->getQuery()->wheres;
        $this->assertSame('raw', $wheres[0]['type']);
        $this->assertSame(AuditLogFields::technicalFilter(), $wheres[0]['sql']);
        $this->assertSame('In', $wheres[1]['type']);
        $this->assertSame('entityType', $wheres[1]['column']);
        $this->assertSame(['user', 'authentication'], $wheres[1]['values']);
    }
}
