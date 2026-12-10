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

    public function resultsFor(User $actor): Collection
    {
        if (!$actor->departmentId) { return collect(); }
        $departmentId = (string) $actor->departmentId;
        $recipientId = (string) $actor->getKey();
        $audits = Audit::whereIn('departmentId', [MongoId::parse($departmentId), $departmentId])
            ->whereNotIn('status', ['cancelled', 'revoked'])
            ->where('items.sharedEvaluation.auditeeId', $recipientId)
            ->get(['auditCode', 'departmentName', 'items']);

        return $audits->flatMap(function (Audit $audit) use ($recipientId) {
            return collect($audit->items ?? [])->values()->map(function (array $item, int $index) use ($audit, $recipientId) {
                $shared = $item['sharedEvaluation'] ?? [];
                if (($shared['auditeeId'] ?? null) !== $recipientId) { return null; }
                $auditId = (string) $audit->getKey();
                $itemId = (string) $item['id'];

                return [
                    'auditId' => $auditId, 'itemId' => $itemId, 'resultKey' => $auditId.':'.$itemId,
                    'auditCode' => $audit->auditCode, 'department' => $audit->departmentName ?: 'Department not recorded',
                    'itemNumber' => $index + 1, 'summary' => $shared['remarks'], 'status' => 'evaluation_shared',
                    'questionRecorded' => $shared['question'] !== '', 'criterionRecorded' => $shared['criterion'] !== '',
                    'findingRecorded' => $shared['finding'] !== '', 'evidenceFiles' => [],
                    'evidenceCount' => count($item['evidence'] ?? []) + count($item['auditeeEvidenceReviews'] ?? []),
                ] + $shared;
            })->filter();
        });
    }
}
