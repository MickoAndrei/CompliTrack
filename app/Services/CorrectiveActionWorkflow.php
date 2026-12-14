<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\ComplianceCheck;
use App\Models\User;
use App\Support\CarTimeline;
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** V64 CAR Part 2, independent verification and ATL concurrence lifecycle. */
class CorrectiveActionWorkflow
{
    public const PART1_GATE_VERSION = 3;

    private const ACTIVE = ['open', 'in_progress', 'returned_for_revision'];

    public function __construct(private readonly RoleScopeService $scopes, private readonly AuditLogService $logs) {}

    public static function requiresPlanReview(ComplianceCheck $check): bool
    {
        return (int) ($check->workflowVersion ?? 1) >= 2
            && ($check->planReview !== null || !collect($check->correctionHistory ?? [])->contains('action', 'submit'));
    }

    public static function awaitsAcknowledgment(ComplianceCheck $check): bool
    {
        return (int) $check->workflowVersion >= self::PART1_GATE_VERSION
            && $check->correctiveStatus === 'open' && filled($check->issuedAt) && empty($check->acknowledgedAt);
    }

    public function canIssuePart1(User $actor, ComplianceCheck $check): bool
    {
        return $this->isAtlInScope($actor, $check) && $check->result === 'non_compliant'
            && (int) $check->workflowVersion >= self::PART1_GATE_VERSION
            && $check->correctiveStatus === 'proposed' && empty($check->issuedAt) && empty($check->auditorRelease);
    }

