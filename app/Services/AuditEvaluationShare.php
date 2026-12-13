<?php

namespace App\Services;

use App\Models\{Audit, User};
use App\Support\MongoId;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AuditEvaluationShare
{
    public function recipients(Audit $audit, array $item, Collection $auditees): Collection
    {
        $linked = collect($audit->evidenceRequests ?? [])
            ->where('itemId', $item['id'] ?? null)->pluck('auditeeId')->map('strval');
        $previous = $item['sharedEvaluation']['auditeeId'] ?? null;

        return $auditees->filter(fn (User $auditee) => $previous
            ? (string) $auditee->getKey() === $previous
            : ($linked->isEmpty() || $linked->contains((string) $auditee->getKey())))->values();
    }

    public function recipient(Audit $audit, array $item, string $id): User
    {
        $departmentId = (string) $audit->departmentId;
        $auditees = User::whereIn('departmentId', [MongoId::parse($departmentId), $departmentId])
            ->where('roleId', 3)->where('isActive', true)->where('_id', MongoId::parse($id))->get();
        $recipient = $this->recipients($audit, $item, $auditees)->first();
        if (!$recipient) {
            throw ValidationException::withMessages(['evaluationAuditeeId' => 'Choose an active auditee responsible for this checklist item.']);
        }

        return $recipient;
    }

    public function snapshot(Audit $audit, array $item, User $auditee): array
    {
        $id = (string) $auditee->getKey();
        $request = collect($audit->evidenceRequests ?? [])->first(fn ($entry) =>
            (string) ($entry['itemId'] ?? '') === (string) $item['id'] && (string) ($entry['auditeeId'] ?? '') === $id);
        $part1 = $item['result'] === 'N' ? ($item['carPart1'] ?? []) : [];
        $shared = [
            'auditeeId' => $id,
            'requestId' => (string) ($request['id'] ?? ''),
            'result' => $item['result'],
            'question' => trim((string) ($item['question'] ?? '')),
            'criterion' => trim((string) ($part1['criterion'] ?? $item['criteria'] ?? $item['reference'] ?? '')),
            'finding' => trim((string) ($item['finding'] ?? '')),
            'remarks' => trim((string) $item['remarks']),
        ];
        if ($part1 !== []) {
            $shared['carPart1'] = array_replace($part1, ['auditeeName' => $auditee->fullName]);
        }
        $previous = $item['sharedEvaluation'] ?? [];

        return array_intersect_key($previous, $shared) == $shared
            ? $previous
            : $shared + ['at' => $item['evaluatedAt'], 'version' => (int) $audit->version + 1];
    }

    public function releasedResults(User $actor, Collection $rows): Collection
    {
        $keys = $rows->where('result', 'N')->mapWithKeys(fn ($row) => [
            $row['resultKey'] => hash('sha256', $row['auditId'].'|'.$row['itemId']),
        ]);
        if ($keys->isEmpty()) { return $rows; }
        $cars = \App\Models\ComplianceCheck::whereIn('sourceResultItemKey', $keys->values()->all())->get()->keyBy('sourceResultItemKey');

        return $rows->map(function ($row) use ($actor, $cars, $keys) {
            $car = $cars->get($keys->get($row['resultKey']));
            if (!$car) { return $row; }
            if (in_array($car->correctiveStatus, ['proposed', 'draft'], true)) { return null; }
            if ((int) $car->workflowVersion < CorrectiveActionWorkflow::PART1_GATE_VERSION) { return $row; }
            if ((string) $actor->getKey() !== (string) $car->auditeeId) { return null; }
            $finding = (string) ($car->carLog['issue'] ?? '');
            $remarks = (string) ($car->carLog['remarks'] ?? '');

            return array_replace($row, ['finding' => $finding, 'criterion' => (string) $car->referenceStandard,
                'remarks' => $remarks, 'summary' => $remarks, 'carPart1' => $car->carPart1]);
        })->filter()->values();
    }

    public function auditsFor(User $actor, array $columns = ['*']): Collection
    {
        if (!$actor->departmentId) { return collect(); }
        $departmentId = (string) $actor->departmentId;

        return Audit::whereIn('departmentId', [MongoId::parse($departmentId), $departmentId])
            ->whereNotIn('status', ['cancelled', 'revoked'])
            ->where('items.sharedEvaluation.auditeeId', (string) $actor->getKey())
            ->get($columns);
    }

    public function resultsFor(User $actor, ?Collection $audits = null): Collection
    {
        $recipientId = (string) $actor->getKey();
        $audits ??= $this->auditsFor($actor, ['auditCode', 'departmentName', 'items']);

        $rows = $audits->flatMap(function (Audit $audit) use ($recipientId) {
            return collect($audit->items ?? [])->values()->map(function (array $item, int $index) use ($audit, $recipientId) {
                $shared = $item['sharedEvaluation'] ?? [];
                if (($shared['auditeeId'] ?? null) !== $recipientId) { return null; }
                $auditId = (string) $audit->getKey();
                $itemId = (string) $item['id'];

                return [
                    'auditId' => $auditId, 'itemId' => $itemId, 'resultKey' => $auditId.':'.$itemId,
                    'auditCode' => $audit->auditCode, 'department' => $audit->departmentName ?: 'Department not recorded',
                    'requestId' => (string) ($shared['requestId'] ?? ''),
                    'itemNumber' => $index + 1, 'summary' => $shared['remarks'], 'status' => 'evaluation_shared',
                    'questionRecorded' => $shared['question'] !== '', 'criterionRecorded' => $shared['criterion'] !== '',
                    'findingRecorded' => $shared['finding'] !== '', 'evidenceFiles' => [],
                    'evidenceCount' => count($item['evidence'] ?? []) + count($item['auditeeEvidenceReviews'] ?? []),
                ] + $shared;
            })->filter();
        });

        return $this->releasedResults($actor, $rows);
    }
}
