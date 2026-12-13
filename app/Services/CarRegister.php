<?php

namespace App\Services;

use App\Models\{ComplianceCheck, Department, User};
use App\Support\{CarStatus, CarTimeline};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Admin monitoring projection over the existing compliance_checks collection. */
class CarRegister extends CorrectiveActionPresenter
{
    public const HEADINGS = ['CAR No.', 'Date Submitted', 'Type', 'Source', 'Process', 'Name of Person Submitting CAR',
        'Issue', 'Assigned To', 'Target Closed-Out Date', 'Results — Pass', 'Results — Fail', 'Results — Action', 'Actual Closed-Out Date', 'Remarks'];
    public const CLOSURE_STATUSES = ['closure_recommended', 'atl_endorsed', 'pending_official_closure'];

    public function scope(User $actor)
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 1, 403);
        $scope = app(OrganizationScope::class);
        $units = $scope->units(true)->whereIn('_id', $scope->values($scope->administrativeIds($actor, true)));
        // Registered ATL assignments already resolve to the units covered by the IQA cluster.
        if ($actor->archiveResponsibility === 'department_head') {
            $units->whereIn('_id', $scope->values(($actor->archiveUnitIds ?? []) ?: [$actor->departmentId]));
        } elseif (in_array($actor->archiveResponsibility, ['college_dean', 'college_secretary'], true)) {
            $units->whereIn('collegeId', $scope->values($actor->archiveCollegeIds ?? []));
        } elseif ($actor->archiveResponsibility === 'cluster_administrator'
            && !preg_match('/^[a-f0-9]{24}$/i', $actor->archiveCluster ?? '')) {
            $colleges = app(IqaClusterRegistry::class)->archiveCollegeIds($actor);
            $units->whereIn('collegeId', $scope->values($colleges));
        }
        $ids = app(QmsArchiveAccess::class)->ids($units->get(['_id'])->map(fn ($unit) => $unit->getKey())->all());
        return ComplianceCheck::whereIn('departmentId', array_merge($ids, array_map('strval', $ids)))
            ->where('result', 'non_compliant');
    }

    public function recentSubmittedPlans(User $actor): Collection
    {
        $checks = $this->scope($actor)->whereIn('correctiveStatus', CarStatus::storedValues([
            'in_progress', 'returned_for_revision', 'awaiting_verification', 'closure_recommended', 'atl_endorsed', 'pending_official_closure',
        ]))->where(function ($query) {
            $query->whereIn('planReview.decision', ['pending', 'approved', 'returned'])
                ->orWhereIn('correctionHistory.action', ['submit_plan', 'submit']);
        })->orderBy('updatedAt', 'desc')->orderBy('_id', 'desc')->limit(5)
            ->get(['checkCode', 'departmentId', 'correctiveStatus', 'planReview.decision']);
        if ($checks->isEmpty()) { return collect(); }
        $units = Department::whereIn('_id', app(QmsArchiveAccess::class)->ids($checks->pluck('departmentId')->all()))
            ->get(['departmentName'])->keyBy(fn ($unit) => (string) $unit->getKey());

        return $checks->map(fn (ComplianceCheck $check) => [
            'id' => (string) $check->getKey(),
            'code' => $check->checkCode,
            'department' => $units->get((string) $check->departmentId)?->departmentName ?? 'Department unavailable',
            'status' => match ([$check->correctiveStatus, $check->planReview['decision'] ?? null]) {
                ['in_progress', 'pending'] => 'Awaiting plan approval',
                ['in_progress', 'approved'] => 'Plan approved · Awaiting evidence',
                ['returned_for_revision', 'returned'] => 'Plan returned for revision',
                default => CarTimeline::label($check->correctiveStatus),
            },
        ]);
    }

    protected function card(ComplianceCheck $check, array $context): array
    {
        return self::withLog($check, parent::card($check, $context));
    }

    /** Only the visible header fields, without the full administrative register. */
    public static function summaryFields(ComplianceCheck $check, array $card): array
    {
        $row = self::withLog($check, $card);
        return array_intersect_key($row, array_flip(['checkCode', 'carNo', 'formal', 'displayStatus', 'statusLabel',
            'departmentName', 'verification', 'overdue', 'nextAction'])) + [
            'official' => array_intersect_key($row['official'], array_flip(['Issue', 'Assigned To', 'Target Closed-Out Date'])),
        ];
    }

    private static function withLog(ComplianceCheck $check, array $row): array
    {
        $log = $check->carLog ?? [];
        $attempts = collect($check->verificationHistory ?? []);
        $pass = $attempts->where('result', 'pass')->last();
        $fail = $attempts->where('result', 'fail')->last();
        foreach (['resultsPass' => $pass['remarks'] ?? null, 'resultsFail' => $fail['remarks'] ?? null,
            'resultsAction' => $fail['additionalAction'] ?? null] as $key => $recorded) {
            if (!filled($log[$key] ?? null) && filled($recorded)) { $log[$key] = $recorded; }
        }
        $value = static fn ($key) => filled($log[$key] ?? null) ? (string) $log[$key] : 'Not recorded';
        $pending = $check->correctiveStatus === 'proposed';
        $carNo = !$pending && filled($log['carNo'] ?? null)
            ? (string) $log['carNo']
            : (!$pending && filled($check->checkCode) && str_starts_with(strtoupper((string) $check->checkCode), 'CAR') ? (string) $check->checkCode : null);
        $formal = filled($carNo);
        $displayCarNo = $pending ? 'Pending issuance' : ($carNo ?? $value('carNo'));
        $date = static fn ($v) => CarTimeline::date($v)?->timezone(config('system.timezone', 'Asia/Manila'))->format('M j, Y') ?? 'Not recorded';
        $row['formal'] = $formal;
        $row['carNo'] = $displayCarNo;
        $row['inClosureReview'] = in_array($row['displayStatus'], self::CLOSURE_STATUSES, true);
        $row['overdue'] = !in_array($check->correctiveStatus, ['closed', 'officially_closed'], true) && $check->dueDate
            && $check->dueDate->copy()->timezone(config('system.timezone', 'Asia/Manila'))->endOfDay()->isPast();
        $row['verification'] = 'Not recorded';
        foreach (['resultsPass' => 'Pass', 'resultsFail' => 'Fail', 'resultsAction' => 'Action'] as $key => $label) {
            if (filled($log[$key] ?? null)) { $row['verification'] = $row['verification'] === 'Not recorded' ? $label : $row['verification'].' / '.$label; }
        }
        $row['official'] = array_combine(self::HEADINGS, [$displayCarNo, $date($log['dateSubmitted'] ?? null), $value('type'), $value('source'),
            $value('process'), $value('submittedByName'), $value('issue'), $value('assignedTo'), $date($check->dueDate),
            $value('resultsPass'), $value('resultsFail'), $value('resultsAction'), $date($check->closedAt), $value('remarks')]);
        // Issue and assignment can be resolved from existing findings and accounts without inventing form metadata.
        if ($row['official']['Issue'] === 'Not recorded') { $row['official']['Issue'] = $row['finding']; }
        if ($row['official']['Assigned To'] === 'Not recorded') { $row['official']['Assigned To'] = $row['auditeeName']; }
        return $row;
    }

    public function index(Request $request): array
    {
        $request->validate(['search' => 'nullable|string|max:255', 'departmentId' => 'nullable|regex:/^[a-f0-9]{24}$/i',
            'status' => 'nullable|in:proposed,open,in_progress,awaiting_verification,closure_review,closure_recommended,atl_endorsed,pending_official_closure,officially_closed,closed,returned_for_revision',
            'kind' => 'nullable|in:formal,legacy', 'overdue' => 'nullable|boolean',
            'sort' => 'nullable|in:target,reference,newest', 'page' => 'nullable|integer|min:1', 'perPage' => 'nullable|integer|in:5,10,20,50,100']);
        $checks = $this->scope($request->user())->orderBy('_id')->get();
        $context = $this->context($checks, $request->user());
        $rows = $checks->map(fn ($check) => $this->card($check, $context));
        $departments = $rows->map(fn ($r) => ['id' => $r['departmentId'], 'name' => $r['departmentName']])->unique('id')->sortBy('name')->values();
        $search = trim((string) $request->query('search', ''));
        $rows = $rows->filter(fn ($r) => (!$request->filled('departmentId') || $r['departmentId'] === $request->query('departmentId'))
            && ($search === '' || mb_stripos(implode(' ', array_merge(array_values($r['official']), [$r['checkCode'], $r['auditItem'], $r['finding'], $r['departmentName'], $r['auditeeName']])), $search) !== false)
            && (!$request->filled('kind') || $r['formal'] === ($request->query('kind') === 'formal')));
        $formal = $rows->where('formal', true);
        $summary = ['Open' => $formal->where('displayStatus', 'open')->count(), 'In Progress' => $formal->where('displayStatus', 'in_progress')->count(),
            'Awaiting Verification' => $formal->where('displayStatus', 'awaiting_verification')->count(), 'Overdue' => $formal->where('overdue', true)->count(),
            'Closed' => $formal->whereIn('correctiveStatus', ['officially_closed', 'closed'])->count()];
        $legacyCount = $rows->where('formal', false)->count();
        $status = $request->query('status');
        $rows = $rows->filter(fn ($r) => (match ($status) {
            null, '' => true,
            'closure_review' => $r['inClosureReview'],
            default => $r['displayStatus'] === $status,
        }) && (!$request->boolean('overdue') || $r['overdue']));
        $rows = match ($request->query('sort', 'target')) {
            'reference' => $rows->sortBy(fn ($r) => $r['formal'] ? $r['carNo'] : $r['checkCode']),
            'newest' => $rows->sortByDesc('createdAt'), default => $rows->sortBy(fn ($r) => $r['dueDate'] ?? '9999'),
        };
        $rows = $rows->values();
        $perPage = (int) $request->query('perPage', 10);
        $page = min((int) $request->query('page', 1), max(1, (int) ceil($rows->count() / $perPage)));
        return ['cars' => new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->except(['car', 'carTab', 'history', 'export', 'page'])]),
            'summary' => $summary, 'departments' => $departments, 'legacyCount' => $legacyCount,
            'exportRows' => $rows->where('formal', true)->values()];
    }
}
