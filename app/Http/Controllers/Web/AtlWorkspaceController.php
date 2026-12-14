<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\{Department, User};
use App\Services\{AtlWorkspace, DashboardAuditFilter};
use App\Support\MongoId;
use Illuminate\Http\Request;

class AtlWorkspaceController extends Controller
{
    public function records(Request $request, AtlWorkspace $workspace)
    {
        return $request->boolean('monitor') ? $this->corrections($request, $workspace) : view('admin.compliance-records');
    }

    public function summary(Request $request, AtlWorkspace $workspace)
    {
        $request->validate(['page' => 'sometimes|integer|min:1', 'perPage' => 'sometimes|integer|in:5,10,20,50,100',
            'cycle' => DashboardAuditFilter::RULE]);
        $summary = $workspace->dashboard($request->user(), $request->integer('page', 1), $request->integer('perPage', 5), $request->query('cycle', 'all'));
        // The mobile dashboard has separate paginated registers. Exclude volatile
        // generation times and duplicate rows so idle refreshes can match.
        if ($request->hasHeader('X-CT-Sync')) {
            unset($summary['generatedAt'], $summary['assignments'], $summary['attention']);
        }
        return response()->json(['data' => $summary])
            ->header('Cache-Control', 'no-store');
    }

    public function carIndex(Request $request, \App\Services\CarRegister $register)
    {
        $data = $register->index($request);
        $page = $data['cars'];

        return response()->json(['data' => [
            'summary' => $data['summary'], 'departments' => $data['departments'],
            'records' => $page->items(), 'total' => $page->total(),
            'page' => $page->currentPage(), 'pages' => $page->lastPage(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function carExport(Request $request, \App\Services\CarRegister $register)
    {
        $rows = $register->index($request)['exportRows'];

        return response()->json(['data' => [
            'headings' => $register::HEADINGS,
            'rows' => $rows->map(fn ($row) => array_values($row['official']))->values(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function carDetail(Request $request, string $id, \App\Services\CarRegister $register)
    {
        $detail = $register->detail($request->user(), $id);
        $fields = ['_id', 'formal', 'carNo', 'checkCode', 'departmentName', 'official', 'displayStatus', 'statusLabel',
            'overdue', 'verification', 'auditorName', 'nextAction', 'timeline', 'responses', 'evidence',
            'recordVersion', 'canIssuePart1', 'canConcur', 'canRecordClosure'];
        $result = array_intersect_key($detail, array_flip($fields));
        $result['part1Auditees'] = $detail['part1Auditees']?->map(fn ($user) => [
            'id' => (string) $user->getKey(), 'name' => $user->fullName,
        ])->values();
        foreach ([
            'carPart1' => ['auditorReleaseRequired','criterion', 'evidence', 'proposedClassification', 'finalClassification'],
            'planReview' => ['decision', 'remarks'],
            'submittedPlan' => ['rootCause', 'correction', 'correctiveAction', 'implementation', 'targetDate'],
            'officialClosure' => ['closedDate', 'approvalReference', 'recordedByName', 'remarks'],
        ] as $field => $keys) {
            $result[$field] = array_intersect_key((array) ($detail[$field] ?? []), array_flip($keys));
        }
        $result['verificationHistory'] = collect($detail['verificationHistory'])->map(fn ($attempt) =>
            array_intersect_key((array) $attempt, array_flip(['result', 'remarks', 'additionalAction', 'verifiedAt'])));

        return response()->json(['data' => $result])->header('Cache-Control', 'private, no-store');
    }

    public function corrections(Request $request, AtlWorkspace $workspace)
    {
        $register = app(\App\Services\CarRegister::class);
        $data = $register->index($request);
        $detail = $request->filled('car') ? $register->detail($request->user(), $request->query('car')) : null;
        if ($request->boolean('history')) {
            abort_unless($detail, 422, 'Choose a corrective action to view its history.');
            return response()->view('admin.partials.car-history', compact('detail'))->header('Cache-Control', 'no-store, private');
        }
        if ($request->query('export') === 'log') {
            return response()->view('admin.car-log-export', $data)->header('Cache-Control', 'no-store, private');
        }
        return response()->view('admin.corrective-monitor', $data + compact('detail'))->header('Cache-Control', 'no-store, private');
    }

    public function issuePart1(Request $request, string $id, \App\Services\CorrectiveActionWorkflow $workflow)
    {
        $data = $request->validate(['version' => 'required|integer|min:1', 'classification' => 'required|in:minor,major',
            'dueDate' => 'required|date_format:Y-m-d', 'auditeeId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i']);
        $check = app(\App\Services\CarRegister::class)->scope($request->user())
            ->where('_id', MongoId::parse($id))->firstOrFail();
        $issued = $workflow->issuePart1($request->user(), $check, $data, $request);
        $message = !$issued->issuedAt ? 'Part 1 approved and returned to the auditor for release.' : $issued->checkCode.' issued to the auditee.';

        return $request->expectsJson() ? response()->json(['message' => $message, 'carNo' => $issued->checkCode])
            : redirect('/admin/compliance-records?monitor=1&car='.$issued->getKey().'#car-history')->with('status', $message);
    }

    public function concur(Request $request, string $id, \App\Services\CorrectiveActionWorkflow $workflow)
    {
        $data = $request->validate(['version' => 'required|integer|min:0', 'decision' => 'required|in:concur,return',
            'remarks' => 'required|string|min:10|max:5000']);
        $check = app(\App\Services\CarRegister::class)->scope($request->user())
            ->where('_id', MongoId::parse($id))->firstOrFail();
        $workflow->concur($request->user(), $check, $data, $request);

        if ($request->expectsJson()) {
            return response()->json(['message' => $data['decision'] === 'concur'
                ? 'ATL concurrence recorded. The CAR awaits official closure.' : 'Corrective action returned for further work.']);
        }

        if ($data['decision'] === 'concur') {
            return redirect('/admin/compliance-records?monitor=1&car='.$check->getKey().'&carTab=verification#car-history')
                ->with('status', 'ATL concurrence recorded. You can now record official closure.');
        }

        return back()->with('status', 'Corrective action returned for further work.');
    }
}
