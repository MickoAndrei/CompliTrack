<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\RoleScopeService;
use App\Support\AuditLogFields;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mockery;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class TechnicalLogBoundaryTest extends TestCase
{
    private function actor(int $role): User
    {
        $user = new User(['fullName' => 'Test actor', 'roleId' => $role, 'isActive' => true]);
        $user->setAttribute('_id', new ObjectId());
        return $user;
    }

    public function test_real_scope_attaches_technical_filter_before_any_query(): void
    {
        $where = app(RoleScopeService::class)->auditLogs($this->actor(0))->getQuery()->wheres[0];
        $this->assertSame('raw', $where['type']);
        $this->assertSame(AuditLogFields::technicalFilter(), $where['sql']);
        $this->assertSame('and', $where['boolean']);
    }

    public function test_existing_business_role_log_route_restrictions_are_preserved(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role));
            foreach (['/api/v1/logs', '/api/v1/logs/export', '/api/v1/logs/'.new ObjectId()] as $path) {
                $this->getJson($path)->assertForbidden();
            }
        }
    }

    public function test_direct_id_uses_authorized_scope_and_does_not_fall_back(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->andReturnSelf();
        $query->shouldReceive('firstOrFail')->once()->andThrow(new ModelNotFoundException());
        $this->mock(RoleScopeService::class)->shouldReceive('auditLogs')->once()->andReturn($query);
        $this->actingAs($this->actor(0))->getJson('/api/v1/logs/'.new ObjectId())->assertNotFound();
    }

    public function test_list_search_and_summary_use_the_filtered_scope(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $log = new AuditLog(['action' => 'Signed in', 'entityType' => 'authentication', 'domain' => 'system', 'userName' => 'Test actor', 'outcome' => 'success']);
        $log->setAttribute('_id', new ObjectId());
        $query = Mockery::mock();
        $query->shouldReceive('whereRaw')->once()->with(AuditLogFields::technicalFilter('authentication'))->andReturnSelf();
        $query->shouldReceive('whereRaw')->once()->with(AuditLogFields::technicalFilter('security'))->andReturnSelf();
        $query->shouldReceive('where')->once()->with(Mockery::type('Closure'))->andReturnSelf();
        $query->shouldReceive('where')->once()->with('outcome', 'denied')->andReturnSelf();
        $query->shouldReceive('count')->times(3)->andReturn(1, 0, 0);
        $query->shouldReceive('orderBy')->twice()->andReturnSelf();
        $query->shouldReceive('paginate')->once()->andReturn(new \Illuminate\Pagination\LengthAwarePaginator([$log], 1, 10, 1));
        $this->mock(RoleScopeService::class)->shouldReceive('auditLogs')->once()->andReturn($query);
        $this->actingAs($this->actor(0))->getJson('/api/v1/logs?category=authentication&search=Signed&includeSummary=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('summary.activities', 1)
            ->assertJsonPath('data.0.action', 'Signed in')->assertJsonMissingPath('data.0.route');
    }

    public function test_csv_export_uses_scoped_query_and_neutralizes_formula_values(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $log = new AuditLog(['action' => 'Signed in', 'entityType' => 'authentication', 'domain' => 'system', 'userName' => '  =1+1', 'outcome' => 'success']);
        $log->setAttribute('_id', new ObjectId());
        $query = Mockery::mock();
        $query->shouldReceive('whereRaw')->once()->with(AuditLogFields::technicalFilter('authentication'))->andReturnSelf();
        $query->shouldReceive('where')->once()->with('userName', 'regex', Mockery::type('string'))->andReturnSelf();
        $query->shouldReceive('orderBy')->twice()->andReturnSelf();
        $query->shouldReceive('cursor')->once()->andReturn(collect([$log]));
        $this->mock(RoleScopeService::class)->shouldReceive('auditLogs')->once()->andReturn($query);
        $this->mock(AuditLogService::class)->shouldReceive('record')->once();
        $response = $this->actingAs($this->actor(0))->get('/api/v1/logs/export?category=authentication&actor=Test');
        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'  =1+1", $csv);
        $this->assertStringContainsString('Signed in', $csv);
        $this->assertStringNotContainsString('Confidential CAR', $csv);
    }
}
