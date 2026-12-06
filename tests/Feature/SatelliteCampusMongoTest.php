<?php

namespace Tests\Feature;

use App\Models\{Campus, College, Department, User};
use App\Services\OrganizationScope;
use Illuminate\Support\Facades\Notification;
use Tests\Support\UsesIsolatedMongo;
use Tests\TestCase;

class SatelliteCampusMongoTest extends TestCase
{
    use UsesIsolatedMongo;

    private ?string $database = null;
    private const PREFIX = 'complitrack_satellite_test_';

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = $this->connectToIsolatedMongo(self::PREFIX);
        config(['organization.institutionalGovernanceEnabled' => false]);
        Notification::fake();
        $this->actingAs(User::create(['fullName' => 'Test administrator', 'email' => 'admin@example.test', 'roleId' => 0, 'isActive' => true]));
    }

    protected function tearDown(): void
    {
        if ($this->database) $this->dropIsolatedMongo($this->database, self::PREFIX);
        parent::tearDown();
    }

    public function test_satellite_campus_contains_direct_departments_and_offices_without_colleges(): void
    {
        $this->postJson('/api/v1/organizations', ['level' => 'campus', 'name' => 'Missing type', 'code' => 'NO-TYPE'])->assertUnprocessable();
        $satellite = $this->postJson('/api/v1/organizations', ['level' => 'campus', 'name' => 'Satellite', 'code' => 'SAT', 'campusType' => 'satellite'])
            ->assertCreated()->assertJsonPath('data.campusType', 'satellite');
        $satelliteId = $satellite->json('data._id') ?? $satellite->json('data.id');
        $major = $this->postJson('/api/v1/organizations', ['level' => 'campus', 'name' => 'Major', 'code' => 'MAJOR', 'campusType' => 'major'])->assertCreated();
        $majorId = $major->json('data._id') ?? $major->json('data.id');
        $this->postJson('/api/v1/organizations', ['level' => 'college', 'name' => 'Forbidden', 'code' => 'NO-COLLEGE', 'parentId' => $satelliteId])->assertUnprocessable();
        $this->postJson('/api/v1/organizations', ['level' => 'unit', 'name' => 'Wrong campus', 'code' => 'WRONG', 'kind' => 'academic_department', 'parentLevel' => 'campus', 'parentId' => $majorId])->assertUnprocessable();
        $ids = [];
        foreach (['academic_department' => 'Department', 'office' => 'Office'] as $kind => $name) {
            $response = $this->postJson('/api/v1/organizations', ['level' => 'unit', 'name' => $name, 'code' => 'SAT-'.$name,
                'kind' => $kind, 'parentLevel' => 'campus', 'parentId' => $satelliteId])->assertCreated();
            $unit = Department::findOrFail($response->json('data._id') ?? $response->json('data.id'));
            $this->assertNull($unit->collegeId);
            $this->assertSame($satelliteId, (string) $unit->campusId);
            $ids[] = (string) $unit->getKey();
        }
        $available = app(OrganizationScope::class)->units()->get()->map(fn ($unit) => (string) $unit->getKey())->all();
        $this->assertEmpty(array_diff($ids, $available));
        $this->getJson('/api/v1/users/options')->assertOk()->assertJsonFragment(['name' => 'Department'])->assertJsonFragment(['name' => 'Office']);
        $this->postJson('/api/v1/users', ['fullName' => 'Satellite Staff', 'email' => 'staff@example.test', 'roleId' => 3,
            'departmentId' => $ids[0], 'archiveResponsibility' => 'faculty_staff'])->assertCreated();
        $this->getJson('/api/v1/organizations/search?level=campus&campusMode=satellite')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Satellite');
        $this->getJson('/api/v1/organizations/search?level=campus&campusMode=college_parent')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Major');
        $this->patchJson('/api/v1/organizations/campus/'.$satelliteId, ['campusType' => 'major'])->assertUnprocessable();
        $this->patchJson('/api/v1/organizations/campus/'.$satelliteId, ['isActive' => false])->assertUnprocessable();
    }

    public function test_campus_types_can_be_recorded_without_stranding_existing_colleges(): void
    {
        $campus = Campus::create(['campusName' => 'Existing campus', 'campusKey' => 'existing', 'isActive' => true]);
        College::create(['collegeName' => 'Existing college', 'collegeCode' => 'EXISTING', 'campusId' => $campus->getKey(), 'isActive' => true]);
        $this->getJson('/api/v1/organizations/search?level=campus&campusMode=college_parent')->assertOk()->assertJsonFragment(['name' => 'Existing campus']);
        $this->patchJson('/api/v1/organizations/campus/'.$campus->getKey(), ['campusType' => 'satellite'])->assertUnprocessable();
        $this->patchJson('/api/v1/organizations/campus/'.$campus->getKey(), ['campusType' => 'main'])->assertOk();
        $this->assertSame('main', $campus->fresh()->campusType);
    }
}
