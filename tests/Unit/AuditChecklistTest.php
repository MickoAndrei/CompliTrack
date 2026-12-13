<?php

namespace Tests\Unit;

use App\Services\AuditChecklist;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuditChecklistTest extends TestCase
{
    public function test_published_assignment_preparation_requires_exact_pinned_revisions_without_recording_results(): void
    {
        $revision = '000000000000000000000001';
        $items = [['question' => 'Show how the control is performed.', 'criteria' => 'DPM section 4.2',
            'expectedEvidence' => 'Approved log and physical original', 'referenceRevisionIds' => [$revision],
            'result' => null, 'remarks' => '', 'evidence' => []]];

        $readiness = AuditChecklist::preparation($items, [$revision]);
        $this->assertTrue($readiness['eligible']);
        $this->assertSame(100, $readiness['percent']);
        $this->assertNull($items[0]['result']);
        AuditChecklist::validatePreparation($items, [$revision]);

        $this->expectException(ValidationException::class);
        AuditChecklist::validatePreparation([array_replace($items[0], ['referenceRevisionIds' => []])], [$revision]);
    }

    public function test_check_items_cannot_link_an_unpinned_revision(): void
    {
        $audit = new \App\Models\Audit(['referenceRevisions' => [[
            'revisionId' => '000000000000000000000001', 'documentId' => '000000000000000000000010',
        ]]]);
        $this->assertSame(['000000000000000000000001'], AuditChecklist::exactRevisionIds(['000000000000000000000001'], $audit));

        $this->expectException(ValidationException::class);
        AuditChecklist::exactRevisionIds(['000000000000000000000002'], $audit);
    }

    public function test_readiness_reports_each_gap_and_agrees_with_submission_validation(): void
    {
        $items = [
            ['result' => 'C', 'remarks' => 'Checked', 'evidence' => [['notes' => 'Reviewed original']]],
            ['result' => 'N', 'remarks' => '  ', 'evidence' => []],
            ['result' => 'OFI', 'remarks' => 'Checked', 'evidence' => [['notes' => 'Reviewed']]],
        ];
        $readiness = AuditChecklist::readiness($items);
        $this->assertSame(1, $readiness['decisions']);
        $this->assertSame(1, $readiness['remarks']);
        $this->assertSame(1, $readiness['evidence']);
        $this->assertSame(1, $readiness['findings']);
        $this->assertSame([1, 2], array_keys($readiness['incomplete']));
        $this->assertFalse($readiness['eligible']);
        $this->assertFalse(AuditChecklist::readiness([])['eligible']);
        $this->assertTrue(AuditChecklist::readiness([$items[0]])['eligible']);
        AuditChecklist::validateSubmission([$items[0]]);
    }

    public function test_progress_counts_only_saved_nco_results(): void
    {
        $progress = AuditChecklist::progress([
            ['result' => 'C'], ['result' => 'C'], ['result' => 'N'], [], ['result' => null],
        ]);
        $this->assertSame(3, $progress['evaluated']);
        $this->assertSame(2, $progress['pending']);
        $this->assertEquals(60, $progress['percent']);
        $this->assertSame(2, $progress['C']);
        $this->assertEquals(0, AuditChecklist::progress([])['percent']);
    }

    public function test_reference_only_reviews_allow_submission_without_uploads(): void
    {
        AuditChecklist::validateSubmission([['result' => 'C', 'remarks' => 'Reviewed original',
            'evidence' => [['method' => 'physical-original', 'notes' => 'Signature verified', 'signature' => 'verified']]]]);
        $this->addToAssertionCount(1);
    }

    public function test_uploaded_files_need_item_level_acknowledgements_but_digital_references_do_not(): void
    {
        $archiveId = '000000000000000000000001';
        $requestId = 'd2a9a82b-c10f-4d36-a367-6bf937d5c993';
        $item = ['id' => 'item-a', 'evidence' => [['archiveId' => $archiveId, 'requestId' => $requestId]]];
        $fileRequest = ['id' => $requestId, 'itemId' => 'item-a', 'status' => 'reviewed', 'responses' => [
            ['method' => 'file', 'archiveId' => $archiveId, 'review' => ['decision' => 'reviewed', 'author' => 'auditor', 'at' => '2026-12-10T00:00:00Z']],
        ]];
        $this->assertFalse(AuditChecklist::hasEvidenceReview($item, [$fileRequest]));

        $item['auditeeEvidenceReviews'] = [['attachmentId' => $archiveId, 'reviewerId' => 'auditor']];
        $this->assertTrue(AuditChecklist::hasEvidenceReview($item, [$fileRequest], 'auditor'));
        $this->assertFalse(AuditChecklist::hasEvidenceReview($item, [$fileRequest], 'replacement-auditor'));

        $referenceRequest = array_replace($fileRequest, ['responses' => [[
            'method' => 'digital-reference', 'archiveId' => $archiveId,
            'review' => ['decision' => 'reviewed', 'author' => 'auditor', 'at' => '2026-12-10T00:00:00Z'],
        ]]]);
        unset($item['auditeeEvidenceReviews']);
        $this->assertTrue(AuditChecklist::hasEvidenceReview($item, [$referenceRequest]));
    }

    public function test_pending_items_cannot_be_submitted(): void
    {
        $this->expectException(ValidationException::class);
        AuditChecklist::validateSubmission([['result' => null]]);
    }

    public function test_nonconformance_requires_a_finding(): void
    {
        $this->expectException(ValidationException::class);
        AuditChecklist::validateSubmission([['result' => 'N', 'remarks' => 'Missing required record', 'evidence' => [['notes' => 'Sample reviewed']]]]);
    }

    public function test_ofi_is_not_a_compliance_result(): void
    {
        $this->expectException(ValidationException::class);
        AuditChecklist::validateSubmission([['result' => 'OFI', 'remarks' => 'Review', 'evidence' => [['notes' => 'Reviewed']]]]);
    }
}
