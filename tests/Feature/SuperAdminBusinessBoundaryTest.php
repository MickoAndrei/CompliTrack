<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\User;
use App\Services\AnnualAuditReport;
use App\Services\OrganizationScope;
use App\Services\ReportGeneratorService;
use App\Services\RoleScopeService;
use Illuminate\Http\Response;
use Mockery;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class SuperAdminBusinessBoundaryTest extends TestCase
{
    private function actor(int $role): User
    {
        $user = new User(['fullName' => 'Boundary test', 'roleId' => $role, 'isActive' => true]);
        $user->setAttribute('_id', new ObjectId());
        return $user;
    }

    public function test_ict_cannot_read_report_json_csv_or_compliance_checks_by_id(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0));
        $id = (string) new ObjectId();
        foreach (['/api/v1/reports', '/api/v1/reports?annual=1&year=2026',
            '/api/v1/reports?annual=1&year=2026&format=csv', '/api/v1/compliance-checks',
            '/api/v1/compliance-checks?correctiveActions=1', "/api/v1/compliance-checks/$id",
            "/api/v1/compliance-checks/$id?correctiveActions=1"] as $url) {
            $this->getJson($url)->assertForbidden()->assertDontSee('Confidential CAR');
        }
        $this->postJson('/api/v1/compliance-checks', [])->assertForbidden();
        $this->patchJson("/api/v1/compliance-checks/$id/status", [])->assertForbidden();
        $scopes = app(RoleScopeService::class);
        $this->assertFalse($scopes->canAccessDepartment($this->actor(0), new ObjectId()));
        $this->assertFalse($scopes->canAccessAuditBusiness($this->actor(0)));
        foreach ([1, 2, 3] as $role) { $this->assertTrue($scopes->canAccessAuditBusiness($this->actor($role))); }
        $inactive = $this->actor(1);
        $inactive->isActive = false;
        $this->assertFalse($scopes->canAccessAuditBusiness($inactive));
    }

    public function test_other_roles_still_reach_their_existing_check_scope_and_atl_report(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->mock(\App\Http\Controllers\Api\V1\ComplianceCheckController::class)
            ->shouldReceive('index')->times(3)->andReturn(response()->json(['delegated' => true]));
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role))->getJson('/api/v1/compliance-checks')
                ->assertOk()->assertJsonPath('delegated', true);
        }
        $this->mock(\App\Http\Controllers\Api\V1\ReportController::class)
            ->shouldReceive('generate')->once()->andReturn(response()->json(['delegated' => true]));
        $this->actingAs($this->actor(1))->getJson('/api/v1/reports')->assertOk()->assertJsonPath('delegated', true);
    }

    public function test_services_deny_ict_report_generation_without_queries(): void
    {
        foreach ([AnnualAuditReport::class, ReportGeneratorService::class] as $service) {
            try {
                $instance = app($service);
                $service === AnnualAuditReport::class ? $instance->generate($this->actor(0), 2026) : $instance->generate($this->actor(0));
                $this->fail('ICT report generation must be denied.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(Response::HTTP_FORBIDDEN, $exception->getStatusCode());
            }
        }
    }

    public function test_dashboard_service_returns_only_technical_summary_fields(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $auditLogs = Mockery::mock();
        $auditLogs->shouldReceive('whereIn')->once()->andReturnSelf();
        $auditLogs->shouldReceive('orderBy')->twice()->andReturnSelf();
        $auditLogs->shouldReceive('limit')->once()->andReturnSelf();
        $auditLogs->shouldReceive('get')->once()->andReturn(collect());
        $scopes = Mockery::mock(RoleScopeService::class);
        $scopes->shouldReceive('auditLogs')->once()->andReturn($auditLogs);
        $this->app->instance(RoleScopeService::class, $scopes);
        $data = $this->actingAs($this->actor(0))->getJson('/api/v1/system/dashboard')->assertOk()->json('data');
        $this->assertSame(['stats', 'userGrowth', 'growthUnavailable', 'recentTechnicalActivity', 'generatedAt'], array_keys($data));
        $this->assertIsInt($data['stats']['totalUsers']);
        $this->assertIsInt($data['stats']['activeUsers']);
        $this->assertNull($data['stats']['pendingActivation']);
    }
}
