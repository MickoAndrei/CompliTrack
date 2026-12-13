<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ComplianceCheck;
use App\Models\Department;
use App\Models\User;
use App\Services\CarRegister;
use App\Services\ComplianceCheckService;
use App\Services\RoleScopeService;
use App\Support\MongoId;
use Illuminate\Http\Request;

class ComplianceCheckController extends Controller
{
    public function __construct(
        private readonly ComplianceCheckService $checks,
        private readonly RoleScopeService $scopes,
    ) {}

    public function index(Request $request)
    {
        if ($request->boolean('correctiveActions')) {
            return response()->json(app(\App\Services\CorrectiveActionPresenter::class)->index($request))->header('Cache-Control', 'no-store, private');
        }
        $query = $this->scopes->checks($request->user());
        if ($request->boolean('actionable')) { $query->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues(['open', 'in_progress', 'returned_for_revision'])); }

        foreach (['correctiveStatus', 'result', 'referenceStandard'] as $field) {
            if ($request->filled($field)) {
                if ($field === 'correctiveStatus') { $query->whereIn($field, \App\Support\CarStatus::storedValues([$request->query($field)])); }
                else { $query->where($field, $request->query($field)); }
            }
        }
        if ($request->filled('search')) {
            $search = '/'.preg_quote(trim((string) $request->query('search')), '/').'/i';
            $query->where(function ($query) use ($search) {
                $query->where('checkCode', 'regex', $search)
                    ->orWhere('remarks', 'regex', $search);
            });
        }
        if ($request->boolean('overdue')) {
            $query->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues(['open']))
                ->where('createdAt', '<', now()->utc()->subDays(7));
        }

        $page = $query->orderBy('createdAt', 'desc')
            ->paginate(min(max((int) $request->query('perPage', 20), 1), 100));
        $data = collect($page->items())->map(fn (ComplianceCheck $check) => $this->serialize($check));

        return response()->json([
            'data' => $data,
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $id)
    {
        if ($request->boolean('correctiveActions')) {
            return response()->json(['data' => app(\App\Services\CorrectiveActionPresenter::class)->detail($request->user(), $id)])
                ->header('Cache-Control', 'no-store, private');
        }
        $check = $this->scopes->checks($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();

        $data = $this->serialize($check);
        if ((int) $request->user()->roleId === 3 && $check->result === 'non_compliant' && $check->correctiveStatus) {
            $data += app(\App\Services\CorrectiveActionPresenter::class)->auditeePresentation($request->user(), $check);
        }

        return response()->json(['data' => $data])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'departmentId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'auditeeId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'referenceStandard' => ['required', 'in:ARTA-3days,ARTA-7days,ARTA-20days,ISO9001-9.2'],
            'result' => ['required', 'in:compliant,non_compliant'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'linkedArchiveIds' => ['sometimes', 'array', 'max:100'],
            'linkedArchiveIds.*' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/', 'distinct'],
        ]);

        $check = $this->checks->create($request->user(), $data, $request);

        return response()->json(['data' => $this->serialize($check)], 201);
    }

    public function updateStatus(Request $request, string $id)
    {
        $data = $request->validate([
            'correctiveStatus' => ['required', 'in:open,in_progress,closed'],
            'remarks' => ['nullable', 'string', 'max:5000'],
        ]);

        $check = $this->checks->updateStatus(
            $request->user(),
            $id,
            $data['correctiveStatus'],
            $data['remarks'] ?? null,
            $request,
        );

        return response()->json(['data' => $this->serialize($check)]);
    }

    public function verify(Request $request, string $id, \App\Services\CorrectiveActionWorkflow $workflow)
    {
        $data = $request->validate([
            'version' => 'required|integer|min:0', 'result' => 'required|in:pass,fail',
            'method' => 'required|in:documentary,on-site,physical-original,interview-process',
            'remarks' => 'required|string|min:10|max:5000', 'additionalAction' => 'nullable|string|max:5000',
        ]);
        $check = ComplianceCheck::where('_id', MongoId::parse($id))->firstOrFail();
        $check = $workflow->verify($request->user(), $check, $data, $request);

        return response()->json(['data' => $this->serialize($check),
            'message' => $data['result'] === 'pass' ? 'Closure recommended for ATL review; the CAR is not officially closed.' : 'Verification failed and further action is required.']);
    }

    public function reviewPlan(Request $request, string $id, \App\Services\CorrectiveActionWorkflow $workflow)
    {
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'decision' => 'required|in:approve,return',
            'remarks' => 'required_if:decision,return|nullable|string|max:5000',
        ]);
        $check = $this->scopes->checks($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        $workflow->reviewPlan($request->user(), $check, $data, $request);
        $message = $data['decision'] === 'approve' ? 'Action plan approved.' : 'Action plan returned for revision.';

        return $request->expectsJson() ? response()->json(['message' => $message])
            : redirect('/auditor/corrective-actions')->with('status', $message);
    }

    public function recordClosure(Request $request, string $id, \App\Services\CorrectiveActionWorkflow $workflow)
    {
        $actor = $request->user();
        $check = app(CarRegister::class)->scope($actor)->where('_id', MongoId::parse($id))->firstOrFail();
        $data = $request->validate([
            'version' => 'required|integer|min:0', 'closedDate' => 'required|date_format:Y-m-d',
            'approvalReference' => 'required|string|max:500', 'remarks' => 'required|string|max:5000',
        ]);
        $check = $workflow->recordClosure($actor, $check, $data, $request);
        if ($request->is('api/v1/admin/cars/*/closure')) {
            return response()->json(['message' => 'Official CAR closure recorded.']);
        }
        if ($request->expectsJson()) {
            return response()->json(['data' => $this->serialize($check), 'message' => 'Official CAR closure recorded.']);
        }

        return redirect('/admin/compliance-records?monitor=1&car='.$check->getKey().'&carTab=verification#car-history')
            ->with('status', 'Official CAR closure recorded.');
    }

    public function update()
    {
        abort(405, 'Compliance checks can only be changed through the status endpoint.');
    }

    public function destroy()
    {
        abort(405, 'Compliance checks are retained for audit purposes.');
    }

    private function serialize(ComplianceCheck $check): array
    {
        $data = $check->toArray();
        $data['_id'] = (string) $check->getKey();
        unset($data['id']);

        $department = Department::find($check->departmentId);
        $auditor = User::find($check->auditorId);
        $auditee = User::find($check->auditeeId);
        $data['departmentName'] = $department?->departmentName;
        $data['auditorName'] = $auditor?->fullName;
        $data['auditeeName'] = $auditee?->fullName;
        $data['correctiveStatus'] = $check->correctiveStatus;
        $data['statusLabel'] = \App\Support\CarTimeline::label($check->correctiveStatus);
        $data['nextAction'] = \App\Support\CarStatus::nextAction($check->correctiveStatus);
        $actor = request()->user();
        $data['auditeeStage'] = \App\Services\CorrectiveActionWorkflow::auditeeStage($actor, $check);
        $canAct = (int) $actor->roleId === 2
            && preg_match('/^[a-f0-9]{24}$/i', (string) $check->departmentId)
            && $this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId));
        $data['allowedTransitions'] = $canAct ? ComplianceCheckService::allowedTransitions($check) : [];
        $data['recordVersion'] = (int) ($check->recordVersion ?? 0);

        return $data;
    }
}
