<?php

namespace App\Services;

use App\Models\{ArchiveDocument, User};

/** Exact, already-authorized controlled-reference revisions available to an audit plan. */
class AuditPlanReference
{
    public function eligible(ArchiveDocument $document): bool
    {
        $identity = new QmsDocumentIdentity();
        return $document->ownershipVerified
            && $document->documentClass === 'controlled_reference'
            && $document->revisionKind === QmsDocumentIdentity::REVISION_OFFICIAL
            && $document->revisionState === 'active'
            && filled($identity->documentId($document))
            && filled($identity->revisionId($document));
    }

    public function documents(User $actor, array $revisionIds = [])
    {
        $query = app(QmsArchiveAccess::class)->documents($actor)
            ->where('ownershipVerified', true)
            ->where('documentClass', 'controlled_reference')
            ->where('revisionKind', QmsDocumentIdentity::REVISION_OFFICIAL)
            ->where('revisionState', 'active');
        if ($revisionIds !== []) {
            $query->whereIn('_id', app(QmsArchiveAccess::class)->ids($revisionIds));
        }
        return $query->get()->filter(fn (ArchiveDocument $document) => $this->eligible($document));
    }

    public function card(ArchiveDocument $document): array
    {
        $identity = new QmsDocumentIdentity();
        return [
            'documentId' => $identity->documentId($document),
            'revisionId' => $identity->revisionId($document),
            'revisionNumber' => (int) ($document->versionNumber ?: 1),
            'title' => $document->title ?: $document->originalName,
            'reference' => $document->documentReference ?: $document->fileCode,
        ];
    }
}
