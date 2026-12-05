<?php

namespace App\Services;

use App\Models\ArchiveDocument;

/** Record class and revision state are independent of file type, visibility and folder. */
class QmsDocumentIdentity
{
    public const CLASSES = ['controlled_reference', 'organizational_record', 'audit_working_document', 'official_audit_record'];
    public const REVISION_WORKING = 'working';
    public const REVISION_OFFICIAL = 'official';
    public const RESPONSIBILITIES = ['auditor', 'auditee', 'department_head', 'other_authorized'];
    // Reserved shape only. No grant is accepted or evaluated until authority and revocation are confirmed.
    public const GRANT_FIELDS = ['subjectId', 'responsibility', 'documentId', 'revisionId', 'actions', 'unitId', 'authorityReference'];

    public function documentId(ArchiveDocument $document): ?string
    {
        $id = $document->versionGroupId ?: $document->getKey();
        return $id ? (string) $id : null;
    }

    public function revisionId(ArchiveDocument $document): ?string
    {
        return $document->getKey() ? (string) $document->getKey() : null;
    }

    public function recordClass(ArchiveDocument $document): ?string
    {
        return in_array($document->documentClass, self::CLASSES, true) ? $document->documentClass : null;
    }

    public function ordinaryMutationAllowed(ArchiveDocument $document): bool
    {
        // Missing, invalid and official states cannot be assumed to be working copies.
        return !$document->planSupportingFor && !$document->auditPlanInline && $document->revisionKind === self::REVISION_WORKING && $document->revisionState === 'draft';
    }

    public function workingRevision(?ArchiveDocument $previous): array
    {
        return [
            'documentClass' => $previous ? $this->recordClass($previous) : null,
            'revisionKind' => self::REVISION_WORKING,
            'revisionState' => 'draft',
            'effectiveFrom' => null,
            'effectiveUntil' => null,
        ];
    }
}
