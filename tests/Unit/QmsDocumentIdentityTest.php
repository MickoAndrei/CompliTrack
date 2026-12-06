<?php

namespace Tests\Unit;

use App\Models\{ArchiveDocument, User};
use App\Services\{DocumentEditorAccess, QmsDocumentActions, QmsDocumentIdentity, QmsRepositoryPolicy};
use Illuminate\Container\Container;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\TestCase;

class QmsDocumentIdentityTest extends TestCase
{
    use \Tests\Support\UsesModelsWithoutDatabase;

    public function test_classes_are_explicit_and_independent_of_other_attributes(): void
    {
        $policy = new QmsDocumentIdentity();
        $document = new ArchiveDocument();
        $document->originalName = 'official-reference-v2.pdf'; $document->recordType = 'file'; $document->visibility = 'restricted';
        self::assertNull($policy->recordClass($document));
        foreach (QmsDocumentIdentity::CLASSES as $class) {
            $document->documentClass = $class;
            self::assertSame($class, $policy->recordClass($document));
        }
        $document->documentClass = 'unknown'; self::assertNull($policy->recordClass($document));
    }

    public function test_identity_and_working_revision_preserve_exact_references(): void
    {
        $policy = new QmsDocumentIdentity(); $group = new ObjectId(); $previous = new ArchiveDocument();
        $previous->_id = new ObjectId(); $previous->versionGroupId = $group;
        $previous->documentClass = 'controlled_reference'; $previous->revisionKind = 'official';
        self::assertSame((string) $group, $policy->documentId($previous));
        self::assertSame((string) $previous->getKey(), $policy->revisionId($previous));
        $fields = $policy->workingRevision($previous);
        self::assertSame('controlled_reference', $fields['documentClass']);
        self::assertSame('working', $fields['revisionKind']); self::assertSame('draft', $fields['revisionState']);
        self::assertNull($fields['effectiveFrom']); self::assertNull($fields['effectiveUntil']);
        $legacy = new ArchiveDocument(); $legacy->_id = new ObjectId();
        self::assertSame((string) $legacy->getKey(), $policy->documentId($legacy));
        self::assertNull($policy->workingRevision($legacy)['documentClass']);
    }

    public function test_official_ambiguous_and_non_draft_revisions_cannot_be_edited(): void
    {
        $policy = new QmsDocumentIdentity(); $document = new ArchiveDocument();
        self::assertFalse($policy->ordinaryMutationAllowed($document));
        $document->revisionKind = 'official'; $document->revisionState = 'active';
        self::assertFalse($policy->ordinaryMutationAllowed($document));
        $document->revisionKind = 'working'; self::assertFalse($policy->ordinaryMutationAllowed($document));
        $document->revisionState = 'draft'; self::assertTrue($policy->ordinaryMutationAllowed($document));
    }

    public function test_legacy_grants_are_not_a_standalone_authorization_branch(): void
    {
        $branches = (new QmsRepositoryPolicy())->baseDocumentBranches(['person'], ['home'], []);
        self::assertStringNotContainsString('accessUserIds', json_encode($branches));
        self::assertStringContainsString('audit_working_document', json_encode($branches));
        self::assertContains('auditee', QmsDocumentIdentity::RESPONSIBILITIES);
        self::assertContains('revisionId', QmsDocumentIdentity::GRANT_FIELDS);
    }

    public function test_official_revision_denies_editor_and_ordinary_mutations_without_database(): void
    {
        Container::setInstance(new Container());
        try {
            $document = new ArchiveDocument(); $document->revisionKind = 'official'; $document->revisionState = 'active';
            $actor = new User(); $actor->roleId = 1; $actor->isActive = true;
            self::assertFalse((new DocumentEditorAccess())->canEdit($actor, $document, true));
            self::assertSame(['canRename' => false, 'canMove' => false, 'canDelete' => false],
                (new QmsDocumentActions())->capabilities($actor, $document, true));
        } finally { Container::setInstance(null); }
    }
}
