<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, Audit, ComplianceCheck, Department, User};
use App\Services\{AcceptedAuditCarService, AuditChecklist, AuditDeliberationService, AuditEvaluationShare, AuditLogService, AuditResultWorkflow, DashboardAuditFilter, NotificationDispatchService, RoleScopeService};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuditController extends Controller
{
    public function __construct(private RoleScopeService $scopes, private AuditLogService $logs) {}

    private function query(Request $request)
    {
        return app(\App\Services\AtlWorkspace::class)->audits($request->user());
    }

    public function index(Request $request)
    {
        if ((int) $request->user()->roleId === 2) {
            $request->validate(['search' => 'nullable|string|max:160', 'departmentId' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
                'status' => 'nullable|in:draft,ready,in_progress,submitted,returned,accepted', 'page' => 'nullable|integer|min:1']);
            try {
                $data = app(\App\Services\AuditorAuditListing::class)->page($request->user(), $request);
            } catch (\MongoDB\Driver\Exception\Exception $exception) {
                report($exception);
                if ($request->expectsJson() || $request->wantsJson()) {
                    return response()->json(['message' => 'Assigned audits unavailable'], 503);
                }
                return response()->view('auditor.audits', ['loadError' => true], 503)->header('Cache-Control', 'private, no-store');
            }
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json($data)->header('Cache-Control', 'private, no-store');
            }
            return response()->view($request->ajax() ? 'auditor.partials.assigned-audit-fragment' : 'auditor.audits', $data)->header('Cache-Control', 'private, no-store');
        }
        if ($request->query('view') === 'reviews') {
            try {
                return response()->view('admin.audit-reviews', app(\App\Services\AuditReviewQueue::class)->page($request))
                    ->header('Cache-Control', 'private, no-store');
            } catch (\MongoDB\Driver\Exception\Exception $exception) {
                report($exception);
                return response()->view('admin.audit-reviews', ['loadError' => true], 503);
            }
        }
        return redirect('/audit-plans'.($request->filled('_tab') ? '?'.http_build_query($request->only('_tab')) : ''));
    }

    public function metrics(Request $request)
    {
        abort_unless((int) $request->user()->roleId === 2, 403);
        $request->validate(['cycle' => DashboardAuditFilter::RULE]);
        $checks = $this->scopes->checks($request->user())->whereIn('departmentId', $this->scopes->assignedDepartmentIds($request->user()))->get([
            'departmentId', 'sourceAuditId', 'checkCode', 'result', 'correctiveStatus', 'closedAt', 'dueDate',
            'statusHistory.status', 'statusHistory.timestamp',
        ]);
        $audits = $this->query($request)->orderBy('updatedAt', 'desc')->get([
            'departmentId', 'cycle', 'iqaNumber', 'scheduleStart', 'schedule', 'status', 'departmentName',
            'auditCode', 'title', 'items.result', 'items.finding', 'items.evidence.method', 'history.at', 'history.action',
        ]);
        ['audits' => $audits, 'checks' => $checks, 'filter' => $filter] = app(DashboardAuditFilter::class)
            ->apply($audits, $checks, $request->query('cycle', 'all'));
        $openStatuses = ['open', 'in_progress', 'awaiting_verification', 'returned_for_revision',
            'closure_recommended', 'atl_endorsed', 'pending_official_closure'];
        $officiallyClosedStatuses = ['officially_closed', 'closed'];
        $stats = ['totalChecks' => $checks->whereIn('result', ['compliant', 'non_compliant'])->count(),
            'compliantChecks' => $checks->where('result', 'compliant')->count(),
            'openCars' => $checks->whereIn('correctiveStatus', $openStatuses)->count(),
            'closedCars' => $checks->whereIn('correctiveStatus', $officiallyClosedStatuses)->count(),
            'nonconformities' => $checks->where('result', 'non_compliant')->count(), 'pendingChecks' => 0,
            'nonCompliantChecks' => $checks->where('result', 'non_compliant')->count(),
            'closedThisMonth' => $checks->filter(fn ($check) => in_array($check->correctiveStatus, $officiallyClosedStatuses, true)
                && $check->closedAt?->gte(now()->startOfMonth()))->count()];
        $stats['observations'] = 0;
        // Dashboard-only counters: keep existing API metrics compatible with other clients.
        $stats['checklistResults'] = ['N' => 0, 'C' => 0, 'O' => 0];
        $stats['assignedAudits'] = $audits->count();
        $stats['assignmentStatuses'] = array_fill_keys(['draft', 'ready', 'in_progress', 'submitted', 'returned', 'accepted', 'other'], 0);
        $openChecks = $checks->whereIn('correctiveStatus', $openStatuses);
        $stats['overdueCars'] = $openChecks->filter(fn ($check) => app(\App\Services\AtlWorkspace::class)->isOverdue($check))->count();
        $stats['awaitingVerificationCars'] = $openChecks->where('correctiveStatus', 'awaiting_verification')->count();
        $listing = app(\App\Services\AuditorAuditListing::class);
        $cards = $audits->map(function ($audit) use ($listing, &$stats) {
            $card = $listing->card($audit);
            $state = $card['status'];
            $stats['assignmentStatuses'][array_key_exists($state, $stats['assignmentStatuses']) ? $state : 'other']++;
            return $card;
        });
        foreach ($audits as $index => $audit) {
            $progress = $cards[$index]['progress'];
            foreach (['N', 'C', 'O'] as $result) { $stats['checklistResults'][$result] += $progress[$result]; }
            $stats['totalChecks'] += $progress['evaluated'];
            $stats['compliantChecks'] += $progress['C'];
            $stats['nonCompliantChecks'] += $progress['N'];
            $stats['observations'] += $progress['O'];
            $stats['pendingChecks'] += $progress['pending'];
            foreach ($audit->items ?? [] as $item) {
                if (($item['result'] ?? '') === 'N' && trim($item['finding'] ?? '') !== '') { $stats['nonconformities']++; }
            }
        }
        $changes = $checks->flatMap(function ($check) {
            return collect($check->statusHistory ?? [])->map(function ($event, $index) use ($check) {
                $at = $event['timestamp'] ?? null;
                if ($at instanceof \MongoDB\BSON\UTCDateTime) { $at = $at->toDateTime()->format(DATE_ATOM); }
                elseif ($at instanceof \DateTimeInterface) { $at = $at->format(DATE_ATOM); }
                return ['key' => (string) $check->getKey().'-'.$index, 'id' => (string) $check->getKey(),
                    'code' => $check->checkCode, 'status' => $event['status'],
                    'label' => match ($event['status']) {
                        'officially_closed', 'closed' => 'official closure recorded',
                        'closure_recommended' => 'verification passed; closure recommended',
                        'atl_endorsed' => 'ATL concurrence recorded',
                        'returned_for_revision' => 'returned for further corrective action',
                        'awaiting_verification' => 'submitted for independent verification',
                        'in_progress' => 'moved to In Progress', default => 'opened'
                    }, 'at' => $at];
            });
        })->filter(fn ($change) => $change['at'])->sortByDesc('at')->take(4)->values();
        $auditActivity = $audits->flatMap(function ($audit) {
            return collect($audit->history ?? [])->map(fn ($event, $index) => [
                'key' => 'audit-'.(string) $audit->getKey().'-'.$index, 'id' => (string) $audit->getKey(),
                'url' => '/audits/'.$audit->getKey(), 'code' => $audit->auditCode,
                'status' => $event['action'], 'label' => '— '.str_replace('_', ' ', $event['action']), 'at' => $event['at'] ?? null,
            ]);
        });
        $changes = $changes->map(fn ($change) => $change + ['url' => '/auditor/checks/'.$change['id']])
            ->concat($auditActivity)->filter(fn ($change) => $change['at'])->sortByDesc('at')->take(4)->values();
        return response()->json(['data' => $stats, 'changes' => $changes, 'auditFilter' => $filter,
            'assignments' => $audits->take(3)->map(fn ($audit) => [
                'id' => (string) $audit->getKey(), 'code' => $audit->auditCode, 'title' => $audit->title,
                'status' => $audit->status, 'department' => $audit->departmentName,
                'progress' => AuditChecklist::progress($audit->items ?? []),
            ])->values(),
            'dashboardAssignments' => $cards->take(5)->map(fn ($card) => array_intersect_key($card, array_flip(['id', 'code', 'title', 'department', 'status', 'progress', 'url'])))->values()]);
    }

    public function releaseCar(Request $request, string $id, \App\Services\CorrectiveActionWorkflow $workflow)
    {
        $data = $request->validate(['version' => 'required|integer|min:1']);
        $check = \App\Models\ComplianceCheck::where('_id', MongoId::parse($id))->firstOrFail();
        $workflow->releasePart1($request->user(), $check, (int) $data['version'], $request);
        return response()->json(['message' => 'CAR sent to the auditee.']);
    }

    private function workspaceFiles(User $actor, Audit $audit)
    {
        $unit = (string) $audit->departmentId;
        $id = (string) $audit->getKey();
        return app(\App\Services\QmsArchiveAccess::class)->documents($actor, true)
            ->where(fn ($q) => $q->whereIn('departmentId', [MongoId::parse($unit), $unit])->orWhereIn('sharedAuditIds', [MongoId::parse($id), $id]))
            ->where(fn ($q) => $q->whereNull('auditId')->orWhereIn('auditId', [MongoId::parse($id), $id]))
            ->whereNull('requestId')->where('repositoryArea', '!=', 'reference_standards');
    }

    private const BLOCKING_CAR_STATUSES = ['proposed', 'open', 'in_progress', 'awaiting_verification',
        'returned_for_revision', 'closure_recommended', 'atl_endorsed', 'pending_official_closure'];

    private function hasPendingCar(Audit $audit): bool
    {
        $id = (string) $audit->getKey();
        return \App\Models\ComplianceCheck::whereIn('sourceAuditId', [$id, MongoId::parse($id)])
            ->whereIn('correctiveStatus', self::BLOCKING_CAR_STATUSES)->exists();
    }

    public function auditorWorkspace(Request $request, string $id)
    {
        abort_unless((int) $request->user()->roleId === 2, 403);
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        $data = app(\App\Services\AuditorAuditListing::class)->workspace($audit, (string) $request->user()->getKey());
        $data['hasPendingCar'] = $this->hasPendingCar($audit);
        $data['canSubmit'] = $data['canSubmit'] && !$data['hasPendingCar'];
        $data['assignment']['dpms'] = app(\App\Services\AuditPlanReference::class)->assignedDpms([$audit])->get($id, collect())->all();
        $unit = (string) $audit->departmentId;
        $users = User::whereIn('departmentId', [MongoId::parse($unit), $unit])->where('roleId', 3)->where('isActive', true)->get();
        $cars = \App\Models\ComplianceCheck::whereIn('sourceAuditId', [$id, MongoId::parse($id)])
            ->whereIn('auditorId', [(string) $request->user()->getKey(), MongoId::parse((string) $request->user()->getKey())])
            ->get()->keyBy('sourceItemId');
        foreach ($data['items'] as $i => $row) {
            $item = collect($audit->items)->firstWhere('id', $row['id'] ?? null);
            if (!$item) { continue; }
            $data['items'][$i]['scope'] = $audit->scope;
            $data['items'][$i]['auditDate'] = $audit->schedule ? \Illuminate\Support\Carbon::parse($audit->schedule)->toDateString() : null;
            $data['items'][$i]['owners'] = app(AuditEvaluationShare::class)->recipients($audit, $item, $users)
                ->map(fn ($u) => ['id' => (string) $u->getKey(), 'name' => $u->fullName])->values()->all();
            if ($car = $cars->get($row['id'] ?? '')) {
                $data['items'][$i]['car'] = ['code' => $car->checkCode ?: 'CAR',
                    'status' => $car->correctiveStatus, 'approved' => !empty($car->auditorRelease),
                    'resolved' => $car->correctiveStatus === 'officially_closed' && !empty($car->officialClosure)
                        && (collect($car->verificationHistory ?? [])->last()['result'] ?? null) === 'pass'];
            }
        }
        $documents = $this->workspaceFiles($request->user(), $audit)
            ->get(['originalName', 'title', 'versionNumber', 'categoryId']);
        $folders = \App\Models\QmsCategory::whereIn('_id', $documents->pluck('categoryId')->filter()->values()->all())->get(['name'])->keyBy(fn ($folder) => (string) $folder->getKey());
        $data['documents'] = $documents->map(fn ($doc) => [
                'folder' => $folders->get((string) $doc->categoryId)?->name,
                'id' => (string) $doc->getKey(), 'filename' => $doc->originalName ?: ($doc->title ?: 'QMS file'),
                'title' => $doc->title, 'revision' => $doc->versionNumber,
            ])->values()->all();
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $id)
    {
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        if ((int) $request->user()->roleId === 1 && !$request->boolean('review')) {
            $parameters = ['history' => '1', 'assignment' => (string) $audit->getKey()];
            if ($audit->planId) {
                $plan = app(\App\Services\QmsArchiveAccess::class)->documents($request->user())
                    ->where('_id', $audit->planId)->first();
                abort_unless($plan && $plan->auditPlan && app(\App\Services\AuditPlanWorkflow::class)->canPrepare($request->user(), $plan), 404);
                $parameters = ['plan' => (string) $audit->planId, 'tab' => 'assignments', 'assignment' => (string) $audit->getKey()];
            }
            if ($request->filled('_tab')) { $parameters['_tab'] = $request->query('_tab'); }
            return redirect('/audit-plans?'.http_build_query($parameters));
        }

        $auditees = User::whereIn('departmentId', [MongoId::parse((string) $audit->departmentId), (string) $audit->departmentId])->where('roleId', 3)->where('isActive', true)->get();
        $progress = AuditChecklist::progress($audit->items ?? []);
        if ($request->boolean('review')) {
            abort_unless((int) $request->user()->roleId === 1, 403);
            return response()->view('admin.audit-review', $this->reviewRecord($request, $audit, $auditees))->header('Cache-Control', 'no-store');
        }
        $readiness = AuditChecklist::readiness($audit->items ?? [], $audit->evidenceRequests ?? [], (string) $audit->auditorId);
        $readiness['hasPendingCar'] = $this->hasPendingCar($audit);
        $readiness['eligible'] = $readiness['eligible'] && !$readiness['hasPendingCar'];
        $peopleIds = [(string) $audit->auditorId, (string) $audit->reviewerId];
        foreach ($audit->history ?? [] as $event) { $peopleIds[] = $event['actor'] ?? ''; }
        foreach ($audit->items ?? [] as $item) {
            foreach ($item['evidence'] ?? [] as $evidence) { $peopleIds[] = $evidence['reviewedBy'] ?? ''; }
        }
        foreach ($audit->evidenceRequests ?? [] as $entry) { $peopleIds[] = $entry['auditeeId'] ?? ''; }
        $people = User::whereIn('_id', array_values(array_unique(array_filter($peopleIds))))->get(['fullName'])->keyBy(fn ($person) => (string) $person->getKey());
        $attachmentIds = $audit->planArchiveIds ?? [];
        foreach ($audit->items ?? [] as $item) {
            foreach ($item['evidence'] ?? [] as $evidence) { if (!empty($evidence['archiveId'])) { $attachmentIds[] = $evidence['archiveId']; } }
        }
        foreach ($audit->evidenceRequests ?? [] as $entry) {
            foreach ($entry['responses'] ?? [] as $response) { if (!empty($response['archiveId'])) { $attachmentIds[] = $response['archiveId']; } }
        }
        $attachments = collect(app(\App\Services\AtlWorkspace::class)->evidence($request->user(), $attachmentIds))->keyBy('id');
        $identity = app(\App\Services\QmsDocumentIdentity::class);
        $evidenceDocuments = app(\App\Services\QmsArchiveAccess::class)->documents($request->user())
            ->whereIn('recordType', ['file', 'digital-reference'])
            ->where(function ($query) use ($audit) {
                $query->whereIn('departmentId', [$audit->getRawOriginal('departmentId'), (string) $audit->departmentId])
                    ->orWhereIn('sharedAuditIds', [$audit->getKey(), (string) $audit->getKey()]);
            })->orderBy('updatedAt', 'desc')->limit(50)
            ->get(['title', 'originalName', 'documentReference', 'versionGroupId', 'versionNumber'])
            ->map(fn ($document) => ['revisionId' => $identity->revisionId($document),
                'title' => $document->title ?: $document->originalName ?: 'Untitled permitted record',
                'reference' => $document->documentReference, 'revisionNumber' => $document->versionNumber])->values();
        $assignedDpmReferences = app(\App\Services\AuditPlanReference::class)->assignedDpms([$audit])->get((string) $audit->getKey());
        $auditedUnitName = $audit->departmentName ?: Department::find($audit->departmentId)?->departmentName;

        return response()->view('auditor.audit-workspace', compact('audit', 'auditees', 'auditedUnitName', 'progress', 'readiness', 'people', 'attachments', 'evidenceDocuments', 'assignedDpmReferences'))->header('Cache-Control', 'no-store');
    }

    public function reviewQueueJson(Request $request, \App\Services\AuditReviewQueue $queue)
    {
        abort_unless((int) $request->user()->roleId === 1, 403);
        $page = $queue->page($request);
        $audits = $page['audits'];
        $rows = $audits->getCollection()->map(function (Audit $audit) use ($page) {
            $submission = \App\Services\AuditReviewQueue::submission($audit);
            return [
                ...$this->reviewIdentity($audit),
                'auditor' => $page['people']->get((string) $audit->auditorId)?->fullName,
                'submitted' => \App\Support\PortalDate::format($submission['at']),
                'resubmitted' => $submission['resubmitted'],
                'progress' => AuditChecklist::progress($audit->items ?? []),
                'dpms' => $page['assignedDpms']->get((string) $audit->getKey(), []),
            ];
        })->values();

        return response()->json(['data' => [
            'records' => $rows, 'counts' => $page['counts'],
            'filters' => [
                'planId' => collect($page['plans'])->pluck('name', 'id')->all(),
                'departmentId' => $page['departments'],
                'auditorId' => $page['people']->map(fn ($person) => $person->fullName)->all(),
            ],
            'carReviews' => $page['carReviews'], 'consolidation' => $page['consolidation'],
            'page' => $audits->currentPage(), 'lastPage' => $audits->lastPage(), 'total' => $audits->total(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function mobileReviewDecision(Request $request, string $id)
    {
        $request->validate(['action' => 'required|in:accept,return']);

        return $this->update($request, $id);
    }

    public function reviewJson(Request $request, string $id)
    {
        abort_unless((int) $request->user()->roleId === 1, 403);
        $audit = $this->query($request)->where('_id', MongoId::parse($id))
            ->whereIn('status', ['submitted', 'returned', 'accepted'])->firstOrFail();
        $record = $this->reviewRecord($request, $audit, collect());
        $submission = \App\Services\AuditReviewQueue::submission($audit);
        $snapshot = $record['currentSubmission'];
        $date = fn ($value) => \App\Support\PortalDate::format($value);
        $select = fn (array $row, array $keys) => \Illuminate\Support\Arr::only($row, $keys);
        $itemFields = ['id', 'question', 'reference', 'result', 'remarks', 'finding'];
        $baseline = $record['revisionBaseline'];
        $accepted = $audit->status === 'accepted' && $snapshot;
        $draft = $accepted && ($audit->deliberation['submissionId'] ?? null) === $snapshot['id']
            ? $audit->deliberation : [];
        $owners = $accepted && $audit->departmentId
            ? User::whereIn('departmentId', [MongoId::parse((string) $audit->departmentId), (string) $audit->departmentId])
                ->where('roleId', 3)->where('isActive', true)->orderBy('fullName')->get(['fullName'])
                ->map(fn ($person) => ['id' => (string) $person->getKey(), 'name' => $person->fullName])
            : [];

        $items = collect($record['reviewItems'])->map(function ($item) use ($baseline, $select, $itemFields, $date, $accepted, $record) {
            $car = $accepted && ($item['result'] ?? '') === 'N' ? $record['preparedCars']->get($item['id'] ?? '') : null;
            $previous = $baseline?->get($item['id'] ?? '');
            $revised = $previous && collect([...$itemFields, 'evidence'])
                ->contains(fn ($key) => ($item[$key] ?? null) != ($previous[$key] ?? null));
            return $select($item, $itemFields) + [
                'car' => $car ? [
                    'id' => (string) $car->getKey(), 'code' => $car->checkCode,
                    'label' => \App\Support\CarTimeline::label($car->correctiveStatus),
                    'needsOwner' => $car->correctiveStatus === 'proposed' && !$car->auditeeId,
                ] : null,
                'revision' => $revised ? 'Revised since return' : ($baseline !== null && !$previous ? 'No matching historical question' : null),
                'previous' => $revised ? $select($previous, $itemFields) : null,
                'evidence' => collect($item['evidence'] ?? [])->map(fn ($entry) =>
                    $select($entry, ['method', 'reference', 'notes', 'signature']) + ['date' => $date($entry['reviewedAt'] ?? null)])->values(),
            ];
        })->values();

        return response()->json(['data' => [
            ...$this->reviewIdentity($audit), 'auditor' => $record['people']->get((string) $audit->auditorId)?->fullName,
            'submitted' => $date($submission['at']), 'resubmitted' => $submission['resubmitted'],
            'scheduled' => $date($audit->schedule), 'scope' => $audit->scope, 'criteria' => $audit->criteria,
            'version' => (int) $audit->version, 'owners' => $owners,
            'deliberation' => [
                'summary' => $draft['summary'] ?? '',
                'decisions' => collect($draft['decisions'] ?? [])->map(fn ($decision) =>
                    $select($decision, ['itemId', 'decision', 'consensusWording', 'rationale']))->values(),
            ],
            'snapshot' => $snapshot ? $select($snapshot, ['id', 'number', 'hash']) : null,
            'progress' => $record['progress'], 'linkedCars' => $record['linkedCars'],
            'items' => $items, 'attachments' => $record['attachments'],
            'evidenceRequests' => collect($audit->evidenceRequests ?? [])->map(fn ($entry) =>
                $select($entry, ['title', 'description', 'status']) + [
                    'responses' => collect($entry['responses'] ?? [])->map(fn ($response) =>
                        $select($response, ['method', 'reference', 'notes']) + [
                            'date' => $date($response['at'] ?? null),
                            'review' => $select($response['review'] ?? [], ['feedback', 'signature']),
                        ])->values(),
                ])->values(),
            'interviews' => collect($audit->interviews ?? [])->map(fn ($entry) =>
                $select($entry, ['auditeeName', 'process', 'topics', 'responses', 'notes']) + ['date' => $date($entry['at'] ?? null)])->values(),
            'history' => collect($audit->history ?? [])->map(fn ($event) =>
                $select($event, ['action', 'notes']) + [
                    'date' => $date($event['at'] ?? null),
                    'actor' => $record['people']->get((string) ($event['actor'] ?? ''))?->fullName,
                    'previousAssignment' => $select($event['previousAssignment'] ?? [], ['title', 'schedule', 'scope', 'criteria', 'auditorId']),
                    'previousItems' => collect($event['previousItems'] ?? [])->map(fn ($item) => $select($item, $itemFields))->values(),
                ])->values(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    private function reviewIdentity(Audit $audit): array
    {
        return [
            'id' => (string) $audit->getKey(), 'code' => $audit->auditCode, 'title' => $audit->title,
            'department' => $audit->departmentName, 'status' => $audit->status,
            'statusLabel' => \App\Support\AuditStatus::label($audit->status),
        ];
    }

    private function reviewRecord(Request $request, Audit $audit, $auditees): array
    {
        $linkedCars = ComplianceCheck::whereIn('sourceAuditId', [$audit->getKey(), (string) $audit->getKey()])
            ->where('result', 'non_compliant')->count();
        $ids = $audit->planArchiveIds ?? [];
        if ($audit->planId) { $ids[] = (string) $audit->planId; }
        foreach ($audit->items ?? [] as $item) { foreach ($item['evidence'] ?? [] as $e) { if (!empty($e['archiveId'])) { $ids[] = $e['archiveId']; } } }
        foreach ($audit->evidenceRequests ?? [] as $entry) { foreach ($entry['responses'] ?? [] as $response) { if (!empty($response['archiveId'])) { $ids[] = $response['archiveId']; } } }
        $attachments = app(\App\Services\AtlWorkspace::class)->evidence($request->user(), $ids);
        $actorIds = collect($audit->history ?? [])->pluck('actor')->push((string) $audit->auditorId)->filter()->unique()->values()->all();
        $people = User::whereIn('_id', $actorIds)->get(['fullName'])->keyBy(fn ($u) => (string) $u->getKey());
        $previous = collect($audit->history ?? [])->where('action', 'return')->last();
        $revisionBaseline = isset($previous['previousItems']) ? collect($previous['previousItems'])->keyBy('id') : null;
        $currentSubmission = app(AuditResultWorkflow::class)->current($audit);
        $reviewItems = $currentSubmission['items'] ?? ($audit->items ?? []);
        $progress = AuditChecklist::progress($reviewItems);
        $preparedCars = ComplianceCheck::whereIn('sourceAuditId', [$audit->getKey(), (string) $audit->getKey()])
            ->get()->keyBy('sourceItemId');
        return compact('audit', 'progress', 'linkedCars', 'attachments', 'people', 'revisionBaseline', 'currentSubmission', 'reviewItems', 'preparedCars', 'auditees');
    }

    public function itemEvidence(Request $request, string $id, string $itemId, \App\Services\AuditeeEvidenceService $evidence)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 2, 403);
        $request->validate(['requestId' => 'nullable|uuid', 'knownVersion' => 'sometimes|integer|min:1']);
        $query = $this->query($request)->where('_id', MongoId::parse($id));
        // A response or review increments the audit version. Skip file verification
        // on idle polls, but always enforce the assigned auditor and item scope.
        if ($request->filled('knownVersion') && !$request->filled('requestId')
            && (clone $query)->where('items.id', $itemId)->where('version', $request->integer('knownVersion'))->exists()) {
            return response()->json(['data' => ['unchanged' => true, 'version' => $request->integer('knownVersion')]])
                ->header('Cache-Control', 'private, no-store');
        }
        $audit = $query->firstOrFail();
        $data = $evidence->itemAttachments($request->user(), $audit, $itemId, $request->query('requestId'));
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }

    public function reviewAuditeeEvidence(Request $request, string $id, string $itemId, \App\Services\AuditeeEvidenceService $evidence)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 2, 403);
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'attachmentId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'requestId' => 'required|uuid',
        ]);
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless(in_array($audit->status, ['draft', 'ready', 'returned'], true), 409, 'Submitted audit results are read-only.');
        $items = $audit->items ?? [];
        $index = collect($items)->search(fn ($item) => (string) ($item['id'] ?? '') === $itemId);
        abort_unless($index !== false, 404);

        $attachment = collect($evidence->itemAttachments($request->user(), $audit, $itemId, $data['requestId'])['files'])
            ->firstWhere('id', strtolower($data['attachmentId']));
        abort_unless($attachment && $attachment['available'], 404, 'This uploaded file is no longer available to review.');
        $reviews = collect($items[$index]['auditeeEvidenceReviews'] ?? []);
        $existing = $reviews->first(fn ($review) => (string) ($review['attachmentId'] ?? '') === (string) $attachment['id']
            && (string) ($review['reviewerId'] ?? '') === (string) $request->user()->getKey());
        if ($existing) {
            return response()->json(['message' => 'This attachment is already marked reviewed.', 'added' => false,
                'version' => (int) $audit->version])->header('Cache-Control', 'private, no-store');
        }
        abort_unless((int) $data['version'] === (int) $audit->version, 409, 'The audit changed. Reload before marking this file reviewed.');

        $now = now()->utc();
        $review = ['attachmentId' => $attachment['id'], 'requestId' => $attachment['requestId'],
            'reviewerId' => (string) $request->user()->getKey(), 'reviewedAt' => $now->toIso8601String()];
        $items[$index]['auditeeEvidenceReviews'] = $reviews->push($review)->values()->all();
        $history = $audit->history ?? [];
        $history[] = ['action' => 'evidence_reviewed', 'actor' => (string) $request->user()->getKey(),
            'itemId' => $itemId, 'attachmentId' => $attachment['id'], 'at' => $now->toIso8601String()];
        $updated = $this->query($request)->where('_id', $audit->getKey())->where('version', (int) $audit->version)
            ->where('status', $audit->status)->update([
                'items' => $items, 'history' => $history, 'version' => (int) $audit->version + 1,
            ]);
        abort_unless($updated === 1, 409, 'The audit changed. Reload and try again.');
        $this->logs->record($request, 'Reviewed auditee evidence attachment', 'audit', $audit->getKey());

        return response()->json(['message' => 'Attachment marked reviewed.', 'added' => true,
            'version' => (int) $audit->version + 1, 'reviewedAt' => $review['reviewedAt']])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $id)
    {
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        $request->validate(['version' => 'required|integer', 'action' => 'required|in:add,edit,remove,move,ready,evaluate,evidence,interview,submit,accept,return']);
        $action = $request->input('action');
        if ($action === 'accept' && $audit->status === 'accepted' && (int) $request->user()->roleId === 1) {
            $submission = app(AuditResultWorkflow::class)->current($audit);
            abort_unless($submission, 409, 'The accepted result version is unavailable.');
            $cars = app(AcceptedAuditCarService::class);
            $cars->prepareStorage();
            DB::connection('mongodb')->transaction(fn () => $cars->accept($audit, $submission, $request->user()));
            return $request->expectsJson()
                ? response()->json(['message' => 'Audit acceptance is already recorded.', 'status' => 'accepted'])
                : back()->with('status', 'Audit acceptance is already recorded.');
        }
        abort_unless((int) $request->input('version') === (int) $audit->version, 409, 'This audit changed. Refresh before saving again.');
        $review = in_array($action, ['accept', 'return'], true);
        abort_unless($review ? (int) $request->user()->roleId === 1 && $audit->status === 'submitted'
            : (int) $request->user()->roleId === 2 && in_array($audit->status, ['draft', 'ready', 'returned'], true), 403);
        $items = $audit->items ?? [];
        $changes = [];
        $recipient = null;
        $evaluation = null;
        $shareChanged = false;
        if (in_array($action, ['edit', 'remove', 'move', 'evaluate', 'evidence'], true)) {
            $request->validate(['item' => 'required|integer|min:0']);
            $index = (int) $request->input('item');
            abort_unless(isset($items[$index]), 404);
        }
        if (in_array($action, ['add', 'edit', 'remove', 'move'], true)) {
            if (in_array($action, ['edit', 'remove'], true)) {
                abort_if(collect($audit->evidenceRequests ?? [])->contains('itemId', $items[$index]['id']), 403, 'A requested check item must be retained.');
            }
            if ($action === 'remove') {
                abort_if(isset($items[$index]['sharedEvaluation']), 403, 'A checklist item with a shared evaluation must be retained.');
            }
            abort_unless($action === 'add' || $audit->status === 'draft', 403, 'Prepared questions are retained.');
            if ($action === 'add') {
                $data = $request->validate(['question' => 'required|string|max:2000', 'criteria' => 'nullable|string|max:1000', 'reference' => 'nullable|string|max:1000',
                    'expectedEvidence' => 'nullable|string|max:3000', 'referenceRevisionIds' => 'nullable|array|max:30',
                    'referenceRevisionIds.*' => 'string|regex:/^[a-f0-9]{24}$/i']);
                $data['referenceRevisionIds'] = AuditChecklist::exactRevisionIds($data['referenceRevisionIds'] ?? [], $audit);
                $data['criteria'] = $data['criteria'] ?? $data['reference'] ?? null;
                $data['reference'] = $data['criteria'];
                abort_if(count($items) >= 200, 422, 'Maximum 200 items per audit.');
                $items[] = $data + ['id' => (string) \Illuminate\Support\Str::uuid(), 'result' => null, 'remarks' => '', 'evidence' => []];
            } elseif ($action === 'edit') {
                $data = $request->validate(['question' => 'required|string|max:2000', 'criteria' => 'nullable|string|max:1000', 'reference' => 'nullable|string|max:1000',
                    'expectedEvidence' => 'nullable|string|max:3000', 'referenceRevisionIds' => 'nullable|array|max:30',
                    'referenceRevisionIds.*' => 'string|regex:/^[a-f0-9]{24}$/i']);
                $data['referenceRevisionIds'] = AuditChecklist::exactRevisionIds($data['referenceRevisionIds'] ?? ($items[$index]['referenceRevisionIds'] ?? []), $audit);
                $data['criteria'] = $data['criteria'] ?? $data['reference'] ?? $items[$index]['criteria'] ?? $items[$index]['reference'] ?? null;
                $data['reference'] = $data['criteria'];
                $items[$index] = array_replace($items[$index], $data);
            } elseif ($action === 'remove') {
                array_splice($items, $index, 1);
            } else {
                $direction = $request->validate(['direction' => 'nullable|in:up,down'])['direction'] ?? 'up';
                $target = $direction === 'down' ? $index + 1 : $index - 1;
                if (isset($items[$target])) { [$items[$target], $items[$index]] = [$items[$index], $items[$target]]; }
            }
            if ($audit->status === 'draft') {
                $changes['preparationStatus'] = 'preparing';
            }
        } elseif ($action === 'ready') {
            abort_unless($audit->status === 'draft', 422);
            AuditChecklist::validatePreparation($items, AuditChecklist::pinnedRevisionIds($audit));
            $changes['status'] = 'ready'; $changes['preparationStatus'] = 'ready';
        } elseif ($action === 'evaluate') {
            if (!AuditChecklist::hasEvidenceReview($items[$index], $audit->evidenceRequests ?? [], (string) $request->user()->getKey())) {
                throw ValidationException::withMessages(['evidence' => 'Review the linked auditee files or the latest reviewed evidence response before choosing N/C/O.']);
            }
            $data = $request->validate(['result' => 'required|in:N,C,O', 'remarks' => 'required|string|max:5000', 'finding' => 'nullable|string|max:5000']);
            if ($data['result'] === 'N' && trim((string) ($data['finding'] ?? '')) === '') {
                throw ValidationException::withMessages(['finding' => 'Describe the nonconformity before saving this evaluation.']);
            }
            $previous = $items[$index]['sharedEvaluation'] ?? [];
            $data['finding'] = $data['result'] === 'C' ? null : ($data['finding'] ?? null);
            $sharing = $request->validate(['shareEvaluation' => 'sometimes|accepted',
                'evaluationAuditeeId' => ['required_with:shareEvaluation', 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/i']]);
            $service = app(AuditEvaluationShare::class);
            if (isset($sharing['shareEvaluation'])) {
                $recipient = $service->recipient($audit, $items[$index], $sharing['evaluationAuditeeId']);
            }
            if ($data['result'] === 'N' && $request->is('api/v1/auditor/*')) {
                abort_unless($audit->reviewerId && $recipient, 422, 'A reviewer and responsible auditee are required for the CAR.');
            }
            if ($data['result'] === 'N' && ($recipient || $request->has('carPart1'))) {
                $part1 = $request->validate([
                    'carPart1' => 'required|array:auditDate,scope,criterion,evidence,proposedClassification',
                    'carPart1.auditDate' => 'required|date_format:Y-m-d',
                    'carPart1.scope' => 'required|string|max:5000',
                    'carPart1.criterion' => 'required|string|max:2000',
                    'carPart1.evidence' => 'required|string|max:5000',
                    'carPart1.proposedClassification' => 'required_with:shareEvaluation|nullable|in:minor,major',
                ])['carPart1'];
                if ($request->is('api/v1/auditor/*') || !empty($previous['carPart1']['auditorReleaseRequired'])) { $part1['auditorReleaseRequired'] = true; }
                $data['carPart1'] = $part1 + [
                    'auditorName' => (string) $request->user()->fullName,
                    'auditeeName' => $recipient?->fullName,
                ];
            }
            $items[$index] = array_replace($items[$index], $data, ['evaluatedBy' => (string) $request->user()->getKey(), 'evaluatedAt' => now()->utc()->toIso8601String()]);
            if ($data['result'] !== 'N') {
                unset($items[$index]['carPart1']);
            }
            if (($previous['result'] ?? null) === 'N' || $data['result'] === 'N') {
                $sourceKey = hash('sha256', (string) $audit->getKey().'|'.$items[$index]['id']);
                $car = \App\Models\ComplianceCheck::where('sourceResultItemKey', $sourceKey)
                    ->where('workflowVersion', '>=', \App\Services\CorrectiveActionWorkflow::PART1_GATE_VERSION)->first();
                abort_if($car && $data['result'] !== 'N' && !in_array($car->correctiveStatus,
                    ['closure_recommended', 'atl_endorsed', 'pending_official_closure', 'officially_closed'], true), 409,
                    'The CAR must reach passing verification before the evaluation outcome can change.');
            }
            if ($recipient) {
                $item = $items[$index];
                $items[$index]['sharedEvaluation'] = $service->snapshot($audit, $item, $recipient);
                $evaluation = $items[$index];
                $shareChanged = $evaluation['sharedEvaluation'] !== $previous;
            }
        } elseif ($action === 'evidence') {
            $data = $request->validate(['method' => 'required|in:digital,physical-original,restricted,interview-process', 'reference' => 'nullable|string|max:500', 'notes' => 'required|string|max:5000', 'signature' => 'required_if:method,physical-original|nullable|in:verified,missing-incomplete,not-verified,not-required',
                'documentRevisionId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
                'referenceRevisionIds' => 'nullable|array|max:30', 'referenceRevisionIds.*' => 'string|regex:/^[a-f0-9]{24}$/i']);
            $data['referenceRevisionIds'] = AuditChecklist::exactRevisionIds($data['referenceRevisionIds'] ?? ($items[$index]['referenceRevisionIds'] ?? []), $audit);
            if ($data['method'] !== 'physical-original') { unset($data['signature']); }
            if ($data['method'] === 'digital' && (!empty($audit->publicationKey) || !empty($data['documentRevisionId']))) {
                if (empty($data['documentRevisionId'])) {
                    throw ValidationException::withMessages(['documentRevisionId' => 'Select the exact permitted document revision reviewed.']);
                }
                $revisionId = MongoId::parse($data['documentRevisionId']);
                $document = app(\App\Services\QmsArchiveAccess::class)->documents($request->user())
                    ->where('_id', $revisionId)->whereIn('recordType', ['file', 'digital-reference'])->first();
                // Older uploads have no recordType. Only accept files the auditor can still open in this workspace.
                if (!$document) {
                    $document = $this->workspaceFiles($request->user(), $audit)
                        ->where('_id', $revisionId)->whereNull('recordType')->first();
                }
                abort_unless($document, 404, 'This document is no longer available for review. Refresh the evidence list.');
                abort_unless((string) $document->departmentId === (string) $audit->departmentId
                    || in_array((string) $audit->getKey(), array_map('strval', $document->sharedAuditIds ?? []), true), 403,
                    'The selected revision is not authorized for this audit assignment.');
                $identity = app(\App\Services\QmsDocumentIdentity::class);
                $data['archiveId'] = (string) $document->getKey();
                $data['documentCanonicalId'] = $identity->documentId($document);
                $data['documentRevisionId'] = $identity->revisionId($document);
                $data['documentRevisionNumber'] = $document->versionNumber;
            } else { unset($data['documentRevisionId']); }
            $items[$index]['evidence'][] = $data + ['reviewedBy' => (string) $request->user()->getKey(), 'reviewedAt' => now()->utc()->toIso8601String()];
        } elseif ($action === 'interview') {
            $data = $request->validate(['auditeeId' => 'required|string', 'process' => 'required|string|max:500', 'topics' => 'required|string|max:3000', 'responses' => 'required|string|max:5000', 'notes' => 'nullable|string|max:5000']);
            $person = User::where('_id', MongoId::parse($data['auditeeId']))->where('departmentId', MongoId::parse((string) $audit->departmentId))->where('roleId', 3)->where('isActive', true)->firstOrFail();
            $changes['interviews'] = array_merge($audit->interviews ?? [], [$data + ['auditeeName' => $person->fullName, 'author' => (string) $request->user()->getKey(), 'at' => now()->utc()->toIso8601String()]]);
        } elseif ($action === 'submit') {
            if ($this->hasPendingCar($audit)) {
                throw ValidationException::withMessages(['car' => 'Close all pending CARs for this audit before submitting for review.']);
            }
            AuditChecklist::validateSubmission($items, $audit->evidenceRequests ?? [], (string) $request->user()->getKey());
            $changes['status'] = 'submitted';
            $submission = app(AuditResultWorkflow::class)->snapshot($audit, $request->user());
            $changes['resultSubmissions'] = array_merge($audit->resultSubmissions ?? [], [$submission]);
            $changes['currentSubmissionId'] = $submission['id'];
            $changes['submittedResultHash'] = $submission['hash'];
        } elseif ($review) {
            $request->validate(['reviewNotes' => $action === 'return'
                ? ['required', 'string', 'min:10', 'max:5000', 'regex:/\p{L}.*\p{L}/u'] : 'nullable|string|max:5000']);
            $changes['status'] = $action === 'accept' ? 'accepted' : 'returned';
            $submission = app(AuditResultWorkflow::class)->current($audit);
            abort_unless($submission, 409, 'The submitted result version is unavailable. Return to the review queue and reload.');
            $changes['reviewHistory'] = array_merge($audit->reviewHistory ?? [], [[
                'submissionId' => $submission['id'], 'submissionHash' => $submission['hash'],
                'decision' => $action === 'accept' ? 'accepted_for_deliberation' : 'returned_for_correction',
                'remarks' => $request->input('reviewNotes'), 'reviewedBy' => (string) $request->user()->getKey(),
                'reviewedAt' => now()->utc()->toIso8601String(),
            ]]);
        }
        $history = $audit->history ?? [];
        $history[] = ['action' => $action, 'actor' => (string) $request->user()->getKey(), 'at' => now()->utc()->toIso8601String(),
            'notes' => $request->input('reviewNotes'), 'previousItems' => $audit->items ?? [], 'previousStatus' => $audit->status];
        $acceptedSubmission = $action === 'accept' ? $submission : null;
        $cars = app(AcceptedAuditCarService::class);
        $openCar = $shareChanged && $evaluation['result'] === 'N';
        $persist = function () use ($request, $audit, $changes, $items, $history, $acceptedSubmission, $cars, $openCar, $shareChanged, $evaluation, $recipient) {
            $updated = $this->query($request)->where('_id', $audit->getKey())->where('version', (int) $audit->version)->where('status', $audit->status)
                ->update($changes + ['items' => $items, 'history' => $history, 'version' => (int) $audit->version + 1]);
            abort_unless($updated === 1, 409, 'This audit changed. Refresh before saving again.');
            if ($acceptedSubmission) {
                $cars->accept($audit, $acceptedSubmission, $request->user());
            }
            if ($shareChanged) {
                $car = $openCar ? $cars->draftFromEvaluation($audit, $items, $evaluation, $recipient, $request->user()) : null;
                if ($car?->correctiveStatus === 'proposed') {
                    if ($audit->reviewerId) {
                        app(NotificationDispatchService::class)->persist($audit->reviewerId,
                            'car:'.$car->getKey().':part1:'.$car->recordVersion, 'car_part1_pending', 'CAR Part 1 awaiting approval',
                            $audit->auditCode.' has a nonconformity ready for Part 1 review.', $request->user()->getKey(),
                            $car->getKey(), '/admin/compliance-records?monitor=1&car='.$car->getKey().'#car-history');
                    }
                    return;
                }
                app(NotificationDispatchService::class)->persist(
                    $recipient->getKey(), 'audit:'.$audit->getKey().':evaluation:'.$evaluation['id'].':'.$evaluation['sharedEvaluation']['version'],
                    'audit_evaluation_shared',
                    $car ? 'Audit nonconformity shared' : 'Audit evaluation shared',
                    $car ? $audit->auditCode.' has a nonconformity recorded in '.$car->checkCode.'.'
                        : $audit->auditCode.' has an evaluation in My Audit Results.',
                    $request->user()->getKey(), $car?->getKey(),
                    $car ? '/auditee/finding-details/'.$car->getKey() : '/auditee/my-findings',
                );
            }
        };
        if ($action === 'accept' || $openCar) {
            $cars->prepareStorage();
        }
        if ($action === 'accept' || $shareChanged) {
            DB::connection('mongodb')->transaction($persist);
        } else {
            $persist();
        }
        $this->logs->record($request, 'Audit '.$action, 'audit', $audit->getKey());
        if ($action === 'submit' || $review) {
            app(NotificationDispatchService::class)->persist(
                $action === 'submit' ? $audit->reviewerId : $audit->auditorId,
                'audit:'.$audit->getKey().':version:'.((int) $audit->version + 1),
                $action === 'submit' ? 'audit_submitted' : ($action === 'accept' ? 'audit_accepted' : 'audit_returned'),
                $audit->auditCode.' '.\App\Support\AuditStatus::label($changes['status']),
                ($action === 'submit' ? 'Checklist and audit results submitted. ' : '').'Open Audits to review '.$audit->auditCode.'. '.$request->input('reviewNotes', ''),
                $request->user()->getKey());
        }
        $message = match (true) {
            $review => 'Audit review recorded.',
            $recipient !== null && $evaluation['result'] === 'N' => 'Nonconformity saved. New CARs await ATL approval before release.',
            $recipient !== null => 'Evaluation saved in My Audit Results.',
            default => 'Audit saved.',
        };
        if ($request->expectsJson()) { return response()->json(['message' => $message, 'status' => $changes['status'] ?? $audit->status]); }
        return back()->with('status', $review ? 'Audit saved.' : $message);
    }

    public function deliberate(Request $request, string $id, AuditDeliberationService $workflow)
    {
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        $data = $request->validate([
            'version' => 'required|integer|min:1',
            'submissionId' => 'required|uuid',
            'summary' => 'required|string|min:10|max:10000',
            'status' => 'required|in:draft,ready_for_external_authorization',
            'decisions' => 'nullable|array|max:200',
            'decisions.*.itemId' => 'required|string|max:100',
            'decisions.*.decision' => 'required|in:confirmed,clarification_required,excluded',
            'decisions.*.consensusWording' => 'nullable|string|max:5000',
            'decisions.*.rationale' => 'nullable|string|max:5000',
        ]);
        abort_unless((int) $data['version'] === (int) $audit->version, 409, 'The audit changed. Reload before saving deliberation.');
        $workflow->save($request->user(), $audit, $data, $request);

        return $request->expectsJson()
            ? response()->json(['message' => 'Confidential deliberation draft saved. Official issuance remains unavailable.'])
            : back()->with('status', 'Confidential deliberation draft saved.');
    }

    public function prepareCar(Request $request, string $id, AuditDeliberationService $workflow)
    {
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'submissionId' => 'required|uuid',
            'itemId' => 'required|string|max:100', 'auditeeId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
        ]);
        abort_unless((int) $data['version'] === (int) $audit->version, 409, 'The audit changed. Reload before preparing a CAR.');
        $car = $workflow->prepareCar($request->user(), $audit, $data, $request);

        return $request->expectsJson()
            ? response()->json(['message' => 'CAR created or linked to the accepted finding.', 'id' => (string) $car->getKey(), 'status' => $car->correctiveStatus])
            : back()->with('status', 'CAR created or linked to the accepted finding.');
    }

    public function draftReport(Request $request, string $id)
    {
        $audit = $this->query($request)->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless($request->user()->isActive && in_array((int) $request->user()->roleId, [1, 2], true)
            && $audit->status === 'accepted', 403);
        $submission = app(AuditResultWorkflow::class)->current($audit);
        abort_unless($submission, 409, 'No accepted result version is available for this report draft.');

        return response()->view('admin.audit-report-draft', compact('audit', 'submission'))
            ->header('Cache-Control', 'private, no-store');
    }
}