    public function issuePart1(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($this->isAtlInScope($actor, $check), 403);
        abort_unless($this->canIssuePart1($actor, $check), 409, 'This CAR is not awaiting Part 1 approval.');
        $part1 = $check->carPart1 ?? [];
        $log = $check->carLog ?? [];
        abort_unless(filled($log['issue'] ?? null) && filled($part1['criterion'] ?? null) && filled($part1['evidence'] ?? null),
            422, 'The auditor must record the finding, criterion and objective evidence before issuance.');
        $ownerId = $check->auditeeId ?: ($data['auditeeId'] ?? null);
        $owner = $ownerId ? User::find(MongoId::parse((string) $ownerId)) : null;
        abort_unless($owner && $owner->isActive && (int) $owner->roleId === 3 && (string) $owner->departmentId === (string) $check->departmentId,
            422, 'Assign an active auditee in the audited department before issuing Part 1.');
        $timezone = config('system.timezone', 'Asia/Manila');
        $due = Carbon::createFromFormat('!Y-m-d', $data['dueDate'], $timezone);
        if ($due->lt(now($timezone)->startOfDay())) {
            throw ValidationException::withMessages(['dueDate' => 'The response due date must be today or later.']);
        }

        if ($part1['auditorReleaseRequired'] ?? false) {
            abort_unless($check->auditorId && (int) $check->recordVersion === (int) $data['version'], 409);
            DB::connection('mongodb')->transaction(function () use ($actor, $check, $owner, $data, $request) {
                $now = now()->utc();
                $approval = ['approvedBy' => $actor->getKey(), 'approvedAt' => $now,
                    'owner' => $owner->getKey(), 'dueDate' => $data['dueDate'], 'classification' => $data['classification']];
                $changed = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'proposed')
                    ->whereNull('issuedAt')->whereNull('auditorRelease')->where('recordVersion', (int) $data['version'])
                    ->update(['auditorRelease' => $approval, 'recordVersion' => (int) $data['version'] + 1,
                        'auditeeId' => $owner->getKey(), 'statusHistory' => array_merge($check->statusHistory ?? [], [[
                            'status' => 'proposed', 'changedByUserId' => $actor->getKey(), 'timestamp' => $now,
                            'remarks' => 'ATL approved Part 1. Awaiting release by the assigned auditor.',
                        ]])]);
                abort_unless($changed === 1, 409, 'Reload the CAR before approving.');
                app(NotificationDispatchService::class)->persist($check->auditorId, 'car:'.$check->getKey().':approved',
                    'corrective_action_created', 'CAR approved by ATL', 'Review and send the approved CAR to the auditee.',
                    $actor->getKey(), $check->getKey(), '/auditor/corrective-actions');
                $this->logs->record($request, 'Approved CAR Part 1 for auditor release', 'compliance_check', $check->getKey());
            });
            return $check->fresh();
        }
        return $this->issueApproved($actor, $check, $data, $owner, $request, $due);
    }

    public function releasePart1(User $actor, ComplianceCheck $check, int $version, Request $request): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2 && (string) $actor->getKey() === (string) $check->auditorId
            && $this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId)), 403);
        $approval = $check->auditorRelease;
        abort_unless($approval && $check->correctiveStatus === 'proposed' && empty($check->issuedAt)
            && (string) $approval['owner'] === (string) $check->auditeeId, 409, 'No matching approval is pending.');
        $owner = User::find(MongoId::parse((string) $approval['owner']));
        abort_unless($owner && $owner->isActive && (int) $owner->roleId === 3 && (string) $owner->departmentId === (string) $check->departmentId, 422);
        $due = Carbon::createFromFormat('!Y-m-d', $approval['dueDate'], config('system.timezone', 'Asia/Manila'));
        return $this->issueApproved($actor, $check, ['version' => $version, 'classification' => $approval['classification']], $owner, $request, $due);
    }

    private function issueApproved(User $actor, ComplianceCheck $check, array $data, User $owner, Request $request, Carbon $due): ComplianceCheck
    {
        $part1 = $check->carPart1;
        $log = $check->carLog;
        DB::connection('mongodb')->transaction(function () use ($actor, $check, $data, $owner, $request, $due, $part1, $log) {
            abort_unless((int) $check->recordVersion === (int) $data['version'], 409, 'The CAR changed. Reload before issuing Part 1.');
            $now = now()->utc();
            $code = app(CounterService::class)->next('CAR', yearly: true);
            $updated = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'proposed')
                ->whereNull('issuedAt')->where('recordVersion', (int) $data['version'])->update([
                    'checkCode' => $code, 'correctiveStatus' => 'open', 'dueDate' => $due->utc(),
                    'auditeeId' => $owner->getKey(),
                    'issuedAt' => $now, 'issuedByUserId' => $check->auditorRelease['approvedBy'] ?? $actor->getKey(), 'releasedByUserId' => $actor->getKey(), 'recordVersion' => (int) $data['version'] + 1,
                    'referenceStandard' => $part1['criterion'],
                    'carPart1' => array_replace($part1, ['finalClassification' => $data['classification'], 'auditeeName' => $owner->fullName]),
                    'carLog' => array_replace($log, ['carNo' => $code, 'dateSubmitted' => $now->toIso8601String(), 'assignedTo' => $owner->fullName]),
                    'statusHistory' => array_merge($check->statusHistory ?? [], [[
                        'status' => 'open', 'previousStatus' => 'proposed', 'changedByUserId' => $actor->getKey(),
                        'remarks' => 'Part 1 approved and issued. Awaiting auditee acknowledgment.', 'timestamp' => $now,
                    ]]),
                ]);
            abort_unless($updated === 1, 409, 'The CAR changed. Reload before issuing Part 1.');
            app(NotificationDispatchService::class)->persist($owner->getKey(), 'car:'.$check->getKey().':part1-issued',
                'corrective_action_created', 'Corrective action issued', 'Acknowledge Part 1 of '.$code.' before starting your action plan.',
                $actor->getKey(), $check->getKey(), '/auditee/my-findings?detail='.$check->getKey().'#corrective');
            $this->logs->record($request, 'Issued CAR Part 1', 'compliance_check', $check->getKey());
        });

        return $check->fresh();
    }

    public function acknowledgePart1(User $actor, ComplianceCheck $check, int $version, Request $request): void
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 3 && (string) $actor->getKey() === (string) $check->auditeeId
            && (string) $actor->departmentId === (string) $check->departmentId, 403);
        abort_unless(self::awaitsAcknowledgment($check), 409, 'This CAR is not awaiting acknowledgment.');
        $now = now()->utc();
        DB::connection('mongodb')->transaction(function () use ($actor, $check, $version, $request, $now) {
            $updated = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'open')
                ->whereNull('acknowledgedAt')->where('recordVersion', $version)->update([
                    'correctiveStatus' => 'in_progress', 'acknowledgedAt' => $now, 'acknowledgedByUserId' => $actor->getKey(),
                    'recordVersion' => $version + 1, 'statusHistory' => array_merge($check->statusHistory ?? [], [[
                        'status' => 'in_progress', 'previousStatus' => 'open', 'changedByUserId' => $actor->getKey(),
                        'remarks' => 'Auditee acknowledged CAR Part 1.', 'timestamp' => $now,
                    ]]),
                ]);
            abort_unless($updated === 1, 409, 'The CAR changed. Reload before acknowledging Part 1.');
            app(NotificationDispatchService::class)->persist($check->auditorId, 'car:'.$check->getKey().':acknowledged',
                'car_acknowledged', 'CAR Part 1 acknowledged',
                $actor->fullName.' acknowledged receipt of '.$check->checkCode.'.', $actor->getKey(), $check->getKey(), '/auditor/corrective-actions');
            $this->logs->record($request, 'Acknowledged CAR Part 1', 'compliance_check', $check->getKey());
        });
    }

    public static function auditeeStage(User $actor, ComplianceCheck $check): string
    {
        if (!$actor->isActive || (int) $actor->roleId !== 3 || !$check->auditeeId || !$check->departmentId
            || (string) $actor->getKey() !== (string) $check->auditeeId
            || (string) $actor->departmentId !== (string) $check->departmentId
            || $check->result !== 'non_compliant' || !in_array($check->correctiveStatus, self::ACTIVE, true)
            || ((int) $check->workflowVersion >= 2 && blank($check->issuedAt))) {
            return 'read_only';
        }
        if (self::awaitsAcknowledgment($check)) { return 'acknowledge'; }
        if (!self::requiresPlanReview($check)) { return 'legacy'; }

        return match ($check->planReview['decision'] ?? null) {
            'approved' => self::acceptsEvidence($check) ? 'approved' : 'read_only',
            'pending' => 'pending',
            'returned', null => 'plan',
            default => 'read_only',
        };
    }

    public static function acceptsEvidence(ComplianceCheck $check, bool $immediateCorrection = false): bool
    {
        if ($check->result !== 'non_compliant' || !in_array($check->correctiveStatus, self::ACTIVE, true)) {
            return false;
        }
        if (self::awaitsAcknowledgment($check)) { return false; }
        if (!self::requiresPlanReview($check)) { return true; }

        return filled($check->issuedAt) && ($immediateCorrection || ($check->planReview['decision'] ?? null) === 'approved');
    }

    public static function evidenceWriteFilter(ComplianceCheck $check): array
    {
        return [
            '_id' => MongoId::parse((string) $check->getKey()),
            'result' => 'non_compliant',
            'correctiveStatus' => $check->getRawOriginal('correctiveStatus'),
            'recordVersion' => $check->getRawOriginal('recordVersion'),
        ];
    }

    public function savePlan(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 3
            && (string) $check->auditeeId === (string) $actor->getKey()
            && (string) $check->departmentId === (string) $actor->departmentId, 403);
        abort_unless((int) ($check->workflowVersion ?? 1) < 2 || filled($check->issuedAt ?? null), 403,
            'This CAR has not been approved and issued.');
        abort_if(self::awaitsAcknowledgment($check), 409, 'Acknowledge CAR Part 1 before saving Part 2.');
        abort_unless($check->result === 'non_compliant' && in_array($check->correctiveStatus, self::ACTIVE, true), 409,
            'This corrective action is not accepting a Part 2 update.');
        $recordVersion = (int) ($check->recordVersion ?? 0);
        $storedVersion = $check->getRawOriginal('recordVersion');
        abort_unless((int) $data['version'] === $recordVersion, 409, 'The corrective action changed. Reload before saving.');

        $action = $data['action'];
        $phased = self::requiresPlanReview($check);
        $decision = $check->planReview['decision'] ?? null;
        if ($phased && $action === 'submit') {
            abort_unless($decision === 'approved', 409, 'The auditor must approve the action plan before you request verification.');
            if (empty($check->evidenceResponses) && !\App\Models\ArchiveDocument::whereIn('_id', $check->linkedArchiveIds ?? [])
                ->whereNull('deletedAt')->exists()) {
                throw ValidationException::withMessages(['evidence' => 'Attach evidence or record a permitted evidence reference before requesting verification.']);
            }
            $data = ['implementation' => $data['implementation'] ?? null] + ($check->part2 ?? []);
        } elseif ($phased) {
            abort_if(in_array($decision, ['pending', 'approved'], true), 409, 'The submitted action plan is locked.');
        } else {
            abort_if($action === 'submit_plan', 409, 'This CAR is already using the existing verification workflow.');
        }
        if ($action === 'draft') {
            $data += $check->part2 ?? [];
        }
        $now = now()->utc();
        $plan = [
            'rootCause' => trim((string) ($data['rootCause'] ?? '')),
            'correction' => trim((string) ($data['correction'] ?? '')),
            'correctiveAction' => trim((string) ($data['correctiveAction'] ?? '')),
            'implementation' => !$phased || $action === 'submit' ? (trim((string) ($data['implementation'] ?? '')) ?: null)
                : ($check->part2['implementation'] ?? null),
            'targetDate' => $data['targetDate'] ?? null,
            'recordedBy' => (string) $actor->getKey(),
            'recordedAt' => $now->toIso8601String(),
        ];
        if ($action !== 'draft') {
            $required = ['rootCause', 'correction', 'correctiveAction'];
            if ($action === 'submit') { $required[] = 'implementation'; }
            foreach ($required as $field) {
                if (mb_strlen((string) $plan[$field]) < 5) {
                    throw ValidationException::withMessages([$field => 'Provide a specific response of at least 5 characters.']);
                }
            }
        }
        $next = $action === 'submit' ? 'awaiting_verification' : 'in_progress';
        $event = ['id' => (string) Str::uuid(), 'action' => $action, 'plan' => $plan,
            'actor' => (string) $actor->getKey(), 'at' => $now->toIso8601String()];
        $description = match ($action) {
            'submit_plan' => 'Action plan submitted for approval.',
            'submit' => 'Corrective action submitted for independent verification.',
            default => 'Corrective action draft saved.',
        };
        $statusEvent = ['status' => $next, 'previousStatus' => $check->correctiveStatus,
            'changedByUserId' => $actor->getKey(), 'remarks' => $description, 'timestamp' => $now];
        $review = $action === 'submit_plan' ? ['planReview' => ['decision' => 'pending', 'submittedAt' => $event['at']]] : [];
        $query = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', $check->getRawOriginal('correctiveStatus'));
        $storedVersion === null ? $query->whereRaw(['recordVersion' => ['$exists' => false]]) : $query->where('recordVersion', (int) $storedVersion);
        $modified = $query->update(['part2' => $plan, 'correctiveStatus' => $next, 'recordVersion' => $recordVersion + 1,
            'correctionHistory' => array_merge($check->correctionHistory ?? [], [$event]),
            'statusHistory' => array_merge($check->statusHistory ?? [], [$statusEvent])] + $review);
        abort_unless($modified === 1, 409, 'The corrective action changed. Reload before saving.');
        $this->logs->record($request, $description, 'compliance_check', $check->getKey());
        if ($action === 'submit_plan') {
            app(NotificationDispatchService::class)->persist($check->auditorId, 'car:'.$check->getKey().':plan:'.($recordVersion + 1),
                'car_plan_submitted', 'Corrective action plan ready for approval',
                $check->checkCode.' has a proposed action plan to review.', $actor->getKey(), $check->getKey(), '/auditor/corrective-actions');
        } elseif ($action === 'submit') {
            $recipient = $check->verifierId ?: $check->auditorId;
            app(NotificationDispatchService::class)->persist($recipient, 'car:'.$check->getKey().':verification:'.($recordVersion + 1),
                'corrective_evidence_submitted', 'Corrective action ready for verification',
                $check->checkCode.' has a completed Part 2 and evidence ready for independent verification.', $actor->getKey(), $check->getKey(), '/auditor/corrective-actions');
        }

        return $check->fresh();
    }

    public function reviewPlan(User $actor, ComplianceCheck $check, array $data, Request $request): void
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2
            && (string) $check->auditorId === (string) $actor->getKey()
            && $this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId)), 403);
        abort_unless($check->result === 'non_compliant' && $check->correctiveStatus === 'in_progress'
            && ($check->planReview['decision'] ?? null) === 'pending', 409, 'This action plan is no longer awaiting review.');
        $now = now()->utc();
        $approved = $data['decision'] === 'approve';
        $status = $approved ? 'in_progress' : 'returned_for_revision';
        $review = array_replace($check->planReview, [
            'decision' => $approved ? 'approved' : 'returned',
            'remarks' => trim((string) ($data['remarks'] ?? '')),
            'reviewedBy' => (string) $actor->getKey(), 'reviewedAt' => $now->toIso8601String(),
        ]);
        $modified = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'in_progress')
            ->where('recordVersion', (int) $data['version'])->where('planReview.decision', 'pending')
            ->update(['planReview' => $review, 'correctiveStatus' => $status, 'recordVersion' => (int) $data['version'] + 1,
                'planReviewHistory' => array_merge($check->planReviewHistory ?? [], [$review]),
                'statusHistory' => array_merge($check->statusHistory ?? [], [[
                    'status' => $status, 'previousStatus' => 'in_progress', 'changedByUserId' => $actor->getKey(),
                    'remarks' => ($approved ? 'Action plan approved.' : 'Action plan returned for revision.').' '.$review['remarks'],
                    'timestamp' => $now,
                ]])]);
        abort_unless($modified === 1, 409, 'The action plan changed. Reload before reviewing.');
        $title = $approved ? 'Corrective action plan approved' : 'Corrective action plan returned';
        $this->logs->record($request, $title, 'compliance_check', $check->getKey());
        app(NotificationDispatchService::class)->persist($check->auditeeId, 'car:'.$check->getKey().':plan-review:'.((int) $data['version'] + 1),
            $approved ? 'car_plan_approved' : 'car_plan_returned', $title,
            $check->checkCode.': '.($approved ? 'Carry out the plan and attach implementation evidence.' : $review['remarks']),
            $actor->getKey(), $check->getKey(), '/auditee/my-findings?detail='.$check->getKey().'#corrective');
    }

    public function verify(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2, 403);
        $verifierId = (string) ($check->verifierId ?: $check->auditorId);
        abort_unless($verifierId === (string) $actor->getKey() && (string) $check->auditeeId !== (string) $actor->getKey(), 403,
            'Only the designated independent verifier can record this assessment.');
        abort_unless($this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId)), 403);
        abort_unless($this->isAwaitingVerification($check), 409, 'This CAR is not awaiting verification.');
        $recordVersion = (int) ($check->recordVersion ?? 0);
        $storedVersion = $check->getRawOriginal('recordVersion');
        abort_unless((int) $data['version'] === $recordVersion, 409, 'The CAR changed. Reload before verifying.');
        $now = now()->utc();
        $attempt = ['id' => (string) Str::uuid(), 'result' => $data['result'], 'method' => $data['method'],
            'remarks' => trim($data['remarks']), 'additionalAction' => trim((string) ($data['additionalAction'] ?? '')) ?: null,
            'verifiedBy' => (string) $actor->getKey(), 'verifiedAt' => $now->toIso8601String()];
        if ($data['result'] === 'fail' && !$attempt['additionalAction']) {
            throw ValidationException::withMessages(['additionalAction' => 'Describe the further action required after a failed verification.']);
        }
        $next = $data['result'] === 'pass' ? 'closure_recommended' : 'returned_for_revision';
        $query = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'awaiting_verification');
        $storedVersion === null ? $query->whereRaw(['recordVersion' => ['$exists' => false]]) : $query->where('recordVersion', (int) $storedVersion);
        $modified = $query->update(['correctiveStatus' => $next, 'recordVersion' => $recordVersion + 1,
            'verificationHistory' => array_merge($check->verificationHistory ?? [], [$attempt]),
            'statusHistory' => array_merge($check->statusHistory ?? [], [[
                'status' => $next, 'previousStatus' => 'awaiting_verification', 'changedByUserId' => $actor->getKey(),
                'remarks' => $attempt['remarks'], 'timestamp' => $now,
            ]])]);
        abort_unless($modified === 1, 409, 'The CAR changed. Reload before verifying.');
        $this->logs->record($request, 'Recorded corrective-action verification '.$data['result'], 'compliance_check', $check->getKey());
        $recipient = $data['result'] === 'pass' ? $this->atlReviewerId($check) : $check->auditeeId;
        if ($recipient) {
            app(NotificationDispatchService::class)->persist($recipient, 'car:'.$check->getKey().':verification:'.$attempt['id'],
                $data['result'] === 'pass' ? 'car_closure_recommended' : 'car_verification_failed',
                $data['result'] === 'pass' ? 'CAR closure recommendation requires ATL review' : 'Further corrective action required',
                $check->checkCode.': '.$attempt['remarks'], $actor->getKey(), $check->getKey(),
                $data['result'] === 'pass' ? '/admin/compliance-records?monitor=1&car='.$check->getKey() : '/auditee/my-findings?detail='.$check->getKey());
        }

        return $check->fresh();
    }

    public function concur(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($this->canConcur($actor, $check), 403);
        $verification = collect($check->verificationHistory ?? [])->last();
        abort_unless(($verification['result'] ?? null) === 'pass', 409, 'A passing verification is required before ATL concurrence.');
        $recordVersion = (int) ($check->recordVersion ?? 0);
        $storedVersion = $check->getRawOriginal('recordVersion');
        abort_unless((int) $data['version'] === $recordVersion, 409, 'The CAR changed. Reload before recording concurrence.');
        $next = $data['decision'] === 'concur' ? 'atl_endorsed' : 'returned_for_revision';
        $now = now()->utc();
        $review = ['id' => (string) Str::uuid(), 'verificationId' => $verification['id'] ?? null,
            'decision' => $data['decision'], 'remarks' => trim($data['remarks']),
            'reviewedBy' => (string) $actor->getKey(), 'reviewedAt' => $now->toIso8601String()];
        $query = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'closure_recommended');
        $storedVersion === null ? $query->whereRaw(['recordVersion' => ['$exists' => false]]) : $query->where('recordVersion', (int) $storedVersion);
        $assignment = $check->atlReviewerId || $check->sourceAuditId ? [] : ['atlReviewerId' => (string) $actor->getKey()];
        $modified = $query->update(['correctiveStatus' => $next, 'recordVersion' => $recordVersion + 1,
            'atlReviewHistory' => array_merge($check->atlReviewHistory ?? [], [$review]),
            'statusHistory' => array_merge($check->statusHistory ?? [], [[
                'status' => $next, 'previousStatus' => 'closure_recommended', 'changedByUserId' => $actor->getKey(),
                'remarks' => $review['remarks'], 'timestamp' => $now,
            ]])] + $assignment);
        abort_unless($modified === 1, 409, 'The CAR changed. Reload before recording concurrence.');
        $this->logs->record($request, 'Recorded ATL CAR concurrence decision', 'compliance_check', $check->getKey());
        app(NotificationDispatchService::class)->persist($check->auditeeId, 'car:'.$check->getKey().':atl:'.$review['id'],
            $next === 'atl_endorsed' ? 'car_atl_endorsed' : 'car_returned',
            $next === 'atl_endorsed' ? 'CAR endorsed; official closure remains pending' : 'Corrective action returned',
            $check->checkCode.': '.$review['remarks'], $actor->getKey(), $check->getKey(), '/auditee/my-findings?detail='.$check->getKey());

        return $check->fresh();
    }

    public function isAwaitingVerification(ComplianceCheck $check): bool
    {
        return $check->result === 'non_compliant' && $check->correctiveStatus === 'awaiting_verification'
            && ((int) ($check->workflowVersion ?? 1) < 2 || filled($check->issuedAt));
    }

    public function canConcur(User $actor, ComplianceCheck $check): bool
    {
        if ($check->correctiveStatus !== 'closure_recommended' || !$this->isAtlInScope($actor, $check)) { return false; }
        $reviewerId = $this->atlReviewerId($check);

        return $reviewerId !== null ? $reviewerId === (string) $actor->getKey()
            : $actor->archiveResponsibility === 'cluster_administrator'
                && preg_match('/^[a-f0-9]{24}$/i', $actor->archiveCluster ?? '') === 1;
    }

    public function canRecordClosure(User $actor, ComplianceCheck $check): bool
    {
        return $this->closureBasis($check) !== null && $this->isAssignedToClose($actor, $check);
    }

    public function recordClosure(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($this->isAssignedToClose($actor, $check), 403, 'Only the designated ATL can record official closure for this CAR.');
        $basis = $this->closureBasis($check);
        abort_unless($basis, 409, 'Official closure requires passing verification and ATL concurrence for the same review.');
        $version = (int) ($check->recordVersion ?? 0);
        abort_unless((int) $data['version'] === $version, 409, 'The CAR changed. Reload before recording closure.');

        $timezone = config('system.timezone', 'Asia/Manila');
        $date = Carbon::createFromFormat('!Y-m-d', $data['closedDate'], $timezone);
        $earliestDate = $basis['reviewedAt']->setTimezone($timezone)->startOfDay();
        if ($date->lt($earliestDate) || $date->gt(now($timezone)->startOfDay())) {
            throw ValidationException::withMessages([
                'closedDate' => 'Enter the official closed-out date, on or after ATL concurrence and no later than today.',
            ]);
        }

        $now = now()->utc();
        $closure = [
            'closedDate' => $data['closedDate'], 'approvalReference' => trim($data['approvalReference']),
            'remarks' => trim($data['remarks']), 'recordedBy' => (string) $actor->getKey(),
            'recordedByName' => $actor->fullName, 'recordedAt' => $now->toIso8601String(),
            'verificationId' => $basis['verification']['id'] ?? null, 'atlReviewId' => $basis['review']['id'] ?? null,
        ];
        DB::connection('mongodb')->transaction(function () use ($actor, $check, $version, $date, $now, $closure, $request) {
            $query = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', $check->getRawOriginal('correctiveStatus'))
                ->whereNull('officialClosure');
            $check->getRawOriginal('recordVersion') === null ? $query->whereRaw(['recordVersion' => ['$exists' => false]])
                : $query->where('recordVersion', $version);
            $modified = $query->update([
                'correctiveStatus' => 'officially_closed', 'closedAt' => $date->copy()->utc(),
                'officialClosure' => $closure, 'recordVersion' => $version + 1,
                'statusHistory' => array_merge($check->statusHistory ?? [], [[
                    'status' => 'officially_closed', 'previousStatus' => $check->correctiveStatus,
                    'changedByUserId' => $actor->getKey(), 'remarks' => $closure['remarks'], 'timestamp' => $now,
                ]]),
            ]);
            abort_unless($modified === 1, 409, 'The CAR changed. Reload before recording closure.');
            if ($check->auditeeId) {
                app(NotificationDispatchService::class)->persist($check->auditeeId, 'car:'.$check->getKey().':official-closure',
                    'car_officially_closed', 'Corrective action officially closed',
                    $check->checkCode.' was officially closed on '.$date->format('M j, Y').'.',
                    $actor->getKey(), $check->getKey(), '/auditee/my-findings?detail='.$check->getKey().'#corrective');
            }
            $this->logs->record($request, 'Recorded official CAR closure', 'compliance_check', $check->getKey());
        });

        return $check->fresh();
    }

    private function isAssignedToClose(User $actor, ComplianceCheck $check): bool
    {
        if (!$this->isAtlInScope($actor, $check)) { return false; }
        $latestReview = collect($check->atlReviewHistory ?? [])->last();
        $reviewerId = $this->atlReviewerId($check) ?? ($latestReview['reviewedBy'] ?? null);

        return (string) $actor->getKey() === (string) $reviewerId;
    }

    private function isAtlInScope(User $actor, ComplianceCheck $check): bool
    {
        return $actor->isActive && (int) $actor->roleId === 1
            && (string) $actor->getKey() !== (string) $check->auditeeId
            && $this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId));
    }

    private function atlReviewerId(ComplianceCheck $check): ?string
    {
        $reviewerId = $check->atlReviewerId ?: ($check->sourceAuditId ? Audit::find($check->sourceAuditId)?->reviewerId : null);

        return $reviewerId ? (string) $reviewerId : null;
    }

    private function closureBasis(ComplianceCheck $check): ?array
    {
        if ($check->result !== 'non_compliant' || ((int) ($check->workflowVersion ?? 1) >= 2 && empty($check->issuedAt))
            || !in_array($check->correctiveStatus, ['atl_endorsed', 'pending_official_closure'], true)) {
            return null;
        }
        $verification = collect($check->verificationHistory ?? [])->last();
        $review = collect($check->atlReviewHistory ?? [])->last();
        $verifiedAt = CarTimeline::date($verification['verifiedAt'] ?? null);
        $reviewedAt = CarTimeline::date($review['reviewedAt'] ?? null);
        if (($verification['result'] ?? null) !== 'pass' || ($review['decision'] ?? null) !== 'concur'
            || !$verifiedAt || !$reviewedAt || $reviewedAt->lt($verifiedAt)
            || (filled($review['verificationId'] ?? null) && $review['verificationId'] !== ($verification['id'] ?? null))) {
            return null;
        }

        return compact('verification', 'review', 'reviewedAt');
    }
}
