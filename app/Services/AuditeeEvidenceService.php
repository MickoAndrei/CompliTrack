<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, ComplianceCheck, User};
use App\Support\{CarTimeline, MongoId};
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use App\Support\EvidenceRequestStatus;

class AuditeeEvidenceService
{
    private const PREVIEW_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    public function addressedAudits(User $actor)
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 3, 403);
        if (empty($actor->departmentId)) {
            return Audit::query()->whereRaw(['_id' => null]);
        }
        return Audit::where('departmentId', MongoId::parse((string) $actor->departmentId))
            ->where('evidenceRequests.auditeeId', (string) $actor->getKey())
            ->whereNotIn('status', ['cancelled', 'revoked']);
    }

    public function requestCard(Audit $audit, array $entry, ?string $auditorName): array
    {
        $status = $entry['status'] ?? '';
        $due = $entry['dueDate'] ?? null;
        try { $due = $due ? \Illuminate\Support\Carbon::parse($due)->format('M j, Y') : null; }
        catch (\Throwable) { $due = null; }
        return [
            'id' => $entry['id'], 'auditId' => (string) $audit->getKey(),
            'title' => $entry['title'] ?? 'Evidence for '.($entry['referenceStandard'] ?? $audit->auditCode),
            'description' => $entry['description'] ?? '', 'referenceStandard' => $entry['referenceStandard'] ?? '',
            'auditCode' => $audit->auditCode, 'auditTitle' => $audit->title,
            'department' => $audit->departmentName, 'auditor' => $auditorName ?? 'Not recorded',
            'auditStatus' => $audit->status, 'status' => $status,
            'statusLabel' => EvidenceRequestStatus::label($status, $audit->status),
            'dueDate' => $due, 'createdAt' => $entry['createdAt'] ?? '',
            'canRespond' => in_array($status, ['requested', 'needs_information'], true)
                && in_array($audit->status, ['draft', 'ready', 'returned'], true),
            'hasDraft' => !empty($entry['draft']), 'allowUpload' => (bool) ($entry['allowUpload'] ?? false),
        ];
    }

    public function requestDetail(User $actor, string $requestId, ?string $auditId = null): array
    {
        $query = $this->addressedAudits($actor)->whereRaw(['evidenceRequests' => ['$elemMatch' => [
            'id' => $requestId, 'auditeeId' => (string) $actor->getKey(),
        ]]]);
        if ($auditId) { $query->where('_id', MongoId::parse($auditId)); }
        $audit = $query->firstOrFail(['auditCode', 'title', 'departmentName', 'auditorId', 'status', 'version',
            'referenceRevisions', 'planAuthorizationSnapshot.referenceRevisions', 'evidenceRequests']);
        $index = $this->requestIndex($audit, $requestId, $actor);
        $entry = Arr::only($audit->evidenceRequests[$index], ['id', 'description', 'criteria', 'referenceStandard',
            'referenceRevisionIds', 'status', 'allowUpload', 'draft', 'history']);
        $entry['responses'] = collect($audit->evidenceRequests[$index]['responses'] ?? [])->map(function ($response) {
            $safe = Arr::only($response, ['method', 'at', 'reference', 'notes', 'availability', 'archiveId',
                'documentCanonicalId', 'documentRevisionId', 'documentRevisionNumber']);
            if (isset($response['review'])) { $safe['review'] = Arr::only($response['review'], ['feedback', 'signature', 'at']); }
            return $safe;
        })->all();
        $entry['draft'] = Arr::only($entry['draft'] ?? [], ['method', 'reference', 'notes', 'availability', 'archiveId',
            'documentCanonicalId', 'documentRevisionId', 'documentRevisionNumber']);
        $pinned = collect($audit->referenceRevisions ?? ($audit->planAuthorizationSnapshot['referenceRevisions'] ?? []))
            ->keyBy(fn ($revision) => (string) ($revision['revisionId'] ?? ''));
        $entry['pinnedReferences'] = collect($entry['referenceRevisionIds'] ?? [])->map(fn ($id) => $pinned->get((string) $id))
            ->filter()->map(fn ($revision) => Arr::only($revision, ['documentId', 'revisionId', 'revisionNumber', 'title', 'reference']))->values()->all();
        // A stored reference never grants archive access. Only render download links already in the actor's archive scope.
        $archiveIds = collect($entry['responses'])->pluck('archiveId')->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/i', (string) $id))->unique();
        $downloadIds = $archiveIds->isEmpty() ? [] : app(QmsArchiveAccess::class)->documents($actor, true)
            ->whereIn('_id', $archiveIds->map(fn ($id) => MongoId::parse((string) $id))->all())
            ->where(function ($query) use ($audit, $requestId) {
                $query->where(fn ($query) => $query->where('auditId', (string) $audit->getKey())->where('requestId', $requestId))
                    ->orWhereIn('sharedAuditIds', [MongoId::parse((string) $audit->getKey()), (string) $audit->getKey()]);
            })
            ->get(['_id'])->map(fn ($archive) => (string) $archive->getKey())->all();
        $identity = app(QmsDocumentIdentity::class);
        $eligibleDocuments = app(QmsArchiveAccess::class)->documents($actor)
            ->whereIn('recordType', ['file', 'digital-reference'])
            ->where(function ($query) use ($audit) {
                $query->whereIn('departmentId', [$audit->getRawOriginal('departmentId'), (string) $audit->departmentId])
                    ->orWhereIn('sharedAuditIds', [$audit->getKey(), (string) $audit->getKey()]);
            })->orderBy('updatedAt', 'desc')->limit(50)
            ->get(['title', 'originalName', 'documentReference', 'versionGroupId', 'versionNumber', 'documentClass', 'revisionKind', 'revisionState'])
            ->map(fn ($document) => [
                'id' => (string) $document->getKey(), 'canonicalId' => $identity->documentId($document),
                'revisionId' => $identity->revisionId($document), 'revisionNumber' => $document->versionNumber,
                'title' => $document->title ?: $document->originalName ?: 'Untitled permitted record',
                'reference' => $document->documentReference, 'classification' => $identity->recordClass($document),
                'revisionKind' => $document->revisionKind, 'revisionState' => $document->revisionState,
            ])->values()->all();
        return ['record' => $this->requestCard($audit, $audit->evidenceRequests[$index], User::find($audit->auditorId, ['fullName'])?->fullName),
            'entry' => $entry, 'version' => $audit->version, 'downloadIds' => $downloadIds,
            'requiresDocumentRevision' => !empty($audit->publicationKey),
            'eligibleDocuments' => $eligibleDocuments];
    }

    public function audit(User $actor, string $id): Audit
    {
        abort_unless($actor->isActive, 403);
        $query = Audit::where('_id', MongoId::parse($id));
        if ((int) $actor->roleId === 2) {
            $query->whereIn('auditorId', [MongoId::parse((string) $actor->getKey()), (string) $actor->getKey()])
                ->whereIn('departmentId', app(OrganizationScope::class)->values(app(QmsRepositoryPolicy::class)->auditorUnitIds($actor)))
                ->whereNotIn('status', ['cancelled', 'revoked']);
        } elseif ((int) $actor->roleId === 3) {
            $query->where('departmentId', MongoId::parse((string) $actor->departmentId))
                ->where('evidenceRequests.auditeeId', (string) $actor->getKey())
                ->whereNotIn('status', ['cancelled', 'revoked']);
        } else { abort(403); }
        $audit = $query->firstOrFail();
        if ((int) $actor->roleId === 2) { abort_unless(app(QmsRepositoryPolicy::class)->assigned($actor, $audit), 404); }
        return $audit;
    }

    /**
     * Resolve only files reached through this audit's request, item, response and uploader joins.
     * Private paths and encryption metadata never leave the service.
     */
    public function itemAttachments(User $actor, Audit $audit, string $itemId, ?string $requestId = null): array
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2, 403);
        $item = collect($audit->items ?? [])->firstWhere('id', $itemId);
        abort_unless($item, 404);

        $requests = collect($audit->evidenceRequests ?? [])->filter(fn ($entry) =>
            (string) ($entry['itemId'] ?? '') === $itemId
            && (!$requestId || (string) ($entry['id'] ?? '') === $requestId)
        )->values();
        $responses = $requests->flatMap(fn ($entry) => collect($entry['responses'] ?? [])->map(fn ($response) => [
            'requestTitle' => (string) ($entry['title'] ?? $entry['description'] ?? 'Evidence request'),
            'method' => (string) ($response['method'] ?? 'Evidence response'),
            'reference' => (string) ($response['reference'] ?? ''),
            'notes' => (string) ($response['notes'] ?? ''),
            'submittedAt' => (string) ($response['at'] ?? ''),
        ]))->values();
        $responseFiles = $requests->flatMap(function ($entry) {
            return collect($entry['responses'] ?? [])->filter(fn ($response) => ($response['method'] ?? null) === 'file'
                && preg_match('/^[a-f0-9]{24}$/i', (string) ($response['archiveId'] ?? ''))
            )->map(fn ($response) => [
                'archiveId' => (string) $response['archiveId'],
                'requestId' => (string) ($entry['id'] ?? ''),
                'itemId' => (string) ($entry['itemId'] ?? ''),
                'requestTitle' => (string) ($entry['title'] ?? $entry['description'] ?? 'Evidence request'),
                'auditeeId' => (string) ($entry['auditeeId'] ?? ''),
            ]);
        })->unique(fn ($entry) => $entry['archiveId'])->values();

        if ($responseFiles->isEmpty()) {
            return ['item' => $this->itemCard($audit, $item), 'files' => [], 'responses' => $responses->all(), 'pendingReviewCount' => 0,
                'unavailableCount' => 0, 'version' => (int) $audit->version];
        }

        $archiveIds = $responseFiles->pluck('archiveId')->map(fn ($id) => MongoId::parse($id))->all();
        $visible = app(QmsArchiveAccess::class)->documents($actor)->whereIn('_id', $archiveIds)
            ->whereIn('recordType', ['file', null])->get()->keyBy(fn ($document) => (string) $document->getKey());
        $downloadableIds = app(QmsArchiveAccess::class)->documents($actor, true)->whereIn('_id', $archiveIds)
            ->get(['_id'])->map(fn ($document) => (string) $document->getKey())->flip();
        $uploaderIds = $responseFiles->pluck('auditeeId')->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/i', $id))
            ->map(fn ($id) => MongoId::parse($id))->all();
        $uploaders = User::whereIn('_id', $uploaderIds)->get(['fullName'])->keyBy(fn ($user) => (string) $user->getKey());
        $reviewed = collect($item['auditeeEvidenceReviews'] ?? [])->filter(fn ($review) =>
            (string) ($review['reviewerId'] ?? '') === (string) $actor->getKey()
        )->keyBy(fn ($review) => (string) ($review['attachmentId'] ?? ''));

        $itemCard = $this->itemCard($audit, $item);
        $resolved = $responseFiles->map(function ($source) use ($visible, $downloadableIds, $uploaders, $reviewed, $audit, $itemCard) {
            /** @var ArchiveDocument|null $archive */
            $archive = $visible->get($source['archiveId']);
            if (!$archive
                || (string) ($archive->auditId ?? '') !== (string) $audit->getKey()
                || (string) ($archive->requestId ?? '') !== $source['requestId']
                || (string) $archive->departmentId !== (string) $audit->departmentId
                || (string) $archive->uploadedByUserId !== $source['auditeeId']) {
                return null;
            }

            $canDownload = $downloadableIds->has((string) $archive->getKey()) && $this->verifyStoredFile($archive);
            $review = $reviewed->get((string) $archive->getKey());
            $mime = (string) ($archive->mimeType ?? 'application/octet-stream');
            $available = $canDownload;

            return [
                'id' => (string) $archive->getKey(), 'filename' => (string) ($archive->originalName ?? 'Uploaded file'),
                'type' => $mime, 'size' => (int) ($archive->fileSize ?? 0),
                'uploader' => $uploaders->get($source['auditeeId'])?->fullName ?? 'Auditee account unavailable',
                'uploadedAt' => $archive->createdAt?->toIso8601String(),
                'itemNumber' => $itemCard['number'], 'itemTitle' => $itemCard['title'],
                'requestId' => $source['requestId'], 'requestTitle' => $source['requestTitle'],
                'available' => $available,
                'status' => !$available ? ($downloadableIds->has((string) $archive->getKey()) ? 'File unavailable' : 'Download restricted')
                    : ($review ? 'Reviewed' : 'Pending review'),
                'reviewed' => (bool) ($available && $review),
                'reviewedAt' => $review['reviewedAt'] ?? null,
                'downloadUrl' => $available ? '/api/v1/documents/'.$archive->getKey().'/download' : null,
                'previewUrl' => $available ? match (true) {
                    in_array($mime, self::PREVIEW_MIME_TYPES, true) => '/api/v1/documents/'.$archive->getKey().'/preview',
                    $mime === ArchiveFileStorage::MIME_TYPES['docx'] => '/api/v1/documents/'.$archive->getKey().'/download',
                    default => null,
                } : null,
            ];
        });
        $unavailableCount = $resolved->filter(fn ($file) => $file === null)->count();
        $files = $resolved->filter()->values();

        return [
            'item' => $this->itemCard($audit, $item), 'files' => $files->all(), 'responses' => $responses->all(),
            'pendingReviewCount' => $files->filter(fn ($file) => !$file['reviewed'])->count() + $unavailableCount,
            'unavailableCount' => $unavailableCount,
            'version' => (int) $audit->version,
        ];
    }

    /** Show the addressed auditee's responses reviewed for this shared result. */
    public function reviewedResultEvidence(User $actor, ComplianceCheck $check): array
    {
        $ownerId = (string) $actor->getKey();
        $auditId = (string) $check->sourceAuditId;
        $itemId = (string) $check->sourceItemId;
        if ((string) $check->auditeeId !== $ownerId || (string) $check->departmentId !== (string) $actor->departmentId
            || $itemId === '' || !preg_match('/^[a-f0-9]{24}$/', $auditId)) {
            return [];
        }

        $audit = $this->addressedAudits($actor)->whereKey(MongoId::parse($auditId))
            ->first(['departmentId', 'items', 'evidenceRequests']);
        $item = collect($audit?->items ?? [])->firstWhere('id', $itemId);
        if (!$item) { return []; }

        $fileReviews = collect($item['auditeeEvidenceReviews'] ?? [])->filter(fn ($review) =>
            (string) ($review['reviewerId'] ?? '') === (string) $check->auditorId);
        $requests = collect($audit->evidenceRequests ?? [])->filter(fn ($entry) =>
            (string) ($entry['itemId'] ?? '') === $itemId && (string) ($entry['auditeeId'] ?? '') === $ownerId);

        return $requests->flatMap(function (array $entry) use ($actor, $check, $audit, $fileReviews, $ownerId) {
            $publication = $entry['published'] ?? [];
            if (!$check->evaluationSharedAt && filled($check->sourceSubmissionId) && filled($publication['submissionId'] ?? null)
                && (string) $check->sourceSubmissionId !== (string) $publication['submissionId']) {
                return [];
            }
            $sharedAt = CarTimeline::date($check->evaluationSharedAt ?? ($publication['at'] ?? null));
            if (!$sharedAt) { return []; }

            $responses = collect($entry['responses'] ?? [])->filter(function (array $response) use ($ownerId, $entry, $fileReviews, $sharedAt) {
                if ((string) ($response['author'] ?? $ownerId) !== $ownerId) { return false; }

                $review = $response['review'] ?? [];
                $reviewedAt = ($review['decision'] ?? null) === 'reviewed' && filled($review['author'] ?? null)
                    ? CarTimeline::date($review['at'] ?? null) : null;
                if (($response['method'] ?? null) === 'file' && filled($response['archiveId'] ?? null)) {
                    $fileReview = $fileReviews->first(fn ($candidate) =>
                        (string) ($candidate['requestId'] ?? '') === (string) ($entry['id'] ?? '')
                        && (string) ($candidate['attachmentId'] ?? '') === (string) $response['archiveId']);
                    $fileReviewedAt = CarTimeline::date($fileReview['reviewedAt'] ?? null);
                    if ($fileReviewedAt && (!$reviewedAt || $fileReviewedAt->lt($reviewedAt))) {
                        $reviewedAt = $fileReviewedAt;
                    }
                }

                return $reviewedAt && $reviewedAt->lte($sharedAt);
            })->values();
            $files = collect($this->sharedResponseFiles($actor, $audit, array_replace($entry, ['responses' => $responses->all()])))
                ->keyBy('id');

            return $responses->map(fn (array $response) => Arr::only($response, ['method', 'reference', 'notes', 'at']) + [
                'file' => $files->get((string) ($response['archiveId'] ?? '')),
            ])->all();
        })->values()->all();
    }

    /** Return metadata for the exact submitted files that the addressed auditee may download. */
    public function sharedResponseFiles(User $actor, Audit $audit, array $entry): array
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 3
            && (string) ($entry['auditeeId'] ?? '') === (string) $actor->getKey()
            && (string) $actor->departmentId === (string) $audit->departmentId, 403);
        $requestId = (string) ($entry['id'] ?? '');
        $sources = collect($entry['responses'] ?? [])->filter(fn ($response) =>
            ($response['method'] ?? null) === 'file'
            && preg_match('/^[a-f0-9]{24}$/i', (string) ($response['archiveId'] ?? ''))
        )->map(fn ($response) => (string) $response['archiveId'])->unique()->values();
        if ($sources->isEmpty()) { return []; }

        $ids = $sources->map(fn ($archiveId) => MongoId::parse($archiveId))->all();
        $archives = app(QmsArchiveAccess::class)->documents($actor, true)->whereIn('_id', $ids)
            ->get(['_id', 'originalName', 'mimeType', 'fileSize', 'createdAt', 'auditId', 'requestId', 'departmentId', 'uploadedByUserId', 'encryptedPath', 'encryptionIv', 'encryptionTag', 'encryptionKeyId', 'checksum'])
            ->keyBy(fn ($archive) => (string) $archive->getKey());
        $files = [];
        foreach ($sources as $archiveId) {
            $archive = $archives->get($archiveId);
            if (!$archive || (string) ($archive->auditId ?? '') !== (string) $audit->getKey()
                || (string) ($archive->requestId ?? '') !== $requestId
                || (string) $archive->departmentId !== (string) $audit->departmentId
                || (string) $archive->uploadedByUserId !== (string) $actor->getKey()
                || !$this->verifyStoredFile($archive)) { continue; }

            $mime = (string) ($archive->mimeType ?? 'application/octet-stream');
            $files[] = ['id' => (string) $archive->getKey(), 'filename' => (string) ($archive->originalName ?? 'Uploaded file'),
                'type' => $mime, 'size' => (int) ($archive->fileSize ?? 0),
                'uploadedAt' => $archive->createdAt?->toIso8601String(),
                'downloadUrl' => '/api/v1/documents/'.$archive->getKey().'/download',
                'previewUrl' => in_array($mime, self::PREVIEW_MIME_TYPES, true)
                    ? '/api/v1/documents/'.$archive->getKey().'/preview' : null];
        }
        return $files;
    }

    private function itemCard(Audit $audit, array $item): array
    {
        $items = array_values($audit->items ?? []);
        $index = collect($items)->search(fn ($candidate) => (string) ($candidate['id'] ?? '') === (string) ($item['id'] ?? ''));
        return ['id' => (string) ($item['id'] ?? ''), 'number' => $index === false ? null : $index + 1,
            'title' => (string) ($item['question'] ?? ''), 'criterion' => (string) ($item['criteria'] ?? $item['reference'] ?? '')];
    }

    private function verifyStoredFile(ArchiveDocument $archive): bool
    {
        try {
            $ciphertext = app(ArchiveFileStorage::class)->readEncryptedFile((string) $archive->encryptedPath);
            if ($ciphertext === null) { return false; }
            $plaintext = app(ArchiveEncryptionService::class)->decrypt(
                $ciphertext, (string) $archive->encryptionIv, (string) $archive->encryptionTag, $archive->encryptionKeyId,
            );
            return filled($archive->checksum) && hash_equals((string) $archive->checksum, hash('sha256', $plaintext));
        } catch (\Throwable) {
            return false;
        }
    }

    public function requestIndex(Audit $audit, string $id, User $actor): int
    {
        foreach ($audit->evidenceRequests ?? [] as $index => $request) {
            if ($request['id'] === $id && ((int) $actor->roleId === 2 || $request['auditeeId'] === (string) $actor->getKey())) { return $index; }
        }
        abort(404);
    }

    public function save(Audit $audit, Request $request, array $changes): void
    {
        $this->ensureCurrentVersion($audit, $request);
        abort_unless(in_array($audit->status, ['draft', 'ready', 'returned'], true), 403, 'This audit is locked.');
        $updated = Audit::where('_id', $audit->getKey())->where('version', (int) $request->input('version'))
            ->where('status', $audit->status)
            ->update($changes + ['version' => (int) $audit->version + 1]);
        if ($updated !== 1) { $this->versionConflict($request); }
        app(AuditLogService::class)->record($request, 'Updated audit evidence request', 'audit', $audit->getKey());
    }

    public function ensureCurrentVersion(Audit $audit, Request $request): void
    {
        $request->validate(['version' => 'required|integer|min:1']);
        if ((int) $request->input('version') !== (int) $audit->version) { $this->versionConflict($request); }
    }

    private function versionConflict(Request $request): never
    {
        $message = 'This audit changed while the form was open. Your entries have been kept. Review the updated audit and retry. If you selected a file, select it again.';
        if ($request->expectsJson()) { abort(409, $message); }
        // Normal form posts return to the workspace with old input instead of a generic error page.
        throw \Illuminate\Validation\ValidationException::withMessages(['version' => $message]);
    }
}
