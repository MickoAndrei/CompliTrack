<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, Audit, AuditPlan, User};
use App\Services\{AuditAssignment, AuditLogService, AuditPlanDocument, AuditPlanPermissions, AuditPlanWorkflow, QmsArchiveAccess};
use App\Support\{IndependenceProcedure, MongoId};
use Illuminate\Http\Request;

class AuditPlanController extends Controller
{
    public function index(Request $request)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $approve = app(AuditPlanPermissions::class)->allows($actor, false);
        $prepare = app(AuditPlanWorkflow::class)->canPrepareIndependent($actor);
        abort_unless($approve || $prepare, 403, 'Audit plan preparation or approval permission is required.');
        $workflow = app(AuditPlanWorkflow::class);

        $legacyQuery = $approve ? $workflow->approvalQuery() : app(QmsArchiveAccess::class)->documents($actor);
        $legacyPlans = $legacyQuery->whereNotNull('auditPlan')->get()->map(function ($archive) use ($actor, $approve, $workflow) {
            return $this->serializePlan($archive, $actor, $approve, $workflow, true);
        });

        $independentQuery = $workflow->independentApprovalQuery();
        if (!$approve) {
            $actorId = (string) $actor->getKey();
            $independentQuery->where(function ($query) use ($actorId) {
                $query->where('createdBy', MongoId::parse($actorId))
                    ->orWhere('preparedBy', MongoId::parse($actorId))
                    ->orWhere('header.auditTeamLeaderId', $actorId)
                    ->orWhere('header.auditTeamLeaderId', strtolower($actorId));
            });
        }
        $independentPlans = $independentQuery->get()->map(function ($plan) use ($actor, $approve, $workflow) {
            return $this->serializePlan($plan, $actor, $approve, $workflow, false);
        });

        $plans = $legacyPlans->concat($independentPlans)
            ->sortBy(fn ($row) => $row['plan']['status'] === 'submitted' ? 0 : 1)
            ->values();

        // Legacy archive picker is retained only for historical document-linked plans, not new creation.
        $archives = collect();

