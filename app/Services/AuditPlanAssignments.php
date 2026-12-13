<?php

namespace App\Services;

use App\Models\{Audit, User};
use App\Support\{AuditStatus, MongoId};
use Illuminate\Http\Request;

/** Read persisted assignments without deriving tasks or grants from a draft. */
class AuditPlanAssignments
{
    public function page(Request $request, ?string $planId = null): array
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $workflow = app(AuditPlanWorkflow::class);
        $canPrepare = (int) $actor->roleId === 1 && app(QmsRepositoryPolicy::class)->leader($actor);
        $canApprove = $planId !== null && app(AuditPlanPermissions::class)->allows($actor);
        // Unlinked historical records remain an ATL-only view. Approvers can read a plan's
        // persisted register only when they have the explicit plan approval permission.
        abort_unless($canPrepare || $canApprove, 403, 'You are not authorized to view this assignment register.');
        $reviewerScoped = $canPrepare && !$canApprove;
        if ($planId !== null) {
            $planObjectId = MongoId::parse(strtolower($planId), 'planId');
            // Match the same permission precedence as the Audit Plans page: an approver
            // sees plans from the approval register, while a preparer uses their document scope.
            $planQuery = $canApprove ? $workflow->approvalQuery($actor) : app(QmsArchiveAccess::class)->documents($actor);
            $plan = $planQuery->whereNull('deletedAt')->where('_id', $planObjectId)->firstOrFail();
            $reviewerScoped = $canPrepare && !$canApprove && $workflow->canPrepare($actor, $plan);
            abort_unless($plan->auditPlan && ($reviewerScoped || $canApprove), 403);
            // Use the resolved archive key for all relationship queries. This is the same
            // stable identifier returned by the Audit Plans API, independent of plan title,
            // content revision, or publication version.
            $planId = (string) $plan->getKey();
        }
        $filters = $request->validate([
            'sort' => 'nullable|in:schedule_asc,schedule_desc',
            'search' => 'nullable|string|max:160', 'status' => 'nullable|in:draft,ready,in_progress,submitted,returned,accepted,completed,cancelled,revoked',
            'departmentId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'auditorId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'page' => 'nullable|integer|min:1', 'perPage' => 'nullable|integer|in:5,10,20,50,100',
        ]);
        // Preparers retain the ATL reviewer boundary. An explicitly authorized approver
        // instead receives the plan's persisted records intersected with their current
        // approval scope. Both paths remain scoped before any counts or filter options run.
        $scope = app(OrganizationScope::class);
        $unitIds = $reviewerScoped
            ? $scope->administrativeIds($actor)
            : ($planId !== null ? $workflow->approvalUnitIds($actor) : []);
        $base = $reviewerScoped ? app(AtlWorkspace::class)->audits($actor) : Audit::query();
        $base->whereIn('departmentId', $scope->values($unitIds));
        if ($planId !== null) {
            $base->whereIn('planId', [strtolower($planId), MongoId::parse($planId)]);
        } else {
            $base->where(fn ($query) => $query->whereNull('planId')->orWhere('planId', ''));
        }
        // Counts and filter options are calculated only after all authorization and relationship checks.
        $summary = ['total' => (clone $base)->count()];
        foreach (['draft', 'ready', 'in_progress', 'submitted', 'returned', 'accepted', 'completed', 'cancelled', 'revoked'] as $state) {
            $summary[$state] = (clone $base)->where('status', $state)->count();
        }
        $options = (clone $base)->get(['auditorId', 'departmentId', 'departmentName']);
        $summary['auditors'] = $options->pluck('auditorId')->filter()->map('strval')->unique()->count();
        $summary['departments'] = $options->pluck('departmentId')->filter()->map('strval')->unique()->count();
        $people = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($options->pluck('auditorId')->all()))
            ->get(['fullName'])->mapWithKeys(fn ($user) => [(string) $user->getKey() => $user->fullName]);
        $query = clone $base;
        foreach (['departmentId', 'auditorId'] as $field) {
            if ($request->filled($field)) { $query->whereIn($field, [strtolower($request->input($field)), MongoId::parse($request->input($field))]); }
        }
        if ($request->filled('status')) { $query->where('status', $request->input('status')); }
        if (trim((string) $request->input('search', '')) !== '') {
            $search = '/'.preg_quote(trim($request->input('search')), '/').'/i';
            $matchingPeople = $people->filter(fn ($name) => mb_stripos($name, trim($request->input('search'))) !== false)->keys()->all();
            $query->where(function ($query) use ($search, $matchingPeople) {
                foreach (['auditCode', 'title', 'departmentName', 'process', 'scope', 'criteria', 'schedule'] as $index => $field) {
                    $index === 0 ? $query->where($field, 'regex', $search) : $query->orWhere($field, 'regex', $search);
                }
                if ($matchingPeople) { $query->orWhereIn('auditorId', app(OrganizationScope::class)->values($matchingPeople)); }
            });
        }
        $scheduleDirection = ($filters['sort'] ?? null) === 'schedule_desc' ? 'desc' : 'asc';
        $page = $query->orderBy('schedule', $scheduleDirection)->orderBy('_id')->paginate($request->integer('perPage', 10) ?: 10);
        $actorIds = $page->getCollection()->flatMap(fn ($audit) => array_column($audit->history ?? [], 'actor'))->all();
        $actorNames = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($actorIds))->get(['fullName'])
            ->mapWithKeys(fn ($user) => [(string) $user->getKey() => $user->fullName]);
        $planContext = null;
        if ($planId !== null) {
            $planData = $plan->auditPlan ?? [];
            $history = is_array($planData['history'] ?? null) ? $planData['history'] : [];
            $hasPublishedAssignments = ($planData['status'] ?? null) === 'published'
                || !empty($planData['publication']['assignmentIds'])
                || collect($history)->contains(fn ($event) => is_array($event)
                    && (($event['decision'] ?? null) === 'publish'
                        || ($event['previousAuthorization']['status'] ?? null) === 'published'
                        || !empty($event['previousAuthorization']['publicationKey'])));
            $planContext = ['status' => $planData['status'] ?? 'unknown', 'hasPublishedAssignments' => $hasPublishedAssignments];
        }

        return ['data' => $page->getCollection()->map(function ($audit) use ($people, $actorNames, $planId) {
            $protected = in_array($audit->status, ['submitted', 'accepted', 'completed', 'cancelled', 'revoked'], true)
                || collect($audit->history ?? [])->contains('action', 'submit');
            return ['id' => (string) $audit->getKey(), 'code' => $audit->auditCode, 'title' => $audit->title,
                'planId' => $audit->planId ? (string) $audit->planId : null, 'planVersion' => $audit->planVersion,
                'planSnapshotHash' => $audit->planSnapshotHash, 'scheduleEntryId' => $audit->scheduleEntryId,
                'auditorId' => (string) $audit->auditorId, 'auditor' => $people->get((string) $audit->auditorId, 'Historical account unavailable'),
                'departmentId' => (string) $audit->departmentId, 'department' => $audit->departmentName,
                'process' => $audit->process, 'schedule' => $audit->schedule,
                'startTime' => $audit->sessionStartTime, 'endTime' => $audit->sessionEndTime,
                'scope' => $audit->scope, 'criteria' => $audit->criteria, 'status' => $audit->status,
                'statusLabel' => match ($audit->status) {
                    'draft' => 'Scheduled / preparing', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'revoked' => 'Revoked',
                    default => AuditStatus::label($audit->status),
                }, 'version' => (int) $audit->version,
                'readOnly' => $planId === null || $protected, 'canReassign' => false,
                'changeRestriction' => $planId === null ? 'Historical assignment — read only. No plan relationship was recorded.'
                    : ($protected ? 'Inactive, submitted and completed records retain their assignment and signed history.'
                        : 'Tactical authority is not established. Signed-term changes require a revised plan and matched external authorization.'),
                'history' => collect($audit->history ?? [])->map(fn ($event) => [
                    'action' => $event['action'] ?? '', 'at' => $event['at'] ?? null,
                    'actor' => $actorNames->get((string) ($event['actor'] ?? ''), 'Historical actor unavailable'),
                    'notes' => $event['notes'] ?? '',
                ])->values(),
            ];
        })->values(), 'summary' => $summary,
            'filters' => ['auditors' => $people->map(fn ($name, $id) => ['id' => (string) $id, 'name' => $name])->values(),
                'units' => $options->unique(fn ($audit) => (string) $audit->departmentId)->map(fn ($audit) => [
                    'id' => (string) $audit->departmentId, 'name' => $audit->departmentName ?: 'Historical unit',
                ])->values()],
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'perPage' => $page->perPage()],
            'historical' => $planId === null, 'planContext' => $planContext];
    }
}
