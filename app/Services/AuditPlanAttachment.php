<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Department, User};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;

/** Attachments are canonical archive revisions, never temporary uploads or authorization evidence. */
class AuditPlanAttachment
{
    public function actor(Request $request): User
    {
        $actor = User::query()->project(['avatarData' => 0])->findOrFail($request->user()->getKey());
        abort_unless(app(QmsRepositoryPolicy::class)->leader($actor), 403);
        return $actor;
    }

    public function create(Request $request): ArchiveDocument
    {
        $actor = $this->actor($request);
        $request->validate(['requestId' => 'required|uuid']);
        $id = new ObjectId(substr(hash('sha256', 'plan:'.$actor->getKey().':'.$request->input('requestId')), 0, 24));
        if ($existing = ArchiveDocument::find($id)) {
            abort_unless(app(QmsArchiveAccess::class)->documents($actor)->where('_id', $id)->exists(), 403);
            return $existing;
        }
        $workflow = app(AuditPlanWorkflow::class);
        $workflow->validateSingleAuditorEntries($request->input('scheduleEntries', []));
        $header = $workflow->header($request->all(), $actor, true, true, true);
        app(AuditPlanCoverage::class)->validate($actor, $header);
        return DB::connection('mongodb')->transaction(function () use ($request, $actor, $id, $header) {
            $unit = Department::findOrFail(MongoId::parse($header['unitIds'][0]));
            $document = new ArchiveDocument();
            $document->forceFill([
                '_id' => $id, 'auditPlanInline' => true, 'title' => ($header['iqaNumber'] ?? null) ?: 'Audit plan draft',
                'recordType' => 'digital-reference', 'departmentId' => $unit->getKey(), 'collegeId' => $unit->collegeId,
                'ownershipVerified' => true, 'uploadedByUserId' => $actor->getKey(), 'visibility' => 'owner',
                'downloadAllowed' => false, 'accessUserIds' => [], 'sharedAuditIds' => [], 'qmsSchemaVersion' => 1,
                'documentClass' => 'audit_working_document', 'revisionKind' => 'working', 'revisionState' => 'draft',
                'versionGroupId' => $id, 'versionNumber' => 1, 'signatureStatus' => 'not_verified',
                'auditPlan' => ['status' => 'draft', 'version' => 1, 'workflowSchema' => 3, 'header' => $header,
                    'preparedBy' => $actor->getKey(), 'history' => [], 'updatedAt' => now()->utc()->toIso8601String(),
                    'attachmentRequired' => true, 'certificationProcedure' => 'unconfirmed', 'documentVersion' => 1, 'documentChecksum' => null],
                'assignmentAuthorization' => ['status' => 'draft'],
            ])->save();
            app(AuditLogService::class)->record($request, 'Created incomplete audit plan draft', 'archive_document', $id);
            return $document;
        });
    }

    public function editable(User $actor, string $id): ArchiveDocument
    {
        $plan = app(QmsArchiveAccess::class)->documents($actor)->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless(app(AuditPlanWorkflow::class)->canPrepare($actor, $plan)
            && in_array($plan->auditPlan['status'] ?? '', ['draft', 'returned'], true), 403,
            'Attachments can only be changed on editable drafts.');
        app(AuditPlanCoverage::class)->validate($actor, $plan->auditPlan['header']);
        return $plan;
    }

