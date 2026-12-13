<?php

namespace App\Services;

use App\Models\{ArchiveDocument, AuditPlanAuthorizationEvidence, Campus, College, Department, User};
use App\Support\MongoId;
use Illuminate\Validation\ValidationException;

class AuditPlanAuthorization
{
    public function records(ArchiveDocument $plan)
    {
        return AuditPlanAuthorizationEvidence::where('planRevisionId', app(QmsDocumentIdentity::class)->revisionId($plan))
            ->orderBy('createdAt', 'desc')->get();
    }

    public function cards(ArchiveDocument $plan): array
    {
        return $this->formatCards($plan, app(AuditPlanExport::class)->payload($plan), $this->records($plan));
    }

    public function registerEvidence(\Illuminate\Support\Collection $plans): array
    {
        if ($plans->isEmpty()) { return []; }
        $identity = app(QmsDocumentIdentity::class);
        $export = app(AuditPlanExport::class);
        $ids = $plans->map(fn ($plan) => $identity->revisionId($plan))->all();
        $byRevision = AuditPlanAuthorizationEvidence::whereIn('planRevisionId', $ids)
            ->orderBy('createdAt', 'desc')->get()->groupBy('planRevisionId');
        $result = [];
        foreach ($plans as $plan) {
            $snapshot = $export->payload($plan);
            $records = $byRevision->get($identity->revisionId($plan), collect());
            $result[(string) $plan->getKey()] = [
                'snapshotHash' => $snapshot['snapshotHash'],
                'cards' => $this->formatCards($plan, $snapshot, $records),
            ];
        }
        return $result;
    }

    private function formatCards(ArchiveDocument $plan, array $current, \Illuminate\Support\Collection $records): array
    {
        $publication = $plan->auditPlan['publication'] ?? [];
        return $records->map(fn ($record) => [
            'id' => (string) $record->getKey(), 'planVersion' => (int) $record->planVersion,
            'snapshotHash' => $record->snapshotHash, 'authorizationReference' => $record->authorizationReference,
            'evidenceRevisionId' => $record->evidenceRevisionId, 'evidenceChecksum' => $record->evidenceChecksum,
            'evidenceTitle' => $record->evidenceTitle, 'issuerName' => $record->issuerName,
            'authorizationDate' => $record->authorizationDate,
            'verificationStatus' => $record->verificationStatus ?: 'unverified',
            'matchesCurrentSnapshot' => is_string($record->snapshotHash) && (
                ((int) $record->planVersion === (int) $current['planVersion'] && hash_equals($current['snapshotHash'], $record->snapshotHash))
                || ((int) $record->planVersion === (int) ($publication['authorizedPlanVersion'] ?? 0)
                    && is_string($publication['snapshotHash'] ?? null) && hash_equals($publication['snapshotHash'], $record->snapshotHash))
            ),
            'recordedAt' => $record->recordedAt,
        ])->values()->all();
    }

    public function evidenceCandidates(User $actor, ArchiveDocument $plan): array
    {
        return app(QmsArchiveAccess::class)->documents($actor)->where('_id', '!=', $plan->getKey())
            ->where('ownershipVerified', true)->whereNotNull('checksum')->limit(100)->get()
            ->filter(fn ($document) => filled($document->documentReference ?: $document->fileCode))
            ->map(fn ($document) => [
                'id' => (string) $document->getKey(),
                'title' => $document->title ?: $document->originalName ?: $document->fileCode,
                'reference' => $document->documentReference ?: $document->fileCode,
                'revisionId' => app(QmsDocumentIdentity::class)->revisionId($document),
                'revisionNumber' => (int) ($document->versionNumber ?: 1),
                'revisionKind' => $document->revisionKind ?: 'unresolved',
            ])->values()->all();
    }

