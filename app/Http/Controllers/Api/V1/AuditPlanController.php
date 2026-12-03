<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, Campus, Department, User};
use App\Services\{AuditAssignment, AuditPlanAuthorization, AuditPlanPermissions, AuditPlanWorkflow, QmsArchiveAccess};
use App\Support\MongoId;
use Illuminate\Http\Request;

class AuditPlanController extends Controller
{
    public function index(Request $request)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $approve = app(AuditPlanPermissions::class)->allows($actor, false);
        $prepare = app(\App\Services\QmsRepositoryPolicy::class)->leader($actor);
        if (!$approve && !$prepare && (int) $actor->roleId === 1) {
            abort(403, 'No verified administrative unit scope is available for audit plan preparation. Ask a Super Admin to review your assigned administrative scope and enabled organizational units.');
        }
        abort_unless($approve || $prepare, 403, 'Audit plan preparation or approval permission is required.');
        $workflow = app(AuditPlanWorkflow::class);
        $query = $approve ? $workflow->approvalQuery($actor) : app(QmsArchiveAccess::class)->documents($actor);
        $plans = $query->whereNotNull('auditPlan')->get()->map(function ($archive) use ($actor, $approve, $workflow) {
            $plan = $archive->auditPlan;
            $canPrepare = $workflow->canPrepare($actor, $archive);
            $authorization = app(AuditPlanAuthorization::class);
            $evidence = $authorization->cards($archive);
            $snapshot = app(\App\Services\AuditPlanExport::class)->payload($archive);
            return ['id' => (string) $archive->getKey(), 'title' => $archive->title ?: $archive->originalName,
                'reference' => $archive->documentReference ?: $archive->fileCode, 'plan' => $plan,
                'documentEligible' => \App\Services\AuditPlanDocument::eligible($archive),
                'legacyWarning' => (!\App\Services\AuditPlanDocument::eligible($archive) || !\App\Support\IndependenceProcedure::meaningful($plan['header']['procedureReference'] ?? null))
                    ? 'Legacy plan: document classification or independence procedure needs confirmation on revision. Historical approval and assignment snapshots are preserved.' : null,
                'stateLabel' => $plan['status'] === 'submitted' && (int) ($plan['workflowSchema'] ?? 1) >= 2
                    ? ($evidence === [] ? 'Pending External Authorization' : 'Evidence Recorded — Verification Pending')
                    : (AuditPlanWorkflow::LABELS[$plan['status']] ?? 'Unknown'),
                'canEdit' => $canPrepare && in_array($plan['status'], ['draft', 'returned'], true),
                'canRevise' => $canPrepare && in_array($plan['status'], ['accepted', 'published'], true),
                'canExport' => $canPrepare && !empty($plan['version']),
                'canDecide' => $approve && $archive->revisionKind !== \App\Services\QmsDocumentIdentity::REVISION_OFFICIAL && $plan['status'] === 'submitted',
                'canApprove' => $approve && $archive->revisionKind !== \App\Services\QmsDocumentIdentity::REVISION_OFFICIAL && $plan['status'] === 'submitted' && (int) ($plan['workflowSchema'] ?? 1) < 2 && empty($plan['header']['assignments']),
                'canAttachEvidence' => $canPrepare && $plan['status'] === 'submitted' && (int) ($plan['workflowSchema'] ?? 1) >= 2,
                'canPublish' => false,
                'publicationBlocker' => (int) ($plan['workflowSchema'] ?? 1) >= 2 && $plan['status'] !== 'published'
                    ? 'Publication remains unavailable until the authorized institutional verification procedure is established.' : null,
                'authorizationEvidence' => $evidence,
                'preparationSnapshotHash' => $snapshot['snapshotHash'],
                'evidenceCandidates' => $canPrepare ? $authorization->evidenceCandidates($actor, $archive) : [],
                'recordedIssuers' => $canPrepare ? $authorization->issuers($actor, $archive) : [],
            ];
        })->sortBy(fn ($row) => $row['plan']['status'] === 'submitted' ? 0 : 1)->values();
        $archives = $prepare ? app(QmsArchiveAccess::class)->documents($actor)->whereNull('auditPlan')->get()
            ->filter(fn ($archive) => $workflow->canPrepare($actor, $archive))
            ->filter(fn ($archive) => $archive->ownershipVerified && filled($archive->documentReference ?: $archive->fileCode))
            ->map(fn ($archive) => \App\Services\AuditPlanDocument::card($archive))->values() : collect();
        $reviewers = User::where('roleId', 1)->where('isActive', true);
        $knownReviewers = $plans->flatMap(fn ($row) => $row['plan']['header']['reviewerIds'] ?? [])->map('strval')->all();
        $actorScope = array_map('strval', app(\App\Services\OrganizationScope::class)->administrativeIds($actor));
        $unitIds = array_map('strval', $workflow->approvalUnitIds($actor));
        $planUnits = app(AuditAssignment::class)->units()->filter(fn ($unit) => in_array((string) $unit->getKey(), $unitIds, true));
        $colleges = \App\Models\College::whereIn('_id', app(QmsArchiveAccess::class)->ids($planUnits->pluck('collegeId')->all()))->get()->keyBy(fn ($college) => (string) $college->getKey());
        $unitCampuses = $planUnits->mapWithKeys(fn ($unit) => [(string) $unit->getKey() => \App\Services\AuditPlanContext::campusId($unit->campusId, $colleges->get((string) $unit->collegeId)?->campusId)]);
        $campuses = \App\Models\Campus::where('isActive', true)->whereIn('_id', app(QmsArchiveAccess::class)->ids($unitCampuses->filter()->all()))->get(['campusName']);
        $references = $prepare ? app(\App\Services\AuditPlanReference::class)->documents($actor)
            ->map(fn ($document) => app(\App\Services\AuditPlanReference::class)->card($document))->values() : collect();
        $eligibleAuditors = $prepare ? User::where('roleId', 2)->where('isActive', true)
            ->whereIn('assignedDepartmentIds', app(\App\Services\OrganizationScope::class)->values($workflow->approvalUnitIds($actor)))
            ->get(['fullName', 'roleId', 'isActive', 'departmentId', 'assignedDepartmentIds', 'conflictDepartmentIds'])
            ->map(function ($auditor) use ($actorScope) {
                $policy = app(\App\Services\QmsRepositoryPolicy::class);
                return ['id' => (string) $auditor->getKey(), 'name' => $auditor->fullName,
                    'unitIds' => array_values(array_intersect($policy->auditorUnitIds($auditor), $actorScope))];
            })->filter(fn ($auditor) => $auditor['unitIds'] !== [])->values() : collect();
        $reviewers = $reviewers->get(['fullName', 'roleId', 'isActive', 'departmentId', 'archiveCollegeIds', 'administrativeScopes'])->filter(function ($user) use ($actor, $prepare, $knownReviewers, $actorScope) {
            return (int) $actor->roleId === 0 || in_array((string) $user->getKey(), $knownReviewers, true)
                || ($prepare && ((string) $user->getKey() === (string) $actor->getKey()
                    || array_intersect($actorScope, array_map('strval', app(\App\Services\OrganizationScope::class)->administrativeIds($user))) !== []));
        });
        $organizationGroups = $colleges->map(fn ($college) => [
            'id' => (string) $college->getKey(),
            'name' => $college->collegeName,
            'cluster' => $college->clusterId ? (config('qms.clusters')[$college->clusterId] ?? null) : null,
            'campusId' => (string) $college->campusId,
        ])->values();
        return response()->json(['plans' => $plans, 'archives' => $archives, 'references' => $references, 'auditors' => $eligibleAuditors, 'canApprove' => $approve, 'canPrepare' => $prepare,
            'earliestStartDate' => now(config('system.timezone', 'Asia/Manila'))->addDay()->toDateString(),
            'today' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
            'currentPreparer' => ['id' => (string) $actor->getKey(), 'name' => $actor->fullName],
            'units' => $planUnits->map(fn ($unit) => ['id' => (string) $unit->getKey(), 'name' => $unit->departmentName,
                'campusId' => $unitCampuses->get((string) $unit->getKey()), 'collegeId' => $unit->collegeId ? (string) $unit->collegeId : null])->values(),
            'campuses' => $campuses->map(fn ($campus) => ['id' => (string) $campus->getKey(), 'name' => $campus->campusName])->values(),
            'organizationGroups' => $organizationGroups,
            'reviewers' => $reviewers->map(fn ($user) => ['id' => (string) $user->getKey(), 'name' => $user->fullName])->values()])
            ->header('Cache-Control', 'no-store');
    }

    public function export(Request $request, string $id)
    {
        [, $snapshot] = $this->preparationExport($request, $id);
        return response()->json($snapshot)
            ->header('Content-Disposition', 'attachment; filename="audit-plan-preparation.json"')
            ->header('Cache-Control', 'private, no-store');
    }

    public function printableExport(Request $request, string $id)
    {
        [$document, $snapshot] = $this->preparationExport($request, $id);
        $header = $snapshot['header'];
        $access = app(QmsArchiveAccess::class);
        $unitNames = Department::whereIn('_id', $access->ids($header['unitIds'] ?? []))
            ->get(['departmentName'])->mapWithKeys(fn ($unit) => [(string) $unit->getKey() => $unit->departmentName]);
        $reviewerNames = User::whereIn('_id', $access->ids($header['reviewerIds'] ?? []))
            ->get(['fullName'])->mapWithKeys(fn ($user) => [(string) $user->getKey() => $user->fullName]);
        $personIds = array_unique(array_merge($header['reviewerIds'] ?? [], array_column($header['teamMembers'] ?? [], 'auditorId'),
            array_column($header['dailySecretaries'] ?? [], 'userId'), array_column($header['assignments'] ?? [], 'auditorId'),
            [(string) ($document->auditPlan['preparedBy'] ?? '')]));
        $personNames = User::whereIn('_id', $access->ids($personIds))->get(['fullName'])
            ->mapWithKeys(fn ($user) => [(string) $user->getKey() => $user->fullName]);
        $groupNames = \App\Models\College::whereIn('_id', $access->ids($header['organizationGroupIds'] ?? []))->get(['collegeName'])
            ->mapWithKeys(fn ($group) => [(string) $group->getKey() => $group->collegeName]);
        $preparedByName = $personNames->get((string) ($document->auditPlan['preparedBy'] ?? ''), 'Not recorded');
        $campusName = null;
        if (preg_match('/^[a-f0-9]{24}$/i', (string) ($header['campusId'] ?? ''))) {
            $campusName = Campus::where('_id', MongoId::parse($header['campusId']))->value('campusName');
        }

        return response()->view('audit-plans.export', compact(
            'document', 'snapshot', 'unitNames', 'reviewerNames', 'campusName', 'personNames', 'groupNames', 'preparedByName'
        ))->header('Cache-Control', 'private, no-store');
    }

    /** @return array{0: ArchiveDocument, 1: array} */
    private function preparationExport(Request $request, string $id): array
    {
        // Preparation access is scoped independently of approval authority.
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 1, 403);
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive && (int) $actor->roleId === 1, 403);
        $document = app(QmsArchiveAccess::class)->documents($actor)->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless(app(AuditPlanWorkflow::class)->canPrepare($actor, $document), 403);
        $snapshot = app(\App\Services\AuditPlanExport::class)->payload($document);
        abort_unless($snapshot['planVersion'] > 0, 404);

        return [$document, $snapshot];
    }

    public function update(Request $request, string $id)
    {
        $archive = app(AuditPlanWorkflow::class)->transition($request, $id);
        $plan = $archive->auditPlan;
        $message = $plan['status'] === 'submitted' && (int) ($plan['workflowSchema'] ?? 1) >= 2
            ? 'Audit plan submitted for external authorization preparation.'
            : 'Audit plan '.AuditPlanWorkflow::LABELS[$plan['status']].'.';
        return response()->json(['message' => $message,
            'version' => $archive->auditPlan['version'], 'status' => $archive->auditPlan['status']]);
    }

    public function attachEvidence(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive && (int) $actor->roleId === 1, 403);
        $data = $request->validate([
            'planVersion' => 'required|integer|min:1',
            'snapshotHash' => ['required', 'string', 'regex:/^sha256:[a-f0-9]{64}$/i'],
            'evidenceDocumentId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'authorizationReference' => 'required|string|max:500',
            'issuerOrganizationType' => 'required|in:campus,college,unit',
            'issuerOrganizationId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'authorizationDate' => 'required|date_format:Y-m-d|before_or_equal:'.now(config('system.timezone', 'Asia/Manila'))->toDateString(),
        ]);
        $plan = app(QmsArchiveAccess::class)->documents($actor)->where('_id', MongoId::parse($id))->firstOrFail();
        $record = app(AuditPlanAuthorization::class)->attach($actor, $plan, $data);
        app(\App\Services\AuditLogService::class)->record($request, 'Recorded unverified external audit plan authorization evidence', 'audit_plan_authorization_evidence', $record->getKey());

        return response()->json([
            'message' => $record->wasRecentlyCreated
                ? 'Authorization evidence recorded as unverified. It did not approve or publish the plan.'
                : 'This exact authorization evidence was already recorded.',
            'evidence' => app(AuditPlanAuthorization::class)->cards($plan),
        ], $record->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }
}
