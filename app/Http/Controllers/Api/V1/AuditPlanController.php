<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, Campus, Department, User};
use App\Services\{AuditAssignment, AuditPlanAuthorization, AuditPlanPermissions, AuditPlanPublisher, AuditPlanWorkflow, QmsArchiveAccess};
use App\Support\MongoId;
use Illuminate\Http\Request;

class AuditPlanController extends Controller
{
    public function index(Request $request)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $approve = app(AuditPlanPermissions::class)->allows($actor, false);
        $superAdmin = (int) $actor->roleId === 0;
        $prepare = app(\App\Services\QmsRepositoryPolicy::class)->leader($actor);
        if (!$approve && !$prepare && (int) $actor->roleId === 1) {
            abort(403, 'No active administrative unit scope is available for audit plan preparation. Ask a Super Admin to review your assigned administrative scope and enabled organizational units.');
        }
        abort_unless($approve || $prepare || $superAdmin, 403, 'Audit plan preparation or approval permission is required.');
        $workflow = app(AuditPlanWorkflow::class);
        $query = $approve || $superAdmin ? $workflow->approvalQuery($actor) : app(QmsArchiveAccess::class)->documents($actor);
        if ($superAdmin && !$approve) {
            $query->where('auditPlan.workflowSchema', '>=', 2)->whereIn('auditPlan.status', ['submitted', 'published']);
        }
        $archives = $query->whereNull('deletedAt')->whereNotNull('auditPlan')->get();
        $authorization = app(AuditPlanAuthorization::class);
        $byPlan = $authorization->registerEvidence($archives);
        $mobile = $request->hasHeader('X-CT-Sync');
        $plans = $archives->map(function ($archive) use ($mobile, $actor, $approve, $superAdmin, $workflow, $authorization, $byPlan) {
            $plan = $archive->auditPlan;
            if ($mobile && isset($plan['history'])) {
                // The register only renders event summaries. Full revisions stay in the archive.
                $plan['history'] = collect($plan['history'])->map(fn ($event) =>
                    \Illuminate\Support\Arr::only($event, ['decision', 'actorName', 'remarks', 'at']))->values()->all();
            }
            $canPrepare = $workflow->canPrepare($actor, $archive);
            $snapshot = $byPlan[(string) $archive->getKey()];
            $evidence = $snapshot['cards'];
            $currentEvidence = collect($evidence)->contains('matchesCurrentSnapshot', true);
            $externalAuthorization = (int) ($plan['workflowSchema'] ?? 1) >= 2;
            $canAttach = $canPrepare && $plan['status'] === 'submitted' && $externalAuthorization;
            return ['id' => (string) $archive->getKey(), 'title' => $archive->title ?: $archive->originalName,
                'reference' => $archive->documentReference ?: $archive->fileCode, 'plan' => $plan,
                'documentEligible' => \App\Services\AuditPlanDocument::eligible($archive),
                'inlinePreparation' => (bool) $archive->auditPlanInline,
                'attachment' => app(\App\Services\AuditPlanAttachment::class)->card($archive, $actor),
                'legacyWarning' => !$archive->auditPlanInline && (!\App\Services\AuditPlanDocument::eligible($archive) || !\App\Support\IndependenceProcedure::meaningful($plan['header']['procedureReference'] ?? null))
                    ? 'Legacy plan: document classification or independence procedure needs confirmation on revision. Historical approval and assignment snapshots are preserved.' : null,
                'stateLabel' => $plan['status'] === 'submitted' && $externalAuthorization
                    ? ($currentEvidence ? 'Evidence Recorded — Verification Pending' : 'Pending External Authorization')
                    : (AuditPlanWorkflow::LABELS[$plan['status']] ?? 'Unknown'),
                'canEdit' => $canPrepare && in_array($plan['status'], ['draft', 'returned'], true),
                'canRevise' => $canPrepare && in_array($plan['status'], ['accepted', 'published'], true),
                'canExport' => $canPrepare && !empty($plan['version']),
                'canDecide' => $approve && $archive->revisionKind !== \App\Services\QmsDocumentIdentity::REVISION_OFFICIAL && $plan['status'] === 'submitted',
                'canApprove' => $approve && $archive->revisionKind !== \App\Services\QmsDocumentIdentity::REVISION_OFFICIAL && $plan['status'] === 'submitted' && (int) ($plan['workflowSchema'] ?? 1) < 2 && empty($plan['header']['assignments']),
                'canAttachEvidence' => $canAttach,
                'canPublish' => $superAdmin && $externalAuthorization && $plan['status'] === 'submitted' && $currentEvidence
                    && $archive->revisionKind !== \App\Services\QmsDocumentIdentity::REVISION_OFFICIAL,
                'publicationBlocker' => $externalAuthorization && $plan['status'] === 'submitted'
                    ? ($currentEvidence ? ($superAdmin ? null : 'A Super Admin must verify the evidence and publish this plan.')
                        : 'Record authorization evidence for this submitted version before a Super Admin can publish it.')
                    : null,
                'authorizationEvidence' => $evidence,
                'preparationSnapshotHash' => $snapshot['snapshotHash'],
                'evidenceCandidates' => $canAttach ? $authorization->evidenceCandidates($actor, $archive) : [],
                'recordedIssuers' => $canAttach ? $authorization->issuers($actor, $archive) : [],
            ];
        })->sortBy(fn ($row) => $row['plan']['status'] === 'submitted' ? 0 : 1)->values();
        $reviewers = User::where('roleId', 1)->where('isActive', true);
        $knownReviewers = $plans->flatMap(fn ($row) => $row['plan']['header']['reviewerIds'] ?? [])->map('strval')->all();
        $actorScope = array_map('strval', app(\App\Services\OrganizationScope::class)->administrativeIds($actor));
        $unitIds = array_map('strval', $workflow->approvalUnitIds($actor));
        $planUnits = $prepare ? app(\App\Services\AuditPlanCoverage::class)->units($actor)
            : app(AuditAssignment::class)->units()->filter(fn ($unit) => in_array((string) $unit->getKey(), $unitIds, true));
        $colleges = \App\Models\College::whereIn('_id', app(QmsArchiveAccess::class)->ids($planUnits->pluck('collegeId')->all()))->get()->keyBy(fn ($college) => (string) $college->getKey());
        $unitCampuses = $planUnits->mapWithKeys(fn ($unit) => [(string) $unit->getKey() => \App\Services\AuditPlanContext::campusId($unit->campusId, $colleges->get((string) $unit->collegeId)?->campusId)]);
        $campuses = \App\Models\Campus::where('isActive', true)->whereIn('_id', app(QmsArchiveAccess::class)->ids($unitCampuses->filter()->all()))->get(['campusName']);
        $references = $prepare ? app(\App\Services\AuditPlanReference::class)->documents($actor, [], true)
            ->map(fn ($document) => app(\App\Services\AuditPlanReference::class)->card($document) + [
                'referenceKind' => $document->referenceKind,
                'revisionKind' => $document->revisionKind, 'revisionState' => $document->revisionState,
            ])->values() : collect();
        $today = now(config('system.timezone', 'Asia/Manila'))->toDateString();
        $teamOptions = $prepare ? app(\App\Services\IqaTeamOptions::class)->forUnits($actor, $planUnits, $today, $today) : ['auditors' => []];
        $eligibleAuditors = $teamOptions['auditors'];
        if ($superAdmin) {
            // Resolve only names already referenced by the visible schedules.
            $scheduled = $plans->flatMap(function ($row) {
                $header = $row['plan']['header'] ?? [];
                return array_merge($header['teamMemberIds'] ?? [], array_column($header['assignments'] ?? [], 'auditorId'));
            })->filter()->unique()->values()->all();
            $eligibleAuditors = User::where('roleId', 2)
                ->whereIn('_id', app(QmsArchiveAccess::class)->ids($scheduled))
                ->get(['fullName'])->map(fn ($user) => ['id' => (string) $user->getKey(), 'name' => $user->fullName])->values();
        }
        if ($prepare) {
            $allowedCampusIds = $planUnits->filter(fn ($u) => in_array((string) $u->getKey(), $teamOptions['preparerUnitIds'], true))->map(fn ($u) => $unitCampuses->get((string) $u->getKey()))->all();
            $campuses = $campuses->filter(fn ($c) => in_array((string) $c->getKey(), $allowedCampusIds, true));
            if ($actor->archiveResponsibility === 'cluster_administrator' && $actor->archiveCluster) {
                $registry = app(\App\Services\IqaClusterRegistry::class);
                $assignedCampuses = Campus::where('isActive', true)
                    ->where(fn ($q) => $q->whereNull('universityKey')->orWhere('universityKey', config('organization.universityKey')))
                    ->get()->filter(fn ($campus) => $registry->assignedMembership($actor, $registry->context('campus', $campus), $today, $today));
                $campuses = $campuses->concat($assignedCampuses)->unique(fn ($campus) => (string) $campus->getKey());
            }
        }
        $reviewers = $reviewers->get(['fullName', 'roleId', 'isActive', 'departmentId', 'archiveCollegeIds', 'administrativeScopes', 'archiveResponsibility', 'archiveCluster'])->filter(function ($user) use ($actor, $prepare, $knownReviewers, $actorScope) {
            return (int) $actor->roleId === 0 || in_array((string) $user->getKey(), $knownReviewers, true)
                || ($prepare && ((string) $user->getKey() === (string) $actor->getKey()
                    || array_intersect($actorScope, array_map('strval', app(\App\Services\OrganizationScope::class)->administrativeIds($user))) !== []));
        });
        $organizationGroups = $colleges->map(fn ($college) => [
            'id' => (string) $college->getKey(),
            'name' => $college->collegeName,
            'cluster' => app(\App\Services\IqaClusterRegistry::class)->context('college', $college)['recorded']['clusterName'] ?? null,
            'campusId' => (string) $college->campusId,
        ])->values();
        return response()->json(['plans' => $plans, 'attachmentPolicy' => config('qms.planAttachment'),
            'campusDiscoveryMessage' => $campuses->isEmpty() ? 'No active campuses were found in your assigned cluster or administrative coverage. Ask a Super Admin to check the account assignment and campus records.' : null, 'references' => $references, 'auditors' => $eligibleAuditors, 'canApprove' => $approve, 'canPrepare' => $prepare,
            'iqaRegistryVersion' => 1, 'governanceEnforced' => (bool) config('organization.institutionalGovernanceEnabled'),
            'earliestStartDate' => now(config('system.timezone', 'Asia/Manila'))->addDay()->toDateString(),
            'today' => now(config('system.timezone', 'Asia/Manila'))->toDateString(),
            'currentPreparer' => ['id' => (string) $actor->getKey(), 'name' => $actor->fullName],
            'units' => $planUnits->map(fn ($unit) => ['id' => (string) $unit->getKey(), 'name' => $unit->departmentName, 'detail' => $colleges->get((string) $unit->collegeId)?->collegeName ?: 'Standalone campus office',
                'campusId' => $unitCampuses->get((string) $unit->getKey()), 'collegeId' => $unit->collegeId ? (string) $unit->collegeId : null])->values(),
            'campuses' => $campuses->map(fn ($campus) => ['id' => (string) $campus->getKey(), 'name' => $campus->campusName,
                'iqaCluster' => app(\App\Services\IqaClusterRegistry::class)->context('campus', $campus)])->values(),
            'organizationGroups' => $organizationGroups,
            'reviewers' => $reviewers->map(fn ($user) => ['id' => (string) $user->getKey(), 'name' => $user->fullName])->values()])
            ->header('Cache-Control', 'no-store');
    }

    public function create(Request $request)
    {
        return $this->draftResponse(app(\App\Services\AuditPlanAttachment::class)->create($request), $request, 201);
    }

    public function uploadAttachment(Request $request, string $id)
    {
        return $this->draftResponse(app(\App\Services\AuditPlanAttachment::class)->upload($request, $id), $request);
    }

    public function removeAttachment(Request $request, string $id)
    {
        return $this->draftResponse(app(\App\Services\AuditPlanAttachment::class)->remove($request, $id), $request);
    }

    private function draftResponse(ArchiveDocument $document, Request $request, int $status = 200)
    {
        return response()->json(['id' => (string) $document->getKey(), 'version' => $document->auditPlan['version'],
            'plan' => $document->auditPlan, 'inlinePreparation' => (bool) $document->auditPlanInline,
            'attachment' => app(\App\Services\AuditPlanAttachment::class)->card($document, $request->user())], $status)
            ->header('Cache-Control', 'private, no-store');
    }

    public function previewAttachment(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->findOrFail($request->user()->getKey());
        $access = app(QmsArchiveAccess::class);
        $plan = $access->documents($actor)->where('_id', MongoId::parse($id))->firstOrFail();
        $link = $plan->auditPlan['header']['supportingAttachment'] ?? null;
        abort_unless($link, 404);
        $file = $access->documents($actor, true)->where('_id', MongoId::parse($link['revisionId']))->firstOrFail();
        $encrypted = app(\App\Services\ArchiveFileStorage::class)->readEncryptedFile($file->encryptedPath);
        abort_unless($encrypted !== null, 404);
        $bytes = app(\App\Services\ArchiveEncryptionService::class)->decrypt($encrypted, $file->encryptionIv, $file->encryptionTag, $file->encryptionKeyId);
        abort_unless(hash_equals($link['checksum'], hash('sha256', $bytes)), 409, 'Attachment integrity check failed.');
        app(\App\Services\AuditLogService::class)->record($request, 'Previewed supporting audit plan copy', 'archive_document', $file->getKey());
        return \App\Http\Middleware\MobileSync::verifiedFile($request, $bytes, $link['checksum'], ['Content-Type' => $file->mimeType, 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => (in_array($file->mimeType, ['application/pdf', 'image/png', 'image/jpeg'], true) ? 'inline' : 'attachment').'; filename="supporting-copy.'.pathinfo($file->originalName, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"]);
    }

    public function teamOptions(Request $request)
    {
        $actor = User::query()->project(['avatarData'=>0])->findOrFail($request->user()->getKey());
        abort_unless(app(\App\Services\QmsRepositoryPolicy::class)->leader($actor), 403);
        $data = $request->validate(['campusId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'campusIds' => 'sometimes|array|min:1|max:100', 'campusIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'unitIds' => 'required|array|min:1|max:100', 'unitIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'scheduleStart' => 'required|date_format:Y-m-d', 'scheduleEnd' => 'required|date_format:Y-m-d|after_or_equal:scheduleStart',
            'clusterId' => 'prohibited']);
        $scope = app(\App\Services\OrganizationScope::class);
        $units = $scope->units()->whereIn('_id', $scope->values($data['unitIds']))->get();
        $campusIds = \App\Services\AuditPlanCoverage::campusIds($data);
        abort_unless($campusIds[0] === $data['campusId'], 422, 'The primary campus must match the first selected campus.');
        abort_unless($units->count() === count($data['unitIds']) && $units->every(fn ($u) =>
            $scope->manages($actor, $u->getKey()) && ($subject = app(\App\Services\IqaClusterRegistry::class)->subject('unit', $u))[0] === 'campus' && in_array($subject[1], $campusIds, true)), 403,
            'The selected campus and covered units are unavailable in this ATL preparation scope.');
        app(\App\Services\AuditPlanCoverage::class)->validate($actor, $data);
        $campus = Campus::where('isActive', true)->findOrFail(MongoId::parse($data['campusId']));
        return response()->json(app(\App\Services\IqaTeamOptions::class)->forUnits($actor, $units, $data['scheduleStart'], $data['scheduleEnd'])
            + ['campusContext' => app(\App\Services\IqaClusterRegistry::class)->context('campus', $campus, $data['scheduleStart'], $data['scheduleEnd'])])
            ->header('Cache-Control', 'private, no-store');
    }

    public function assignments(Request $request, string $id)
    {
        return response()->json(app(\App\Services\AuditPlanAssignments::class)->page($request, $id))
            ->header('Cache-Control', 'private, no-store');
    }

    public function historicalAssignments(Request $request)
    {
        return response()->json(app(\App\Services\AuditPlanAssignments::class)->page($request))
            ->header('Cache-Control', 'private, no-store');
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
            array_column($header['dailySecretaries'] ?? [], 'userId'), array_column($header['assignments'] ?? [], 'auditorId'), [(string) ($header['secretaryId'] ?? '')],
            [(string) ($document->auditPlan['preparedBy'] ?? '')]));
        $personNames = User::whereIn('_id', $access->ids($personIds))->get(['fullName'])
            ->mapWithKeys(fn ($user) => [(string) $user->getKey() => $user->fullName]);
        $groupNames = \App\Models\College::whereIn('_id', $access->ids($header['organizationGroupIds'] ?? []))->get(['collegeName'])
            ->mapWithKeys(fn ($group) => [(string) $group->getKey() => $group->collegeName]);
        $preparedByName = $personNames->get((string) ($document->auditPlan['preparedBy'] ?? ''), 'Not recorded');
        $campusIds = \App\Services\AuditPlanCoverage::campusIds($header);
        $campusNames = Campus::whereIn('_id', $access->ids($campusIds))->get(['campusName'])
            ->mapWithKeys(fn ($campus) => [(string) $campus->getKey() => $campus->campusName]);
        $campusName = collect($campusIds)->map(fn ($id) => $campusNames->get($id, $id))->implode(', ');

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
            'id' => (string) $archive->getKey(), 'version' => $archive->auditPlan['version'], 'status' => $archive->auditPlan['status'],
            'plan' => $archive->auditPlan, 'inlinePreparation' => (bool) $archive->auditPlanInline,
            'attachment' => app(\App\Services\AuditPlanAttachment::class)->card($archive, $request->user())]);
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

    public function publish(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive && (int) $actor->roleId === 0, 403);
        $data = $request->validate([
            'planVersion' => 'required|integer|min:1',
            'snapshotHash' => ['required', 'string', 'regex:/^sha256:[a-f0-9]{64}$/'],
            'evidenceId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'remarks' => 'required|string|max:3000',
            'confirmed' => 'accepted',
        ]);
        $plan = app(AuditPlanWorkflow::class)->approvalQuery($actor)->whereNull('deletedAt')->findOrFail(MongoId::parse($id));
        app(AuditPlanPublisher::class)->publish($actor, $plan, $data);

        return response()->json(['message' => 'Audit plan published. Active users were notified.']);
    }
}
