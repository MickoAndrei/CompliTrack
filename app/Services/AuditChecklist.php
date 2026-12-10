<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class AuditChecklist
{
    public static function pinnedRevisionIds(\App\Models\Audit $audit): array
    {
        $revisions = $audit->referenceRevisions
            ?? ($audit->planAuthorizationSnapshot['referenceRevisions'] ?? []);
        return array_values(array_unique(array_filter(array_map(
            fn ($revision) => is_array($revision) ? (string) ($revision['revisionId'] ?? '') : (string) $revision,
            is_array($revisions) ? $revisions : []
        ), fn ($id) => preg_match('/^[a-f0-9]{24}$/i', $id))));
    }

    public static function exactRevisionIds(array $requested, \App\Models\Audit $audit): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $requested),
            fn ($id) => preg_match('/^[a-f0-9]{24}$/i', $id))));
        $allowed = self::pinnedRevisionIds($audit);
        if (count($ids) !== count($requested) || array_diff($ids, $allowed)) {
            throw ValidationException::withMessages(['referenceRevisionIds' => 'Select only exact reference revisions pinned to this published assignment.']);
        }
        return $ids;
    }

    public static function preparation(array $items, array $allowedRevisionIds = []): array
    {
        $allowed = array_fill_keys(array_map('strval', $allowedRevisionIds), true);
        $requiresPinnedRevision = $allowed !== [];
        $missing = ['questions' => 0, 'criteria' => 0, 'referenceRevisions' => 0];
        foreach ($items as $item) {
            if (trim((string) ($item['question'] ?? '')) === '') { $missing['questions']++; }
            if ($requiresPinnedRevision && trim((string) ($item['criteria'] ?? $item['reference'] ?? '')) === '') { $missing['criteria']++; }
            $linked = array_values(array_filter(array_map('strval', $item['referenceRevisionIds'] ?? []),
                fn ($id) => isset($allowed[$id])));
            if ($requiresPinnedRevision && !$linked) { $missing['referenceRevisions']++; }
        }
        $complete = count($items) - count(array_filter($items, fn ($item) =>
            trim((string) ($item['question'] ?? '')) === ''
            || ($requiresPinnedRevision && trim((string) ($item['criteria'] ?? $item['reference'] ?? '')) === '')
            || ($requiresPinnedRevision && !array_filter(array_map('strval', $item['referenceRevisionIds'] ?? []), fn ($id) => isset($allowed[$id])))));

        return $missing + [
            'total' => count($items), 'complete' => max(0, $complete),
            'percent' => count($items) ? (int) round(max(0, $complete) / count($items) * 100) : 0,
            'eligible' => count($items) > 0 && !array_sum($missing),
        ];
    }

    public static function validatePreparation(array $items, array $allowedRevisionIds = []): void
    {
        $readiness = self::preparation($items, $allowedRevisionIds);
        if (!$readiness['total']) {
            throw ValidationException::withMessages(['checklist' => 'Prepare at least one check item before recording readiness.']);
        }
        if ($readiness['questions'] || $readiness['criteria'] || $readiness['referenceRevisions']) {
            throw ValidationException::withMessages(['checklist' => 'Each prepared item needs a question, applicable criterion, and at least one exact pinned reference revision.']);
        }
    }

    public static function readiness(array $items, array $requests = [], ?string $reviewerId = null): array
    {
        $missing = ['decisions' => 0, 'remarks' => 0, 'evidence' => 0, 'findings' => 0];
        $incomplete = [];
        foreach ($items as $index => $item) {
            $reasons = [];
            foreach ([
                'decisions' => !in_array($item['result'] ?? null, ['N', 'C', 'O'], true),
                'remarks' => trim($item['remarks'] ?? '') === '',
                'evidence' => !self::hasEvidenceReview($item, $requests, $reviewerId),
                'findings' => ($item['result'] ?? '') === 'N' && trim($item['finding'] ?? '') === '',
            ] as $field => $needed) {
                if ($needed) { $missing[$field]++; $reasons[] = $field; }
            }
            if ($reasons) { $incomplete[$index] = $reasons; }
        }
        $outstanding = self::outstandingRequests($requests);
        return $missing + ['outstandingRequests' => $outstanding, 'pendingRequests' => count($outstanding), 'incomplete' => $incomplete, 'eligible' => count($items) > 0 && !$incomplete && !$outstanding];
    }

    public static function outstandingRequests(array $requests): array
    {
        return array_values(array_filter($requests, static function ($entry) {
            $responses = $entry['responses'] ?? [];
            $last = $responses ? $responses[array_key_last($responses)] : [];
            return ($entry['status'] ?? '') !== 'reviewed'
                || ($last['review']['decision'] ?? '') !== 'reviewed'
                || empty($last['review']['author']) || empty($last['review']['at']);
        }));
    }

    public static function hasEvidenceReview(array $item, array $requests = [], ?string $reviewerId = null): bool
    {
        $itemId = (string) ($item['id'] ?? '');
        $matching = $itemId === '' ? [] : array_values(array_filter($requests, fn ($entry) => (string) ($entry['itemId'] ?? '') === $itemId));
        $uploadedIds = collect($matching)->flatMap(fn ($entry) => collect($entry['responses'] ?? [])
            ->filter(fn ($response) => ($response['method'] ?? null) === 'file')->pluck('archiveId'))
            ->filter(fn ($id) => filled($id))->map('strval')->unique()->values();
        $reviewedIds = collect($item['auditeeEvidenceReviews'] ?? [])->filter(fn ($review) =>
            !$reviewerId || (string) ($review['reviewerId'] ?? '') === $reviewerId
        )->pluck('attachmentId')->map('strval')->unique();

        if ($uploadedIds->isNotEmpty()) {
            return $uploadedIds->every(fn ($id) => $reviewedIds->contains($id));
        }

        if (!empty($item['evidence']) || !empty($item['auditeeEvidenceReviews'])) { return true; }

        return collect($matching)->contains(function ($entry) {
            $responses = $entry['responses'] ?? [];
            $last = $responses ? $responses[array_key_last($responses)] : [];
            return ($entry['status'] ?? '') === 'reviewed'
                && ($last['review']['decision'] ?? '') === 'reviewed'
                && filled($last['review']['author'] ?? null)
                && filled($last['review']['at'] ?? null);
        });
    }

    public static function progress(array $items): array
    {
        $counts = ['N' => 0, 'C' => 0, 'O' => 0];
        foreach ($items as $item) {
            if (isset($counts[$item['result'] ?? ''])) {
                $counts[$item['result']]++;
            }
        }
        $evaluated = array_sum($counts);
        return $counts + ['total' => count($items), 'evaluated' => $evaluated,
            'pending' => count($items) - $evaluated,
            'percent' => count($items) ? round($evaluated / count($items) * 100) : 0];
    }

    public static function validateSubmission(array $items, array $requests = [], ?string $reviewerId = null): void
    {
        if (self::outstandingRequests($requests)) {
            throw ValidationException::withMessages(['evidenceRequests' => 'Resolve outstanding evidence requests and review each latest response before submission.']);
        }
        if (!$items) {
            throw ValidationException::withMessages(['checklist' => 'Prepare at least one check item.']);
        }
        foreach ($items as $item) {
            if (!in_array($item['result'] ?? null, ['N', 'C', 'O'], true)
                || trim($item['remarks'] ?? '') === '' || !self::hasEvidenceReview($item, $requests, $reviewerId)) {
                throw ValidationException::withMessages(['checklist' => 'Every item needs N/C/O, audit remarks, and at least one evidence review. No upload is required.']);
            }
            if ($item['result'] === 'N' && trim($item['finding'] ?? '') === '') {
                throw ValidationException::withMessages(['finding' => 'Describe the nonconformity for every N item.']);
            }
        }
    }
}
