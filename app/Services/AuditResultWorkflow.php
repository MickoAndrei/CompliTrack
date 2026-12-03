<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Support\Str;

/** Builds immutable, content-addressed audit result submissions. */
class AuditResultWorkflow
{
    public function snapshot(Audit $audit, User $actor): array
    {
        $number = count($audit->resultSubmissions ?? []) + 1;
        $content = [
            'auditId' => (string) $audit->getKey(),
            'auditCode' => $audit->auditCode,
            'planId' => (string) $audit->planId,
            'departmentId' => (string) $audit->departmentId,
            'auditorId' => (string) $audit->auditorId,
            'auditVersion' => (int) $audit->version,
            'items' => array_values($audit->items ?? []),
            'evidenceRequests' => array_values($audit->evidenceRequests ?? []),
            'interviews' => array_values($audit->interviews ?? []),
            'referenceRevisions' => array_values($audit->referenceRevisions ?? []),
        ];

        return [
            'id' => (string) Str::uuid(),
            'number' => $number,
            'hash' => hash('sha256', json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            'submittedBy' => (string) $actor->getKey(),
            'submittedAt' => now()->utc()->toIso8601String(),
        ] + $content;
    }

    public function current(Audit $audit): ?array
    {
        $id = (string) ($audit->currentSubmissionId ?? '');
        $submissions = collect($audit->resultSubmissions ?? []);

        return $submissions->first(fn ($submission) => (string) ($submission['id'] ?? '') === $id)
            ?? $submissions->last();
    }
}
