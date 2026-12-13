<?php

namespace App\Services;

use App\Models\{ArchiveDocument, User};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AuditPlanWorkflow
{
    public const LABELS = ['draft' => 'Draft', 'submitted' => 'Pending Approval', 'accepted' => 'Approved', 'returned' => 'Returned for Revision', 'published' => 'Published'];

    /** Existing multi-auditor entries may remain unchanged, but new selections must have one auditor. */
    public function validateSingleAuditorEntries(mixed $entries, array $previous = []): void
    {
        if (!is_array($entries)) { return; }
        $previousById = collect($previous)->filter(fn ($entry) => is_array($entry) && isset($entry['id']))->keyBy('id');
        foreach ($entries as $entry) {
            if (!is_array($entry) || ($entry['type'] ?? null) !== 'audit_session' || !is_array($entry['auditorIds'] ?? null)
                || count($entry['auditorIds']) <= 1) { continue; }
            $old = $previousById->get(is_string($entry['id'] ?? null) ? $entry['id'] : '');
            abort_unless($old && ($old['type'] ?? null) === 'audit_session'
                && ($old['unitId'] ?? null) === ($entry['unitId'] ?? null)
                && ($old['auditorIds'] ?? []) === $entry['auditorIds'], 422,
                'Select only one auditor for each audit session.');
        }
        // Previously saved overlaps remain readable; only new or rescheduled entries are checked.
        $entries = array_values(array_filter($entries, fn ($entry) => is_array($entry) && !empty($entry['date']) && !empty($entry['startTime'])));
        foreach ($entries as $index => $entry) {
            foreach (array_slice($entries, $index + 1) as $other) {
                if ($entry['date'] !== $other['date']) { continue; }
                $overlaps = !empty($entry['endTime']) && !empty($other['endTime'])
                    ? $entry['startTime'] < $other['endTime'] && $entry['endTime'] > $other['startTime']
                    : $entry['startTime'] === $other['startTime'];
                if (!$overlaps) { continue; }
                $unchanged = function ($item) use ($previousById) {
                    $old = $previousById->get(is_string($item['id'] ?? null) ? $item['id'] : '');
                    return $old && ($old['date'] ?? null) === ($item['date'] ?? null)
                        && ($old['startTime'] ?? null) === ($item['startTime'] ?? null)
                        && ($old['endTime'] ?? null) === ($item['endTime'] ?? null);
                };
                abort_unless($unchanged($entry) && $unchanged($other), 422, 'The selected time overlaps another entry on this day.');
            }
        }
    }

    public function approvalUnitIds(User $actor): array
    {
        if ((int) $actor->roleId === 2) {
            $scope = app(OrganizationScope::class);
            $assigned = app(QmsRepositoryPolicy::class)->auditorUnitIds($actor);
            return $scope->units()->whereIn('_id', $scope->values(array_merge($assigned, $scope->membershipIds($actor))))->get(['_id'])->modelKeys();
        }
        return in_array((int) $actor->roleId, [0, 1], true)
            ? app(OrganizationScope::class)->administrativeIds($actor)
            : app(OrganizationScope::class)->membershipIds($actor);
    }

    public function approvalQuery(?User $actor = null, bool $includeInactive = false)
    {
        $ids = app(OrganizationScope::class)->units($includeInactive)->get(['_id'])->modelKeys();
        if ($actor && (int) $actor->roleId !== 0) {
            $ids = $this->approvalUnitIds($actor);
        }
        return ArchiveDocument::where('ownershipVerified', true)->whereIn('departmentId', app(OrganizationScope::class)->values($ids));
    }

    public function canPrepare(User $actor, ArchiveDocument $plan): bool
    {
        $access = app(QmsArchiveAccess::class);
        if ($plan->revisionKind === QmsDocumentIdentity::REVISION_OFFICIAL || !app(QmsRepositoryPolicy::class)->leader($actor)) { return false; }
        $key = 'auditPlans.editable.'.(string) $actor->getKey();
        if (!request()->attributes->has($key)) {
            $unitIds = app(AuditAssignment::class)->units()->map(fn ($unit) => (string) $unit->getKey())->all();
            $ids = $access->documents($actor)->get(['departmentId'])->filter(fn ($document) => in_array((string) $document->departmentId, $unitIds, true))
                ->map(fn ($document) => (string) $document->getKey())->all();
            request()->attributes->set($key, $ids);
        }
        return in_array((string) $plan->getKey(), request()->attributes->get($key), true);
    }

    public function header(array $data, ?User $actor = null, bool $requireFutureStart = true, bool $incomplete = false, bool $allowDraftReferences = false): array
    {
        $data = $this->normalizeHeader($data);
        $rules = [
            'unitIds' => 'required|array|min:1|max:100', 'unitIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'reviewerIds' => 'required|array|min:1|max:100', 'reviewerIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'scope' => 'required|string|max:3000', 'criteria' => 'required|string|max:3000',
            'cycle' => 'nullable|string|max:200', 'objectives' => 'nullable|string|max:3000',
            'preparationSchema' => 'sometimes|integer|in:1,2',
            'iqaNumber' => 'nullable|string|max:100', 'auditType' => 'nullable|in:regular_full,special',
            'objectiveItems' => 'required|array|min:1|max:25', 'objectiveItems.*' => 'required|string|max:1000',
            'scopeItems' => 'required|array|min:1|max:25', 'scopeItems.*' => 'required|string|max:1000',
            'applicableProcesses' => 'sometimes|array|max:100', 'applicableProcesses.*' => 'required|string|max:500|distinct',
            'organizationGroupIds' => 'sometimes|array|max:50', 'organizationGroupIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'selectAllUnits' => 'sometimes|boolean',
            'campusId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'campusIds' => 'sometimes|array|min:1|max:100', 'campusIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'clusterId' => 'prohibited', 'iqaClusterId' => 'prohibited', 'iqaContext' => 'sometimes|nullable|array',
            'scheduleStart' => ['required', 'date_format:Y-m-d', function ($attribute, $value, $fail) use ($requireFutureStart) {
                if ($requireFutureStart && !AuditPlanSchedule::isFutureStart((string) $value, now(config('system.timezone', 'Asia/Manila'))->toDateString())) {
                    $fail('The start date must be tomorrow or later.');
                }
            }], 'scheduleEnd' => 'required|date_format:Y-m-d|after_or_equal:scheduleStart',
            'procedureReference' => ['required', 'string', 'max:1000', \App\Support\IndependenceProcedure::rule()],
            'assignments' => 'sometimes|array|max:100',
            'assignments.*.unitId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'assignments.*.auditorId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'assignments.*.schedule' => 'required|date_format:Y-m-d',
            'assignments.*.independenceNotes' => 'nullable|string|max:2000',
            'assignments.*.process' => 'nullable|string|max:500',
            'assignments.*.scheduleEntryId' => 'sometimes|string|max:120',
            'assignments.*.startTime' => 'sometimes|date_format:H:i', 'assignments.*.endTime' => 'sometimes|date_format:H:i',
            'teamMembers' => 'sometimes|array|max:100',
            'teamMembers.*.auditorId' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'teamMembers.*.independenceNotes' => 'nullable|string|max:2000',
            'secretaryId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'dailySecretaries' => 'sometimes|array|max:100',
            'dailySecretaries.*.date' => 'required|date_format:Y-m-d|distinct',
            'dailySecretaries.*.userId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries' => 'sometimes|array|max:300',
            'scheduleEntries.*.id' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/', 'distinct'],
            'scheduleEntries.*.date' => 'required|date_format:Y-m-d',
            'scheduleEntries.*.startTime' => 'required|date_format:H:i',
            'scheduleEntries.*.endTime' => 'nullable|date_format:H:i',
            'scheduleEntries.*.type' => 'required|in:audit_session,meeting,break',
            'scheduleEntries.*.processArea' => 'nullable|string|max:500',
            'scheduleEntries.*.meetingTitle' => 'nullable|string|max:1000',
            'scheduleEntries.*.referenceStandards' => 'nullable|string|max:2000',
            'scheduleEntries.*.unitId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries.*.auditorIds' => 'sometimes|array|max:50',
            'scheduleEntries.*.auditorIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries.*.additionalUnitMappings' => 'sometimes|array|max:50',
            'scheduleEntries.*.additionalUnitMappings.*.unitId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries.*.additionalUnitMappings.*.auditorIds' => 'required|array|min:1|max:50',
            'scheduleEntries.*.additionalUnitMappings.*.auditorIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries.*.participantGroups' => 'sometimes|array|max:4',
            'scheduleEntries.*.participantGroups.*' => 'required|in:all_auditors,audit_team,top_management,process_owners',
            'scheduleEntries.*.participantNotes' => 'nullable|string|max:1000',
            'scheduleEntries.*.controlledRevisionIds' => 'sometimes|array|max:100',
            'scheduleEntries.*.controlledRevisionIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries.*.standardRevisionIds' => 'sometimes|array|max:100',
            'scheduleEntries.*.standardRevisionIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'referenceRevisionIds' => 'sometimes|array|max:100',
            'referenceRevisionIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
        ];
        if ($incomplete) {
            foreach (['scope', 'criteria', 'procedureReference'] as $key) { $rules[$key] = 'nullable|string|max:3000'; }
            foreach (['objectiveItems', 'scopeItems'] as $key) { $rules[$key] = 'present|array|max:25'; }
            $rules['scheduleStart'][0] = 'nullable';
            $rules['scheduleEnd'] = 'nullable|date_format:Y-m-d'.(!empty($data['scheduleStart']) ? '|after_or_equal:scheduleStart' : '');
            $rules['campusId'] = 'required|string|regex:/^[a-f0-9]{24}$/i';
        }
        $fields = Validator::make($data, $rules)->validate();
        $campusIds = AuditPlanCoverage::campusIds($fields);
        abort_if(isset($fields['campusIds']) && ($fields['campusId'] ?? null) !== ($campusIds[0] ?? null), 422, 'The primary campus must match the first selected campus.');
        if (empty($fields['scheduleStart']) || empty($fields['scheduleEnd'])) {
            abort_if(!empty($fields['teamMembers']) || !empty($fields['scheduleEntries']) || !empty($fields['dailySecretaries']), 422,
                'Set valid start and end dates before adding the audit team or schedule.');
        }
        $unitRecords = app(AuditAssignment::class)->units();
        $units = $unitRecords->map(fn ($unit) => (string) $unit->getKey())->all();
        $actor ??= request()->user();
        if ($actor && (int) $actor->roleId !== 0) { $units = array_intersect($units, array_map('strval', $this->approvalUnitIds($actor))); }
        abort_if(array_diff($fields['unitIds'], $units), 422, 'Select verified active enabled departments or offices.');
        if (!empty($fields['campusId'])) {
            $selectedUnits = $unitRecords->filter(fn ($unit) => in_array((string) $unit->getKey(), $fields['unitIds'], true));
            $colleges = \App\Models\College::whereIn('_id', app(QmsArchiveAccess::class)->ids($selectedUnits->pluck('collegeId')->all()))->get()->keyBy(fn ($college) => (string) $college->getKey());
            $campusCount = \App\Models\Campus::whereIn('_id', app(OrganizationScope::class)->values($campusIds))->where('isActive', true)->count();
            abort_unless($campusCount === count($campusIds) && $selectedUnits->every(fn ($unit) => in_array(AuditPlanContext::campusId($unit->campusId, $colleges->get((string) $unit->collegeId)?->campusId), $campusIds, true)), 422, 'Each covered unit must belong to a selected active campus.');
        }
        $selectedCollegeIds = $unitRecords->filter(fn ($unit) => in_array((string) $unit->getKey(), $fields['unitIds'], true))
            ->pluck('collegeId')->filter()->map('strval')->unique()->values()->all();
        abort_if(array_diff($fields['organizationGroupIds'] ?? [], $selectedCollegeIds), 422,
            'Each selected college or registered group must be an actual registered parent of a covered unit.');
        $reviewers = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($fields['reviewerIds']))->where('isActive', true)->where('roleId', 1)->count();
        abort_unless($reviewers === count($fields['reviewerIds']), 422, 'Select active Admin / ATL accounts for assignments.');
        $pairs = [];
        $auditorIds = array_values(array_unique(array_merge(
            array_column($fields['assignments'] ?? [], 'auditorId'),
            array_column($fields['teamMembers'] ?? [], 'auditorId')
        )));
        $auditors = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($auditorIds))->get()->keyBy(fn ($user) => (string) $user->getKey());
        if (!empty($fields['secretaryId'])) {
            abort_unless(in_array($fields['secretaryId'], array_merge($fields['reviewerIds'], array_column($fields['teamMembers'] ?? [], 'auditorId')), true), 422,
                'The Audit Secretary must be the preparing ATL or a selected audit team member.');
            abort_if(!empty($fields['dailySecretaries']), 422, 'Select one Audit Secretary for the plan.');
        }
        foreach ($fields['teamMembers'] ?? [] as $member) {
            $auditor = $auditors->get($member['auditorId']);
            abort_unless($auditor && $auditor->isActive && (int) $auditor->roleId === 2
                && $unitRecords->filter(fn ($unit) => in_array((string) $unit->getKey(), $fields['unitIds'], true))
                    ->contains(fn ($unit) => app(IqaTeamEligibility::class)->allows($auditor, $unit, $fields['scheduleStart'], $fields['scheduleEnd'])), 422,
                'Each audit team member must be an active auditor.');
        }
        foreach ($fields['assignments'] ?? [] as $assignment) {
            $key = $assignment['unitId'].'|'.$assignment['auditorId'];
            $unit = $unitRecords->first(fn ($u) => (string) $u->getKey() === $assignment['unitId']);
            $auditor = $auditors->get($assignment['auditorId']);
            abort_if(empty($fields['scheduleEntries']) && in_array($key, $pairs, true), 422, 'The same auditor and unit cannot be selected twice in a legacy plan.');
            abort_unless(in_array($assignment['unitId'], $fields['unitIds'], true) && $unit && $auditor
                && app(IqaTeamEligibility::class)->allows($auditor, $unit, $fields['scheduleStart'], $fields['scheduleEnd']), 422, 'Select an active auditor for the covered unit.');
            abort_unless($assignment['schedule'] >= $fields['scheduleStart'] && $assignment['schedule'] <= $fields['scheduleEnd'], 422, 'Each assignment date must be within the plan schedule.');
            $pairs[] = $key;
        }
        $referenceIds = array_values($fields['referenceRevisionIds'] ?? []);
        $references = $referenceIds === [] ? collect() : app(AuditPlanReference::class)->documents($actor, $referenceIds, $allowDraftReferences);
        abort_unless($references->count() === count($referenceIds), 422,
            $allowDraftReferences ? 'Select accessible official references or uploaded working reference drafts.' : 'Replace working reference drafts with accessible active official controlled revisions before submission.');
        $byRevision = $references->keyBy(fn ($document) => (string) $document->getKey());
        $fields['referenceRevisions'] = array_map(fn ($id) => app(AuditPlanReference::class)->card($byRevision->get($id)), $referenceIds);
        if (!empty($fields['scheduleEntries']) || ($fields['preparationSchema'] ?? 1) >= 2) {
            $fields = $this->validateSchedule($fields, $actor, $unitRecords, $auditors, $referenceIds);
        }
        if ($actor && (int) $actor->roleId === 1) {
            $currentContext = app(IqaTeamEligibility::class)->snapshot(array_replace($fields, ['scheduleStart' => ($fields['scheduleStart'] ?? null) ?: now(config('system.timezone', 'Asia/Manila'))->toDateString(), 'scheduleEnd' => ($fields['scheduleEnd'] ?? null) ?: (($fields['scheduleStart'] ?? null) ?: now(config('system.timezone', 'Asia/Manila'))->toDateString())]), $actor,
                $unitRecords->filter(fn ($u) => in_array((string) $u->getKey(), $fields['unitIds'], true)));
            if (array_key_exists('iqaContext', $data) && $data['iqaContext'] !== null) {
                abort_unless($data['iqaContext'] == $currentContext, 409,
                    'Cluster membership or team designation changed. Revalidate the editable draft and affected sessions before saving or submitting.');
            } elseif (!$requireFutureStart && $currentContext !== null) {
                abort(409, 'The plan has no current membership snapshot. Save a revalidated draft before submission or publication.');
            }
            if ($currentContext !== null) { $fields['iqaContext'] = $currentContext; }
            else { unset($fields['iqaContext']); }
        }
        return $fields;
    }

    private function normalizeHeader(array $data): array
    {
        $items = static fn ($value): array => array_values(array_filter(array_map(
            static fn ($item) => trim((string) $item), is_array($value) ? $value : preg_split('/\r\n|\r|\n/', (string) $value)
        ), static fn ($item) => $item !== ''));
        $data['objectiveItems'] = $items($data['objectiveItems'] ?? ($data['objectives'] ?? ''));
        $data['scopeItems'] = $items($data['scopeItems'] ?? ($data['scope'] ?? ''));
        $data['objectives'] = implode("\n", $data['objectiveItems']);
        $data['scope'] = implode("\n", $data['scopeItems']);
        $data['applicableProcesses'] = $items($data['applicableProcesses'] ?? []);
        $data['organizationGroupIds'] = array_values($data['organizationGroupIds'] ?? []);
        $data['teamMembers'] = array_values($data['teamMembers'] ?? []);
        $data['dailySecretaries'] = array_values($data['dailySecretaries'] ?? []);
        $data['scheduleEntries'] = array_values($data['scheduleEntries'] ?? []);
        if ($data['scheduleEntries'] !== [] || ($data['preparationSchema'] ?? 1) >= 2) {
            // V66 sessions are the sole source of proposed assignments. Ignore stale client-derived copies.
            $data['assignments'] = [];
        }
        return $data;
    }

    private function validateSchedule(array $fields, ?User $actor, $unitRecords, $auditors, array $referenceIds): array
    {
        $teamNotes = collect($fields['teamMembers'] ?? [])->mapWithKeys(fn ($member) => [$member['auditorId'] => $member['independenceNotes'] ?? null]);
        $teamIds = $teamNotes->keys()->all();
        $assignments = [];
        $intervals = [];
        foreach ($fields['scheduleEntries'] as $index => &$entry) {
            abort_unless($entry['date'] >= $fields['scheduleStart'] && $entry['date'] <= $fields['scheduleEnd'], 422,
                'Each schedule entry date must be within the audit-plan dates.');
            abort_unless(($entry['type'] === 'break' && empty($entry['endTime']))
                || (!empty($entry['endTime']) && $entry['endTime'] > $entry['startTime']), 422,
                'Audit sessions and meetings require an end time after the start. Breaks may record a start time only.');
            $entry['auditorIds'] = array_values($entry['auditorIds'] ?? []);
            $entry['controlledRevisionIds'] = array_values($entry['controlledRevisionIds'] ?? []);
            $entry['standardRevisionIds'] = array_values($entry['standardRevisionIds'] ?? []);
            foreach (['auditorIds', 'controlledRevisionIds', 'standardRevisionIds'] as $selection) {
                abort_unless(count($entry[$selection]) === count(array_unique($entry[$selection])), 422,
                    'Duplicate auditors or exact revisions are not allowed within one schedule entry.');
            }
            $entryReferenceIds = array_values(array_unique(array_merge($entry['controlledRevisionIds'], $entry['standardRevisionIds'])));
            abort_if(array_diff($entryReferenceIds, $referenceIds), 422,
                'Every schedule-entry reference must be one of the exact revisions selected for this plan.');
            if ($entry['type'] !== 'audit_session') {
                $entry['unitId'] = null;
                $entry['auditorIds'] = [];
                $entry['controlledRevisionIds'] = [];
                $entry['standardRevisionIds'] = [];
                $entry['additionalUnitMappings'] = [];
                if ($entry['type'] === 'break') { $entry['participantGroups'] = []; $entry['participantNotes'] = null; }
                continue;
            }
            abort_if(empty($entry['unitId']) || $entry['auditorIds'] === [], 422,
                'Audit sessions require a covered unit and at least one assigned auditor.');
            $mappings = array_merge([['unitId' => $entry['unitId'], 'auditorIds' => $entry['auditorIds']]], $entry['additionalUnitMappings'] ?? []);
            $entryAuditors = []; $entryUnits = [];
            foreach ($mappings as $mapping) {
                abort_if(in_array($mapping['unitId'], $entryUnits, true), 422, 'Use one explicit auditor selection per unit within a grouped session.');
                $entryUnits[] = $mapping['unitId'];
                abort_unless(in_array($mapping['unitId'], $fields['unitIds'], true), 422, 'Each audit session mapping must use a covered unit.');
                abort_if(array_diff($mapping['auditorIds'], $teamIds) || count($mapping['auditorIds']) !== count(array_unique($mapping['auditorIds'])), 422,
                    'Each mapping requires distinct selected eligible audit team members.');
                $unit = $unitRecords->first(fn ($record) => (string) $record->getKey() === $mapping['unitId']);
                foreach ($mapping['auditorIds'] as $auditorId) {
                    $auditor = $auditors->get($auditorId);
                    abort_unless($unit && $auditor && app(IqaTeamEligibility::class)->allows($auditor, $unit, $fields['scheduleStart'], $fields['scheduleEnd']), 422,
                        'Each schedule assignment requires an active auditor and a covered unit.');
                    $slot = $entry['date'].'|'.$auditorId;
                    foreach ((!in_array($auditorId, $entryAuditors, true) ? ($intervals[$slot] ?? []) : []) as [$start, $end]) {
                        abort_if($entry['startTime'] < $end && $entry['endTime'] > $start, 422,
                            'An auditor cannot be assigned to overlapping schedule entries.');
                    }
                    if (!in_array($auditorId, $entryAuditors, true)) { $intervals[$slot][] = [$entry['startTime'], $entry['endTime']]; $entryAuditors[] = $auditorId; }
                    $assignments[] = [
                        'assignmentId' => hash('sha256', $entry['id'].'|'.(!empty($entry['additionalUnitMappings']) ? $mapping['unitId'].'|' : '').$auditorId),
                        'scheduleEntryId' => $entry['id'], 'unitId' => $mapping['unitId'], 'auditorId' => $auditorId,
                        'schedule' => $entry['date'], 'startTime' => $entry['startTime'], 'endTime' => $entry['endTime'],
                        'process' => $entry['processArea'] ?? null, 'independenceNotes' => $teamNotes->get($auditorId),
                        'controlledRevisionIds' => $entry['controlledRevisionIds'], 'standardRevisionIds' => $entry['standardRevisionIds'],
                    ];
                }
            }
        }
        unset($entry);
        $allowedSecretaryIds = array_values(array_unique(array_merge($teamIds, $fields['reviewerIds'])));
        foreach ($fields['dailySecretaries'] ?? [] as $secretary) {
            abort_unless($secretary['date'] >= $fields['scheduleStart'] && $secretary['date'] <= $fields['scheduleEnd'], 422,
                'Each Audit Secretary date must be within the audit-plan dates.');
            abort_unless(in_array($secretary['userId'], $allowedSecretaryIds, true), 422,
                'Each Audit Secretary must be the preparing ATL or a selected audit team member.');
        }
        $fields['assignments'] = $assignments;
        $fields['teamMemberIds'] = $teamIds;
        return $fields;
    }

    public function transition(Request $request, string $id): ArchiveDocument
    {
        // Read role and permission from MongoDB, never from a cached session or token claim.
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $data = $request->validate(['action' => 'required|in:save,submit,approve,return,revise', 'version' => 'required|integer|min:0',
            'remarks' => 'required|string|max:3000']);
        $decision = in_array($data['action'], ['approve', 'return'], true);
        if ($decision) {
            abort_unless(app(AuditPlanPermissions::class)->allows($actor), 403, 'Audit plan approval permission is required.');
            $query = $this->approvalQuery($actor);
        } else {
            abort_unless((int) $actor->roleId === 1, 403);
            $query = app(QmsArchiveAccess::class)->documents($actor);
        }
        $archive = $query->where('_id', MongoId::parse($id))->firstOrFail();
        abort_if($archive->planSupportingFor, 403, 'Supporting copies cannot be repurposed as plan records.');
        abort_if($archive->revisionKind === QmsDocumentIdentity::REVISION_OFFICIAL, 403, 'Official revisions cannot be changed through the audit plan workflow.');
        if (!$decision) { abort_unless($this->canPrepare($actor, $archive), 403); }
        $old = $archive->auditPlan ?? [];
        $version = (int) ($old['version'] ?? 0);
        abort_unless($version === (int) $data['version'], 409, 'The plan changed. Reload before saving.');
        $status = $old['status'] ?? 'draft';
        $action = $data['action'];
        abort_if($action === 'approve' && ((int) ($old['workflowSchema'] ?? 1) >= 2 || !empty(($old['header'] ?? [])['assignments'])), 403,
            'External authorization evidence and publication are not yet connected for plans with proposed assignments.');
        $classification = $archive->auditPlanClassification;
        if (!$archive->auditPlanInline && in_array($action, ['save', 'submit', 'approve'], true) && !AuditPlanDocument::eligible($archive)) {
            // Legacy classification is an explicit, reasoned preparation decision, never filename inference.
            abort_unless($action === 'save' && $this->canPrepare($actor, $archive), 422,
                'This document needs a verified audit-plan classification. Return or revise it for explicit classification. Existing approvals and assignments are retained.');
            $classificationData = $request->validate(['confirmPlanDocument' => 'accepted', 'classificationReason' => 'required|string|min:10|max:1000']);
            abort_unless($archive->ownershipVerified && filled($archive->documentReference ?: $archive->fileCode), 422,
                'A controlled document code/reference and verified ownership are required.');
            $classification = ['purpose' => 'audit-plan', 'verifiedBy' => (string) $actor->getKey(),
                'reason' => $classificationData['classificationReason'], 'at' => now()->utc()->toIso8601String(),
                'documentVersion' => $archive->versionNumber ?: 1, 'checksum' => $archive->checksum];
        }
        abort_unless(match ($action) {
            'save' => in_array($status, ['draft', 'returned'], true),
            'submit' => $version > 0 && in_array($status, ['draft', 'returned'], true),
            'approve', 'return' => $version > 0 && $status === 'submitted',
            'revise' => $version > 0 && in_array($status, ['accepted', 'published'], true),
        }, 403, 'This action is unavailable in the current plan state.');
        if ($action === 'save') { $this->validateSingleAuditorEntries($request->input('scheduleEntries', []), $old['header']['scheduleEntries'] ?? []); }
        $header = $action === 'save' ? $this->header($request->all(), $actor, true, (bool) $archive->auditPlanInline, true) : ($old['header'] ?? []);
        if (in_array($action, ['submit', 'approve'], true)) { $header = $this->header($header, $actor, false); }
        // V76 inline preparation is strict; pre-existing classified pilot documents retain their established path.
        if ($archive->auditPlanInline && in_array($action, ['save', 'submit'], true)) {
            app(AuditPlanCoverage::class)->validate($actor, $header);
        }
        // Clients cannot forge an attachment relationship or certification status through header saves.
        if (array_key_exists('supportingAttachment', $old['header'] ?? [])) {
            $coverageChanged = AuditPlanCoverage::campusIds($header) !== AuditPlanCoverage::campusIds($old['header'] ?? [])
                || ($header['unitIds'] ?? []) !== ($old['header']['unitIds'] ?? []);
            $header['supportingAttachment'] = $coverageChanged ? null : $old['header']['supportingAttachment'];
            if ($header['supportingAttachment']) {
                $header['supportingAttachment'] = app(AuditPlanAttachment::class)->metadata($header['supportingAttachment'], $archive, $header, $version + 1);
            }
        }
        if ($action === 'submit' && ($archive->auditPlanInline || ($old['attachmentRequired'] ?? false))) {
            app(AuditPlanAttachment::class)->requireAttachment($archive, $actor);
        }
        $schema = (int) ($old['workflowSchema'] ?? ($version === 0 ? 2 : 1));
        if ($action === 'submit' && $schema >= 2) {
            abort_if(empty($header['cycle']) || empty($header['objectives']) || empty($header['campusId']) || empty($header['assignments']), 422,
                'Audit title, objectives, campus and at least one proposed assignment are required before submission.');
            if (($header['preparationSchema'] ?? 1) >= 2) {
                abort_if(empty($header['iqaNumber']) || empty($header['auditType']), 422,
                    'IQA number and audit type are required before submission.');
            }
        }
        $at = now()->utc()->toIso8601String();
        $history = $old['history'] ?? [];
        $history[] = ['decision' => $action, 'actorId' => \App\Support\MongoId::parse((string) $actor->getKey()), 'actorName' => $actor->fullName, 'at' => $at,
            'remarks' => $data['remarks'], 'previousStatus' => $old['status'] ?? null,
            'previousHeader' => $old['header'] ?? [], 'previousAuthorization' => $archive->assignmentAuthorization ?? null,
            'previousClassification' => $archive->auditPlanClassification ?? null];
        $newStatus = match ($action) { 'submit' => 'submitted', 'approve' => 'accepted', 'return' => 'returned', default => 'draft' };
        $plan = ['status' => $newStatus, 'version' => $version + 1, 'workflowSchema' => $schema, 'header' => $header, 'history' => $history,
            'preparedBy' => $old['preparedBy'] ?? MongoId::parse((string) $actor->getKey()), 'updatedAt' => $at,
            'documentVersion' => $archive->versionNumber ?: 1, 'documentChecksum' => $archive->checksum,
            'attachmentRequired' => (bool) ($archive->auditPlanInline || ($old['attachmentRequired'] ?? false)),
            'certificationProcedure' => 'unconfirmed',
            'approvedBy' => $action === 'approve' ? MongoId::parse((string) $actor->getKey()) : null, 'approvedAt' => $action === 'approve' ? $at : null];
        $authorization = ['status' => $action === 'approve' ? 'authorized' : $newStatus];
        if ($action === 'approve') {
            $authorization += $header + ['approvedBy' => MongoId::parse((string) $actor->getKey()), 'approvedAt' => $at, 'approvalVersion' => $version + 1];
            foreach (['unitIds', 'reviewerIds'] as $field) { $authorization[$field] = app(QmsArchiveAccess::class)->ids($authorization[$field]); }
        }
        $write = ArchiveDocument::where('_id', $archive->getKey())->where('revisionKind', '!=', QmsDocumentIdentity::REVISION_OFFICIAL);
        if ($version === 0) { $write->whereNull('auditPlan.version'); }
        else { $write->where('auditPlan.version', $version)->where('auditPlan.status', $status); }
        $changes = ['auditPlan' => $plan, 'assignmentAuthorization' => $authorization, 'auditPlanClassification' => $classification];
        if ($archive->auditPlanInline && $action === 'save') {
            $owner = \App\Models\Department::find(MongoId::parse($header['unitIds'][0]));
            $changes += ['title' => ($header['iqaNumber'] ?? null) ?: 'Audit plan draft', 'departmentId' => $owner->getKey(), 'collegeId' => $owner->collegeId];
        }
        abort_unless($write->update($changes) === 1,
            409, 'The plan changed. Reload before saving.');
        app(AuditLogService::class)->record($request, 'Audit plan '.$action, 'archive_document', $archive->getKey());
        if ($action === 'submit' && $schema >= 2) {
            foreach (User::where('roleId', 0)->where('isActive', true)->get(['_id']) as $superAdmin) {
                app(NotificationDispatchService::class)->persist($superAdmin->getKey(),
                    'audit-plan-submitted:'.$archive->getKey().':'.$plan['version'], 'audit_plan_submitted',
                    'Audit plan awaiting authorization review',
                    ($archive->title ?: $archive->originalName ?: 'Audit plan').' was submitted for external authorization review.',
                    $actor->getKey(), null, '/audit-plans?plan='.(string) $archive->getKey());
            }
        }
        return $archive->fresh();
    }
}
