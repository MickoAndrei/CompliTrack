<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\User;
use App\Services\OrganizationImpact;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class OrganizationRegistryBoundaryTest extends TestCase
{
    private function actor(int $role): User
    {
        $user = new User(['fullName' => 'Test', 'roleId' => $role, 'isActive' => true]);
        $user->setAttribute('_id', new ObjectId());
        return $user;
    }

    public function test_search_and_impact_are_restricted_to_super_admin(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role));
            $this->getJson('/api/v1/organizations/search?level=campus')->assertForbidden();
            $this->getJson('/api/v1/organizations/unit/0123456789abcdef01234567/impact')->assertForbidden();
        }
    }

    public function test_invalid_campus_child_type_is_rejected_without_database_query(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0))->postJson('/api/v1/organizations', [
            'level' => 'unit', 'name' => 'Test department', 'code' => 'TEST',
            'parentLevel' => 'campus', 'parentId' => '0123456789abcdef01234567', 'kind' => 'academic_department',
        ])->assertUnprocessable();
    }

    public function test_dependency_counts_block_deactivation(): void
    {
        self::assertFalse(OrganizationImpact::blocksDeactivation(['dependentOrganizations' => 0, 'affectedAccounts' => 0]));
        self::assertTrue(OrganizationImpact::blocksDeactivation(['dependentOrganizations' => 1, 'affectedAccounts' => 0]));
        self::assertTrue(OrganizationImpact::blocksDeactivation(['dependentOrganizations' => 0, 'affectedAccounts' => 1]));
    }
}
