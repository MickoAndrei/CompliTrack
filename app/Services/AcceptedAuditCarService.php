<?php

namespace App\Services;

use App\Models\{Audit, ComplianceCheck, User};
use App\Support\MongoId;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Keeps one persistent CAR linked to each audit checklist nonconformity. */
class AcceptedAuditCarService
{
    public function prepareStorage(): void
    {
        DB::connection('mongodb')->getMongoDB()->selectCollection('compliance_checks')->createIndex(
            ['sourceResultItemKey' => 1],
            ['unique' => true, 'partialFilterExpression' => ['sourceResultItemKey' => ['$type' => 'string']],
                'name' => 'checks_source_result_item_unique'],
        );
    }

    public function accept(Audit $audit, array $submission, User $reviewer): Collection
    {
        abort_unless($reviewer->isActive && (int) $reviewer->roleId === 1, 403);
        $cars = collect();
        foreach ($submission['items'] ?? [] as $item) {
            if (($item['result'] ?? null) !== 'N' || empty($item['id'])) { continue; }
            $cars->push($this->ensure($audit, $submission, $item, $reviewer));
        }
        return $cars;
    }

    /** Create/link the CAR during an authorized share, including for legacy accepted results. */
    public function share(Audit $audit, array $submission, array $item, array $requestEntry, User $actor): ?ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2 && $audit->status === 'accepted', 403);
        if (($item['result'] ?? null) !== 'N') { return null; }

        $ownerId = (string) ($requestEntry['auditeeId'] ?? '');
        abort_unless(preg_match('/^[a-f0-9]{24}$/i', $ownerId), 422, 'Assign an active auditee to this evidence request before sharing.');
        $owner = User::where('_id', MongoId::parse($ownerId))
            ->where('roleId', 3)->where('isActive', true)
            ->where('departmentId', MongoId::parse((string) $audit->departmentId))->firstOrFail();
        $car = $this->ensure($audit, $submission, $item, $actor);

        abort_unless(empty($car->auditeeId) || (string) $car->auditeeId === (string) $owner->getKey(), 409,
            'This CAR is already assigned to another auditee.');

        // The auditee-visible CAR fields come only from the approved publication.
        // The full accepted snapshot remains available to authorized auditor views.
        $publication = $requestEntry['published'] ?? [];
        $publicSummary = trim((string) ($publication['summary'] ?? ''));
        $publicFinding = trim((string) ($publication['finding'] ?? ''));
        $carLog = $car->carLog ?? [];
        $carLog['issue'] = $publicFinding ?: ($publicSummary ?: 'Accepted nonconformity; details were not shared.');
        $carLog['remarks'] = $publicSummary;
        $carLog['assignedTo'] = $owner->fullName;
        $car->forceFill([
            'auditeeId' => $owner->getKey(),
            'referenceStandard' => trim((string) ($publication['criterion'] ?? '')) ?: null,
            'remarks' => $publicSummary ?: null,
            'carLog' => $carLog,
            'updatedAt' => now()->utc(),
        ])->save();

        return $car;
    }

    public function createForReviewer(Audit $audit, array $submission, array $item, User $auditee, User $reviewer): ComplianceCheck
    {
        abort_unless($reviewer->isActive && (int) $reviewer->roleId === 1 && $audit->status === 'accepted', 403);
        abort_unless(($item['result'] ?? null) === 'N' && (int) $auditee->roleId === 3 && $auditee->isActive
            && (string) $auditee->departmentId === (string) $audit->departmentId, 422,
            'Choose an active auditee in the audited department.');

        $car = $this->ensure($audit, $submission, $item, $reviewer);
        if (empty($car->auditeeId)) {
            ComplianceCheck::where('_id', $car->getKey())->whereNull('auditeeId')
                ->update(['auditeeId' => $auditee->getKey(), 'updatedAt' => now()->utc()]);
            $car->refresh();
        }
        abort_unless((string) $car->auditeeId === (string) $auditee->getKey(), 409,
            'This CAR is already assigned to another auditee.');
        return $car;
    }

    public function openFromEvaluation(Audit $audit, array $items, array $item, User $owner, User $actor): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2
            && (string) $actor->getKey() === (string) $audit->auditorId, 403);

        return $this->ensure($audit, ['items' => $items], $item, $actor, $owner);
    }

    public function ensure(Audit $audit, array $submission, array $item, User $actor, ?User $evaluationOwner = null): ComplianceCheck
    {
        abort_unless(($item['result'] ?? null) === 'N' && filled($item['id'] ?? null), 422);
        $itemId = (string) $item['id'];
        $auditId = (string) $audit->getKey();
        $sourceKey = hash('sha256', $auditId.'|'.$itemId);
        $now = now()->utc();
        // Keep a newly accepted CAR out of the auditee's scope until the auditor
        // publishes this exact result to the addressed request owner.
        $owner = $evaluationOwner ?? ((int) $actor->roleId === 2 ? $this->ownerFor($audit, $item) : null);
        $evaluation = $evaluationOwner ? $item['sharedEvaluation'] : null;
        $opened = $evaluation ? 'Opened from a shared audit evaluation.' : 'Opened from an accepted audit nonconformity.';

        $car = ComplianceCheck::where('sourceResultItemKey', $sourceKey)->first();
        if (!$car) {
            $legacy = ComplianceCheck::whereIn('sourceAuditId', [MongoId::parse($auditId), $auditId])
                ->where('sourceItemId', $itemId)->where('result', 'non_compliant')->get();
            abort_if($legacy->count() > 1, 409, 'More than one corrective action is linked to this finding. Resolve the duplicate records before continuing.');
            $car = $legacy->first();
        }

        $snapshot = $this->resultSnapshot($item, $submission, $audit);
        $version = $evaluation ? null : [
            'submissionId' => (string) ($submission['id'] ?? ''),
            'submissionHash' => (string) ($submission['hash'] ?? ''),
            'acceptedAt' => $now->toIso8601String(),
            'acceptedBy' => (string) $actor->getKey(),
            'item' => $snapshot,
        ];

        if ($car) {
            $versions = collect($car->sourceVersions ?? []);
            if ($version && !$versions->contains(fn ($entry) => (string) ($entry['submissionId'] ?? '') === (string) ($submission['id'] ?? ''))) {
                $versions->push($version);
            }
            $changes = [
                'sourceResultItemKey' => $sourceKey,
                'sourceAuditId' => $audit->getKey(),
                'sourceItemId' => $itemId,
                'sourceSubmissionId' => $submission['id'] ?? $car->sourceSubmissionId,
                'sourceSubmissionHash' => $submission['hash'] ?? $car->sourceSubmissionHash,
                'sourceItemSnapshot' => $snapshot,
                'sourceVersions' => $versions->values()->all(),
                'sourceReferenceRevisionIds' => array_values($item['referenceRevisionIds'] ?? []),
                'sourceEvidenceReferences' => array_values($item['evidence'] ?? []),
            ];
            if (in_array($car->correctiveStatus, ['proposed', 'draft'], true)) {
                $history = array_merge($car->statusHistory ?? [], [[
                    'status' => 'open', 'previousStatus' => $car->correctiveStatus,
                    'changedByUserId' => $actor->getKey(),
                    'remarks' => $opened, 'timestamp' => $now,
                ]]);
                $changes += [
                    'correctiveStatus' => 'open', 'statusHistory' => $history,
                    'workflowVersion' => 2, 'recordVersion' => max(1, (int) ($car->recordVersion ?? 0)),
                    'issuedAt' => $now, 'issuedByUserId' => $actor->getKey(), 'dueDate' => null,
                ];
            }
            if (empty($car->auditeeId) && $owner) { $changes['auditeeId'] = $owner->getKey(); }
            if ($evaluation) {
                abort_unless(empty($car->auditeeId) || (string) $car->auditeeId === (string) $owner->getKey(), 409,
                    'This corrective action is already assigned to another auditee.');
                $log = $car->carLog ?? [];
                $changes['remarks'] = $evaluation['remarks'];
                $changes['referenceStandard'] = $evaluation['criterion'] ?: null;
                $changes['evaluationSharedAt'] = $evaluation['at'];
                $changes['carPart1'] = $evaluation['carPart1'] ?? null;
                $changes['carLog'] = array_replace($log, [
                    'issue' => $evaluation['finding'], 'remarks' => $evaluation['remarks'], 'assignedTo' => $owner->fullName,
                ]);
            } elseif (!$car->evaluationSharedAt && in_array($car->correctiveStatus, ['proposed', 'draft', 'open'], true)) {
                $changes['remarks'] = trim((string) ($item['finding'] ?? ''));
                $log = $car->carLog ?? [];
                $log['issue'] = trim((string) ($item['finding'] ?? '')) ?: 'Finding description not recorded.';
                $log['process'] = $audit->title ?: 'Internal audit';
                $log['carNo'] = $log['carNo'] ?? $car->checkCode;
                $log['dateSubmitted'] = $log['dateSubmitted'] ?? $now->toIso8601String();
                $log['source'] = $log['source'] ?? 'Internal Audit';
                $log['type'] = $log['type'] ?? 'Nonconformity';
                $changes['carLog'] = $log;
            }
            $car->forceFill($changes)->save();
            return $car->fresh();
        }

        $owner ??= null;
        $finding = trim((string) ($item['finding'] ?? ''));
        $code = app(CounterService::class)->next('CAR', yearly: true);
        $car = ComplianceCheck::create([
            'checkCode' => $code,
            'departmentId' => $audit->departmentId,
            'auditorId' => $audit->auditorId,
            'auditeeId' => $owner?->getKey(),
            'referenceStandard' => $snapshot['criterion'] ?: null,
            'result' => 'non_compliant',
            'remarks' => $evaluation ? $evaluation['remarks'] : $finding,
            'correctiveStatus' => 'open',
            'statusHistory' => [[
                'status' => 'open', 'changedByUserId' => $actor->getKey(),
                'remarks' => $opened, 'timestamp' => $now,
            ]],
            'linkedArchiveIds' => [], 'dueDate' => null, 'closedAt' => null,
            'carLog' => [
                'carNo' => $code, 'type' => 'Nonconformity', 'source' => 'Internal Audit',
                'process' => $audit->title ?: 'Internal audit', 'issue' => $finding ?: 'Finding description not recorded.',
                'assignedTo' => $owner?->fullName, 'dateSubmitted' => $now->toIso8601String(),
                'remarks' => $evaluation ? $evaluation['remarks'] : 'Opened from the accepted audit result. No target date was recorded.',
            ],
        ]);
        $car->forceFill([
            'workflowVersion' => 2, 'recordVersion' => 1,
            'issuedAt' => $now, 'issuedByUserId' => $actor->getKey(),
            'sourceAuditId' => $audit->getKey(), 'sourceItemId' => $itemId,
            'sourceResultItemKey' => $sourceKey,
            'sourceSubmissionId' => (string) ($submission['id'] ?? ''),
            'sourceSubmissionHash' => (string) ($submission['hash'] ?? ''),
            'sourceItemSnapshot' => $snapshot, 'sourceVersions' => $version ? [$version] : [],
            'sourceEvidenceReferences' => array_values($item['evidence'] ?? []),
            'sourceReferenceRevisionIds' => array_values($item['referenceRevisionIds'] ?? []),
        ] + ($evaluation ? ['evaluationSharedAt' => $evaluation['at'], 'carPart1' => $evaluation['carPart1'] ?? null] : []))->save();

        return $car->fresh();
    }

    private function ownerFor(Audit $audit, array $item): ?User
    {
        $ids = collect($audit->evidenceRequests ?? [])->filter(fn ($entry) =>
            (string) ($entry['itemId'] ?? '') === (string) ($item['id'] ?? '')
        )->pluck('auditeeId')->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/i', (string) $id))->unique()->values();

        if ($ids->count() === 1) {
            return User::where('_id', MongoId::parse((string) $ids->first()))
                ->where('roleId', 3)->where('isActive', true)
                ->where('departmentId', MongoId::parse((string) $audit->departmentId))->first();
        }
        if ($ids->isNotEmpty()) { return null; }

        $departmentOwners = User::where('roleId', 3)->where('isActive', true)
            ->where('departmentId', MongoId::parse((string) $audit->departmentId))->limit(2)->get();
        return $departmentOwners->count() === 1 ? $departmentOwners->first() : null;
    }

    private function resultSnapshot(array $item, array $submission, Audit $audit): array
    {
        $index = collect($submission['items'] ?? [])->search(fn ($candidate) =>
            (string) ($candidate['id'] ?? '') === (string) ($item['id'] ?? '')
        );
        return [
            'auditId' => (string) $audit->getKey(), 'auditCode' => (string) $audit->auditCode,
            'itemId' => (string) $item['id'], 'itemNumber' => $index === false ? null : $index + 1,
            'question' => (string) ($item['question'] ?? ''),
            'criterion' => trim((string) ($item['carPart1']['criterion'] ?? $item['criteria'] ?? $item['reference'] ?? '')),
            'result' => 'N', 'remarks' => (string) ($item['remarks'] ?? ''),
            'finding' => (string) ($item['finding'] ?? ''),
            'referenceRevisionIds' => array_values($item['referenceRevisionIds'] ?? []),
            'submissionId' => (string) ($submission['id'] ?? ''),
            'submissionHash' => (string) ($submission['hash'] ?? ''),
        ] + (isset($item['carPart1']) ? ['carPart1' => $item['carPart1']] : []);
    }
}
