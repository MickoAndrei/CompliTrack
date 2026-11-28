<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, AuditPlan, User};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuditPlanAssignments
{
    public function generate(ArchiveDocument|AuditPlan $plan, User $actor, Request $request): int
    {
        abort_unless(app(AuditPlanPermissions::class)->allows($actor), 403, 'Audit plan assignment generation permission is required.');
        $workflow = app(AuditPlanWorkflow::class);
        $planData = $workflow->planData($plan);
        $authorization = $workflow->authorization($plan) ?? [];
        abort_unless(($planData['status'] ?? '') === 'accepted'
            && ($authorization['status'] ?? '') === 'authorized'
            && app(AuditAssignment::class)->complete($plan), 409, 'Only a currently approved audit plan can generate assignments.');

        \DB::connection('mongodb')->getMongoDB()->selectCollection('audits')->createIndex(
            ['assignmentKey' => 1],
            ['unique' => true, 'partialFilterExpression' => ['assignmentKey' => ['$type' => 'string']], 'name' => 'audit_plan_assignment_key_unique']
        );
        $header = $planData['header'] ?? [];
        if (!isset($header['scheduleEntries'])) { return 0; }
        $units = app(AuditAssignment::class)->units()
            ->filter(fn ($unit) => in_array(strtolower((string) ($unit->campusName ?? 'claveria')), ['claveria', 'ustp claveria campus'], true))
            ->keyBy(fn ($unit) => (string) $unit->getKey());
        $members = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($header['teamMemberIds'] ?? []))
            ->where('roleId', 2)->where('isActive', true)->get()->keyBy(fn ($person) => (string) $person->getKey());
        $created = 0;
        $planTitle = $plan instanceof AuditPlan
            ? ($plan->title ?: ($header['iqaNo'] ?? 'Internal Quality Audit Plan'))
            : ($plan->title ?: $plan->originalName);

        foreach ($header['scheduleEntries'] as $entry) {
            if (($entry['type'] ?? '') !== 'session') { continue; }
            foreach ($entry['auditorIds'] as $auditorId) {
                $auditor = $members->get((string) $auditorId);
                foreach ($entry['departmentIds'] as $departmentId) {
                    $unit = $units->get((string) $departmentId);
                    if (!$auditor || !$unit || !app(AuditAssignment::class)->eligible($auditor, $unit)
                        || !in_array((string) $unit->getKey(), array_map('strval', $authorization['unitIds'] ?? []), true)) {
                        throw ValidationException::withMessages(['scheduleEntries' => 'An auditor or auditee unit is no longer authorized. Revise and reapprove the plan before generating assignments.']);
                    }

                    $assignmentKey = hash('sha256', implode('|', [(string) $plan->getKey(), $entry['id'], (string) $auditor->getKey(), (string) $unit->getKey()]));
                    $existing = Audit::where('assignmentKey', $assignmentKey)->first();
                    if ($existing) {
                        if ((string) $existing->planId !== (string) $plan->getKey()
                            || ($existing->sourceScheduleEntryId ?? null) !== $entry['id']
                            || (string) $existing->auditorId !== (string) $auditor->getKey()
                            || (string) $existing->departmentId !== (string) $unit->getKey()) {
                            throw new \RuntimeException('A schedule assignment key is already associated with a different audit.');
                        }
                        continue;
                    }

                    $referenceDocuments = $entry['referenceDocuments'] ?? [];
                    $groups = [];
                    foreach ($referenceDocuments as $reference) {
                        $groups[] = [
                            'id' => (string) \Illuminate\Support\Str::uuid(),
                            'documentCode' => $reference['code'],
                            'documentTitle' => $reference['title'],
                            'referenceDocumentId' => $reference['id'],
                            'metadataOnly' => (bool) ($reference['metadataOnly'] ?? false),
                            'auditeeIds' => [],
                            'referenceStandards' => $entry['applicableReferenceStandards'] ?? [],
                            'originatingPlanId' => (string) $plan->getKey(),
                            'scheduleEntryId' => $entry['id'],
                            'assignmentKey' => $assignmentKey,
                        ];
                    }
                    $references = array_values(array_filter(array_map(
                        fn ($reference) => preg_match('/^[a-f0-9]{24}$/i', (string) ($reference['id'] ?? '')) ? $reference['id'] : null,
                        $referenceDocuments
                    )));
                    $idempotencyKey = $assignmentKey;
                    try {
                        $audit = Audit::create([
                            'auditCode' => app(CounterService::class)->next('IQA', yearly: true),
                            'title' => $entry['processArea'],
                            'planId' => MongoId::parse((string) $plan->getKey()),
                            'planTitle' => $planTitle,
                            'planReference' => $header['iqaNo'],
                            'sourceScheduleEntryId' => $entry['id'],
                            'sourceScheduleEntrySnapshot' => $entry,
                            'assignmentKey' => $idempotencyKey,
                            'departmentId' => MongoId::parse((string) $unit->getKey()),
                            'departmentName' => $unit->departmentName,
                            'auditorId' => MongoId::parse((string) $auditor->getKey()),
                            'reviewerId' => MongoId::parse((string) $header['auditTeamLeaderId']),
                            'schedule' => $entry['date'],
                            'scheduleStart' => $entry['startTime'],
                            'scheduleEnd' => $entry['endTime'],
                            'scope' => implode("\n", $header['scopeItems'] ?? []),
                            'criteria' => implode("\n", $entry['applicableReferenceStandards'] ?? []),
                            'referenceStandards' => $entry['applicableReferenceStandards'] ?? [],
                            'planArchiveIds' => app(QmsArchiveAccess::class)->ids($references),
                            'checklists' => $groups,
                            'items' => [],
                            'interviews' => [],
                            'history' => [[
                                'action' => 'assigned',
                                'actor' => (string) $actor->getKey(),
                                'at' => now()->utc()->toIso8601String(),
                                'source' => 'approved_audit_plan',
                                'planId' => (string) $plan->getKey(),
                                'scheduleEntryId' => $entry['id'],
                            ]],
                            'planAuthorizationSnapshot' => $authorization,
                            'status' => 'draft',
                            'version' => 1,
                        ]);
                    } catch (\MongoDB\Driver\Exception\BulkWriteException $exception) {
                        $duplicateKey = collect($exception->getWriteResult()->getWriteErrors())
                            ->contains(fn ($error) => $error->getCode() === 11000);
                        if (!$duplicateKey) { throw $exception; }
                        $existing = Audit::where('assignmentKey', $assignmentKey)->first();
                        if (!$existing || (string) $existing->planId !== (string) $plan->getKey()
                            || ($existing->sourceScheduleEntryId ?? null) !== $entry['id']
                            || (string) $existing->auditorId !== (string) $auditor->getKey()
                            || (string) $existing->departmentId !== (string) $unit->getKey()) {
                            throw $exception;
                        }
                        continue;
                    }
                    $created++;
                    app(AuditLogService::class)->record($request, 'Generated audit plan assignment', 'audit', $audit->getKey());
                    app(NotificationDispatchService::class)->persist($audit->auditorId,
                        'audit:'.$audit->getKey().':assigned', 'audit_assigned', 'Audit assigned',
                        $header['iqaNo'].' has assigned you to '.$entry['processArea'].'. Open My Assigned Audits.',
                        $actor->getKey());
                }
            }
        }

        if ($created > 0) { app(QmsCycleRepository::class)->sync(); }
        if ($plan instanceof AuditPlan) {
            AuditPlan::where('_id', $plan->getKey())->update([
                'generationStatus' => 'complete',
                'generationError' => null,
                'generationCompletedAt' => now()->utc()->toIso8601String(),
            ]);
        }
        return $created;
    }
}
