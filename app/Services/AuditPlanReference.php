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

    public function eligibleForDraft(ArchiveDocument $document): bool
    {
        return $this->eligible($document) || ($document->ownershipVerified
            && $document->documentClass === 'controlled_reference' && $document->repositoryArea === 'reference_standards'
            && in_array($document->referenceKind, ['standard', 'dpm'], true)
            && $document->recordType === 'file' && filled($document->documentReference)
            && $document->revisionKind === QmsDocumentIdentity::REVISION_WORKING && $document->revisionState === 'draft'
            && filled((new QmsDocumentIdentity())->documentId($document)) && filled((new QmsDocumentIdentity())->revisionId($document)));
    }

    public function documents(User $actor, array $revisionIds = [], bool $includeDrafts = false)
    {
        $query = app(QmsArchiveAccess::class)->documents($actor)
            ->where('ownershipVerified', true)
            ->where('documentClass', 'controlled_reference');
        if ($includeDrafts) {
            $query->where(fn ($q) => $q->where(fn ($official) => $official->where('revisionKind', QmsDocumentIdentity::REVISION_OFFICIAL)->where('revisionState', 'active'))
                ->orWhere(fn ($draft) => $draft->where('revisionKind', QmsDocumentIdentity::REVISION_WORKING)->where('revisionState', 'draft')
                    ->where('repositoryArea', 'reference_standards')->whereIn('referenceKind', ['standard', 'dpm'])->where('recordType', 'file')));
        } else { $query->where('revisionKind', QmsDocumentIdentity::REVISION_OFFICIAL)->where('revisionState', 'active'); }
        if ($revisionIds !== []) {
            $query->whereIn('_id', app(QmsArchiveAccess::class)->ids($revisionIds));
        }
        return $query->get()->filter(fn (ArchiveDocument $document) => $includeDrafts ? $this->eligibleForDraft($document) : $this->eligible($document));
    }

    public function card(ArchiveDocument $document): array
    {
        $identity = new QmsDocumentIdentity();
        $card = [
            'documentId' => $identity->documentId($document),
            'revisionId' => $identity->revisionId($document),
            'revisionNumber' => (int) ($document->versionNumber ?: 1),
            'title' => $document->title ?: $document->originalName,
            'reference' => $document->documentReference ?: $document->fileCode,
        ];
        if (!$this->eligible($document)) { $card += ['revisionKind' => $document->revisionKind, 'revisionState' => $document->revisionState, 'referenceKind' => $document->referenceKind]; }
        if ($document->externalReferenceRegistration) {
            $card += ['revisionKind' => $document->revisionKind, 'revisionState' => $document->revisionState,
                'referenceKind' => $document->referenceKind, 'externalReferenceRegistration' => $document->externalReferenceRegistration];
        }
        return $card;
    }
}
