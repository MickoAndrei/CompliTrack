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

    public function test_admin_registry_is_read_only_and_departments_bookmarks_redirect(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->withoutVite();
        $admin = $this->actor(1);
        $this->actingAs($admin);
        $tab = str_repeat('a', 32);
        $this->get('/admin/departments?_tab='.$tab)->assertRedirect('/admin/organizations?_tab='.$tab);
        $this->get('/admin/organizations')->assertOk()
            ->assertSee('Organization Registry')->assertSee('View organization details')
            ->assertSee('href="/admin/organizations"', false)
            ->assertDontSee('Register organization')->assertDontSee('Edit organization')
            ->assertDontSee('Administrative scope')->assertDontSee('Archive organization');
        $this->postJson('/api/v1/organizations', ['level' => 'campus', 'name' => 'Denied', 'code' => 'DENIED'])->assertForbidden();
        $this->patchJson('/api/v1/organizations/unit/0123456789abcdef01234567', ['name' => 'Denied'])->assertForbidden();
        $this->patchJson('/api/v1/users/0123456789abcdef01234567/organizational-scopes', ['administrativeScopes' => []])->assertForbidden();
        foreach ([2, 3] as $role) {
            $this->actingAs($this->actor($role))->get('/admin/organizations')->assertForbidden();
        }
    }

    public function test_invalid_campus_child_type_is_rejected_without_database_query(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0))->postJson('/api/v1/organizations', [
            'level' => 'unit', 'name' => 'Test department', 'code' => 'TEST',
            'parentLevel' => 'campus', 'parentId' => '0123456789abcdef01234567', 'kind' => 'college_office',
        ])->assertUnprocessable();
    }

    public function test_dependency_counts_block_deactivation(): void
    {
        self::assertFalse(OrganizationImpact::blocksDeactivation(['dependentOrganizations' => 0, 'affectedAccounts' => 0]));
        self::assertTrue(OrganizationImpact::blocksDeactivation(['dependentOrganizations' => 1, 'affectedAccounts' => 0]));
        self::assertTrue(OrganizationImpact::blocksDeactivation(['dependentOrganizations' => 0, 'affectedAccounts' => 1]));
    }

    public function test_super_admin_registry_offers_campus_types_and_satellite_parent(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->withoutVite();
        $this->actingAs($this->actor(0))->get('/super-admin/organizations')->assertOk()
            ->assertSee('Main Campus')->assertSee('Major Campus')->assertSee('Satellite Campus')
            ->assertSee('Parent level')->assertSee('Select a Satellite Campus');
    }
}
