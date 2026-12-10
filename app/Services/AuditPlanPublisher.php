<?php

namespace App\Services;

use App\Contracts\{AuditPlanAuthorizationVerifier, AuditPlanPublicationObserver};
use App\Models\{ArchiveDocument, Audit, AuditPlanAuthorizationEvidence, Department, Notification, User};
use App\Support\MongoId;
use Illuminate\Support\Facades\DB;

class AuditPlanPublisher
{
    public function __construct(
        private readonly AuditPlanAuthorizationVerifier $verifier,
        private readonly AuditPlanPublicationObserver $observer,
    ) {}

    public function publish(User $actor, ArchiveDocument $plan, ?array $attestation = null): array
    {
        $workflow = app(AuditPlanWorkflow::class);
        $reviewer = $actor;
        if ($attestation === null) {
            abort_unless($actor->isActive && (int) $actor->roleId === 1 && $workflow->canPrepare($actor, $plan), 403);
        } else {
            abort_unless($actor->isActive && (int) $actor->roleId === 0, 403);
            abort_unless($workflow->approvalQuery($actor)->whereNull('deletedAt')->whereKey($plan->getKey())->exists(), 403);
        }
        $draft = $plan->auditPlan ?? [];
        if (($draft['status'] ?? null) === 'published' && !empty($draft['publication']['key'])) {
            abort_if($attestation !== null && (
                $attestation['evidenceId'] !== (string) ($draft['publication']['authorizationEvidenceId'] ?? '')
                || (int) $attestation['planVersion'] !== (int) ($draft['publication']['authorizedPlanVersion'] ?? 0)
                || !hash_equals($draft['publication']['snapshotHash'] ?? '', $attestation['snapshotHash'])
            ), 409, 'This plan was published with a different authorization record.');
            return Audit::where('publicationKey', $draft['publication']['key'])->get()->all();
        }
        abort_unless(($draft['status'] ?? null) === 'submitted' && (int) ($draft['workflowSchema'] ?? 1) >= 2, 403,
            'Only a submitted external-authorization plan version can be published.');
        $snapshot = app(AuditPlanExport::class)->payload($plan);
        if ($attestation === null) {
            $evidence = $this->matchingVerifiedEvidence($plan, $snapshot);
            abort_unless($evidence && $this->verifier->verified($plan, $evidence), 403,
                'The exact submitted plan version does not have established institutional authorization verification.');
        } else {
            abort_unless((int) $attestation['planVersion'] === $snapshot['planVersion']
                && hash_equals($snapshot['snapshotHash'], $attestation['snapshotHash']), 409,
                'The submitted plan changed. Review the current version before publishing.');
            $evidence = $this->matchingEvidence($plan, $snapshot)->whereKey(MongoId::parse($attestation['evidenceId']))->firstOrFail();
            $reviewer = User::find(MongoId::parse((string) ($draft['preparedBy'] ?? '')));
            abort_unless($reviewer && $workflow->canPrepare($reviewer, $plan), 422,
                'The preparing Audit Team Leader no longer has access to this plan.');
        }
        $header = $workflow->header($draft['header'] ?? [], $reviewer, false);
        abort_if(empty($header['assignments']), 422, 'The authorized plan contains no proposed auditor assignments.');
        $publicationKey = hash('sha256', implode('|', [(string) $plan->getKey(), $snapshot['planVersion'], $snapshot['snapshotHash'], (string) $evidence->getKey()]));

        return DB::connection('mongodb')->transaction(function () use ($actor, $reviewer, $plan, $snapshot, $evidence, $header, $publicationKey, $attestation, $workflow) {
            $fresh = ArchiveDocument::findOrFail($plan->getKey());
            $current = $fresh->auditPlan ?? [];
            if (($current['status'] ?? null) === 'published' && ($current['publication']['key'] ?? null) === $publicationKey) {
                return Audit::where('publicationKey', $publicationKey)->get()->all();
            }
            abort_unless(($current['status'] ?? null) === 'submitted'
                && (int) ($current['version'] ?? 0) === (int) $snapshot['planVersion'], 409,
                'The submitted plan changed before publication.');
            $currentSnapshot = app(AuditPlanExport::class)->payload($fresh);
            abort_unless(hash_equals($snapshot['snapshotHash'], $currentSnapshot['snapshotHash']), 409,
                'The submitted plan snapshot changed before publication.');
            $currentEvidence = AuditPlanAuthorizationEvidence::findOrFail($evidence->getKey());
            if ($attestation === null) {
                abort_unless($this->verifier->verified($fresh, $currentEvidence), 403,
                    'Authorization verification is no longer valid for this plan version.');
            } else {
                abort_unless(User::whereKey($actor->getKey())->where('roleId', 0)->where('isActive', true)->exists(), 403);
                $this->recordVerification($actor, $fresh, $snapshot, $currentEvidence, $attestation['remarks']);
            }
            $validated = $workflow->header($current['header'] ?? [], $reviewer, false);
            abort_unless($validated === $header, 409, 'The plan scope or assignment selections changed before publication.');

            $unitIds = array_values(array_unique(array_column($header['assignments'], 'unitId')));
            $units = Department::whereIn('_id', app(QmsArchiveAccess::class)->ids($unitIds))->get()
                ->keyBy(fn ($unit) => (string) $unit->getKey());
            $created = [];
            foreach ($header['assignments'] as $assignment) {
                $unit = $units->get($assignment['unitId']);
                abort_unless($unit, 422, 'A selected organizational unit is no longer available.');
                $assignmentIdentity = $assignment['assignmentId'] ?? hash('sha256', implode('|', [
                    $assignment['unitId'], $assignment['auditorId'], $assignment['schedule'], $assignment['process'] ?? '',
                ]));
                $key = hash('sha256', $publicationKey.'|'.$assignmentIdentity);
                $entryReferenceIds = array_values(array_unique(array_merge(
                    $assignment['controlledRevisionIds'] ?? [], $assignment['standardRevisionIds'] ?? []
                )));
                $entryReferences = collect($header['referenceRevisions'] ?? [])->filter(
                    fn ($reference) => in_array((string) ($reference['revisionId'] ?? ''), $entryReferenceIds, true)
                )->values()->all();
                $audit = Audit::firstOrCreate(['publicationAssignmentKey' => $key], [
                    'publicationKey' => $publicationKey,
                    'assignmentKey' => $key,
                    'auditCode' => 'IQA-PUB-'.strtoupper(substr($key, 0, 10)),
                    'planId' => $fresh->getKey(), 'planVersion' => $snapshot['planVersion'],
                    'planSnapshotHash' => $snapshot['snapshotHash'], 'planTitle' => $fresh->title ?: $fresh->originalName,
                    'title' => trim(($fresh->title ?: $fresh->originalName ?: 'Audit').' — '.$unit->departmentName),
                    'departmentId' => MongoId::parse($assignment['unitId']), 'departmentName' => $unit->departmentName,
                    'auditorId' => MongoId::parse($assignment['auditorId']), 'reviewerId' => $reviewer->getKey(),
                    'iqaNumber' => $header['iqaNumber'] ?? null, 'auditType' => $header['auditType'] ?? null,
                    'cycle' => $header['cycle'], 'objectives' => $header['objectives'],
                    'objectiveItems' => $header['objectiveItems'] ?? [],
                    'campusId' => MongoId::parse(app(IqaClusterRegistry::class)->subject('unit', $unit)[1]),
                    'schedule' => $assignment['schedule'], 'scheduleStart' => $header['scheduleStart'],
                    'scheduleEnd' => $header['scheduleEnd'], 'scheduleEntryId' => $assignment['scheduleEntryId'] ?? null,
                    'sessionStartTime' => $assignment['startTime'] ?? null, 'sessionEndTime' => $assignment['endTime'] ?? null,
                    'scope' => $header['scope'], 'scopeItems' => $header['scopeItems'] ?? [], 'criteria' => $header['criteria'],
                    'applicableProcesses' => $header['applicableProcesses'] ?? [],
                    'independenceNotes' => $assignment['independenceNotes'], 'process' => $assignment['process'] ?? null,
                    'referenceRevisions' => $entryReferences ?: ($header['referenceRevisions'] ?? []),
                    'planScheduleEntry' => collect($header['scheduleEntries'] ?? [])->first(
                        fn ($entry) => ($entry['id'] ?? null) === ($assignment['scheduleEntryId'] ?? null)
                    ),
                    'planArchiveIds' => array_values(array_filter(array_merge([(string) $fresh->getKey()], $header['referenceRevisionIds'] ?? []))),
                    'planAuthorizationSnapshot' => [
                        'publicationKey' => $publicationKey, 'authorizationEvidenceId' => (string) $currentEvidence->getKey(),
                        'planVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
                        'evidenceRevisionId' => $currentEvidence->evidenceRevisionId,
                        'evidenceChecksum' => $currentEvidence->evidenceChecksum,
                        'iqaContext' => $header['iqaContext'] ?? null,
                        'referenceRevisions' => $header['referenceRevisions'] ?? [],
                    ],
                    'status' => 'draft', 'preparationStatus' => 'assigned', 'version' => 1, 'items' => [], 'interviews' => [],
                    'history' => [['action' => 'published_assignment', 'actor' => (string) $actor->getKey(), 'at' => now()->utc()->toIso8601String()]],
                ]);
                $created[] = (string) $audit->getKey();
                Notification::firstOrCreate(['dedupeKey' => 'audit-plan-publication:'.$publicationKey.':auditor:'.$assignment['auditorId']], [
                    'recipientUserId' => MongoId::parse($assignment['auditorId']), 'senderUserId' => $actor->getKey(),
                    'type' => 'audit_plan_published_assignment', 'title' => 'Published audit assignment',
                    'message' => $audit->auditCode.' is available in My Assigned Audits.',
                    'destination' => '/audits/'.$audit->getKey(), 'isRead' => false,
                ]);
            }
            if ($attestation !== null) {
                $assignedAuditors = app(QmsArchiveAccess::class)->ids(array_column($header['assignments'], 'auditorId'));
                foreach (User::where('isActive', true)->whereNotIn('_id', $assignedAuditors)->get(['_id'])->modelKeys() as $recipientId) {
                    Notification::firstOrCreate(['dedupeKey' => 'audit-plan-publication:'.$publicationKey.':notice:'.$recipientId], [
                        'recipientUserId' => MongoId::parse((string) $recipientId), 'senderUserId' => $actor->getKey(),
                        'type' => 'audit_plan_published', 'title' => 'Audit plan published',
                        'message' => 'An authorized audit plan has been published.',
                        'destination' => '/audit-plans', 'isRead' => false,
                    ]);
                }
            }

            $this->observer->beforeCommit($fresh, $created);
            $at = now()->utc()->toIso8601String();
            $history = $current['history'] ?? [];
            $history[] = ['decision' => 'publish', 'actorId' => MongoId::parse((string) $actor->getKey()),
                'actorName' => $actor->fullName, 'at' => $at, 'remarks' => $attestation['remarks'] ?? 'Published after exact-version authorization verification.',
                'previousStatus' => 'submitted', 'authorizedPlanVersion' => $snapshot['planVersion'],
                'authorizationEvidenceId' => MongoId::parse((string) $currentEvidence->getKey())];
            $publication = ['key' => $publicationKey, 'authorizedPlanVersion' => $snapshot['planVersion'],
                'snapshotHash' => $snapshot['snapshotHash'], 'authorizationEvidenceId' => MongoId::parse((string) $currentEvidence->getKey()),
                'assignmentIds' => array_map(fn ($id) => MongoId::parse($id), $created),
                'publishedBy' => $actor->getKey(), 'publishedAt' => $at];
            $next = $current;
            $next['status'] = 'published'; $next['version'] = (int) $current['version'] + 1;
            $next['history'] = $history; $next['publication'] = $publication; $next['updatedAt'] = $at;
            $authorization = ['status' => 'published', 'publicationKey' => $publicationKey,
                'authorizationEvidenceId' => MongoId::parse((string) $currentEvidence->getKey()),
                'authorizedPlanVersion' => $snapshot['planVersion'], 'snapshotHash' => $snapshot['snapshotHash'],
                'publishedAt' => $at, 'publishedBy' => $actor->getKey()] + $header;
            $updated = ArchiveDocument::where('_id', $fresh->getKey())->where('auditPlan.status', 'submitted')
                ->where('auditPlan.version', (int) $snapshot['planVersion'])
                ->update(['auditPlan' => $next, 'assignmentAuthorization' => $authorization]);
            abort_unless($updated === 1, 409, 'The submitted plan changed during publication.');

            return Audit::where('publicationKey', $publicationKey)->get()->all();
        });
    }

