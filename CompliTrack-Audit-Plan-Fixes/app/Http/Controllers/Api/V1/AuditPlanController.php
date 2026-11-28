<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, User};
use App\Services\{AuditAssignment, AuditPlanPermissions, AuditPlanWorkflow, QmsArchiveAccess};
use Illuminate\Http\Request;

class AuditPlanController extends Controller
{
    public function index(Request $request)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $approve = app(AuditPlanPermissions::class)->allows($actor, false);
        $prepare = (int) $actor->roleId === 1 && app(QmsArchiveAccess::class)->isAuditTeamLeader($actor);
        abort_unless($approve || $prepare, 403, 'Audit plan preparation or approval permission is required.');
        $workflow = app(AuditPlanWorkflow::class);
        $query = $approve ? $workflow->approvalQuery() : app(QmsArchiveAccess::class)->documents($actor);
        $plans = $query->whereNotNull('auditPlan')->get()->map(function ($archive) use ($actor, $approve, $workflow) {
            $plan = $archive->auditPlan;
            $canPrepare = $workflow->canPrepare($actor, $archive);
            return ['id' => (string) $archive->getKey(), 'title' => $archive->title ?: $archive->originalName,
                'reference' => $archive->documentReference ?: $archive->fileCode, 'plan' => $plan,
                'documentEligible' => \App\Services\AuditPlanDocument::eligible($archive),
                'legacyWarning' => (!\App\Services\AuditPlanDocument::eligible($archive) || !\App\Support\IndependenceProcedure::meaningful($plan['header']['procedureReference'] ?? null))
                    ? 'Legacy plan: document classification or independence procedure needs confirmation on revision. Historical approval and assignment snapshots are preserved.' : null,
                'stateLabel' => AuditPlanWorkflow::LABELS[$plan['status']] ?? 'Unknown',
                'canEdit' => $canPrepare && in_array($plan['status'], ['draft', 'returned'], true),
                'canRevise' => $canPrepare && $plan['status'] === 'accepted',
                'canDecide' => $approve && $plan['status'] === 'submitted',
                'canGenerateAssignments' => $approve && $plan['status'] === 'accepted' && array_key_exists('scheduleEntries', $plan['header'] ?? [])];
        })->sortBy(fn ($row) => $row['plan']['status'] === 'submitted' ? 0 : 1)->values();
        $archives = $prepare ? app(QmsArchiveAccess::class)->documents($actor)->whereNull('auditPlan')->get()
            ->filter(fn ($archive) => $workflow->canPrepare($actor, $archive))
            ->filter(fn ($archive) => $archive->ownershipVerified && filled($archive->documentReference ?: $archive->fileCode))
            ->map(fn ($archive) => \App\Services\AuditPlanDocument::card($archive))->values() : collect();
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

    public function update(Request $request, string $id)
    {
        $archive = app(AuditPlanWorkflow::class)->transition($request, $id);
        return response()->json(['message' => 'Audit plan '.AuditPlanWorkflow::LABELS[$archive->auditPlan['status']].'.',
            'version' => $archive->auditPlan['version'], 'status' => $archive->auditPlan['status']]);
    }

    public function generateAssignments(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive && app(AuditPlanPermissions::class)->allows($actor), 403,
            'Audit plan assignment generation permission is required.');
        $plan = app(AuditPlanWorkflow::class)->approvalQuery()->where('_id', \App\Support\MongoId::parse($id))->firstOrFail();
        $created = app(\App\Services\AuditPlanAssignments::class)->generate($plan, $actor, $request);
        return response()->json(['message' => 'Approved schedule assignments are up to date.', 'created' => $created]);
    }

    public function print(Request $request, string $id)
    {
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $workflow = app(AuditPlanWorkflow::class);
        $plan = $workflow->approvalQuery()->where('_id', \App\Support\MongoId::parse($id))->whereNotNull('auditPlan')->first();
        if (!$plan || (!app(AuditPlanPermissions::class)->allows($actor, false) && !$workflow->canPrepare($actor, $plan))) {
            abort(404);
        }
        $header = $plan->auditPlan['header'] ?? [];
        $peopleIds = array_values(array_unique(array_filter(array_merge(
            [$header['auditTeamLeaderId'] ?? null, $plan->auditPlan['approvedBy'] ?? null],
            $header['teamMemberIds'] ?? [],
            collect($header['scheduleDays'] ?? [])->pluck('secretaryId')->all()
        ))));
        $people = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($peopleIds))->get(['fullName'])->keyBy(fn ($person) => (string) $person->getKey());
        return response()->view('audit-plans.print', compact('plan', 'header', 'people'))->header('Cache-Control', 'private, no-store');
    }
}
