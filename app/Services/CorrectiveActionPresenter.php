<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, ComplianceCheck, Department, User};
use App\Support\{CarTimeline, MongoId};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Read-only presentation of existing compliance checks; no separate CAR store. */
class CorrectiveActionPresenter
{
    public function __construct(private readonly RoleScopeService $scopes, private readonly QmsArchiveAccess $archives) {}

    public function scope(User $actor)
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2, 403);
        $ids = $this->scopes->assignedDepartmentIds($actor);
        return $this->scopes->checks($actor)->whereIn('departmentId', array_merge($ids, array_map('strval', $ids)))
            ->where('result', 'non_compliant')->whereNotNull('correctiveStatus');
    }

    public function index(Request $request): array
    {
        $request->validate(['search' => 'nullable|string|max:255', 'departmentId' => 'nullable|regex:/^[a-f0-9]{24}$/i',
            'status' => 'nullable|in:proposed,open,in_progress,awaiting_verification,closure_recommended,atl_endorsed,pending_official_closure,officially_closed,closed,returned_for_revision',
            'sort' => 'sometimes|in:newest,oldest,due,reference',
            'page' => 'sometimes|integer|min:1', 'perPage' => 'sometimes|integer|min:1|max:100']);
        $checks = $this->scope($request->user())->orderBy('createdAt', 'desc')->orderBy('_id')->get();
        $context = $this->context($checks, $request->user());
        $workflow = app(CorrectiveActionWorkflow::class);
        $rows = $checks->map(fn ($check) => $this->card($check, $context) + [
            'canReviewPlan' => self::canReviewPlan($request->user(), $check),
            'canVerify' => (int) $request->user()->roleId === 2 && $workflow->isAwaitingVerification($check)
                && (string) ($check->verifierId ?: $check->auditorId) === (string) $request->user()->getKey(),
        ]);
        $departments = $rows->map(fn ($row) => ['id' => $row['departmentId'], 'name' => $row['departmentName']])
            ->unique('id')->sortBy('name')->values();
        $search = trim((string) $request->query('search', ''));
        $rows = $rows->filter(fn ($row) => (!$request->filled('departmentId') || $row['departmentId'] === $request->query('departmentId'))
            && ($search === '' || mb_stripos(implode(' ', [$row['auditItem'], $row['finding'], $row['checkCode'], $row['departmentName'], $row['auditeeName'], $row['referenceStandard']]), $search) !== false));
        // Cards cover every matching authorized record, independently of status tabs and pagination.
        $summary = ['total' => $rows->count(), 'inProgress' => $rows->where('displayStatus', 'in_progress')->count(),
            'awaitingVerification' => $rows->where('displayStatus', 'awaiting_verification')->count(),
            'closed' => $rows->whereIn('correctiveStatus', ['officially_closed', 'closed'])->count()];
        if ($request->filled('status')) { $rows = $rows->where('displayStatus', $request->query('status')); }
        $rows = match ($request->query('sort', 'newest')) {
            'oldest' => $rows->sortBy(fn ($row) => $row['createdAt'] ?? '9999'),
            'due' => $rows->sortBy(fn ($row) => $row['dueDate'] ?? '9999'),
            'reference' => $rows->sortBy('checkCode', SORT_NATURAL | SORT_FLAG_CASE),
            default => $rows,
        };
        $perPage = (int) $request->query('perPage', 10);
        $lastPage = max(1, (int) ceil($rows->count() / $perPage));
        $page = min((int) $request->query('page', 1), $lastPage);
        return ['data' => $rows->values()->forPage($page, $perPage)->values(), 'summary' => $summary, 'departments' => $departments,
            'meta' => ['total' => $rows->count(), 'currentPage' => $page, 'lastPage' => $lastPage, 'perPage' => $perPage]];
    }

    private static function canReviewPlan(User $actor, ComplianceCheck $check): bool
    {
        return $actor->isActive && (int) $actor->roleId === 2 && $check->correctiveStatus === 'in_progress'
            && ($check->planReview['decision'] ?? null) === 'pending' && (string) $check->auditorId === (string) $actor->getKey();
    }

    protected function context(Collection $checks, User $actor): array
    {
        $people = $checks->flatMap(fn ($check) => [$check->auditorId, $check->auditeeId])
            ->merge($checks->flatMap(fn ($check) => collect($check->statusHistory ?? [])->pluck('changedByUserId')))
            ->merge($checks->flatMap(fn ($check) => collect($check->evidenceResponses ?? [])->pluck('author')));
        $auditIds = $this->archives->ids($checks->pluck('sourceAuditId')->filter()->all());
        $archiveIds = $this->archives->ids($checks->flatMap(fn ($check) => $check->linkedArchiveIds ?? [])->all());
        return ['people' => User::whereIn('_id', $this->archives->ids($people->filter()->all()))->get(['fullName', 'roleId'])->keyBy(fn ($user) => (string) $user->getKey()),
            'departments' => Department::whereIn('_id', $this->archives->ids($checks->pluck('departmentId')->all()))->get(['departmentName'])->keyBy(fn ($unit) => (string) $unit->getKey()),
            'audits' => Audit::whereIn('_id', $auditIds)->whereIn((int) $actor->roleId === 1 ? 'reviewerId' : 'auditorId', [MongoId::parse((string) $actor->getKey()), (string) $actor->getKey()])->get(['departmentId', 'items', 'resultSubmissions'])->keyBy(fn ($audit) => (string) $audit->getKey()),
            'archives' => ArchiveDocument::whereIn('_id', $archiveIds)->get(['createdAt', 'uploadedByUserId', 'departmentId'])->keyBy(fn ($archive) => (string) $archive->getKey())];
    }

    protected function card(ComplianceCheck $check, array $context): array
    {
        $audit = $context['audits']->get((string) $check->sourceAuditId);
        $item = null;
        if ($audit && (string) $audit->departmentId === (string) $check->departmentId && filled($check->sourceItemId)) {
            $submission = collect($audit->resultSubmissions ?? [])->firstWhere('id', (string) ($check->sourceSubmissionId ?? ''));
            $item = $submission
                ? collect($submission['items'] ?? [])->firstWhere('id', $check->sourceItemId)
                : null;
            $item ??= $check->sourceItemSnapshot ?? collect($audit->items ?? [])->firstWhere('id', $check->sourceItemId);
        }
        $finding = trim((string) ($item['finding'] ?? '')) ?: trim((string) $check->remarks);
        $title = trim((string) ($item['question'] ?? '')) ?: ($finding ?: 'Corrective action requires review');
        $criterion = trim((string) ($item['carPart1']['criterion'] ?? $item['criterion'] ?? $item['criteria'] ?? $item['reference'] ?? '')) ?: $check->referenceStandard;
        $status = $check->correctiveStatus;
        $release = $status === 'proposed' && !empty($check->auditorRelease);
        $planDecision = $check->planReview['decision'] ?? null;
        return ['_id' => (string) $check->getKey(), 'checkCode' => $check->checkCode, 'auditItem' => $title,
            'finding' => $finding ?: 'Not recorded', 'auditorRemarks' => trim((string) ($item['remarks'] ?? '')) ?: $check->remarks,
            'referenceStandard' => $criterion,
            'departmentId' => (string) $check->departmentId,
            'departmentName' => $context['departments']->get((string) $check->departmentId)?->departmentName ?? 'Not recorded',
            'auditeeName' => $context['people']->get((string) $check->auditeeId)?->fullName ?? 'Not recorded',
            'auditorName' => $context['people']->get((string) $check->auditorId)?->fullName ?? 'Not recorded',
            'correctiveStatus' => $check->correctiveStatus, 'displayStatus' => $status,
            'pendingPlan' => $planDecision === 'pending' && $status === 'in_progress', 'releasePending' => $release, 'recordVersion' => (int) $check->recordVersion,
            'approvedDue' => $check->auditorRelease['dueDate'] ?? null, 'classification' => $check->auditorRelease['classification'] ?? null,
            'nextAction' => $release ? 'The assigned auditor must send Part 1 to the auditee.' : (CorrectiveActionWorkflow::awaitsAcknowledgment($check) ? 'The auditee needs to acknowledge Part 1.'
                : (CorrectiveActionWorkflow::requiresPlanReview($check) && in_array($status, ['open', 'in_progress', 'returned_for_revision'], true)
                ? match ($planDecision) {
                    'pending' => 'Review the proposed corrective action plan.',
                    'approved' => 'The auditee can implement the approved plan and submit evidence for verification.',
                    'returned' => 'The auditee needs to revise and resubmit the action plan.',
                    default => 'The auditee needs to submit an action plan for approval.',
                }
                : \App\Support\CarStatus::nextAction($status))),
            'statusLabel' => $release ? 'ATL approved · Awaiting auditor' : ($status === 'in_progress' && $planDecision === 'pending' ? 'Awaiting Plan Approval'
                : ($status === 'awaiting_verification' ? 'Awaiting Verification' : CarTimeline::label($status))),
            'createdAt' => CarTimeline::date($check->createdAt)?->toIso8601String(), 'dueDate' => CarTimeline::date($check->dueDate)?->toIso8601String()];
    }

    /** The caller has already resolved the check through the user's check scope. */
    public function auditeePresentation(User $actor, ComplianceCheck $check): array
    {
        abort_unless((int) $actor->roleId === 3 && $actor->isActive, 403);
        $context = $this->context(collect([$check]), $actor);
        $card = $this->card($check, $context);
        $evidence = app(AtlWorkspace::class)->evidence($actor, $check->linkedArchiveIds ?? []);
        return ['carSummary' => CarRegister::summaryFields($check, $card),
            'timeline' => $this->timeline($check, $context, $evidence, $card)];
    }

    private function timeline(ComplianceCheck $check, array $context, array $evidence, array $card): Collection
    {
        $history = collect($check->statusHistory ?? [])->filter(fn ($event) => !empty($event['status']))->values();
        $roles = $context['people']->mapWithKeys(fn ($person) => [(string) $person->getKey() => $person->roleId])->all();
        $timeline = collect(CarTimeline::forCheck($check, $roles))->map(function ($event) use ($history, $check, $context) {
            $source = $event['kind'] === 'status' ? $history->get($event['order'] ?? -1)
                : ($event['kind'] === 'evidence' ? ($check->evidenceResponses[($event['order'] ?? 0) - $history->count()] ?? null) : null);
            $actorId = $source['changedByUserId'] ?? $source['author'] ?? null;
            return ['label' => $event['label'], 'kind' => $event['kind'], 'state' => $event['state'],
                'returned' => in_array($event['status'], ['returned', 'returned_for_revision', 'needs_revision'], true),
                'at' => $event['at']?->toIso8601String(), 'actor' => $context['people']->get((string) $actorId)?->fullName,
                'role' => $event['role'], 'remarks' => $source['remarks'] ?? null];
        });
        foreach ($evidence as $file) {
            $archive = $context['archives']->get($file['id']);
            if ($archive && (string) $archive->uploadedByUserId === (string) $check->auditeeId) {
                $timeline->push(['label' => 'Linked corrective file uploaded', 'kind' => 'evidence', 'state' => 'completed', 'returned' => false,
                    'at' => CarTimeline::date($archive->createdAt)?->toIso8601String(), 'actor' => $context['people']->get((string) $check->auditeeId)?->fullName,
                    'role' => 'Auditee', 'remarks' => null]);
            }
        }
        $timeline = $timeline->reject(fn ($event) => $event['kind'] === 'upcoming')->sortBy(fn ($event) => $event['at'] ?? '9999')->values()
            ->merge($timeline->where('kind', 'upcoming'))->values();
        if ($card['displayStatus'] === 'awaiting_verification') {
            $lastEvidence = $timeline->search(fn ($event) => $event['kind'] === 'evidence' && $event['at'] === $timeline->where('kind', 'evidence')->pluck('at')->filter()->max());
            if ($lastEvidence !== false) {
                $timeline = $timeline->map(function ($event, $index) use ($lastEvidence) {
                    if ($event['state'] === 'current') { $event['state'] = 'completed'; }
                    if ($index === $lastEvidence) { $event['state'] = 'current'; $event['label'] .= ' — Awaiting Verification'; }
                    return $event;
                });
            }
        }
        return $timeline;
    }

    public function detail(User $actor, string $id): array
    {
        $check = $this->scope($actor)->where('_id', MongoId::parse($id))->firstOrFail();
        $context = $this->context(collect([$check]), $actor);
        $ids = array_merge($check->linkedArchiveIds ?? [], collect($check->evidenceResponses ?? [])->pluck('archiveId')->filter()->all());
        $evidence = app(AtlWorkspace::class)->evidence($actor, $ids);
        $responses = collect($check->evidenceResponses ?? [])->map(fn ($response) => [
            'method' => $response['method'] ?? null, 'reference' => $response['reference'] ?? null, 'notes' => $response['notes'] ?? null,
            'immediateCorrection' => $response['immediateCorrection'] ?? false,
            'availability' => $response['availability'] ?? null, 'at' => CarTimeline::date($response['at'] ?? null)?->toIso8601String(),
            'actor' => $context['people']->get((string) ($response['author'] ?? ''))?->fullName,
            'review' => isset($response['review']) ? ['feedback' => $response['review']['feedback'] ?? null,
                'at' => CarTimeline::date($response['review']['at'] ?? null)?->toIso8601String()] : null]);
        $card = $this->card($check, $context);
        $timeline = $this->timeline($check, $context, $evidence, $card);
        if ((int) $actor->roleId === 2) {
            $card['carSummary'] = CarRegister::summaryFields($check, $card);
        }
        $transitions = (int) $actor->roleId === 2 ? ComplianceCheckService::allowedTransitions($check) : [];
        $workflow = app(CorrectiveActionWorkflow::class);
        $canVerify = (int) $actor->roleId === 2 && $workflow->isAwaitingVerification($check)
            && (string) ($check->verifierId ?: $check->auditorId) === (string) $actor->getKey()
            && $this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId));
        $submittedPlan = (int) $actor->roleId === 1
            ? collect($check->correctionHistory ?? [])->whereIn('action', ['submit_plan', 'submit'])->last()
            : null;
        $canIssue = $workflow->canIssuePart1($actor, $check);
        $departmentId = (string) $check->departmentId;
        $eligibleAuditees = $canIssue && !$check->auditeeId
            ? User::whereIn('departmentId', [MongoId::parse($departmentId), $departmentId])->where('roleId', 3)->where('isActive', true)
                ->orderBy('fullName')->get(['_id', 'fullName'])
            : null;
        return $card + ['timeline' => $timeline, 'evidence' => $evidence, 'responses' => $responses, 'allowedTransitions' => $transitions,
            'recordVersion' => (int) ($check->recordVersion ?? 0), 'workflowVersion' => (int) ($check->workflowVersion ?? 1),
            'carPart1' => $check->carPart1, 'part2' => $check->part2, 'planReview' => $check->planReview,
            'canReviewPlan' => self::canReviewPlan($actor, $check),
            'immediateCorrectionArchiveIds' => array_map('strval', $check->immediateCorrectionArchiveIds ?? []),
            'verificationHistory' => array_values($check->verificationHistory ?? []),
            'atlReviewHistory' => array_values($check->atlReviewHistory ?? []), 'canVerify' => $canVerify,
            'officialClosure' => $check->officialClosure,
            'submittedPlan' => $submittedPlan['plan'] ?? null,
            'canIssuePart1' => $canIssue, 'part1Auditees' => $eligibleAuditees,
            'canConcur' => $workflow->canConcur($actor, $check),
            'canRecordClosure' => $workflow->canRecordClosure($actor, $check),
            'transitionExplanation' => !$transitions && in_array($check->correctiveStatus, ['in_progress', 'awaiting_verification'], true)
                ? ($canVerify ? null : 'Verification becomes available to the designated auditor after the auditee requests it.') : null];
    }
}