    public function upload(Request $request, string $id): ArchiveDocument
    {
        $actor = $this->actor($request);
        $data = $request->validate(['version' => 'required|integer|min:1', 'requestId' => 'required|uuid',
            'file' => 'required|file|max:'.config('qms.planAttachment.maxKilobytes')]);
        $plan = $this->editable($actor, $id);
        $file = $request->file('file'); $bytes = $file->getContent();
        $extension = strtolower($file->getClientOriginalExtension());
        $storage = app(ArchiveFileStorage::class);
        abort_unless(in_array($extension, config('qms.planAttachment.extensions'), true)
            && isset(ArchiveFileStorage::MIME_TYPES[$extension]) && $storage->matchesFileSignature($extension, $bytes), 422,
            'The file does not match a permitted format. Choose a supported file and retry.');
        $checksum = hash('sha256', $bytes);
        $revision = new ObjectId(substr(hash('sha256', 'attachment:'.$id.':'.$actor->getKey().':'.$data['requestId']), 0, 24));
        if ($previousAttempt = ArchiveDocument::find($revision)) {
            abort_unless($previousAttempt->checksum === $checksum
                && ($plan->auditPlan['header']['supportingAttachment']['revisionId'] ?? '') === (string) $revision, 409,
                'This upload attempt was already used. Reopen the draft before replacing its attachment.');
            return $plan;
        }
        abort_unless((int) $plan->auditPlan['version'] === (int) $data['version'], 409, 'The plan changed. Reopen it before uploading.');
        $encrypted = app(ArchiveEncryptionService::class)->encrypt($bytes);
        $path = 'archives/plan-'.new ObjectId().'.enc';
        try {
            if (!$storage->writeEncryptedFile($path, $encrypted['ciphertext'])) { throw new \RuntimeException('Unable to save encrypted attachment.'); }
            return DB::connection('mongodb')->transaction(function () use ($request, $actor, $id, $data, $file, $checksum, $revision, $extension, $encrypted, $path) {
                $plan = $this->editable($actor, $id);
                abort_unless((int) $plan->auditPlan['version'] === (int) $data['version'], 409, 'The plan changed. Reopen it before uploading.');
                $old = $plan->auditPlan['header']['supportingAttachment'] ?? null;
                $attachment = new ArchiveDocument();
                $attachment->forceFill([
                    '_id' => $revision, 'planSupportingFor' => $id, 'recordType' => 'file',
                    'originalName' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                    'title' => 'Audit plan supporting copy', 'encryptedPath' => $path,
                    'mimeType' => ArchiveFileStorage::MIME_TYPES[$extension], 'fileSize' => $file->getSize(), 'checksum' => $checksum,
                    'departmentId' => $plan->departmentId, 'collegeId' => $plan->collegeId, 'ownershipVerified' => true,
                    'uploadedByUserId' => $actor->getKey(), 'documentClass' => 'audit_working_document',
                    'revisionKind' => 'working', 'revisionState' => 'draft', 'signatureStatus' => 'not_verified',
                    'visibility' => 'owner', 'accessUserIds' => [], 'downloadAllowed' => false, 'copyAuthorized' => false,
                    'sharedAuditIds' => [], 'isEncrypted' => true, 'encryptionIv' => $encrypted['iv'],
                    'encryptionTag' => $encrypted['tag'], 'encryptionKeyId' => $encrypted['keyId'],
                    'versionGroupId' => $old ? MongoId::parse($old['documentId']) : $revision,
                    'versionNumber' => ($old['revisionNumber'] ?? 0) + 1,
                    'previousVersionId' => $old ? MongoId::parse($old['revisionId']) : null, 'qmsSchemaVersion' => 1,
                ])->save();
                $link = ['documentId' => app(QmsDocumentIdentity::class)->documentId($attachment), 'revisionId' => (string) $revision,
                    'revisionNumber' => $attachment->versionNumber, 'checksum' => $checksum, 'filename' => $attachment->originalName,
                    'purpose' => 'audit-plan-supporting-copy', 'documentClass' => 'audit_working_document', 'verificationStatus' => 'unverified',
                    'certificationProcedure' => 'unconfirmed'];
                return $this->write($request, $plan, $data['version'], $link, 'attached_supporting_copy');
            });
        } catch (\Throwable $error) {
            // Only this invocation's newly written file is eligible for cleanup. Historical copies are retained.
            $committed = ArchiveDocument::where('_id', $revision)->where('encryptedPath', $path)->exists();
            if (!$committed) { $storage->deleteEncryptedFile($path); }
            throw $error;
        }
    }

