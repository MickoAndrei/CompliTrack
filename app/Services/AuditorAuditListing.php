<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AuditorAuditListing
{
    public function page(User $actor, Request $request): array
    {
        // The same assignment boundary protects the register and each workspace.
        $records = app(AtlWorkspace::class)->audits($actor)->orderBy('createdAt', 'desc')->get([
            'auditCode', 'title', 'departmentId', 'departmentName', 'schedule', 'sessionStartTime', 'sessionEndTime', 'scheduleEntryId', 'status', 'reviewerId',
            'iqaNumber', 'auditType', 'cycle', 'objectives', 'scope', 'process', 'referenceRevisions', 'planAuthorizationSnapshot.referenceRevisions', 'preparationStatus',
            'planId', 'planArchiveIds', 'items.referenceRevisionIds', 'items.result', 'items.evidence.method', 'history.action', 'history.actor', 'history.notes', 'history.at',
        ]);
        $dpms = app(AuditPlanReference::class)->assignedDpms($records);
        $records->each(fn ($audit) => $audit->setAttribute('mobileDpms', $dpms->get((string) $audit->getKey(), collect())->all()));
        return $this->present($records, $request);
    }

    public function present(Collection $records, Request $request): array
    {
        $cards = $records->map(fn ($audit) => $this->card($audit));
        $summary = ['total' => $cards->count(), 'inProgress' => $cards->whereIn('status', ['ready', 'in_progress', 'returned'])->count(),
            'awaitingReview' => $cards->where('status', 'submitted')->count(), 'completed' => $cards->where('status', 'accepted')->count()];
        $departments = $cards->filter(fn ($card) => $card['departmentId'] !== '')->unique('departmentId')->sortBy('department')->map(
            fn ($card) => ['id' => $card['departmentId'], 'name' => $card['department']])->values();
        $filters = ['search' => trim((string) $request->query('search', '')), 'departmentId' => (string) $request->query('departmentId', ''), 'status' => (string) $request->query('status', '')];
        $search = mb_strtolower($filters['search']);
        $filtered = $cards->filter(fn ($card) => ($search === '' || str_contains(mb_strtolower($card['title'].' '.$card['code'].' '.$card['department'].' '.$card['cycle'].' '.$card['process'].' '.collect($card['dpms'])->map(fn ($d) => $d['code'].' '.$d['title'])->implode(' ')), $search))
            && (!$filters['departmentId'] || $card['departmentId'] === $filters['departmentId'])
            && (!$filters['status'] || $card['status'] === $filters['status']))->values();
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(max($request->integer('perPage', 12), 1), 100);
        $audits = new LengthAwarePaginator($filtered->forPage($page, $perPage)->values(), $filtered->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]);
        return compact('audits', 'summary', 'departments', 'filters');
    }

    public function workspace(Audit $audit, string $actorId): array
    {
        $locked = in_array($audit->status, ['submitted', 'accepted'], true);
        $submission = $locked ? (new AuditResultWorkflow())->current($audit) : null;
        $items = $submission['items'] ?? $audit->items ?? [];
        $requests = $submission['evidenceRequests'] ?? $audit->evidenceRequests ?? [];
        $readiness = AuditChecklist::readiness($items, $requests, $actorId);
        $ids = AuditChecklist::pinnedRevisionIds($audit);
        $references = $audit->referenceRevisions ?? ($audit->planAuthorizationSnapshot['referenceRevisions'] ?? []);
        $labels = [];
        foreach ($references as $revision) {
            if (!is_array($revision)) { continue; }
            $id = (string) ($revision['revisionId'] ?? '');
            if (in_array($id, $ids, true)) {
                $labels[$id] = ($revision['reference'] ?? $revision['title'] ?? $id).' · R'.($revision['revisionNumber'] ?? '?');
            }
        }
        $rows = [];
        foreach ($items as $index => $item) {
            $row = array_intersect_key($item, array_flip(['id', 'question', 'criteria', 'reference', 'expectedEvidence',
                'referenceRevisionIds', 'result', 'remarks', 'finding']));
            $row['evidence'] = collect($item['evidence'] ?? [])->map(fn ($entry) => array_intersect_key($entry,
                array_flip(['archiveId', 'requestId', 'method', 'notes', 'reference', 'signature', 'reviewedAt', 'referenceRevisionIds'])))->values()->all();
            $row['requests'] = collect($requests)->where('itemId', $item['id'] ?? null)->map(fn ($r) => [
                'id' => $r['id'] ?? null, 'title' => $r['title'] ?? 'Evidence request', 'status' => $r['status'] ?? '',
                'response' => array_intersect_key(collect($r['responses'] ?? [])->last() ?? [], array_flip(['method', 'notes', 'reference', 'archiveId'])),
            ])->values()->all();
            $row['reviewed'] = AuditChecklist::hasEvidenceReview($item, $requests, $actorId);
            $row['canEdit'] = $audit->status === 'draft' && !collect($requests)->contains('itemId', $item['id'] ?? null);
            $rows[] = $row;
        }
        return [
            'assignment' => $this->card($audit), 'version' => (int) $audit->version,
            'state' => $audit->status, 'items' => $rows, 'progress' => AuditChecklist::progress($items),
            'references' => array_map(fn ($id) => ['id' => $id, 'label' => $labels[$id] ?? $id], $ids),
            'prepared' => AuditChecklist::preparation($items, $ids)['eligible'],
            'canSubmit' => !$locked && $readiness['eligible'] && !empty($audit->reviewerId),
            'pendingRequests' => $readiness['pendingRequests'], 'hasReviewer' => !empty($audit->reviewerId),
            'submittedAt' => $submission['submittedAt'] ?? null,
        ];
    }

    public function card(Audit $audit): array
    {
        $progress = AuditChecklist::progress($audit->items ?? []);
        $status = $audit->status;
        if (in_array($status, ['draft', 'ready'], true) && collect($audit->items ?? [])->contains(fn ($item) => !empty($item['evidence']) || in_array($item['result'] ?? null, ['N', 'C', 'O'], true))) {
            $status = 'in_progress';
        }
        $feedback = null;
        if ($status === 'returned') {
            $event = collect($audit->history ?? [])->last(fn ($event) => ($event['action'] ?? '') === 'return'
                && !empty($audit->reviewerId) && (string) ($event['actor'] ?? '') === (string) $audit->reviewerId);
            if ($event && trim($event['notes'] ?? '') !== '') {
                $feedback = ['notes' => $event['notes'], 'at' => AtlWorkspace::date($event['at'] ?? null)];
            }
        }
        $scheduled = 'Not scheduled';
        if ($audit->schedule) {
            try { $scheduled = \Illuminate\Support\Carbon::parse($audit->schedule)->format('M j, Y'); }
            catch (\Throwable) { $scheduled = 'Schedule unavailable'; }
        }
        if ($scheduled !== 'Not scheduled' && $audit->sessionStartTime && $audit->sessionEndTime) {
            $scheduled .= ' · '.$audit->sessionStartTime.'–'.$audit->sessionEndTime;
        }
        $action = match ($status) {
            'draft' => 'Prepare Checklist', 'ready' => 'Open Audit', 'in_progress' => 'Continue Audit',
            'submitted' => 'View Submission', 'returned' => 'Review Feedback & Revise', 'accepted' => 'View Final Results', default => 'View Audit',
        };
        $references = $audit->referenceRevisions ?? ($audit->planAuthorizationSnapshot['referenceRevisions'] ?? []);
        return ['id' => (string) $audit->getKey(), 'title' => $audit->title ?: 'Title not recorded', 'code' => $audit->auditCode,
            'departmentId' => (string) $audit->departmentId, 'department' => $audit->departmentName ?: 'Department not recorded',
            'scheduled' => $scheduled, 'status' => $status, 'label' => \App\Support\AuditStatus::label($status),
            'iqaNumber' => $audit->iqaNumber ?: null, 'auditType' => $audit->auditType ?: null,
            'cycle' => $audit->cycle ?: 'Cycle not recorded', 'process' => $audit->process ?: 'Process not recorded',
            'objectives' => $audit->objectives ?: 'Objectives not recorded', 'scope' => $audit->scope ?: 'Scope not recorded',
            'dpms' => $audit->mobileDpms ?? [],
            'referenceCount' => count(is_array($references) ? $references : []),
            'preparationStatus' => $audit->preparationStatus ?: ($audit->status === 'draft' ? 'assigned' : 'ready'),
            'progress' => $progress, 'action' => $action, 'feedback' => $feedback,
            'awaitingAtl' => $status === 'submitted' && !empty($audit->reviewerId),
            'url' => '/audits/'.$audit->getKey().(in_array($status, ['submitted', 'accepted', 'returned'], true) ? '#review' : '#checklist')];
    }
}
