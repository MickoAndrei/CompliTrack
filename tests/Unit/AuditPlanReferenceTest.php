<?php

namespace Tests\Unit;

use App\Models\ArchiveDocument;
use App\Services\AuditPlanReference;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\TestCase;

class AuditPlanReferenceTest extends TestCase
{
    public function test_reference_requires_explicit_active_official_controlled_metadata(): void
    {
        $document = new ArchiveDocument();
        $document->_id = new ObjectId();
        $document->versionGroupId = new ObjectId();
        $document->ownershipVerified = true;
        $reference = new AuditPlanReference();

        self::assertFalse($reference->eligible($document));
        $document->documentClass = 'controlled_reference';
        $document->revisionKind = 'official';
        $document->revisionState = 'active';
        self::assertTrue($reference->eligible($document));
        $document->revisionKind = 'working';
        self::assertFalse($reference->eligible($document));
        $document->revisionKind = 'official';
        $document->revisionState = 'draft';
        self::assertFalse($reference->eligible($document));
    }

    public function test_card_preserves_canonical_and_exact_revision_identity(): void
    {
        $document = new ArchiveDocument();
        $document->_id = new ObjectId();
        $document->versionGroupId = new ObjectId();
        $document->versionNumber = 4;
        $document->title = 'Controlled DPM';
        $document->documentReference = 'DPM-004';

        $card = (new AuditPlanReference())->card($document);
        self::assertSame((string) $document->versionGroupId, $card['documentId']);
        self::assertSame((string) $document->getKey(), $card['revisionId']);
        self::assertSame(4, $card['revisionNumber']);
    }
}
