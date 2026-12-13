<?php

namespace Tests\Unit;

use App\Models\{Audit, User};
use App\Services\AuditResultWorkflow;
use App\Support\{CarStatus, CarTimeline};
use Tests\TestCase;

class AuditResultWorkflowTest extends TestCase
{
    public function test_snapshot_preserves_exact_result_content_and_identity(): void
    {
        $audit = new Audit();
        $audit->setRawAttributes([
            '_id' => new \MongoDB\BSON\ObjectId(), 'auditCode' => 'IQA-TEST', 'planId' => new \MongoDB\BSON\ObjectId(),
            'departmentId' => new \MongoDB\BSON\ObjectId(), 'auditorId' => new \MongoDB\BSON\ObjectId(), 'version' => 7,
            'items' => [['id' => 'i-1', 'result' => 'N', 'remarks' => 'Exact remark', 'finding' => 'Exact finding']],
            'evidenceRequests' => [['id' => 'e-1', 'status' => 'reviewed']], 'interviews' => [],
            'referenceRevisions' => [['revisionId' => (string) new \MongoDB\BSON\ObjectId()]],
        ], true);
        $actor = new User();
        $actor->setRawAttributes(['_id' => new \MongoDB\BSON\ObjectId()], true);
        $snapshot = app(AuditResultWorkflow::class)->snapshot($audit, $actor);

        $this->assertSame(1, $snapshot['number']);
        $this->assertSame('N', $snapshot['items'][0]['result']);
        $this->assertSame('Exact finding', $snapshot['items'][0]['finding']);
        $this->assertSame(7, $snapshot['auditVersion']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $snapshot['hash']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $snapshot['id']);
    }

    public function test_versioned_car_states_do_not_treat_recommendation_or_concurrence_as_closure(): void
    {
        $this->assertTrue(CarStatus::known('closure_recommended'));
        $this->assertTrue(CarStatus::known('atl_endorsed'));
        $this->assertSame('Closure Recommended', CarTimeline::label('closure_recommended'));
        $this->assertSame('ATL Endorsed — Pending Closure', CarTimeline::label('atl_endorsed'));
        $this->assertStringContainsString('signed closure approval', CarStatus::nextAction('atl_endorsed'));
        $this->assertSame('Officially Closed', CarTimeline::label('officially_closed'));
    }
}