        $reviewers = User::where('roleId', 1)->where('isActive', true);
        if (!$prepare) {
            $reviewers->whereIn('_id', app(QmsArchiveAccess::class)->ids($plans->flatMap(fn ($row) => $row['plan']['header']['reviewerIds'] ?? [])->all()));
        }
        $units = app(AuditAssignment::class)->units()->filter(fn ($unit) => in_array(strtolower((string) ($unit->campusName ?? 'claveria')), ['claveria', 'ustp claveria campus'], true));
        $teamMembers = collect();
        $dpmDocuments = collect();
        if ($prepare) {
            $teamMembers = User::where('roleId', 2)->where('isActive', true)->get(['fullName', 'roleId', 'isActive', 'departmentId', 'assignedDepartmentIds', 'conflictDepartmentIds'])
                ->filter(fn ($person) => $units->contains(fn ($unit) => app(AuditAssignment::class)->eligible($person, $unit)))
                ->map(fn ($person) => ['id' => (string) $person->getKey(), 'name' => $person->fullName])->values();
            $dpmDocuments = app(QmsArchiveAccess::class)->documents($actor)->where('ownershipVerified', true)->get(['_id', 'documentReference', 'fileCode', 'title', 'originalName', 'sourceMetadata'])
                ->map(function ($document) {
                    $source = $document->sourceMetadata ?? [];
                    $code = $document->documentReference ?: ($source['documentCode'] ?? $document->fileCode);
                    $title = $document->title ?: ($source['title'] ?? $document->originalName);
                    return ['id' => (string) $document->getKey(), 'code' => $code, 'title' => $title];
                })->filter(fn ($document) => filled($document['code']) && filled($document['title'])
                    && preg_match('/^(?:DPM|SCP)(?:-|$)/i', (string) $document['code']))->sortBy('code')->values();
        } else {
            $memberIds = $plans->flatMap(fn ($row) => $row['plan']['header']['teamMemberIds'] ?? [])->unique()->values()->all();
            $teamMembers = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($memberIds))->get(['fullName'])
                ->map(fn ($person) => ['id' => (string) $person->getKey(), 'name' => $person->fullName])->values();
        }
        return response()->json(['plans' => $plans, 'archives' => $archives, 'canApprove' => $approve, 'canPrepare' => $prepare,
            'units' => $units->map(fn ($unit) => ['id' => (string) $unit->getKey(), 'name' => $unit->departmentName])->values(),
            'reviewers' => $reviewers->get(['fullName'])->map(fn ($user) => ['id' => (string) $user->getKey(), 'name' => $user->fullName]),
            'teamMembers' => $teamMembers, 'dpmDocuments' => $dpmDocuments,
            'referenceStandards' => AuditPlanWorkflow::REFERENCE_STANDARDS])
            ->header('Cache-Control', 'no-store');
    }

    private function serializePlan(ArchiveDocument|AuditPlan $record, User $actor, bool $approve, AuditPlanWorkflow $workflow, bool $legacy): array
    {
        $plan = $workflow->planData($record);
        $canPrepare = $workflow->canPrepare($actor, $record);
        $title = $legacy
            ? ($record->title ?: $record->originalName)
            : ($record->title ?: ($plan['header']['iqaNo'] ?? 'Draft Internal Quality Audit Plan'));
        $reference = $legacy
            ? ($record->documentReference ?: $record->fileCode)
            : ($plan['header']['iqaNo'] ?? null);
        $documentEligible = $legacy ? AuditPlanDocument::eligible($record) : true;
        $legacyWarning = null;
        if ($legacy && (!$documentEligible || !IndependenceProcedure::meaningful($plan['header']['procedureReference'] ?? null))) {
            $legacyWarning = 'Legacy plan: document classification or independence procedure needs confirmation on revision. Historical approval and assignment snapshots are preserved.';
        }
        return [
            'id' => (string) $record->getKey(),
            'title' => $title,
            'reference' => $reference,
            'plan' => $plan,
            'independent' => !$legacy,
            'legacyArchive' => $legacy,
            'documentEligible' => $documentEligible,
            'legacyWarning' => $legacyWarning,
            'generationStatus' => $legacy ? null : ($record->generationStatus ?? null),
            'stateLabel' => AuditPlanWorkflow::LABELS[$plan['status']] ?? 'Unknown',
            'canEdit' => $canPrepare && in_array($plan['status'], ['draft', 'returned'], true),
            'canDelete' => !$legacy && $canPrepare && $plan['status'] === 'draft',
            'canRevise' => $canPrepare && $plan['status'] === 'accepted',
            'canDecide' => $approve && $plan['status'] === 'submitted',
            'canGenerateAssignments' => $approve && $plan['status'] === 'accepted' && array_key_exists('scheduleEntries', $plan['header'] ?? []),
        ];
    }

    public function store(Request $request)
    {
        $plan = app(AuditPlanWorkflow::class)->create($request);
        return response()->json([
            'message' => 'Audit plan '.AuditPlanWorkflow::LABELS[$plan->status].'.',
            'id' => (string) $plan->getKey(),
            'version' => $plan->version,
            'status' => $plan->status,
        ], 201);
    }

    public function update(Request $request, string $id)
    {
        $record = app(AuditPlanWorkflow::class)->transition($request, $id);
        $plan = app(AuditPlanWorkflow::class)->planData($record);
        return response()->json([
            'message' => 'Audit plan '.AuditPlanWorkflow::LABELS[$plan['status']].'.',
            'id' => (string) $record->getKey(),
            'version' => $plan['version'],
            'status' => $plan['status'],
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $data = $request->validate(['version' => 'required|integer|min:1']);
        $plan = AuditPlan::where('_id', MongoId::parse($id))->firstOrFail();
        $workflow = app(AuditPlanWorkflow::class);
        abort_unless($workflow->canPrepare($actor, $plan), 403, 'Audit plan preparation permission is required.');
        abort_unless($plan->status === 'draft', 409, 'Only draft audit plans can be deleted.');
        abort_unless((int) $plan->version === (int) $data['version'], 409, 'The plan changed. Reload before deleting.');
        abort_if(Audit::where('planId', $plan->getKey())->exists(), 409,
            'This plan has audit assignments and cannot be deleted.');

        $planId = (string) $plan->getKey();
        abort_unless($plan->delete(), 500, 'The draft audit plan could not be deleted.');
        app(AuditLogService::class)->record($request, 'Deleted draft audit plan', 'audit_plan', $planId);

        return response()->json(['message' => 'Draft audit plan deleted.', 'id' => $planId]);
    }

    public function generateAssignments(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive && app(AuditPlanPermissions::class)->allows($actor), 403,
            'Audit plan assignment generation permission is required.');
        $workflow = app(AuditPlanWorkflow::class);
        $independent = AuditPlan::where('_id', MongoId::parse($id))->first();
        if ($independent) {
            $created = app(\App\Services\AuditPlanAssignments::class)->generate($independent, $actor, $request);
            return response()->json(['message' => 'Approved schedule assignments are up to date.', 'created' => $created]);
        }
        $plan = $workflow->approvalQuery()->where('_id', MongoId::parse($id))->firstOrFail();
        $created = app(\App\Services\AuditPlanAssignments::class)->generate($plan, $actor, $request);
        return response()->json(['message' => 'Approved schedule assignments are up to date.', 'created' => $created]);
    }

    public function print(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $workflow = app(AuditPlanWorkflow::class);
        $independent = AuditPlan::where('_id', MongoId::parse($id))->first();
        if ($independent) {
            abort_unless(app(AuditPlanPermissions::class)->allows($actor, false) || $workflow->canPrepare($actor, $independent), 404);
            $planData = $independent->planPayload();
            $header = $planData['header'] ?? [];
            $peopleIds = array_values(array_unique(array_filter(array_merge(
                [$header['auditTeamLeaderId'] ?? null, $planData['approvedBy'] ?? null],
                $header['teamMemberIds'] ?? [],
                collect($header['scheduleDays'] ?? [])->pluck('secretaryId')->all()
            ))));
            $people = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($peopleIds))->get(['fullName'])->keyBy(fn ($person) => (string) $person->getKey());
            $plan = $independent;
            return response()->view('audit-plans.print', compact('plan', 'header', 'people', 'planData'))->header('Cache-Control', 'private, no-store');
        }
        $plan = $workflow->approvalQuery()->where('_id', MongoId::parse($id))->whereNotNull('auditPlan')->first();
        if (!$plan || (!app(AuditPlanPermissions::class)->allows($actor, false) && !$workflow->canPrepare($actor, $plan))) {
            abort(404);
        }
        $header = $plan->auditPlan['header'] ?? [];
        $planData = $plan->auditPlan;
        $peopleIds = array_values(array_unique(array_filter(array_merge(
            [$header['auditTeamLeaderId'] ?? null, $plan->auditPlan['approvedBy'] ?? null],
            $header['teamMemberIds'] ?? [],
            collect($header['scheduleDays'] ?? [])->pluck('secretaryId')->all()
        ))));
        $people = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($peopleIds))->get(['fullName'])->keyBy(fn ($person) => (string) $person->getKey());
        return response()->view('audit-plans.print', compact('plan', 'header', 'people', 'planData'))->header('Cache-Control', 'private, no-store');
    }
}