    public function issuers(User $actor, ArchiveDocument $plan): array
    {
        $header = $plan->auditPlan['header'] ?? [];
        $unitIds = array_values(array_intersect(array_map('strval', $header['unitIds'] ?? []), array_map('strval', app(OrganizationScope::class)->administrativeIds($actor))));
        $units = Department::whereIn('_id', app(QmsArchiveAccess::class)->ids($unitIds))->where('isActive', true)->get();
        $collegeIds = $units->pluck('collegeId')->filter()->map('strval')->unique()->all();
        $campusIds = $units->pluck('campusId')->filter()->map('strval')->unique()->all();
        $colleges = College::whereIn('_id', app(QmsArchiveAccess::class)->ids($collegeIds))->where('isActive', true)->get();
        $campusIds = array_values(array_unique(array_merge($campusIds, $colleges->pluck('campusId')->filter()->map('strval')->all())));
        $campuses = Campus::whereIn('_id', app(QmsArchiveAccess::class)->ids($campusIds))->where('isActive', true)->get();

        return $campuses->map(fn ($row) => ['id' => (string) $row->getKey(), 'type' => 'campus', 'name' => $row->campusName])
            ->concat($colleges->map(fn ($row) => ['id' => (string) $row->getKey(), 'type' => 'college', 'name' => $row->collegeName]))
            ->concat($units->map(fn ($row) => ['id' => (string) $row->getKey(), 'type' => 'unit', 'name' => $row->departmentName]))
            ->sortBy('name')->values()->all();
    }

    public function attach(User $actor, ArchiveDocument $plan, array $data): AuditPlanAuthorizationEvidence
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 1 && app(AuditPlanWorkflow::class)->canPrepare($actor, $plan), 403);
        $draft = $plan->auditPlan ?? [];
        abort_unless(($draft['status'] ?? null) === 'submitted' && (int) ($draft['workflowSchema'] ?? 1) >= 2, 403,
            'Authorization evidence can be recorded only for a submitted external-authorization version.');
        $snapshot = app(AuditPlanExport::class)->payload($plan);
        if ((int) $data['planVersion'] !== (int) $snapshot['planVersion'] || !hash_equals($snapshot['snapshotHash'], (string) $data['snapshotHash'])) {
            abort(409, 'The submitted plan version or preparation snapshot changed. Export the current version and attach matching evidence.');
        }
        $evidence = app(QmsArchiveAccess::class)->documents($actor)
            ->where('_id', MongoId::parse($data['evidenceDocumentId']))->where('ownershipVerified', true)->firstOrFail();
        abort_if((string) $evidence->getKey() === (string) $plan->getKey() || !filled($evidence->checksum)
            || !filled($evidence->documentReference ?: $evidence->fileCode), 422,
            'Select a separate registered evidence revision with a reference, checksum and verified ownership.');
        $issuer = $this->resolveIssuer($actor, $plan, $data['issuerOrganizationType'], $data['issuerOrganizationId']);
        $identity = app(QmsDocumentIdentity::class);
        $key = hash('sha256', implode('|', [(string) $plan->getKey(), $snapshot['planVersion'], $snapshot['snapshotHash'],
            (string) $evidence->getKey(), (string) $evidence->checksum, (string) $data['authorizationReference']]));

        return AuditPlanAuthorizationEvidence::firstOrCreate(['evidenceKey' => $key], [
            'planDocumentId' => $plan->getKey(), 'planCanonicalId' => $identity->documentId($plan),
            'planRevisionId' => $identity->revisionId($plan), 'planVersion' => $snapshot['planVersion'],
            'snapshotHash' => $snapshot['snapshotHash'], 'planSnapshot' => $snapshot,
            'authorizationReference' => trim($data['authorizationReference']),
            'evidenceDocumentId' => $evidence->getKey(), 'evidenceCanonicalId' => $identity->documentId($evidence),
            'evidenceRevisionId' => $identity->revisionId($evidence), 'evidenceVersion' => (int) ($evidence->versionNumber ?: 1),
            'evidenceChecksum' => $evidence->checksum, 'evidenceTitle' => $evidence->title ?: $evidence->originalName ?: $evidence->fileCode,
            'evidenceRevisionKind' => $evidence->revisionKind ?: 'unresolved',
            'issuerOrganizationId' => MongoId::parse($issuer['id']), 'issuerOrganizationType' => $issuer['type'], 'issuerName' => $issuer['name'],
            'authorizationDate' => $data['authorizationDate'], 'verificationStatus' => 'unverified',
            'verificationReason' => 'Awaiting Super Admin review of external authorization.',
            'recordedByUserId' => $actor->getKey(), 'recordedAt' => now()->utc()->toIso8601String(),
        ]);
    }

    private function resolveIssuer(User $actor, ArchiveDocument $plan, string $type, string $id): array
    {
        $issuer = collect($this->issuers($actor, $plan))->first(fn ($row) => $row['type'] === $type && $row['id'] === $id);
        if (!$issuer) {
            throw ValidationException::withMessages(['issuerOrganizationId' => 'Select a registered active organization within the submitted plan scope. Registration alone does not verify issuing authority.']);
        }
        return $issuer;
    }
}
