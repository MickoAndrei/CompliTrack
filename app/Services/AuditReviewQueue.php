<?php

namespace App\Services;

use App\Models\{Audit, Department, User};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class AuditReviewQueue
{
    public static function submission(Audit $audit): array
    {
        $history = collect($audit->history ?? [])->values();
        $events = $history->where('action', 'submit');
        $lastReturn = $history->where('action', 'return')->keys()->last();
        $lastSubmit = $events->keys()->last();
        return ['at' => $events->last()['at'] ?? null, 'resubmitted' => $events->count() > 1
            || ($lastReturn !== null && $lastSubmit !== null && $lastSubmit > $lastReturn)];
    }

    public function page(Request $request): array
    {
        $request->validate(['search' => 'nullable|string|max:160', 'page' => 'nullable|integer|min:1',
            'planId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'auditorId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'departmentId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i']);
        $status = $request->query('status', 'submitted');
        abort_unless(in_array($status, ['submitted', 'returned', 'accepted'], true), 422);
        $records = app(AtlWorkspace::class)->audits($request->user())->whereIn('status', ['submitted', 'returned', 'accepted'])->get([
            'auditCode', 'title', 'status', 'departmentName', 'departmentId', 'auditorId', 'planId', 'cycle', 'process',
            'currentSubmissionId', 'resultSubmissions.id', 'resultSubmissions.items.result', 'items.result',
            'items.referenceRevisionIds', 'history.action', 'history.at', 'referenceRevisions',
            'planAuthorizationSnapshot.referenceRevisions', 'planArchiveIds',
        ]);
        $counts = collect(['submitted', 'returned', 'accepted'])->mapWithKeys(fn ($s) => [$s => $records->where('status', $s)->count()])->all();
        $people = User::whereIn('_id', $records->pluck('auditorId')->unique()->values()->all())->get(['fullName'])->keyBy(fn ($u) => (string) $u->getKey());
        $departments = $records->mapWithKeys(fn ($a) => [(string) $a->departmentId => $a->departmentName])->all();
        $departmentRows = Department::whereIn('_id', app(QmsArchiveAccess::class)->ids($records->pluck('departmentId')->map('strval')->all()))
            ->get(['campusName'])->keyBy(fn ($unit) => (string) $unit->getKey());
        $consolidationRows = $records->where('status', 'accepted')->map(function ($audit) use ($departmentRows) {
            $snapshot = app(AuditResultWorkflow::class)->current($audit);
            $progress = AuditChecklist::progress($snapshot['items'] ?? []);
            return [
                'cycle' => $audit->cycle ?: 'Cycle not recorded',
                'campus' => $departmentRows->get((string) $audit->departmentId)?->campusName ?: 'Campus not recorded',
                'unit' => $audit->departmentName ?: 'Unit not recorded',
                'process' => $audit->process ?: 'Process not recorded',
                'audits' => 1, 'N' => $progress['N'], 'C' => $progress['C'], 'O' => $progress['O'],
            ];
        });
        $consolidation = self::consolidateRows($consolidationRows);
        $plans = app(AtlWorkspace::class)->evidence($request->user(), $records->pluck('planId')->filter()->map('strval')->all());
        $search = mb_strtolower(trim($request->query('search', '')));
        $filtered = $records->filter(function ($audit) use ($request, $status, $search) {
            if ($audit->status !== $status) { return false; }
            foreach (['planId', 'auditorId', 'departmentId'] as $field) {
                if ($request->filled($field) && (string) $audit->$field !== $request->query($field)) { return false; }
            }
            return $search === '' || str_contains(mb_strtolower($audit->auditCode.' '.$audit->title.' '.$audit->departmentName), $search);
        })->sortBy(fn ($a) => (self::submission($a)['at'] ?? '9999').'|'.$a->getKey())->values();
        $perPage = min(max($request->integer('perPage', 20), 1), 100);
        $audits = new LengthAwarePaginator($filtered->forPage($request->integer('page', 1), $perPage), $filtered->count(), $perPage,
            $request->integer('page', 1), ['path' => $request->url(), 'query' => $request->query()]);
        $carReviews = app(CarRegister::class)->recentSubmittedPlans($request->user());
        $assignedDpms = app(AuditPlanReference::class)->assignedDpms($audits->getCollection());

        return compact('audits', 'counts', 'status', 'people', 'departments', 'plans', 'consolidation', 'carReviews', 'assignedDpms');
    }

    public static function consolidateRows(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        return $rows->groupBy(fn ($row) => json_encode([$row['cycle'], $row['campus'], $row['unit'], $row['process']], JSON_THROW_ON_ERROR))
            ->map(function ($rows) {
                $first = $rows->first();
                return array_replace($first, ['audits' => $rows->sum('audits'), 'N' => $rows->sum('N'),
                    'C' => $rows->sum('C'), 'O' => $rows->sum('O')]);
            })->sortBy(fn ($row) => implode('|', [$row['cycle'], $row['campus'], $row['unit'], $row['process']]))->values();
    }
}
