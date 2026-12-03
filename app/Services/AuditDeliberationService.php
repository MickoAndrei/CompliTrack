<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\ComplianceCheck;
use App\Models\User;
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Persists confidential deliberation drafts and finding-linked CAR proposals. */
class AuditDeliberationService
{
    public function __construct(
        private readonly AuditResultWorkflow $results,
        private readonly CounterService $counters,
        private readonly AuditLogService $logs,
    ) {}

    public function save(User $actor, Audit $audit, array $data, Request $request): Audit
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 1 && $audit->status === 'accepted', 403);
        $submission = $this->results->current($audit);
        abort_unless($submission && hash_equals((string) $submission['id'], (string) $data['submissionId']), 409,
            'The accepted result version changed. Reload before recording deliberation.');

        $sourceItems = collect($submission['items'] ?? [])->keyBy('id');
        $decisions = [];
        foreach ($data['decisions'] ?? [] as $decision) {
            $item = $sourceItems->get($decision['itemId'] ?? null);
            if (!$item || !in_array($item['result'] ?? null, ['N', 'O'], true)) {
                throw ValidationException::withMessages(['decisions' => 'Deliberation decisions must reference an N or O item in the accepted result version.']);
            }
            $decisions[] = [
                'itemId' => $decision['itemId'],
                'decision' => $decision['decision'],
                'consensusWording' => trim((string) ($decision['consensusWording'] ?? '')) ?: null,
                'rationale' => trim((string) ($decision['rationale'] ?? '')) ?: null,
            ];
        }

        $version = count($audit->deliberationVersions ?? []) + 1;
        $record = [
            'id' => (string) Str::uuid(),
            'version' => $version,
            'submissionId' => $submission['id'],
            'submissionHash' => $submission['hash'],
            'summary' => trim((string) $data['summary']),
            'decisions' => $decisions,
            'status' => $data['status'],
            'recordedBy' => (string) $actor->getKey(),
            'recordedAt' => now()->utc()->toIso8601String(),
        ];
        $record['hash'] = hash('sha256', json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $versions = array_merge($audit->deliberationVersions ?? [], [$record]);
        $updated = Audit::where('_id', $audit->getKey())->where('version', (int) $audit->version)
            ->where('currentSubmissionId', $submission['id'])->update([
                'deliberation' => $record,
                'deliberationVersions' => $versions,
                'version' => (int) $audit->version + 1,
            ]);
        abort_unless($updated === 1, 409, 'The audit changed. Reload before saving deliberation.');
        $this->logs->record($request, 'Recorded audit deliberation draft', 'audit', $audit->getKey());

        return $audit->fresh();
    }

    public function prepareCar(User $actor, Audit $audit, array $data, Request $request): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 1 && $audit->status === 'accepted', 403);
        $submission = $this->results->current($audit);
        abort_unless($submission && hash_equals((string) $submission['id'], (string) $data['submissionId']), 409,
            'The accepted result version changed. Reload before preparing a CAR.');
        $item = collect($submission['items'] ?? [])->firstWhere('id', $data['itemId']);
        if (!$item || ($item['result'] ?? null) !== 'N') {
            throw ValidationException::withMessages(['itemId' => 'Only an N finding from the accepted result version can prepare a CAR.']);
        }
        $decision = collect($audit->deliberation['decisions'] ?? [])->firstWhere('itemId', $data['itemId']);
        if ((string) ($audit->deliberation['submissionId'] ?? '') !== (string) $submission['id']
            || !$decision || ($decision['decision'] ?? null) !== 'confirmed') {
            throw ValidationException::withMessages(['itemId' => 'Confirm this nonconformity in deliberation before preparing a CAR.']);
        }
        $auditee = User::where('_id', MongoId::parse($data['auditeeId']))->where('roleId', 3)->where('isActive', true)->firstOrFail();
        abort_unless((string) $auditee->departmentId === (string) $audit->departmentId, 422,
            'The responsible account must belong to the audited unit.');

        $existing = ComplianceCheck::whereIn('sourceAuditId', [$audit->getKey(), (string) $audit->getKey()])
            ->where('sourceItemId', $data['itemId'])->first();
        if ($existing) { return $existing; }

        $now = now()->utc();
        $check = ComplianceCheck::create([
            'checkCode' => $this->counters->next('CAR-DRAFT', yearly: true),
            'departmentId' => $audit->departmentId,
            'auditorId' => $audit->auditorId,
            'auditeeId' => $auditee->getKey(),
            'referenceStandard' => trim((string) ($item['criteria'] ?? $item['reference'] ?? '')) ?: 'Exact criterion recorded in source result',
            'result' => 'non_compliant',
            'remarks' => $decision['consensusWording'] ?: $item['finding'],
            'correctiveStatus' => 'proposed',
            'statusHistory' => [[
                'status' => 'proposed', 'changedByUserId' => $actor->getKey(),
                'remarks' => 'Draft CAR Part 1 prepared from a confirmed finding; external issuance is not recorded.', 'timestamp' => $now,
            ]],
            'linkedArchiveIds' => [],
            'dueDate' => null,
            'closedAt' => null,
        ]);
        $check->forceFill([
            'workflowVersion' => 2,
            'recordVersion' => 1,
            'sourceAuditId' => $audit->getKey(),
            'sourceItemId' => $data['itemId'],
            'sourceSubmissionId' => $submission['id'],
            'sourceSubmissionHash' => $submission['hash'],
            'sourceEvidenceReferences' => array_values($item['evidence'] ?? []),
            'sourceReferenceRevisionIds' => array_values($item['referenceRevisionIds'] ?? []),
            'proposal' => [
                'issue' => $decision['consensusWording'] ?: $item['finding'],
                'criterion' => $item['criteria'] ?? $item['reference'] ?? null,
                'preparedBy' => (string) $actor->getKey(),
                'preparedAt' => $now->toIso8601String(),
            ],
        ])->save();
        $this->logs->record($request, 'Prepared draft CAR Part 1', 'compliance_check', $check->getKey());

        return $check;
    }
}
