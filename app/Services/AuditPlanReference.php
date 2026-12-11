<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, User};
use App\Support\MongoId;
use Illuminate\Support\Collection;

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

    /** Resolve only revisions pinned to the already-authorized audits. */
    public function assignedDpms(iterable $audits): Collection
    {
        $byAudit = collect($audits)->mapWithKeys(function (Audit $audit) {
            $references = collect($audit->referenceRevisions ?: ($audit->planAuthorizationSnapshot['referenceRevisions'] ?? []))
                ->map(fn ($revision) => data_get($revision, 'revisionId', data_get($revision, 'id', is_string($revision) ? $revision : '')));
            $itemRevisions = collect($audit->items ?? [])->flatMap(fn ($item) => $item['referenceRevisionIds'] ?? []);
            $legacyRevisions = collect($audit->planArchiveIds ?? [])->reject(fn ($id) => (string) $id === (string) $audit->planId);
            $ids = $references->concat($itemRevisions)->concat($legacyRevisions)
                ->map(fn ($id) => strtolower((string) $id))
                ->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/', $id))->unique()->values();

            return [(string) $audit->getKey() => $ids];
        });
        $ids = $byAudit->flatten()->unique()->map(fn ($id) => MongoId::parse($id))->values()->all();
        $documents = $ids === [] ? collect() : ArchiveDocument::whereIn('_id', $ids)
            ->whereRaw(['referenceKind' => ['$regex' => '^dpm$', '$options' => 'i']])
            ->get(['_id', 'title', 'documentReference', 'versionNumber'])
            ->keyBy(fn (ArchiveDocument $document) => (string) $document->getKey())
            ->map(fn (ArchiveDocument $document) => [
                'id' => (string) $document->getKey(),
                'title' => (string) ($document->title ?: 'Assigned DPM'),
                'code' => (string) ($document->documentReference ?: 'Code not recorded'),
                'revision' => $document->versionNumber ? 'R'.$document->versionNumber : 'Revision not recorded',
            ]);

        return $byAudit->map(fn (Collection $ids) => $ids->map(fn ($id) => $documents->get($id))->filter()->values());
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