    private function matchingVerifiedEvidence(ArchiveDocument $plan, array $snapshot): ?AuditPlanAuthorizationEvidence
    {
        return $this->matchingEvidence($plan, $snapshot)
            ->where('verificationStatus', 'verified')->orderBy('createdAt', 'desc')->first();
    }

    private function matchingEvidence(ArchiveDocument $plan, array $snapshot)
    {
        return AuditPlanAuthorizationEvidence::where('planRevisionId', app(QmsDocumentIdentity::class)->revisionId($plan))
            ->where('planVersion', (int) $snapshot['planVersion'])->where('snapshotHash', $snapshot['snapshotHash']);
    }

    private function recordVerification(User $actor, ArchiveDocument $plan, array $snapshot, AuditPlanAuthorizationEvidence $evidence, string $remarks): void
    {
        $identity = app(QmsDocumentIdentity::class);
        abort_unless(!$plan->deletedAt && $plan->ownershipVerified && $plan->revisionKind !== QmsDocumentIdentity::REVISION_OFFICIAL
            && (string) $evidence->planDocumentId === (string) $plan->getKey()
            && $evidence->planRevisionId === $identity->revisionId($plan)
            && $evidence->planVersion === $snapshot['planVersion']
            && hash_equals($snapshot['snapshotHash'], (string) $evidence->snapshotHash), 409,
            'The evidence no longer matches this submitted plan.');
        $document = ArchiveDocument::whereKey($evidence->evidenceDocumentId)->whereNull('deletedAt')->where('ownershipVerified', true)->first();
        abort_unless($document && filled($document->checksum) && $identity->revisionId($document) === $evidence->evidenceRevisionId
            && hash_equals((string) $document->checksum, (string) $evidence->evidenceChecksum), 409,
            'The recorded evidence revision is no longer available or has changed.');
        $evidence->forceFill([
            'verificationStatus' => 'verified', 'verificationProcedure' => 'super-admin-external-authorization-review',
            'verificationReason' => $remarks, 'verifiedByUserId' => $actor->getKey(), 'verifiedAt' => now()->utc()->toIso8601String(),
        ])->save();
    }
}
