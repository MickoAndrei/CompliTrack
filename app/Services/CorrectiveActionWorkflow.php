<?php

namespace App\Services;

use App\Models\ComplianceCheck;
use App\Models\User;
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** V64 CAR Part 2, independent verification and ATL concurrence lifecycle. */
class CorrectiveActionWorkflow
{
    public function __construct(private readonly RoleScopeService $scopes, private readonly AuditLogService $logs) {}

    public function savePlan(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 3
            && (string) $check->auditeeId === (string) $actor->getKey()
            && (string) $check->departmentId === (string) $actor->departmentId, 403);
        abort_unless((int) ($check->workflowVersion ?? 1) < 2 || filled($check->issuedAt ?? null), 403,
            'This draft CAR has not been externally authorized and issued.');
        abort_unless(in_array($check->correctiveStatus, ['open', 'in_progress', 'returned_for_revision'], true), 409,
            'This corrective action is not accepting a Part 2 update.');
        $recordVersion = (int) ($check->recordVersion ?? 0);
        $storedVersion = $check->getRawOriginal('recordVersion');
        abort_unless((int) $data['version'] === $recordVersion, 409, 'The corrective action changed. Reload before saving.');

        $plan = [
            'rootCause' => trim($data['rootCause']),
            'correction' => trim($data['correction']),
            'correctiveAction' => trim($data['correctiveAction']),
            'implementation' => trim((string) ($data['implementation'] ?? '')) ?: null,
            'targetDate' => $data['targetDate'],
            'recordedBy' => (string) $actor->getKey(),
            'recordedAt' => now()->utc()->toIso8601String(),
        ];
        if ($data['action'] === 'submit') {
            foreach (['rootCause', 'correction', 'correctiveAction', 'implementation'] as $field) {
                if (mb_strlen(trim((string) ($plan[$field] ?? ''))) < 5) {
                    throw ValidationException::withMessages([$field => 'Provide a specific response of at least 5 characters before requesting verification.']);
                }
            }
        }
        $next = $data['action'] === 'submit' ? 'awaiting_verification' : 'in_progress';
        $now = now()->utc();
        $event = ['id' => (string) Str::uuid(), 'action' => $data['action'], 'plan' => $plan,
            'actor' => (string) $actor->getKey(), 'at' => $now->toIso8601String()];
        $statusEvent = ['status' => $next, 'previousStatus' => $check->correctiveStatus,
            'changedByUserId' => $actor->getKey(), 'remarks' => $data['action'] === 'submit'
                ? 'Corrective action submitted for independent verification.' : 'Corrective action draft saved.',
            'timestamp' => $now];
        $query = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', $check->getRawOriginal('correctiveStatus'));
        $storedVersion === null ? $query->whereRaw(['recordVersion' => ['$exists' => false]]) : $query->where('recordVersion', (int) $storedVersion);
        $modified = $query->update(['part2' => $plan, 'correctiveStatus' => $next, 'recordVersion' => $recordVersion + 1,
            'correctionHistory' => array_merge($check->correctionHistory ?? [], [$event]),
            'statusHistory' => array_merge($check->statusHistory ?? [], [$statusEvent])]);
        abort_unless($modified === 1, 409, 'The corrective action changed. Reload before saving.');
        $this->logs->record($request, $data['action'] === 'submit' ? 'Requested corrective-action verification' : 'Saved corrective-action draft', 'compliance_check', $check->getKey());
        if ($data['action'] === 'submit') {
            $recipient = $check->verifierId ?: $check->auditorId;
            app(NotificationDispatchService::class)->persist($recipient, 'car:'.$check->getKey().':verification:'.($recordVersion + 1),
                'corrective_evidence_submitted', 'Corrective action ready for verification',
                $check->checkCode.' has a completed Part 2 and evidence ready for independent verification.', $actor->getKey(), $check->getKey(), '/auditor/corrective-actions');
        }

        return $check->fresh();
    }

    public function verify(User $actor, ComplianceCheck $check, array $data, Request $request): ComplianceCheck
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 2, 403);
        $verifierId = (string) ($check->verifierId ?: $check->auditorId);
        abort_unless($verifierId === (string) $actor->getKey() && (string) $check->auditeeId !== (string) $actor->getKey(), 403,
            'Only the designated independent verifier can record this assessment.');
        abort_unless($this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId)), 403);
        abort_unless($check->correctiveStatus === 'awaiting_verification', 409, 'This CAR is not awaiting verification.');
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
        $recipient = $data['result'] === 'pass' ? $check->atlReviewerId : $check->auditeeId;
        if (!$recipient && $data['result'] === 'pass' && filled($check->sourceAuditId)) {
            $recipient = \App\Models\Audit::find($check->sourceAuditId)?->reviewerId;
        }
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
        abort_unless($actor->isActive && (int) $actor->roleId === 1 && $check->correctiveStatus === 'closure_recommended', 403);
        $recordVersion = (int) ($check->recordVersion ?? 0);
        $storedVersion = $check->getRawOriginal('recordVersion');
        abort_unless((int) $data['version'] === $recordVersion, 409, 'The CAR changed. Reload before recording concurrence.');
        $next = $data['decision'] === 'concur' ? 'atl_endorsed' : 'returned_for_revision';
        $now = now()->utc();
        $review = ['id' => (string) Str::uuid(), 'decision' => $data['decision'], 'remarks' => trim($data['remarks']),
            'reviewedBy' => (string) $actor->getKey(), 'reviewedAt' => $now->toIso8601String()];
        $query = ComplianceCheck::where('_id', $check->getKey())->where('correctiveStatus', 'closure_recommended');
        $storedVersion === null ? $query->whereRaw(['recordVersion' => ['$exists' => false]]) : $query->where('recordVersion', (int) $storedVersion);
        $modified = $query->update(['correctiveStatus' => $next, 'recordVersion' => $recordVersion + 1,
            'atlReviewHistory' => array_merge($check->atlReviewHistory ?? [], [$review]),
            'statusHistory' => array_merge($check->statusHistory ?? [], [[
                'status' => $next, 'previousStatus' => 'closure_recommended', 'changedByUserId' => $actor->getKey(),
                'remarks' => $review['remarks'], 'timestamp' => $now,
            ]])]);
        abort_unless($modified === 1, 409, 'The CAR changed. Reload before recording concurrence.');
        $this->logs->record($request, 'Recorded ATL CAR concurrence decision', 'compliance_check', $check->getKey());
        app(NotificationDispatchService::class)->persist($check->auditeeId, 'car:'.$check->getKey().':atl:'.$review['id'],
            $next === 'atl_endorsed' ? 'car_atl_endorsed' : 'car_returned',
            $next === 'atl_endorsed' ? 'CAR endorsed; official closure remains pending' : 'Corrective action returned',
            $check->checkCode.': '.$review['remarks'], $actor->getKey(), $check->getKey(), '/auditee/my-findings?detail='.$check->getKey());

        return $check->fresh();
    }
}
