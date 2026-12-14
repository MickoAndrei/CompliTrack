<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, Audit, ComplianceCheck, User};
use App\Services\{AuditChecklist, AuditEvaluationShare, AuditeeEvidenceService, CorrectiveActionWorkflow, DashboardAuditFilter, NotificationDispatchService, OrganizationScope, QmsArchiveAccess, QmsDocumentIdentity, RoleScopeService};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuditeeController extends Controller
{
    public function __construct(private AuditeeEvidenceService $evidence, private RoleScopeService $scopes) {}

    public function dashboard(Request $request)
    {
        abort_unless($request->user()->isActive, 403);
        $request->validate(['cycle' => DashboardAuditFilter::RULE]);
        $checks = $this->scopes->checks($request->user())->orderBy('createdAt', 'desc')->get();
        $audits = $this->evidence->addressedAudits($request->user())->get()
            ->merge(app(AuditEvaluationShare::class)->auditsFor($request->user()));
        $unitIds = app(OrganizationScope::class)->values([$request->user()->departmentId]);
        $publishedUnitCycles = Audit::whereIn('departmentId', $unitIds)
            ->whereNotNull('publicationAssignmentKey')->whereNotIn('status', ['cancelled', 'revoked'])
            ->get(['departmentId', 'cycle', 'iqaNumber', 'scheduleStart', 'schedule']);
        $publishedPlans = ArchiveDocument::where('auditPlan.status', 'published')->where('assignmentAuthorization.status', 'published')
            ->whereNull('deletedAt')->whereIn('assignmentAuthorization.unitIds', $unitIds)
            ->get(['assignmentAuthorization.cycle', 'assignmentAuthorization.iqaNumber', 'assignmentAuthorization.scheduleStart']);
        ['audits' => $audits, 'checks' => $checks, 'filter' => $auditFilter] = app(DashboardAuditFilter::class)
            ->apply($audits, $checks, $request->query('cycle', 'latest'), $publishedUnitCycles, $publishedPlans);
        $requests = $audits->flatMap(fn ($audit) => collect($audit->evidenceRequests ?? [])->filter(fn ($entry) => $entry['auditeeId'] === (string) $request->user()->getKey())
                ->map(fn ($entry) => ['auditCode' => $audit->auditCode, 'auditTitle' => $audit->title, 'auditStatus' => $audit->status, 'department' => $audit->departmentName, 'auditorId' => (string) $audit->auditorId] + $entry));
        $notifications = $this->scopes->notifications($request->user());
        if ($auditFilter['selected'] !== 'all') {
            $requestIds = $requests->pluck('id')->filter()->unique();
            $checkIds = app(OrganizationScope::class)->values($checks->modelKeys());
            $notifications->where(function ($query) use ($requestIds, $checkIds) {
                $query->whereIn('relatedCheckId', $checkIds)
                    ->orWhereIn('destination', $requestIds->map(fn ($id) => '/auditee/evidence-requests#request-'.$id)->all());
                foreach ($requestIds as $id) {
                    $query->orWhere('dedupeKey', 'regex', '/^published:'.preg_quote((string) $id, '/').'(?:$|:)/');
                }
            });
        }
        $notifications = $notifications->orderBy('createdAt', 'desc')->limit(4)->get();
        $published = $this->visibleResults($request->user(), $audits);
        $oversight = app(\App\Services\QmsOversightService::class)->summary($request->user());
        if ($request->is('api/*')) {
            $summary = \App\Support\AuditeeDashboard::summary($checks, $published, $requests, $notifications);
            $auditorIds = $summary['pendingRequests']->pluck('auditorId')->filter()->unique()->values()->all();
            $auditorNames = $auditorIds ? User::whereIn('_id', $auditorIds)->get(['fullName'])
                ->mapWithKeys(fn ($user) => [(string) $user->getKey() => $user->fullName])->all() : [];
            return response()->json([
                'auditFilter' => $auditFilter,
                'data' => \App\Support\AuditeeDashboard::mobile($summary, $auditorNames),
                'oversight' => $oversight,
            ]);
        }
        return view('auditee.dashboard', compact('checks', 'requests', 'notifications', 'published', 'oversight', 'auditFilter'));
    }

    public function requests(Request $request)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 3, 403);
        $request->validate(['search' => 'nullable|string|max:120',
            'auditStatus' => 'nullable|in:draft,ready,returned,submitted,accepted',
            'requestStatus' => 'nullable|in:requested,response_submitted,reviewed,needs_information,under_review',
            'requestId' => 'nullable|uuid', 'auditId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'page' => 'nullable|integer|min:1']);
        if (!$request->is('api/*') && $request->ajax() && $request->filled('requestId')) {
            return view('auditee.evidence-request-detail', $this->evidence->requestDetail($request->user(), $request->query('requestId'), $request->query('auditId')));
        }
        $audits = $this->evidence->addressedAudits($request->user())->orderBy('updatedAt', 'desc')
            ->get(['auditCode', 'title', 'departmentName', 'auditorId', 'status', 'evidenceRequests']);
        $auditors = User::whereIn('_id', $audits->pluck('auditorId')->filter()->unique()->values()->all())->get(['fullName'])->keyBy(fn ($user) => (string) $user->getKey());
        $records = $audits->flatMap(fn ($audit) => collect($audit->evidenceRequests ?? [])
            ->filter(fn ($entry) => $entry['auditeeId'] === (string) $request->user()->getKey())
            ->map(fn ($entry) => $this->evidence->requestCard($audit, $entry, $auditors->get((string) $audit->auditorId)?->fullName)))->values();
        if ($request->is('api/*') && $request->filled('requestId')) {
            $records = $records->where('id', $request->query('requestId'))->where('auditId', $request->query('auditId'))->values();
        }
        $summary = ['active' => $records->where('status', '!=', 'reviewed')->count(),
            'awaiting' => $records->whereIn('status', ['requested', 'needs_information'])->count(),
            'submitted' => $records->where('status', 'response_submitted')->count(),
            'completed' => $records->where('status', 'reviewed')->count()];
        $filtered = $records->filter(function ($record) use ($request) {
            if ($request->filled('auditStatus') && $record['auditStatus'] !== $request->query('auditStatus')) { return false; }
            $status = $request->query('requestStatus');
            if ($status === 'requested' && !in_array($record['status'], ['requested', 'needs_information'], true)) { return false; }
            if ($status === 'under_review' && !($record['status'] === 'response_submitted'
                && in_array($record['auditStatus'], ['submitted', 'accepted'], true))) { return false; }
            if ($status && !in_array($status, ['requested', 'under_review'], true) && $record['status'] !== $status) { return false; }
            return !$request->filled('search') || str_contains(mb_strtolower(implode(' ', [$record['title'], $record['description'], $record['auditCode'], $record['auditTitle'], $record['department'], $record['auditor']])), mb_strtolower(trim($request->query('search'))));
        })->values();
        $perPage = min(max($request->integer('perPage', 4), 1), 100);
        $requests = new \Illuminate\Pagination\LengthAwarePaginator($filtered->forPage($request->integer('page', 1), $perPage)->values(), $filtered->count(), $perPage,
            $request->integer('page', 1), ['path' => $request->url(), 'query' => $request->except(['page', 'auditId', 'requestId'])]);
        if ($request->is('api/*')) {
            return response()->json($requests->toArray() + ['summary' => $summary])->header('Cache-Control', 'private, no-store');
        }
        return view('auditee.evidence-requests', compact('requests', 'summary'));
    }

    public function requestDetails(Request $request, string $id, string $requestId)
    {
        $detail = $this->evidence->requestDetail($request->user(), $requestId, $id);
        $entry = $detail['entry'];
        $entry['history'] = collect($entry['history'] ?? [])->map(fn ($event) => [
            'label' => \App\Support\EvidenceRequestStatus::label($event['status'] ?? '', $detail['record']['auditStatus']),
            'date' => \App\Support\PortalDate::format($event['at'] ?? null),
        ])->values();
        $entry['responses'] = collect($entry['responses'])->map(function ($response) {
            $response['date'] = \App\Support\PortalDate::format($response['at'] ?? null);
            if (isset($response['review'])) {
                $response['review']['date'] = \App\Support\PortalDate::format($response['review']['at'] ?? null);
            }
            return $response;
        })->values();
        $detail['entry'] = $entry;
        if ($detail['record']['canRespond']) {
            $detail['submissionKey'] = (string) Str::uuid();
        } else {
            unset($detail['eligibleDocuments'], $detail['entry']['draft']);
        }
        return response()->json($detail)->header('Cache-Control', 'private, no-store');
    }

    public function createRequest(Request $request, string $id)
    {
        abort_unless((int) $request->user()->roleId === 2, 403);
        $audit = $this->evidence->audit($request->user(), $id);
        $this->evidence->ensureCurrentVersion($audit, $request);
        $data = $request->validate(['itemId' => 'required|uuid', 'auditeeId' => 'required|string',
            'title' => 'nullable|string|max:200', 'description' => 'required|string|max:2000',
            'dueDate' => 'nullable|date', 'allowUpload' => 'sometimes|boolean',
            'referenceStandard' => 'nullable|string|max:500']);
        $item = collect($audit->items ?? [])->firstWhere('id', $data['itemId']);
        abort_unless($item, 404);
        $referenceRevisionIds = AuditChecklist::exactRevisionIds($item['referenceRevisionIds'] ?? [], $audit);
        if (AuditChecklist::pinnedRevisionIds($audit) && !$referenceRevisionIds) {
            throw ValidationException::withMessages(['itemId' => 'Link the check item to at least one exact pinned reference revision before requesting evidence.']);
        }
        $person = User::where('_id', MongoId::parse($data['auditeeId']))->where('roleId', 3)->where('isActive', true)->firstOrFail();
        abort_unless((string) $person->departmentId === (string) $audit->departmentId, 403);
        $requests = $audit->evidenceRequests ?? [];
        foreach ($requests as $existing) {
            if ($existing['auditeeId'] === $data['auditeeId'] && $existing['itemId'] === $data['itemId'] && $existing['status'] !== 'reviewed') {
                throw ValidationException::withMessages(['request' => 'An active request already exists for this item and auditee.']);
            }
        }
        $standard = $data['referenceStandard']
            ?? $item['referenceStandard']
            ?? $item['criteria']
            ?? $item['reference']
            ?? 'ISO9001-9.2';
        if (!in_array($standard, ['ARTA-3days', 'ARTA-7days', 'ARTA-20days', 'ISO9001-9.2'], true)) {
            $standard = 'ISO9001-9.2';
        }
        $data['referenceStandard'] = $standard;
        $key = (string) Str::uuid();
        $at = now()->utc()->toIso8601String();
        $requests[] = $data + ['id' => $key, 'status' => 'requested', 'createdAt' => $at,
            'criteria' => $item['criteria'] ?? $item['reference'] ?? null,
            'referenceRevisionIds' => $referenceRevisionIds, 'responses' => [],
            'history' => [['status' => 'requested', 'actor' => (string) $request->user()->getKey(), 'at' => $at]],
            'allowUpload' => $request->boolean('allowUpload')];
        $this->evidence->save($audit, $request, ['evidenceRequests' => $requests]);
        app(NotificationDispatchService::class)->persist($person->getKey(), 'request:'.$key, 'evidence_requested', 'Evidence requested',
            $audit->auditCode.': '.$data['description'], $request->user()->getKey(), null,
            '/auditee/evidence-requests?'.http_build_query(['auditId' => (string) $audit->getKey(), 'requestId' => $key]));
        return $request->expectsJson() ? response()->json(['message' => 'Evidence request sent.']) : back()->with('status', 'Evidence request sent.');
    }

    public function respond(Request $request, string $id, string $requestId)
    {
        abort_unless((int) $request->user()->roleId === 3, 403);
        $audit = $this->evidence->audit($request->user(), $id);
        $requests = $audit->evidenceRequests;
        $index = $this->evidence->requestIndex($audit, $requestId, $request->user());
        $data = $request->validate(['submissionKey' => 'required|uuid', 'action' => 'required|in:draft,submit',
            'method' => 'required|in:digital-reference,physical-original,interview-process,file',
            'reference' => 'nullable|string|max:500', 'notes' => 'required|string|max:5000',
            'documentRevisionId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'availability' => 'required_if:method,physical-original|nullable|in:available,to-arrange']);
        foreach ($requests[$index]['responses'] as $response) {
            if ($response['submissionKey'] === $data['submissionKey']) {
                return $request->expectsJson() ? response()->json(['message' => 'Response already saved.']) : back()->with('status', 'Response already saved.');
            }
        }
        abort_unless(in_array($requests[$index]['status'], ['requested', 'needs_information'], true), 403);
        abort_if(count($requests[$index]['responses']) >= 100, 422, 'This request has reached its response limit.');
        $this->evidence->ensureCurrentVersion($audit, $request);
        unset($data['action']);
        if ($data['method'] !== 'physical-original') { unset($data['availability']); }
        if ($data['method'] === 'digital-reference' && !empty($audit->publicationKey)) {
            if (empty($data['documentRevisionId'])) {
                throw ValidationException::withMessages(['documentRevisionId' => 'Select the exact permitted document revision being presented.']);
            }
            $document = app(QmsArchiveAccess::class)->documents($request->user())
                ->where('_id', MongoId::parse($data['documentRevisionId']))
                ->whereIn('recordType', ['file', 'digital-reference'])->firstOrFail();
            abort_unless((string) $document->departmentId === (string) $audit->departmentId
                || in_array($id, array_map('strval', $document->sharedAuditIds ?? []), true), 403,
                'The selected revision is not authorized for this audit assignment.');
            $identity = app(QmsDocumentIdentity::class);
            $data['archiveId'] = (string) $document->getKey();
            $data['documentCanonicalId'] = $identity->documentId($document);
            $data['documentRevisionId'] = $identity->revisionId($document);
            $data['documentRevisionNumber'] = $document->versionNumber;
        } else {
            unset($data['documentRevisionId']);
        }
        if ($data['method'] === 'file') {
            abort_unless($requests[$index]['allowUpload'] ?? false, 403, 'File copying has not been authorized for this request.');
            $request->validate(['copyAuthorized' => 'required|accepted']);
            $reqStandard = $requests[$index]['referenceStandard'] ?? null;
            if (!in_array($reqStandard, ['ARTA-3days', 'ARTA-7days', 'ARTA-20days', 'ISO9001-9.2'], true)) {
                $reqStandard = 'ISO9001-9.2';
                $requests[$index]['referenceStandard'] = $reqStandard;
                $this->evidence->save($audit, $request, ['evidenceRequests' => $requests]);
                $audit = $audit->fresh();
                $requests = $audit->evidenceRequests;
            }
            if (!$request->hasFile('file') && !empty($requests[$index]['draft']['archiveId'])) {
                $archive = $this->scopes->archives($request->user())->where('_id', MongoId::parse($requests[$index]['draft']['archiveId']))
                    ->where('requestId', $requestId)->where('auditId', $id)->firstOrFail();
                $data['archiveId'] = (string) $archive->getKey();
            } else {
                $request->merge(['auditId' => $id, 'requestId' => $requestId, 'referenceStandard' => $reqStandard]);
                $uploaded = app(\App\Http\Controllers\Api\V1\ArchiveController::class)->upload($request)->getData(true);
                $data['archiveId'] = $uploaded['data']['_id'];
            }
            $document = ArchiveDocument::findOrFail(MongoId::parse($data['archiveId']));
            $identity = app(QmsDocumentIdentity::class);
            $data['documentCanonicalId'] = $identity->documentId($document);
            $data['documentRevisionId'] = $identity->revisionId($document);
            $data['documentRevisionNumber'] = $document->versionNumber;
        }
        $data += ['author' => (string) $request->user()->getKey(), 'at' => now()->utc()->toIso8601String()];
        if ($request->input('action') === 'draft') { $requests[$index]['draft'] = $data; }
        else {
            $requests[$index]['responses'][] = $data;
            unset($requests[$index]['draft']);
            $requests[$index]['status'] = 'response_submitted';
            $requests[$index]['history'][] = ['status' => 'response_submitted', 'actor' => (string) $request->user()->getKey(), 'at' => $data['at']];
        }
        $this->evidence->save($audit, $request, ['evidenceRequests' => $requests]);
        if ($request->input('action') === 'submit') {
            app(NotificationDispatchService::class)->persist($audit->auditorId, 'response:'.$data['submissionKey'], 'evidence_submitted',
                'Evidence response submitted', $audit->auditCode.' has a response ready for review.', $request->user()->getKey(), null, '/audits/'.$id.'#evidence-requests');
        }
        return $request->expectsJson() ? response()->json(['message' => $request->input('action') === 'draft' ? 'Draft saved. You can return to finish your response.' : 'Evidence submitted for auditor review.'])
            : back()->with('status', 'Evidence response saved.');
    }

    public function review(Request $request, string $id, string $requestId)
    {
        abort_unless((int) $request->user()->roleId === 2, 403);
        $audit = $this->evidence->audit($request->user(), $id);
        $requests = $audit->evidenceRequests;
        $index = $this->evidence->requestIndex($audit, $requestId, $request->user());
        abort_unless($requests[$index]['status'] === 'response_submitted', 403);
        $data = $request->validate(['decision' => 'required|in:reviewed,needs_information', 'feedback' => 'required|string|max:3000',
            'signature' => 'nullable|in:verified,missing-incomplete,not-verified,not-required']);
        $responses = $requests[$index]['responses']; $last = array_key_last($responses);
        $response = $responses[$last];
        if ($response['method'] === 'physical-original' && empty($data['signature'])) {
            throw ValidationException::withMessages(['signature' => 'Record the actual physical-signature review outcome.']);
        }
        $requests[$index]['status'] = $data['decision'];
        $reviewedAt = now()->utc()->toIso8601String();
        $requests[$index]['responses'][$last]['review'] = $data + ['author' => (string) $request->user()->getKey(), 'at' => $reviewedAt];
        $requests[$index]['history'][] = ['status' => $data['decision'], 'actor' => (string) $request->user()->getKey(), 'at' => $reviewedAt];
        $items = $audit->items;
        if ($data['decision'] === 'reviewed') {
            foreach ($items as &$item) {
                if ($item['id'] === $requests[$index]['itemId']) {
                    $item['evidence'][] = ['method' => $response['method'] === 'physical-original' ? 'physical-original' : ($response['method'] === 'interview-process' ? 'interview-process' : 'digital'),
                        'reference' => $response['reference'] ?? null, 'notes' => $data['feedback'], 'signature' => $response['method'] === 'physical-original' ? $data['signature'] : null,
                        'archiveId' => $response['archiveId'] ?? null, 'requestId' => $requestId,
                        'documentCanonicalId' => $response['documentCanonicalId'] ?? null,
                        'documentRevisionId' => $response['documentRevisionId'] ?? null,
                        'documentRevisionNumber' => $response['documentRevisionNumber'] ?? null,
                        'referenceRevisionIds' => $requests[$index]['referenceRevisionIds'] ?? [],
                        'reviewedBy' => (string) $request->user()->getKey(), 'reviewedAt' => $reviewedAt];
                }
            }
            unset($item);
        }
        $this->evidence->save($audit, $request, ['evidenceRequests' => $requests, 'items' => $items]);
        app(NotificationDispatchService::class)->persist($requests[$index]['auditeeId'], 'response-review:'.$response['submissionKey'],
            $data['decision'] === 'reviewed' ? 'evidence_reviewed' : 'evidence_needs_information',
            $data['decision'] === 'reviewed' ? 'Evidence response reviewed' : 'Additional evidence requested',
            $data['feedback'], $request->user()->getKey(), null,
            '/auditee/evidence-requests?'.http_build_query(['auditId' => (string) $audit->getKey(), 'requestId' => $requestId]));
        return $request->expectsJson() ? response()->json(['message' => 'Evidence review saved. N/C/O must be evaluated separately.']) : back()->with('status', 'Evidence review saved. N/C/O must be evaluated separately.');
    }

    public function publish(Request $request, string $id, string $requestId)
    {
        abort_unless((int) $request->user()->roleId === 2, 403);
        $audit = $this->evidence->audit($request->user(), $id);
        abort_unless($audit->status === 'accepted', 403, 'Only accepted results may be shared.');
        $requests = $audit->evidenceRequests;
        $index = $this->evidence->requestIndex($audit, $requestId, $request->user());
        $submission = app(\App\Services\AuditResultWorkflow::class)->current($audit);
        abort_unless($submission, 409, 'The accepted result version is unavailable. Reload before sharing.');
        $item = collect($submission['items'] ?? [])->firstWhere('id', $requests[$index]['itemId']);
        abort_unless($item && in_array($item['result'] ?? '', ['N','C','O'], true), 422);
        if (($requests[$index]['published']['submissionId'] ?? null) === ($submission['id'] ?? null)) {
            if (($item['result'] ?? null) === 'N') {
                $cars = app(\App\Services\AcceptedAuditCarService::class);
                $cars->prepareStorage();
                \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(fn () =>
                    $cars->share($audit, $submission, $item, $requests[$index], $request->user()));
            }
            return back()->with('status', 'This accepted result version is already shared.');
        }
        $data = $request->validate(['version' => 'required|integer', 'publicSummary' => 'required|string|max:3000',
            'publicQuestion' => 'nullable|string|max:2000', 'publicCriterion' => 'nullable|string|max:1000',
            'publicFinding' => 'nullable|string|max:5000']);
        $requests[$index]['published'] = array_filter([
            'result' => $item['result'], 'summary' => trim($data['publicSummary']),
            'question' => trim((string) ($data['publicQuestion'] ?? '')) ?: null,
            'criterion' => trim((string) ($data['publicCriterion'] ?? '')) ?: null,
            'finding' => $item['result'] === 'N' ? (trim((string) ($data['publicFinding'] ?? '')) ?: null) : null,
            'itemId' => $requests[$index]['itemId'], 'submissionId' => $submission['id'], 'submissionHash' => $submission['hash'],
            'author' => (string) $request->user()->getKey(), 'at' => now()->utc()->toIso8601String(),
            'version' => (int) $audit->version + 1,
        ], fn ($value) => $value !== null);
        $share = function () use ($audit, $data, $requests, $request, $index, $submission, $item) {
            $changed = Audit::where('_id', $audit->getKey())->where('version', (int) $data['version'])->where('status', 'accepted')
                ->update(['evidenceRequests' => $requests, 'version' => (int) $audit->version + 1]);
            abort_unless($changed === 1, 409, 'Refresh before sharing this result.');
            if (($item['result'] ?? null) === 'N') {
                return app(\App\Services\AcceptedAuditCarService::class)->share($audit, $submission, $item, $requests[$index], $request->user());
            }

            return null;
        };
        if (($item['result'] ?? null) === 'N') {
            $cars = app(\App\Services\AcceptedAuditCarService::class);
            $cars->prepareStorage();
            $car = \Illuminate\Support\Facades\DB::connection('mongodb')->transaction($share);
        } else {
            $car = $share();
        }
        app(\App\Services\AuditLogService::class)->record($request, 'Shared accepted audit result', 'audit', $audit->getKey());
        if ($car?->correctiveStatus === 'proposed') {
            return back()->with('status', 'Nonconformity saved for ATL review before release.');
        }
        app(NotificationDispatchService::class)->persist($requests[$index]['auditeeId'], 'published:'.$requestId.':'.$submission['id'], 'audit_result_shared',
            'Accepted audit result shared', $audit->auditCode.' has an authorized result for you.', $request->user()->getKey(), null, '/auditee/my-findings');
        return back()->with('status', 'Accepted result shared with the addressed auditee.');
    }

    private function visibleResults(User $actor, ?Collection $audits = null): Collection
    {
        $published = $this->published($actor, $audits?->where('status', 'accepted'))->keyBy('resultKey');
        foreach (app(AuditEvaluationShare::class)->resultsFor($actor, $audits) as $shared) {
            $accepted = $published->get($shared['resultKey']);
            $isNewer = isset($shared['version'], $accepted['version'])
                ? $shared['version'] > $accepted['version']
                : ($shared['at'] ?? '') > ($accepted['at'] ?? '');
            if (!$accepted || $isNewer) {
                // Keep linked evidence the accepted publication already authorized for this item.
                $published->put($shared['resultKey'], $accepted ? array_replace($shared,
                    array_intersect_key($accepted, array_flip(['evidenceFiles', 'responseFileCount', 'dpmReferences']))) : $shared);
            }
        }

        return $published->sortByDesc('at')->values();
    }

    private function published(User $actor, ?Collection $audits = null): Collection
    {
        $audits ??= $this->evidence->addressedAudits($actor)->where('status', 'accepted')->get();
        $rows = $audits->flatMap(function ($audit) use ($actor) {
            $submission = app(\App\Services\AuditResultWorkflow::class)->current($audit);
            if (!$submission || $audit->status !== 'accepted') { return collect(); }
            $submittedAt = $submission['submittedAt'] ?? null;
            $items = collect($submission['items'] ?? [])->values();
            $referenceRevisions = $submission['referenceRevisions'] ?? ($audit->referenceRevisions ?? []);
            $revisionIds = collect($referenceRevisions)->pluck('revisionId')->filter(fn ($revisionId) =>
                preg_match('/^[a-f0-9]{24}$/i', (string) $revisionId)
            )->map(fn ($revisionId) => MongoId::parse((string) $revisionId))->all();
            $documents = $revisionIds === [] ? collect() : ArchiveDocument::whereIn('_id', $revisionIds)
                ->get(['_id', 'title', 'documentReference', 'versionNumber', 'referenceKind'])
                ->keyBy(fn ($document) => (string) $document->getKey());
            $dpmReferences = collect($referenceRevisions)->map(function ($revision) use ($documents) {
                $document = $documents->get((string) ($revision['revisionId'] ?? ''));
                if (!$document || $document->referenceKind !== 'dpm') { return null; }
                return ['revisionId' => (string) $document->getKey(),
                    'title' => (string) ($document->title ?: 'Assigned DPM'),
                    'code' => (string) ($document->documentReference ?: 'Code not recorded'),
                    'revision' => $document->versionNumber ? 'R'.$document->versionNumber : 'Revision not recorded'];
            })->filter()->values();

            return collect($audit->evidenceRequests ?? [])->filter(function ($entry) use ($actor, $submission, $submittedAt, $items) {
                $publication = $entry['published'] ?? [];
                if (($entry['auditeeId'] ?? '') !== (string) $actor->getKey() || !in_array($publication['result'] ?? '', ['N', 'C', 'O'], true)) { return false; }
                $item = $items->firstWhere('id', (string) ($entry['itemId'] ?? ''));
                if (!$item || ($item['result'] ?? null) !== ($publication['result'] ?? null)) { return false; }
                if (!empty($publication['submissionId']) && (string) $publication['submissionId'] !== (string) ($submission['id'] ?? '')) { return false; }
                if (!empty($publication['submissionHash']) && !hash_equals((string) ($submission['hash'] ?? ''), (string) $publication['submissionHash'])) { return false; }
                // Older publication records were not bound to a submission. Hide them if a newer submission exists.
                if (empty($publication['submissionId']) && $submittedAt && !empty($publication['at']) && strcmp((string) $publication['at'], (string) $submittedAt) < 0) { return false; }
                return true;
            })->map(function ($entry) use ($audit, $submission, $items, $dpmReferences, $actor) {
                $publication = $entry['published'];
                $itemId = (string) ($entry['itemId'] ?? '');
                $item = $items->firstWhere('id', $itemId) ?? [];
                $itemIndex = $items->search(fn ($candidate) => (string) ($candidate['id'] ?? '') === $itemId);
                $itemRevisionIds = collect($item['referenceRevisionIds'] ?? [])->map('strval')->all();
                $relevantDpms = $dpmReferences
                    ->filter(fn ($reference) => in_array($reference['revisionId'], $itemRevisionIds, true))->values();
                $evidenceFiles = $this->evidence->sharedResponseFiles($actor, $audit, $entry);
                return [
                    'type' => 'workspace', 'auditId' => (string) $audit->getKey(), 'itemId' => $itemId,
                    'resultKey' => (string) $audit->getKey().':'.$itemId,
                    'auditCode' => (string) ($audit->auditCode ?? 'Audit'), 'department' => (string) ($audit->departmentName ?? 'Department not recorded'),
                    'requestId' => (string) ($entry['id'] ?? ''), 'result' => $publication['result'],
                    'itemNumber' => $itemIndex === false ? null : $itemIndex + 1,
                    'summary' => (string) ($publication['summary'] ?? ''),
                    'question' => trim((string) ($publication['question'] ?? '')),
                    'questionRecorded' => trim((string) ($item['question'] ?? '')) !== '',
                    'criterion' => trim((string) ($publication['criterion'] ?? '')),
                    'criterionRecorded' => trim((string) ($item['criteria'] ?? $item['reference'] ?? '')) !== '',
                    'finding' => trim((string) ($publication['finding'] ?? '')),
                    'findingRecorded' => trim((string) ($item['finding'] ?? '')) !== '',
                    'remarks' => trim((string) ($publication['summary'] ?? '')),
                    'dpmReferences' => $relevantDpms->all(),
                    'evidenceFiles' => $evidenceFiles,
                    'responseFileCount' => count($evidenceFiles),
                    'evidenceCount' => count($item['evidence'] ?? []) + count($item['auditeeEvidenceReviews'] ?? []),
                    'status' => 'accepted_shared', 'version' => $publication['version'] ?? null,
                    'submissionId' => (string) ($publication['submissionId'] ?? $submission['id'] ?? ''),
                    'at' => $publication['at'] ?? null,
                ];
            });
        });

        return app(AuditEvaluationShare::class)->releasedResults($actor, $rows)->groupBy('resultKey')
            ->map(fn ($versions) => $versions->sortByDesc('at')->first())
            ->sortByDesc('at')->values();
    }

    public function finding(Request $request, string $id)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 3, 403);
        $check = $this->scopes->checks($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        if (!$request->ajax()) {
            return redirect('/auditee/my-findings?detail='.urlencode((string) $check->getKey()));
        }
        $archives = $this->scopes->archives($request->user())->whereIn('_id', array_map(fn ($id) => MongoId::parse((string) $id), $check->linkedArchiveIds ?? []))->get();
        $downloadableArchiveIds = $archives->isEmpty() ? [] : app(QmsArchiveAccess::class)->documents($request->user(), true)
            ->whereIn('_id', $archives->modelKeys())->get(['_id'])->map(fn ($archive) => (string) $archive->getKey())->all();
        $auditorName = User::find($check->auditorId)?->fullName;
        $departmentName = \App\Models\Department::find($check->departmentId)?->departmentName;
        $actorIds = collect($check->statusHistory ?? [])->pluck('changedByUserId')
            ->merge(collect($check->evidenceResponses ?? [])->pluck('author'))->filter()
            ->map(fn ($id) => (string) $id)->unique()->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/i', $id));
        $roles = $actorIds->isEmpty() ? [] : User::whereIn('_id', $actorIds->map(fn ($id) => MongoId::parse($id))->values()->all())
            ->get(['roleId'])->mapWithKeys(fn ($actor) => [(string) $actor->getKey() => $actor->roleId])->all();
        $carTimeline = \App\Support\CarTimeline::forCheck($check, $roles);
        $reviewedChecklistEvidence = $this->evidence->reviewedResultEvidence($request->user(), $check);
        return view('auditee.result-detail-content', compact('check', 'archives', 'auditorName', 'departmentName', 'carTimeline', 'reviewedChecklistEvidence', 'downloadableArchiveIds'));
    }

    public function results(Request $request)
    {
        abort_unless($request->user()->isActive, 403);
        $request->validate(['search' => 'nullable|string|max:120', 'result' => 'nullable|in:compliant,non_compliant,observation',
            'actionable' => 'nullable|boolean', 'archived' => 'nullable|boolean',
            'sort' => 'nullable|in:recent,item_asc,item_desc,result_asc,result_desc,status_asc,status_desc']);
        try {
            $published = $this->visibleResults($request->user());
            $scope = $this->scopes->checks($request->user());
            $linkedChecks = collect();
            if ($published->isNotEmpty()) {
                $linkedQuery = clone $scope;
                $linkedQuery->where(function ($query) use ($published) {
                    foreach ($published as $entry) {
                        $auditId = $entry['auditId'];
                        $query->orWhere(function ($pair) use ($auditId, $entry) {
                            $pair->whereIn('sourceAuditId', [MongoId::parse($auditId), $auditId])
                                ->where('sourceItemId', $entry['itemId'])->where('result', 'non_compliant');
                        });
                    }
                });
                $linkedChecks = $linkedQuery->get(['_id', 'checkCode', 'sourceAuditId', 'sourceItemId', 'sourceSubmissionId', 'result', 'correctiveStatus']);
            }
            $linkedBySource = $linkedChecks->groupBy(fn ($check) => (string) $check->sourceAuditId.':'.(string) $check->sourceItemId);
            $published = $published->map(function ($entry) use ($linkedBySource) {
                $check = $linkedBySource->get($entry['resultKey'], collect())->first();
                $entry['carId'] = $check ? (string) $check->getKey() : null;
                $entry['carCode'] = $check?->checkCode;
                $entry['carStatus'] = $check?->correctiveStatus;
                return $entry;
            });
            $duplicateIds = $linkedChecks->map(fn ($check) => $check->getKey())->unique()->values();
            $summary = [
                'total' => $published->count() + max(0, (clone $scope)->count() - $duplicateIds->count()),
                'nonconformities' => $published->where('result', 'N')->count()
                    + max(0, (clone $scope)->where('result', 'non_compliant')->count() - $duplicateIds->count()),
                'openCars' => (clone $scope)->where('result', 'non_compliant')->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues([
                    'open', 'in_progress', 'awaiting_verification', 'returned_for_revision', 'closure_recommended', 'atl_endorsed', 'pending_official_closure',
                ]))->count(),
            ];
            $term = mb_strtolower(trim((string) $request->query('search', '')));
            $resultFilter = $request->query('result');
            $actionable = ['open', 'in_progress', 'returned_for_revision'];
            $closed = ['closed', 'officially_closed'];
            $matchesResult = fn ($result) => !$resultFilter || match ($resultFilter) {
                'compliant' => $result === 'C' || $result === 'compliant',
                'non_compliant' => $result === 'N' || $result === 'non_compliant',
                'observation' => $result === 'O', default => true,
            };
            $filteredPublished = $published->filter(fn ($entry) =>
                $matchesResult($entry['result'])
                && (!$term || str_contains(mb_strtolower(implode(' ', [$entry['auditCode'], $entry['carCode'], $entry['department'], $entry['summary'], $entry['question'], $entry['criterion'], $entry['finding'], $entry['remarks'], implode(' ', array_column($entry['dpmReferences'] ?? [], 'code'))])), $term))
                && (!$request->boolean('actionable') || in_array($entry['carStatus'], $actionable, true))
                && (!$request->boolean('archived') || in_array($entry['carStatus'], $closed, true)));
            $legacyQuery = clone $scope;
            if ($term) { $legacyQuery->where('checkCode', 'regex', '/'.preg_quote($term, '/').'/i'); }
            if ($resultFilter === 'compliant') { $legacyQuery->where('result', 'compliant'); }
            elseif ($resultFilter === 'non_compliant') { $legacyQuery->where('result', 'non_compliant'); }
            elseif ($resultFilter === 'observation') { $legacyQuery->whereRaw(['_id' => null]); }
            if ($request->boolean('actionable')) { $legacyQuery->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues($actionable)); }
            if ($request->boolean('archived')) { $legacyQuery->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues($closed)); }
            if ($duplicateIds->isNotEmpty()) { $legacyQuery->whereNotIn('_id', $duplicateIds->all()); }
            $legacyCount = (clone $legacyQuery)->count();
            $perPage = min(max($request->integer('perPage', 5), 1), 100);
            $page = max($request->integer('page', 1), 1);
            $workspaceCount = $filteredPublished->count();
            $total = $workspaceCount + $legacyCount;
            $page = min($page, max(1, (int) ceil($total / $perPage)));
            $offset = ($page - 1) * $perPage;
            $sort = $request->query('sort') ?? 'recent';
            if ($sort !== 'recent') {
                $items = $filteredPublished->map(fn ($entry) => ['type' => 'workspace', 'data' => $entry])
                    ->concat($legacyQuery->orderBy('createdAt', 'desc')->orderBy('_id', 'desc')->get()
                        ->map(fn ($check) => ['type' => 'legacy', 'data' => $check]));
                [$column, $direction] = explode('_', $sort);
                $items = $items->sortBy(fn ($row) => $this->resultSortValue($row, $column), SORT_NATURAL | SORT_FLAG_CASE, $direction === 'desc')
                    ->slice($offset, $perPage)->values();
            } else {
                $workspaceRows = $offset < $workspaceCount ? $filteredPublished->slice($offset, $perPage)->values() : collect();
                $legacyOffset = max(0, $offset - $workspaceCount);
                $remaining = $perPage - $workspaceRows->count();
                $legacyRows = $remaining > 0 && $legacyOffset < $legacyCount
                    ? (clone $legacyQuery)->orderBy('createdAt', 'desc')->skip($legacyOffset)->take($remaining)->get()
                    : collect();
                $items = $workspaceRows->map(fn ($entry) => ['type' => 'workspace', 'data' => $entry])
                    ->concat($legacyRows->map(fn ($check) => ['type' => 'legacy', 'data' => $check]))->values();
            }
            $resultRows = new \Illuminate\Pagination\LengthAwarePaginator(
                $items, $total, $perPage, $page,
                ['path' => $request->url(), 'query' => $request->except('page')]);
            if ($request->is('api/*')) {
                return response()->json([
                    'summary' => $summary,
                    'items' => $items->map([\App\Support\AuditeeResult::class, 'present'])->values(),
                    'total' => $total, 'page' => $page, 'pages' => $resultRows->lastPage(),
                ])->header('Cache-Control', 'private, no-store');
            }
            $checks = $resultRows;
            return response()->view('auditee.my-findings', compact('checks', 'resultRows', 'summary'))
                ->header('Cache-Control', 'private, no-store');
        } catch (\MongoDB\Driver\Exception\Exception $exception) {
            report($exception);
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Could not load audit results.'], 503);
            }
            return response()->view('auditee.my-findings', ['summary' => null,
                'checks' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 5),
                'resultRows' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 5), 'loadError' => true], 503)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    private function resultSortValue(array $row, string $column): string
    {
        $data = $row['data'];
        $workspace = $row['type'] === 'workspace';
        return match ($column) {
            'item' => $workspace ? $data['auditCode'].' '.($data['itemNumber'] ?? '') : $data->checkCode,
            'result' => match ($workspace ? $data['result'] : $data->result) {
                'C', 'compliant' => 'Compliant', 'N', 'non_compliant' => 'Non-Conformance', 'O' => 'Observation', default => 'Unknown',
            },
            'status' => ($workspace ? $data['carStatus'] : ($data->result === 'non_compliant' ? $data->correctiveStatus : null)) ?? 'none',
        };
    }

    public function archives(Request $request)
    {
        abort_unless($request->user()->isActive, 403);
        return view('auditee.archives');
    }

    public function correctiveResponse(Request $request, string $id)
    {
        abort_unless((int) $request->user()->roleId === 3 && $request->user()->isActive, 403);
        $check = $this->scopes->checks($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless((string) $check->departmentId === (string) $request->user()->departmentId, 403);
        $data = $request->validate(['submissionKey' => 'required|uuid', 'method' => 'required|in:digital-reference,physical-original,interview-process',
            'reference' => 'nullable|string|max:500', 'notes' => 'required|string|max:5000',
            'availability' => 'required_if:method,physical-original|nullable|in:available,to-arrange',
            'immediateCorrection' => 'sometimes|boolean']);
        $immediate = $request->boolean('immediateCorrection');
        abort_unless(CorrectiveActionWorkflow::acceptsEvidence($check, $immediate), 403,
            'Implementation evidence can be recorded after action plan approval.');
        unset($data['immediateCorrection']);
        if ($immediate) { $data['immediateCorrection'] = true; }
        if ($data['method'] !== 'physical-original') { unset($data['availability']); }
        $response = $data + ['author' => (string) $request->user()->getKey(), 'at' => now()->utc()->toIso8601String()];
        $result = $check->getConnection()->getMongoDB()->selectCollection($check->getTable())->updateOne(
            CorrectiveActionWorkflow::evidenceWriteFilter($check) + ['evidenceResponses.submissionKey' => ['$ne' => $data['submissionKey']]],
            ['$push' => ['evidenceResponses' => $response]]);
        if ($result->getModifiedCount()) {
            app(NotificationDispatchService::class)->persist($check->auditorId, 'corrective:'.$data['submissionKey'], 'evidence_submitted', 'Corrective evidence submitted',
                $check->checkCode.' has a reference/original available for review.', $request->user()->getKey(), $check->getKey(), '/auditor/checks/'.$id);
        } else {
            $existing = collect($check->fresh()?->evidenceResponses ?? [])->firstWhere('submissionKey', $data['submissionKey']);
            $duplicate = $existing && (string) ($existing['author'] ?? '') === (string) $request->user()->getKey();
            foreach ($data as $field => $value) {
                $duplicate = $duplicate && ($existing[$field] ?? null) === $value;
            }
            abort_unless($duplicate, 409, 'The finding changed or this submission key was already used. Refresh and try again.');
        }
        $message = 'Corrective evidence saved; the CAR remains subject to authorized verification.';
        if ($request->expectsJson()) { return response()->json(['message' => $message]); }
        return back()->with('status', $message);
    }

    public function acknowledgePart1(Request $request, string $id, CorrectiveActionWorkflow $workflow)
    {
        $data = $request->validate(['version' => 'required|integer|min:1']);
        $check = $this->scopes->checks($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        $workflow->acknowledgePart1($request->user(), $check, (int) $data['version'], $request);
        $message = 'Part 1 acknowledged. You can now prepare Part 2.';

        return $request->expectsJson() ? response()->json(['message' => $message])
            : redirect('/auditee/my-findings?detail='.$check->getKey().'#corrective')->with('status', $message);
    }

    public function correctivePlan(Request $request, string $id, CorrectiveActionWorkflow $workflow)
    {
        abort_unless((int) $request->user()->roleId === 3 && $request->user()->isActive, 403);
        $check = $this->scopes->checks($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        $requiresPlan = $request->input('action') === 'submit_plan'
            || ($request->input('action') === 'submit' && !CorrectiveActionWorkflow::requiresPlanReview($check));
        $required = \Illuminate\Validation\Rule::requiredIf($requiresPlan);
        $data = $request->validate([
            'version' => 'required|integer|min:0', 'action' => 'required|in:draft,submit_plan,submit',
            'rootCause' => [$required, 'nullable', 'string', 'max:5000'],
            'correction' => [$required, 'nullable', 'string', 'max:5000'],
            'correctiveAction' => [$required, 'nullable', 'string', 'max:5000'],
            'implementation' => 'nullable|string|max:5000',
            'targetDate' => [$required, 'nullable', 'date_format:Y-m-d'],
        ]);
        $workflow->savePlan($request->user(), $check, $data, $request);
        $message = match ($data['action']) {
            'submit_plan' => 'Action plan sent to the assigned auditor for approval.',
            'submit' => 'Corrective action submitted for independent verification.',
            default => 'Corrective action draft saved.',
        };

        if ($request->expectsJson()) { return response()->json(['message' => $message]); }

        $previous = parse_url(url()->previous());
        $filters = [];
        if (($previous['path'] ?? null) === '/auditee/my-findings') {
            parse_str($previous['query'] ?? '', $filters);
            $filters = \Illuminate\Support\Arr::only($filters, ['search', 'result', 'actionable', 'archived', 'page', 'perPage']);
        }
        $filters['detail'] = (string) $check->getKey();

        return redirect('/auditee/my-findings?'.http_build_query($filters).'#corrective')->with('status', $message);
    }
}
