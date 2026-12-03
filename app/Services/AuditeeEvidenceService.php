<?php

namespace App\Services;

use App\Models\{Audit, User};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use App\Support\EvidenceRequestStatus;

class AuditeeEvidenceService
{
    public function addressedAudits(User $actor)
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 3, 403);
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
