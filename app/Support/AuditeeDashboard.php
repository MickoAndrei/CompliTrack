<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class AuditeeDashboard
{
    public static function summary(Collection $checks, Collection $published, Collection $requests, Collection $notifications): array
    {
        $cars = $checks->where('result', 'non_compliant');
        $actionableCars = $cars->whereIn('correctiveStatus', ['open', 'in_progress', 'returned_for_revision']);
        $openCars = $cars->whereIn('correctiveStatus', ['open', 'in_progress', 'returned_for_revision',
            'awaiting_verification', 'closure_recommended', 'atl_endorsed', 'pending_official_closure']);
        $closedCars = $cars->whereIn('correctiveStatus', ['closed', 'officially_closed']);
        $pendingRequests = $requests->whereIn('status', ['requested', 'needs_information', 'response_submitted']);
        $readyRequests = $pendingRequests->whereIn('status', ['requested', 'needs_information'])->whereIn('auditStatus', ['draft', 'ready', 'returned']);
        $publishedKeys = $published->pluck('resultKey')->filter()->flip();
        $legacyResults = $checks->reject(fn ($check) => $check->result === 'non_compliant'
            && $publishedKeys->has((string) $check->sourceAuditId.':'.(string) $check->sourceItemId));
        $compliant = $published->where('result', 'C')->count() + $legacyResults->where('result', 'compliant')->count();
        $nonConforming = $published->where('result', 'N')->count() + $legacyResults->where('result', 'non_compliant')->count();
        $observations = $published->where('result', 'O')->count();
        $decisionTotal = $compliant + $nonConforming + $observations;
        $compliantPercent = $decisionTotal ? $compliant / $decisionTotal * 100 : 0;
        $classifiedPercent = $decisionTotal ? ($compliant + $nonConforming) / $decisionTotal * 100 : 0;
        $actions = $actionableCars->map(fn ($check) => ['title' => 'Corrective evidence required', 'description' => 'Review the finding and provide authorized supporting evidence.', 'code' => $check->checkCode, 'status' => $check->correctiveStatus, 'url' => '/auditee/finding-details/'.$check->getKey()])
            ->values()->concat($readyRequests->map(fn ($entry) => ['title' => $entry['status'] === 'needs_information' ? 'Provide more information' : 'Respond to evidence request', 'description' => $entry['description'], 'code' => $entry['auditCode'], 'status' => $entry['status'], 'url' => '/auditee/evidence-requests#request-'.$entry['id']]));
        // Notifications already describe result and CAR updates; omit matching result rows.
        $notifiedChecks = $notifications->pluck('relatedCheckId')->filter()->map(fn ($id) => (string) $id);
        $activity = $notifications->map(fn ($note) => ['title' => $note->title, 'detail' => $note->message, 'at' => $note->createdAt, 'url' => '/auditee/notifications'])
            ->values()->concat($checks->reject(fn ($check) => $notifiedChecks->contains((string) $check->getKey()))->map(fn ($check) => ['title' => $check->checkCode, 'detail' => $check->result === 'compliant' ? 'Legacy check: compliant' : 'Legacy check: non-conformance', 'at' => $check->createdAt, 'url' => '/auditee/finding-details/'.$check->getKey()]))
            ->sortByDesc('at')->take(5);
        return compact(
            'openCars', 'closedCars', 'pendingRequests', 'compliant', 'nonConforming', 'observations',
            'decisionTotal', 'compliantPercent', 'classifiedPercent', 'actions', 'activity'
        );
    }

    public static function mobile(array $summary, array $auditorNames = []): array
    {
        // Only send display fields. Request records may also contain drafts and attachments.
        $pending = $summary['pendingRequests'];
        return [
            'results' => [
                'compliant' => $summary['compliant'],
                'nonConforming' => $summary['nonConforming'],
                'observations' => $summary['observations'],
            ],
            'openCars' => $summary['openCars']->count(),
            'closedCars' => $summary['closedCars']->count(),
            'pendingEvidence' => $pending->count(),
            'evidence' => $pending->sortByDesc('createdAt')->take(3)->values()->map(fn ($entry) => [
                'code' => $entry['auditCode'],
                'title' => $entry['title'] ?? 'Evidence for '.($entry['referenceStandard'] ?? $entry['auditCode']),
                'referenceStandard' => $entry['referenceStandard'] ?? '',
                'department' => $entry['department'] ?? '',
                'auditor' => $auditorNames[$entry['auditorId'] ?? ''] ?? 'Not recorded',
                'statusCode' => $entry['status'],
                'description' => $entry['description'],
                'status' => $entry['status'] !== 'response_submitted' && !in_array($entry['auditStatus'], ['draft', 'ready', 'returned'])
                    ? 'Read-only: audit under review or locked'
                    : EvidenceRequestStatus::label($entry['status'], $entry['auditStatus']),
            ]),
            'actionCount' => $summary['actions']->count(),
            'actions' => $summary['actions']->take(4)->values(),
            'activity' => $summary['activity']->values()->map(fn ($item) => [
                'title' => $item['title'], 'detail' => $item['detail'], 'url' => $item['url'],
                'at' => $item['at'] ? PortalDate::format($item['at']) : null,
            ]),
        ];
    }
}
