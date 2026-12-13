<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RoleScopeService;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class AuditeeResultsViewTest extends TestCase
{
    public function test_authorized_files_offer_separate_preview_and_download_actions(): void
    {
        $this->actor();
        $check = new \App\Models\ComplianceCheck(['checkCode' => 'PREVIEW-TEST', 'result' => 'non_compliant', 'correctiveStatus' => 'open']);
        $check->setAttribute('_id', new \MongoDB\BSON\ObjectId());
        $archive = new \App\Models\ArchiveDocument(['originalName' => '<script>document</script>.pdf']);
        $archive->setAttribute('_id', new \MongoDB\BSON\ObjectId());
        $this->view('auditee.result-detail-content', ['check' => $check, 'archives' => collect([$archive])])
            ->assertSee('data-evidence-preview', false)->assertSee('Preview')->assertSee('Download')
            ->assertSee('/api/v1/documents/'.$archive->getKey().'/download')->assertDontSee('<script>document</script>', false);
        $this->view('auditee.result-modal')->assertSee('id="audit-result-modal"', false)
            ->assertSee('id="evidence-preview-modal"', false)->assertSee('Back to audit result');
    }

    public function test_reviewed_interview_renders_without_an_uploaded_file(): void
    {
        $this->actor();
        $check = new \App\Models\ComplianceCheck(['checkCode' => 'REVIEWED-TEST', 'result' => 'non_compliant', 'correctiveStatus' => 'open']);
        $check->setAttribute('_id', new \MongoDB\BSON\ObjectId());
        $this->view('auditee.result-detail-content', [
            'check' => $check,
            'archives' => collect(),
            'reviewedChecklistEvidence' => [[
                'method' => 'interview-process', 'reference' => 'Interview register', 'notes' => 'Reviewed process description.',
                'at' => '2026-11-06T00:00:00+00:00', 'file' => null,
            ]],
        ])->assertSee('Reviewed checklist evidence')->assertSee('Interview Process')->assertSee('Interview register')
            ->assertSee('Reviewed process description.')->assertDontSee('No accessible files are linked to this result.');
    }

    private function actor(): User
    {
        $user = new User(['fullName' => 'Results test', 'roleId' => 3, 'isActive' => true]);
        $user->setAttribute('_id', new \MongoDB\BSON\ObjectId());
        $this->actingAs($user);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        return $user;
    }

    public function test_empty_results_and_shared_only_observation_are_distinct(): void
    {
        $this->actor();
        $this->view('auditee.my-findings', ['summary' => ['total' => 0, 'nonconformities' => 0, 'openCars' => 0],
            'checks' => new LengthAwarePaginator([], 0, 20)])
            ->assertDontSee('Shared Accepted Audit Results')
            ->assertSee('No audit results are available yet.')->assertSee('data-results-loading hidden', false)->assertDontSee('Loading results…')
            ->assertDontSee('More filters')->assertSee('id="auditee-results-card"', false)
            ->assertSee('<dialog id="audit-result-modal"', false)->assertSee('aria-labelledby="audit-result-modal-title"', false);
        $entry = ['type' => 'workspace', 'data' => ['auditId' => 'test-audit', 'auditCode' => 'SHARED-OBSERVATION', 'result' => 'O', 'summary' => 'Permitted summary',
                'department' => 'Test department', 'at' => '2026-11-06', 'requestId' => 'test-request', 'itemNumber' => 1,
                'question' => '', 'questionRecorded' => false, 'criterion' => '', 'criterionRecorded' => false,
                'finding' => '', 'findingRecorded' => false, 'remarks' => 'Permitted summary', 'evidenceCount' => 0,
                'evidenceFiles' => [], 'dpmReferences' => [], 'carId' => null, 'carCode' => null, 'carStatus' => null]];
        $this->view('auditee.my-findings', ['summary' => ['total' => 1, 'nonconformities' => 0, 'openCars' => 0],
            'resultRows' => new LengthAwarePaginator([$entry], 1, 20)])
            ->assertSee('O — Observation')->assertSee('Permitted summary')->assertDontSee('Shared Accepted Audit Results')
            ->assertSee('/auditee/evidence-requests?auditId=test-audit&amp;requestId=test-request', false);
    }

    public function test_database_failure_returns_retry_state_instead_of_zero_statistics(): void
    {
        $this->actor();
        $this->mock(RoleScopeService::class, function ($mock) {
            $mock->shouldReceive('checks')->once()->andThrow(new \MongoDB\Driver\Exception\ConnectionTimeoutException('Database unavailable'));
        });
        $this->get('/auditee/my-findings')->assertStatus(503)->assertSee('Audit results could not be loaded.')
            ->assertSee('Retry loading results')->assertDontSee('No legacy compliance results yet.')
            ->assertDontSee('Database unavailable')->assertViewHas('summary', null);
    }

    public function test_detail_view_preserves_evidence_form_only_for_actionable_findings(): void
    {
        $this->actor();
        $check = new \App\Models\ComplianceCheck(['checkCode' => 'DETAIL-TEST', 'referenceStandard' => 'ISO9001-9.2',
            'result' => 'non_compliant', 'correctiveStatus' => 'open', 'remarks' => '<script>private input</script>']);
        $check->setAttribute('_id', new \MongoDB\BSON\ObjectId());
        $data = ['check' => $check, 'archives' => collect(), 'auditorName' => 'Test Auditor', 'departmentName' => 'Test Department'];
        $this->view('auditee.result-detail-content', $data)->assertSee('N — Non-Conformance')->assertSee('Provide Corrective Evidence')
            ->assertSee('/auditee/finding-details/'.$check->getKey().'/response')->assertSee('Check item / requirement')
            ->assertSee('No accessible files')->assertDontSee('<script>private input</script>', false)
            ->assertSee('data-result-panel="overview"', false)->assertSee('data-result-panel="evidence"', false)
            ->assertSee('data-result-panel="corrective"', false)->assertSee('Review date: Not recorded')
            ->assertSee('No separate audit question is recorded');
        $check->correctiveStatus = 'returned_for_revision';
        $this->view('auditee.result-detail-content', $data)->assertSee('Provide Corrective Evidence');
        $check->correctiveStatus = 'closed';
        $this->view('auditee.result-detail-content', $data)->assertSee('This legacy CAR is recorded as closed.')
            ->assertDontSee('Provide Corrective Evidence')->assertDontSee('name="submissionKey"', false);
        $check->result = 'compliant';
        $check->correctiveStatus = null;
        $this->view('auditee.result-detail-content', $data)->assertSee('No corrective action (CAR) is recorded for this audit result.')
            ->assertDontSee('class="car-timeline"', false)->assertDontSee('name="submissionKey"', false);
    }

    public function test_my_findings_summary_reflects_published_auditor_results(): void
    {
        $user = $this->actor();
        $user->departmentId = new \MongoDB\BSON\ObjectId();

        $entry = ['type' => 'workspace', 'data' => [
            'auditId' => 'test-audit', 'auditCode' => 'IQA-2026-0001', 'result' => 'N', 'summary' => 'Non-conformance finding', 'department' => 'IT', 'at' => '2026-11-01', 'requestId' => 'req-1',
                'itemNumber' => 1, 'question' => '', 'questionRecorded' => false, 'criterion' => '', 'criterionRecorded' => false,
                'finding' => '', 'findingRecorded' => false, 'remarks' => 'Non-conformance finding', 'evidenceCount' => 0,
                'evidenceFiles' => [], 'dpmReferences' => [], 'carId' => null, 'carCode' => null, 'carStatus' => null]];

        $this->view('auditee.my-findings', [
            'summary' => ['total' => 1, 'nonconformities' => 1, 'openCars' => 0],
            'resultRows' => new LengthAwarePaginator([$entry], 1, 20),
        ])->assertSee('IQA-2026-0001')
          ->assertSee('N — Non-Conformance')
          ->assertViewHas('summary', fn ($sum) => $sum['total'] === 1 && $sum['nonconformities'] === 1);
    }

    public function test_workspace_audit_item_opens_details_without_a_separate_action_button(): void
    {
        $this->actor();
        $entry = ['type' => 'workspace', 'data' => [
            'auditId' => '0123456789abcdef01234567', 'itemId' => 'item-1', 'resultKey' => 'audit:item-1',
            'auditCode' => 'IQA-2026-0001', 'department' => 'Test department', 'requestId' => 'request-1',
            'result' => 'N', 'summary' => 'Permitted public remarks', 'question' => 'Approved checklist question',
            'questionRecorded' => true, 'criterion' => 'Approved criterion', 'criterionRecorded' => true,
            'finding' => 'Approved finding description', 'findingRecorded' => true, 'remarks' => 'Permitted public remarks',
            'itemNumber' => 1, 'evidenceCount' => 0, 'evidenceFiles' => [], 'dpmReferences' => [], 'at' => '2026-11-06T00:00:00Z',
            'carCode' => null,
            'carStatus' => null, 'carId' => null,
        ]];
        $this->view('auditee.my-findings', [
            'summary' => ['total' => 1, 'nonconformities' => 1, 'openCars' => 0],
            'checks' => new LengthAwarePaginator([$entry], 1, 20),
            'resultRows' => new LengthAwarePaginator([$entry], 1, 20),
        ])->assertSeeInOrder([
            '<td data-label="Audit Item">',
            '<button type="button" class="results-item-button" data-result-modal-open="inline" aria-haspopup="dialog">',
            '<strong>IQA-2026-0001 · Item 1</strong>',
            '<small>Approved checklist question · Test department</small>',
            '</button>',
            '<template data-result-modal-content>',
            '<td data-label="Action">',
        ], false)->assertDontSee('>View Details</button>', false)
            ->assertDontSee('results-row-details', false)->assertSee('Non-Conformance')
            ->assertSee('Approved criterion')
            ->assertSee('Approved finding description')->assertSee('Permitted public remarks')
            ->assertSee('/auditee/evidence-requests?auditId=0123456789abcdef01234567&amp;requestId=request-1', false)
            ->assertSee('None');
    }
}