    public function remove(Request $request, string $id): ArchiveDocument
    {
        $actor = $this->actor($request);
        $data = $request->validate(['version' => 'required|integer|min:1']);
        return DB::connection('mongodb')->transaction(fn () => $this->write($request, $this->editable($actor, $id),
            $data['version'], null, 'removed_supporting_copy'));
    }

    private function write(Request $request, ArchiveDocument $document, int $version, ?array $link, string $event): ArchiveDocument
    {
        $plan = $document->auditPlan; $old = $plan['header'];
        $plan['version'] = $version + 1;
        $plan['header']['supportingAttachment'] = $link ? $this->metadata($link, $document, $plan['header'], $plan['version']) : null;
        $plan['attachmentRequired'] = true; $plan['certificationProcedure'] = 'unconfirmed';
        $plan['updatedAt'] = now()->utc()->toIso8601String();
        $plan['history'][] = ['decision' => $event, 'actorId' => $request->user()->getKey(), 'actorName' => $request->user()->fullName,
            'at' => $plan['updatedAt'], 'remarks' => 'Supporting copy remains unverified. Prior exact revisions are retained.', 'previousHeader' => $old];
        abort_unless(ArchiveDocument::where('_id', $document->getKey())->where('auditPlan.version', $version)
            ->whereIn('auditPlan.status', ['draft', 'returned'])->update(['auditPlan' => $plan]) === 1, 409, 'The plan changed. Reopen the draft.');
        app(AuditLogService::class)->record($request, $event, 'archive_document', $document->getKey());
        return $document->fresh();
    }

    public function metadata(array $link, ArchiveDocument $plan, array $header, int $version): array
    {
        return array_replace($link, ['planId' => (string) $plan->getKey(), 'planVersion' => $version,
            'auditCycle' => $header['cycle'] ?? null, 'campusId' => $header['campusId'] ?? null,
            'unitIds' => $header['unitIds'] ?? [], 'organizationGroupIds' => $header['organizationGroupIds'] ?? [],
            'iqaMemberships' => $header['iqaContext']['unitMemberships'] ?? []],
            isset($header['campusIds']) ? ['campusIds' => $header['campusIds']] : []);
    }

    public function requireAttachment(ArchiveDocument $plan, User $actor): void
    {
        $link = $plan->auditPlan['header']['supportingAttachment'] ?? null;
        abort_unless($link, 422, 'Attach a supporting copy of the Audit Plan before submission. Certification timing and procedure remain unconfirmed.');
        $revision = app(QmsArchiveAccess::class)->documents($actor)->where('_id', MongoId::parse($link['revisionId']))->first();
        abort_unless($revision && $revision->planSupportingFor === (string) $plan->getKey()
            && $revision->checksum === $link['checksum'] && app(QmsDocumentIdentity::class)->documentId($revision) === $link['documentId'], 422,
            'The exact supporting attachment is unavailable. Reopen the draft and review it.');
        $ciphertext = app(ArchiveFileStorage::class)->readEncryptedFile($revision->encryptedPath);
        abort_unless($ciphertext !== null, 422, 'The supporting file is missing.');
        $plaintext = app(ArchiveEncryptionService::class)->decrypt($ciphertext, $revision->encryptionIv, $revision->encryptionTag, $revision->encryptionKeyId);
        abort_unless(hash_equals($link['checksum'], hash('sha256', $plaintext)), 422, 'The supporting file failed its integrity check.');
    }

    public function card(ArchiveDocument $plan, User $actor): ?array
    {
        $link = $plan->auditPlan['header']['supportingAttachment'] ?? null;
        if (!$link) { return null; }
        $visible = app(QmsArchiveAccess::class)->documents($actor, true)->where('_id', MongoId::parse($link['revisionId']))->exists();
        return $link + ['previewUrl' => $visible ? '/api/v1/audit-plans/'.$plan->getKey().'/attachment/preview' : null];
    }
}
