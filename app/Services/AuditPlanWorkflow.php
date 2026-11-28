<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, AuditPlan, User};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AuditPlanWorkflow
{
    public const LABELS = ['draft' => 'Draft', 'submitted' => 'Pending Approval', 'accepted' => 'Approved', 'returned' => 'Returned for Revision'];
    public const REFERENCE_STANDARDS = [
        'USTP Charter', 'University Code', 'Academic Policies', 'Student Handbook', 'Faculty Manual',
        'Management Systems Policy', "System's Control Procedure", 'Relevant Statutory and Regulatory Requirements',
        'ISO 9001:2015 Quality Management System Requirements', 'Quality Procedures Manual',
        'Relevant Office and Special Orders', 'Vision, Mission, Quality Policy and Objectives',
        "Citizen's Charter (ARTA)", 'OPCR / IPCR',
    ];

    public function ensureIndexes(): void
    {
        $collection = \DB::connection('mongodb')->getMongoDB()->selectCollection('audit_plans');
        $collection->createIndex(
            ['iqaNoNormalized' => 1],
            ['unique' => true, 'partialFilterExpression' => ['iqaNoNormalized' => ['$type' => 'string', '$gt' => '']], 'name' => 'audit_plans_iqa_no_unique']
        );
        $collection->createIndex(['status' => 1, 'updatedAt' => -1], ['name' => 'audit_plans_status_updated']);
    }

    public function approvalQuery()
    {
        $ids = app(AuditAssignment::class)->units()->map(fn ($unit) => MongoId::parse((string) $unit->getKey()))->all();
        return ArchiveDocument::where('ownershipVerified', true)->whereIn('departmentId', array_merge($ids, array_map('strval', $ids)));
    }

    public function independentApprovalQuery()
    {
        return AuditPlan::query();
    }

    public function canPrepareIndependent(User $actor): bool
    {
        return $actor->isActive && (int) $actor->roleId === 1 && app(QmsArchiveAccess::class)->isAuditTeamLeader($actor);
    }

    public function canPrepare(User $actor, ArchiveDocument|AuditPlan $plan): bool
    {
        if (!$this->canPrepareIndependent($actor)) { return false; }
        if ($plan instanceof AuditPlan) {
            $preparedBy = (string) ($plan->preparedBy ?? $plan->createdBy ?? '');
            $leader = (string) (($plan->header['auditTeamLeaderId'] ?? '') ?: '');
            $actorId = (string) $actor->getKey();
            return $preparedBy === '' || $preparedBy === $actorId || $leader === $actorId;
        }
        $key = 'auditPlans.editable.'.(string) $actor->getKey();
        if (!request()->attributes->has($key)) {
            $unitIds = app(AuditAssignment::class)->units()->map(fn ($unit) => (string) $unit->getKey())->all();
            $ids = app(QmsArchiveAccess::class)->documents($actor)->get(['departmentId'])->filter(fn ($document) => in_array((string) $document->departmentId, $unitIds, true))
                ->map(fn ($document) => (string) $document->getKey())->all();
            request()->attributes->set($key, $ids);
        }
        return in_array((string) $plan->getKey(), request()->attributes->get($key), true);
    }

    public function resolve(string $id): ArchiveDocument|AuditPlan
    {
        $objectId = MongoId::parse($id);
        $independent = AuditPlan::where('_id', $objectId)->first();
        if ($independent) { return $independent; }
        $archive = ArchiveDocument::where('_id', $objectId)->whereNotNull('auditPlan')->first();
        abort_unless($archive, 404, 'Audit plan not found.');
        return $archive;
    }

    public function planData(ArchiveDocument|AuditPlan $plan): array
    {
        return $plan instanceof AuditPlan ? $plan->planPayload() : ($plan->auditPlan ?? []);
    }

    public function authorization(ArchiveDocument|AuditPlan $plan): ?array
    {
        return $plan->assignmentAuthorization ?? null;
    }

    public function header(array $data, ?User $actor = null, ArchiveDocument|AuditPlan|null $plan = null, bool $complete = true): array
    {
        if (array_key_exists('iqaNo', $data) || array_key_exists('scheduleEntries', $data)) {
            return $this->modernHeader($data, $actor, $plan, $complete);
        }
        $fields = Validator::make($data, [
            'unitIds' => 'required|array|min:1|max:100', 'unitIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'reviewerIds' => 'required|array|min:1|max:100', 'reviewerIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'scope' => 'required|string|max:3000', 'criteria' => 'required|string|max:3000',
            'scheduleStart' => 'required|date_format:Y-m-d', 'scheduleEnd' => 'required|date_format:Y-m-d|after_or_equal:scheduleStart',
            'procedureReference' => ['required', 'string', 'max:1000', \App\Support\IndependenceProcedure::rule()],
        ])->validate();
        $units = app(AuditAssignment::class)->units()->map(fn ($unit) => (string) $unit->getKey())->all();
        abort_if(array_diff($fields['unitIds'], $units), 422, 'Select verified active CET departments or offices.');
        $reviewers = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($fields['reviewerIds']))->where('isActive', true)->where('roleId', 1)->count();
        abort_unless($reviewers === count($fields['reviewerIds']), 422, 'Select active Admin / ATL accounts for assignments.');
        return $fields;
    }

    private function modernHeader(array $data, ?User $actor, ArchiveDocument|AuditPlan|null $plan, bool $complete): array
    {
        $require = $complete ? 'required' : 'nullable';
        $fields = Validator::make($data, [
            'iqaNo' => [$require, 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]{2,31}$/'],
            'auditType' => [$require, 'in:Regular / Full,Special'],
            'campus' => [$require, 'in:Claveria'],
            'college' => [$require, 'in:CET'],
            'unitIds' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:100'],
            'unitIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'scheduleStart' => [$require, 'date_format:Y-m-d'],
            'scheduleEnd' => [$require, 'date_format:Y-m-d', 'after_or_equal:scheduleStart'],
            'referenceStandards' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:40'],
            'referenceStandards.*' => 'required|string|max:200|distinct',
            'objectives' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:50'],
            'objectives.*' => 'required|string|max:2000',
            'scopeItems' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:100'],
            'scopeItems.*' => 'required|string|max:1000',
            'auditTeamLeaderId' => [$require, 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'teamMemberIds' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:100'],
            'teamMemberIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'reviewerIds' => 'required|array|min:1|max:1',
            'reviewerIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'scheduleDays' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:31'],
            'scheduleDays.*.date' => 'required|date_format:Y-m-d',
            'scheduleDays.*.secretaryId' => [$require, 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'scheduleEntries' => [$require, 'array', 'min:'.($complete ? 1 : 0), 'max:300'],
            'scheduleEntries.*.id' => 'required|string|uuid',
            'scheduleEntries.*.type' => 'required|in:session,meeting,break',
            'scheduleEntries.*.date' => 'required|date_format:Y-m-d',
            'scheduleEntries.*.startTime' => 'required|date_format:H:i',
            'scheduleEntries.*.endTime' => 'required|date_format:H:i',
            'scheduleEntries.*.processArea' => 'nullable|string|max:500',
            'scheduleEntries.*.referenceDocumentIds' => 'nullable|array|max:100',
            'scheduleEntries.*.referenceDocumentIds.*' => ['required', 'string', function ($attribute, $value, $fail) {
                if (!preg_match('/^(?:[a-f0-9]{24}|meta-[a-f0-9]{64})$/i', (string) $value)) { $fail('Invalid DPM/SCP reference.'); }
            }],
            'scheduleEntries.*.referenceDocuments' => 'nullable|array|max:100',
            'scheduleEntries.*.referenceDocuments.*.id' => ['required', 'string', function ($attribute, $value, $fail) {
                if (!preg_match('/^(?:[a-f0-9]{24}|meta-[a-f0-9]{64})$/i', (string) $value)) { $fail('Invalid DPM/SCP reference.'); }
            }],
            'scheduleEntries.*.referenceDocuments.*.code' => 'required|string|max:160',
            'scheduleEntries.*.referenceDocuments.*.title' => 'required|string|max:500',
            'scheduleEntries.*.referenceDocuments.*.metadataOnly' => 'nullable|boolean',
            'scheduleEntries.*.applicableReferenceStandards' => 'nullable|array|max:40',
            'scheduleEntries.*.applicableReferenceStandards.*' => 'required|string|max:200',
            'scheduleEntries.*.auditorIds' => 'nullable|array|max:100',
            'scheduleEntries.*.auditorIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scheduleEntries.*.departmentIds' => 'nullable|array|max:100',
            'scheduleEntries.*.departmentIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'scope' => 'nullable|string|max:3000',
            'criteria' => 'nullable|string|max:3000',
            'legacyCriteria' => 'nullable|string|max:3000',
            'procedureReference' => 'nullable|string|max:1000',
            'remarks' => 'nullable|string|max:3000',
        ])->validate();

        $fields['iqaNo'] = strtoupper(trim((string) ($fields['iqaNo'] ?? '')));
        foreach (['unitIds', 'reviewerIds', 'teamMemberIds'] as $field) {
            $fields[$field] = array_map('strtolower', $fields[$field] ?? []);
        }
        if (!empty($fields['auditTeamLeaderId'])) { $fields['auditTeamLeaderId'] = strtolower($fields['auditTeamLeaderId']); }
        $fields['scheduleDays'] = array_map(fn ($day) => array_replace($day, ['secretaryId' => strtolower((string) ($day['secretaryId'] ?? ''))]), $fields['scheduleDays'] ?? []);
        $fields['scheduleEntries'] = array_map(function ($entry) {
            foreach (['referenceDocumentIds', 'auditorIds', 'departmentIds'] as $field) {
                $entry[$field] = array_map('strtolower', $entry[$field] ?? []);
            }
            return $entry;
        }, $fields['scheduleEntries'] ?? []);
        $fields['referenceStandards'] = array_values(array_unique(array_map('trim', $fields['referenceStandards'] ?? [])));
        $fields['objectives'] = array_values(array_map('trim', $fields['objectives'] ?? []));
        $fields['scopeItems'] = array_values(array_map('trim', $fields['scopeItems'] ?? []));
        $fields['scope'] = implode("\n", $fields['scopeItems']);
        $fields['legacyCriteria'] = trim((string) ($fields['legacyCriteria'] ?? ''));
        $fields['criteria'] = implode("\n", array_values(array_filter([
            $fields['legacyCriteria'], ...$fields['referenceStandards'],
        ], fn ($value) => filled($value))));
        $fields['procedureReference'] = trim((string) ($fields['procedureReference'] ?? ''));
        $fields['remarks'] = trim((string) ($fields['remarks'] ?? ''));
        if ($complete && ($fields['iqaNo'] === '' || !$fields['objectives'] || !$fields['scopeItems'])) {
            throw ValidationException::withMessages(['iqaNo' => 'Complete the audit reference, objectives, and scope before submitting.']);
        }

        $units = app(AuditAssignment::class)->units()->filter(fn ($unit) => in_array(strtolower((string) ($unit->campusName ?? 'claveria')), ['claveria', 'ustp claveria campus'], true));
        $unitIds = $units->map(fn ($unit) => (string) $unit->getKey())->all();
        abort_if(array_diff($fields['unitIds'] ?? [], $unitIds), 422, 'Select only verified, active CET departments or offices authorized for the Claveria pilot.');
        $members = $fields['teamMemberIds'] ?? [];
        $leader = $fields['auditTeamLeaderId'] ?? null;
        if ($leader && $fields['reviewerIds'] !== [$leader]) {
            abort(422, 'The authenticated Audit Team Leader must be the plan reviewer.');
        }
        if ($actor && $leader && (string) $actor->getKey() !== $leader) {
            abort(403, 'The authenticated Audit Team Leader must prepare this plan.');
        }
        if ($leader) {
            $validLeader = User::where('_id', MongoId::parse($leader))->where('roleId', 1)->where('isActive', true)->exists();
            abort_unless($validLeader, 422, 'Select an active authorized Audit Team Leader.');
        }
        $memberUsers = User::whereIn('_id', app(QmsArchiveAccess::class)->ids($members))
            ->where('roleId', 2)->where('isActive', true)->get();
        abort_if(count($members) !== $memberUsers->count(), 422, 'Select active auditor accounts only.');
        foreach ($memberUsers as $member) {
            abort_unless(collect($fields['unitIds'] ?? [])->contains(fn ($unitId) => $units->contains(
                fn ($unit) => (string) $unit->getKey() === $unitId && app(AuditAssignment::class)->eligible($member, $unit)
            )), 422, 'Every selected auditor must be active, assigned within the authorized CET scope, and free of a recorded conflict.');
        }

        $unitIdsForEntries = $fields['unitIds'] ?? [];
        $days = collect($fields['scheduleDays'] ?? []);
        $dayDates = $days->pluck('date')->all();
        abort_if(count($dayDates) !== count(array_unique($dayDates)), 422, 'Each audit date may appear only once in the daily schedule.');
        foreach ($days as $day) {
            abort_unless(in_array($day['date'], $dayDates, true), 422);
            abort_unless(!$complete || ($day['date'] >= $fields['scheduleStart'] && $day['date'] <= $fields['scheduleEnd']), 422, 'Audit days must fall within the audit date range.');
            abort_unless((!$complete && !$day['secretaryId']) || !$leader || $day['secretaryId'] === $leader || in_array($day['secretaryId'], $members, true), 422,
                'Each Audit Secretary must be the Audit Team Leader or a selected team member.');
        }
        $seenEntryIds = [];
        $entries = $fields['scheduleEntries'] ?? [];
        foreach ($entries as &$entry) {
            abort_if(isset($seenEntryIds[$entry['id']]), 422, 'Schedule entry references must be unique.');
            $seenEntryIds[$entry['id']] = true;
            abort_unless($entry['endTime'] > $entry['startTime'], 422, 'Each schedule entry must end after it starts.');
            abort_unless(in_array($entry['date'], $dayDates, true), 422, 'Add a schedule day and secretary before adding its entries.');
            abort_unless(!$complete || ($entry['date'] >= $fields['scheduleStart'] && $entry['date'] <= $fields['scheduleEnd']), 422, 'Schedule entries must fall within the audit date range.');
            $entry['referenceDocumentIds'] = array_values($entry['referenceDocumentIds'] ?? []);
            $entry['applicableReferenceStandards'] = array_values(array_unique(array_map('trim', $entry['applicableReferenceStandards'] ?? [])));
            $entry['auditorIds'] = array_values($entry['auditorIds'] ?? []);
            $entry['departmentIds'] = array_values($entry['departmentIds'] ?? []);
            foreach (['referenceDocumentIds', 'auditorIds', 'departmentIds'] as $field) {
                if (count($entry[$field]) !== count(array_unique($entry[$field]))) {
                    throw ValidationException::withMessages(['scheduleEntries' => 'Schedule entries cannot repeat DPM, auditor, or auditee references.']);
                }
            }
            if ($entry['type'] !== 'session') {
                $entry['processArea'] = trim((string) ($entry['processArea'] ?? ''));
                $entry['referenceDocumentIds'] = [];
                $entry['referenceDocuments'] = [];
                $entry['applicableReferenceStandards'] = [];
                $entry['auditorIds'] = [];
                $entry['departmentIds'] = [];
                continue;
            }
            if ($complete) {
                abort_unless(filled(trim((string) ($entry['processArea'] ?? ''))) && $entry['referenceDocumentIds']
                    && $entry['applicableReferenceStandards'] && $entry['auditorIds'] && $entry['departmentIds'], 422,
                    'Audit sessions need a process, DPM/SCP references, standards, auditors, and auditee units.');
            }
            abort_if(array_diff($entry['departmentIds'], $unitIdsForEntries), 422, 'Schedule units must be within the plan’s authorized coverage.');
            abort_if(array_diff($entry['auditorIds'], $members), 422, 'Schedule auditors must be selected audit team members.');
            foreach ($entry['applicableReferenceStandards'] as $standard) {
                abort_unless(in_array($standard, $fields['referenceStandards'] ?? [], true), 422, 'Schedule standards must be selected in Criteria & Scope.');
            }
            $entry['referenceDocuments'] = array_values(array_filter($entry['referenceDocuments'] ?? [], fn ($reference) =>
                in_array($reference['id'] ?? '', $entry['referenceDocumentIds'], true)));
        }
        unset($entry);

        foreach ($entries as $entry) {
            if ($entry['type'] !== 'session') { continue; }
            foreach ($entry['auditorIds'] as $auditorId) {
                $person = $memberUsers->first(fn ($member) => (string) $member->getKey() === $auditorId);
                foreach ($entry['departmentIds'] as $departmentId) {
                    $unit = $units->first(fn ($candidate) => (string) $candidate->getKey() === $departmentId);
                    abort_unless($person && $unit && app(AuditAssignment::class)->eligible($person, $unit), 422,
                        'Each assigned auditor must be eligible for every scheduled auditee unit.');
                }
            }
        }
        if ($complete && !collect($entries)->contains(fn ($entry) => $entry['type'] === 'session')) {
            throw ValidationException::withMessages(['scheduleEntries' => 'Add at least one audit session to the schedule.']);
        }
        $this->assertNoScheduleConflicts($entries);

        if ($actor && $entries) {
            $documentIds = collect($entries)->flatMap(fn ($entry) => $entry['referenceDocumentIds'])->unique()->values()->all();
            $archiveIds = array_values(array_filter($documentIds, fn ($id) => preg_match('/^[a-f0-9]{24}$/i', $id)));
            $metadataIds = array_values(array_filter($documentIds, fn ($id) => str_starts_with($id, 'meta-')));
            $documents = app(QmsArchiveAccess::class)->documents($actor)->whereIn('_id', app(QmsArchiveAccess::class)->ids($archiveIds))
                ->where('ownershipVerified', true)->get(['_id', 'documentReference', 'fileCode', 'title', 'originalName', 'sourceMetadata']);
            abort_unless($documents->count() === count($archiveIds), 422, 'Select only authorized, verified QMS document references.');
            $metadata = $documents->mapWithKeys(function ($document) {
                $source = $document->sourceMetadata ?? [];
                $code = $document->documentReference ?: ($source['documentCode'] ?? $document->fileCode);
                $title = $document->title ?: ($source['title'] ?? $document->originalName);
                abort_unless(filled($code) && filled($title), 422, 'Every DPM/SCP reference must have an authorized document code and title.');
                abort_unless(preg_match('/^(?:DPM|SCP)(?:-|$)/i', (string) $code), 422, 'Select an authorized DPM/SCP reference.');
                return [(string) $document->getKey() => ['id' => (string) $document->getKey(), 'code' => $code, 'title' => $title]];
            });
            $submittedMetadata = collect($entries)->flatMap(fn ($entry) => $entry['referenceDocuments'] ?? [])->keyBy('id');
            foreach ($metadataIds as $metadataId) {
                $reference = $submittedMetadata->get($metadataId);
                abort_unless($reference && ($reference['metadataOnly'] ?? false)
                    && preg_match('/^(?:DPM|SCP)(?:-|$)/i', (string) $reference['code'])
                    && hash_equals($metadataId, 'meta-'.hash('sha256', mb_strtolower(trim($reference['code'])).'|'.trim($reference['title']))),
                    422, 'Provide a valid metadata-only DPM/SCP code and title.');
                $metadata[$metadataId] = ['id' => $metadataId, 'code' => trim($reference['code']),
                    'title' => trim($reference['title']), 'metadataOnly' => true];
            }
            abort_unless(count($metadata) === count($documentIds), 422, 'Every DPM/SCP reference must resolve to authorized document metadata.');
            foreach ($entries as &$entry) {
                $entry['referenceDocuments'] = array_values(array_map(fn ($id) => $metadata[$id], $entry['referenceDocumentIds']));
            }
            unset($entry);
        } elseif ($entries) {
            foreach ($entries as $entry) {
                if ($entry['type'] !== 'session') { continue; }
                $references = collect($entry['referenceDocuments'] ?? [])->keyBy('id');
                abort_unless($references->count() === count($entry['referenceDocumentIds']), 422, 'The approved schedule contains an incomplete DPM/SCP reference snapshot.');
            }
        }

        $this->assertUniqueIqa($fields['iqaNo'], $plan);
        $fields['reviewerIds'] = $leader ? [$leader] : ($fields['reviewerIds'] ?? []);
        $fields['teamMemberIds'] = $members;
        $fields['scheduleEntries'] = $entries;
        return $fields;
    }

    public function assertUniqueIqa(string $iqaNo, ArchiveDocument|AuditPlan|null $plan = null): void
    {
        if ($iqaNo === '') { return; }
        $normalized = strtoupper(trim($iqaNo));
        $independent = AuditPlan::where('iqaNoNormalized', $normalized);
        if ($plan instanceof AuditPlan) { $independent->where('_id', '!=', $plan->getKey()); }
        abort_if($independent->exists(), 422, 'This IQA reference number is already in use.');
        $archive = ArchiveDocument::where('auditPlan.header.iqaNo', $normalized);
        if ($plan instanceof ArchiveDocument) { $archive->where('_id', '!=', $plan->getKey()); }
        abort_if($archive->exists(), 422, 'This IQA reference number is already in use.');
    }

    private function assertNoScheduleConflicts(array $entries): void
    {
        $sessions = array_values(array_filter($entries, fn ($entry) => ($entry['type'] ?? '') === 'session'));
        foreach ($sessions as $index => $left) {
            foreach (array_slice($sessions, $index + 1) as $right) {
                if ($left['date'] !== $right['date'] || $left['startTime'] >= $right['endTime'] || $right['startTime'] >= $left['endTime']) { continue; }
                if (array_intersect($left['auditorIds'], $right['auditorIds'])) {
                    throw ValidationException::withMessages(['scheduleEntries' => 'An auditor cannot be assigned to overlapping audit sessions.']);
                }
                // Parallel departmental sessions are allowed when different auditors (and distinct controlled refs) are used.
                if (array_intersect($left['departmentIds'], $right['departmentIds'])
                    && array_intersect($left['referenceDocumentIds'], $right['referenceDocumentIds'])) {
                    throw ValidationException::withMessages(['scheduleEntries' => 'Parallel sessions for the same auditee unit must not duplicate a controlled reference.']);
                }
            }
        }
    }

    public function create(Request $request): AuditPlan
    {
        $this->ensureIndexes();
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $this->canPrepareIndependent($actor), 403, 'Audit plan preparation permission is required.');
        $data = $request->validate(['action' => 'required|in:save,submit', 'remarks' => 'required|string|max:3000']);
        abort_unless($data['action'] === 'save' || $data['action'] === 'submit', 422);
        $header = $this->header($request->all(), $actor, null, $data['action'] === 'submit');
        if ($data['action'] === 'submit') {
            // Submit still requires a persisted draft version first for optimistic concurrency consistency.
            // Create as draft then immediately transition, or create submitted in one step with version 1.
        }
        $at = now()->utc()->toIso8601String();
        $newStatus = $data['action'] === 'submit' ? 'submitted' : 'draft';
        $iqa = strtoupper(trim((string) ($header['iqaNo'] ?? '')));
        if ($newStatus === 'draft' && $iqa === '') {
            $existingDraft = AuditPlan::where('createdBy', MongoId::parse((string) $actor->getKey()))
                ->where('status', 'draft')->whereNull('iqaNoNormalized')->exists();
            abort_if($existingDraft, 409, 'An incomplete draft already exists. Continue it instead of creating another.');
        }
        $history = [[
            'decision' => $data['action'], 'actorId' => MongoId::parse((string) $actor->getKey()),
            'actorName' => $actor->fullName, 'at' => $at, 'remarks' => $data['remarks'],
            'previousStatus' => null, 'previousHeader' => [], 'previousAuthorization' => null,
        ]];
        try {
            $plan = AuditPlan::create([
                'title' => $iqa !== '' ? $iqa : 'Draft Internal Quality Audit Plan',
                'iqaNo' => $iqa !== '' ? $iqa : null,
                'iqaNoNormalized' => $iqa !== '' ? $iqa : null,
                'status' => $newStatus,
                'version' => 1,
                'header' => $header,
                'campus' => $header['campus'] ?? 'Claveria',
                'college' => $header['college'] ?? 'CET',
                'history' => $history,
                'createdBy' => MongoId::parse((string) $actor->getKey()),
                'preparedBy' => MongoId::parse((string) $actor->getKey()),
                'submittedBy' => $newStatus === 'submitted' ? MongoId::parse((string) $actor->getKey()) : null,
                'submittedAt' => $newStatus === 'submitted' ? $at : null,
                'assignmentAuthorization' => ['status' => $newStatus],
                'generationStatus' => null,
            ]);
        } catch (\MongoDB\Driver\Exception\BulkWriteException $exception) {
            $duplicateKey = collect($exception->getWriteResult()->getWriteErrors())
                ->contains(fn ($error) => $error->getCode() === 11000);
            abort_if($duplicateKey, 422, 'This IQA reference number is already in use.');
            throw $exception;
        }
        app(AuditLogService::class)->record($request, 'Audit plan '.$data['action'], 'audit_plan', $plan->getKey());
        app(AuditCycleCatalog::class)->syncPlan($plan);
        return $plan->fresh();
    }

    public function transition(Request $request, string $id): ArchiveDocument|AuditPlan
    {
        $this->ensureIndexes();
        $actor = User::query()->project(['avatarData' => 0])->find($request->user()->getKey());
        abort_unless($actor && $actor->isActive, 403);
        $data = $request->validate(['action' => 'required|in:save,submit,approve,return,revise', 'version' => 'required|integer|min:0',
            'remarks' => 'required|string|max:3000']);
        $decision = in_array($data['action'], ['approve', 'return'], true);
        $independent = AuditPlan::where('_id', MongoId::parse($id))->first();
        if ($independent) {
            return $this->transitionIndependent($request, $actor, $independent, $data, $decision);
        }
        return $this->transitionLegacy($request, $actor, $id, $data, $decision);
    }

    private function transitionIndependent(Request $request, User $actor, AuditPlan $plan, array $data, bool $decision): AuditPlan
    {
        $action = $data['action'];
        if ($decision) {
            abort_unless(app(AuditPlanPermissions::class)->allows($actor), 403, 'Audit plan approval permission is required.');
        } else {
            abort_unless($this->canPrepare($actor, $plan), 403);
        }
        $old = $plan->planPayload();
        $version = (int) ($old['version'] ?? 0);
        abort_unless($version === (int) $data['version'], 409, 'The plan changed. Reload before saving.');
        $status = $old['status'] ?? 'draft';
        abort_unless(match ($action) {
            'save' => in_array($status, ['draft', 'returned'], true),
            'submit' => $version > 0 && in_array($status, ['draft', 'returned'], true),
            'approve', 'return' => $version > 0 && $status === 'submitted',
            'revise' => $version > 0 && $status === 'accepted',
        }, 403, 'This action is unavailable in the current plan state.');
        if ($action === 'revise' && isset($old['header']['scheduleEntries'])) {
            abort_if(Audit::where('planId', $plan->getKey())->exists(), 409,
                'This approved schedule already has audit assignments. An authorized amendment/reconciliation procedure is required; existing assignments have been preserved.');
        }
        $header = $action === 'save' ? $this->header($request->all(), $actor, $plan, false) : ($old['header'] ?? []);
        if (in_array($action, ['submit', 'approve'], true)) { $header = $this->header($header, null, $plan, true); }
        $at = now()->utc()->toIso8601String();
        $history = $old['history'] ?? [];
        $history[] = ['decision' => $action, 'actorId' => MongoId::parse((string) $actor->getKey()), 'actorName' => $actor->fullName, 'at' => $at,
            'remarks' => $data['remarks'], 'previousStatus' => $old['status'] ?? null,
            'previousHeader' => $old['header'] ?? [], 'previousAuthorization' => $plan->assignmentAuthorization ?? null];
        $newStatus = match ($action) { 'submit' => 'submitted', 'approve' => 'accepted', 'return' => 'returned', default => 'draft' };
        $iqa = strtoupper(trim((string) ($header['iqaNo'] ?? '')));
        $authorization = ['status' => $action === 'approve' ? 'authorized' : $newStatus];
        if ($action === 'approve') {
            $authorization += $header + ['approvedBy' => MongoId::parse((string) $actor->getKey()), 'approvedAt' => $at, 'approvalVersion' => $version + 1];
            foreach (['unitIds', 'reviewerIds'] as $field) { $authorization[$field] = app(QmsArchiveAccess::class)->ids($authorization[$field]); }
        }
        $attributes = [
            'title' => $iqa !== '' ? $iqa : ($plan->title ?: 'Draft Internal Quality Audit Plan'),
            'iqaNo' => $iqa !== '' ? $iqa : null,
            'iqaNoNormalized' => $iqa !== '' ? $iqa : null,
            'status' => $newStatus,
            'version' => $version + 1,
            'header' => $header,
            'campus' => $header['campus'] ?? $plan->campus ?? 'Claveria',
            'college' => $header['college'] ?? $plan->college ?? 'CET',
            'history' => $history,
            'preparedBy' => $plan->preparedBy ?? MongoId::parse((string) $actor->getKey()),
            'assignmentAuthorization' => $authorization,
            'approvedBy' => $action === 'approve' ? MongoId::parse((string) $actor->getKey()) : null,
            'approvedAt' => $action === 'approve' ? $at : null,
        ];
        if ($action === 'submit') {
            $attributes['submittedBy'] = MongoId::parse((string) $actor->getKey());
            $attributes['submittedAt'] = $at;
        }
        if ($action === 'approve' && isset($header['scheduleEntries'])) {
            $attributes['generationStatus'] = 'pending';
            $attributes['generationError'] = null;
        }
        $write = AuditPlan::where('_id', $plan->getKey())->where('version', $version)->where('status', $status);
        try {
            abort_unless($write->update($attributes) === 1, 409, 'The plan changed. Reload before saving.');
        } catch (\MongoDB\Driver\Exception\BulkWriteException $exception) {
            $duplicateKey = collect($exception->getWriteResult()->getWriteErrors())
                ->contains(fn ($error) => $error->getCode() === 11000);
            abort_if($duplicateKey, 422, 'This IQA reference number is already in use.');
            throw $exception;
        }
        app(AuditLogService::class)->record($request, 'Audit plan '.$action, 'audit_plan', $plan->getKey());
        $fresh = $plan->fresh();
        app(AuditCycleCatalog::class)->syncPlan($fresh);
        if ($action === 'approve' && isset($header['scheduleEntries'])) {
            try {
                app(AuditPlanAssignments::class)->generate($fresh, $actor, $request);
                AuditPlan::where('_id', $fresh->getKey())->update([
                    'generationStatus' => 'complete', 'generationError' => null,
                    'generationCompletedAt' => now()->utc()->toIso8601String(),
                ]);
            } catch (\Throwable $exception) {
                AuditPlan::where('_id', $fresh->getKey())->update([
                    'generationStatus' => 'failed',
                    'generationError' => mb_substr($exception->getMessage(), 0, 1000),
                    'generationAttemptedAt' => now()->utc()->toIso8601String(),
                ]);
                throw $exception;
            }
            return $fresh->fresh();
        }
        return $fresh;
    }

    private function transitionLegacy(Request $request, User $actor, string $id, array $data, bool $decision): ArchiveDocument
    {
        $action = $data['action'];
        if ($decision) {
            abort_unless(app(AuditPlanPermissions::class)->allows($actor), 403, 'Audit plan approval permission is required.');
            $query = $this->approvalQuery();
        } else {
            abort_unless((int) $actor->roleId === 1, 403);
            $query = app(QmsArchiveAccess::class)->documents($actor);
        }
        $archive = $query->where('_id', MongoId::parse($id))->firstOrFail();
        if (!$decision) { abort_unless($this->canPrepare($actor, $archive), 403); }
        $old = $archive->auditPlan ?? [];
        $version = (int) ($old['version'] ?? 0);
        abort_unless($version === (int) $data['version'], 409, 'The plan changed. Reload before saving.');
        $status = $old['status'] ?? 'draft';
        $classification = $archive->auditPlanClassification;
        if (in_array($action, ['save', 'submit', 'approve'], true) && !AuditPlanDocument::eligible($archive)) {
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
            'revise' => $version > 0 && $status === 'accepted',
        }, 403, 'This action is unavailable in the current plan state.');
        if ($action === 'revise' && isset($old['header']['scheduleEntries'])) {
            abort_if(Audit::where('planId', $archive->getKey())->exists(), 409,
                'This approved schedule already has audit assignments. An authorized amendment/reconciliation procedure is required; existing assignments have been preserved.');
        }
        $header = $action === 'save' ? $this->header($request->all(), $actor, $archive, false) : ($old['header'] ?? []);
        if (in_array($action, ['submit', 'approve'], true)) { $header = $this->header($header, null, $archive, true); }
        $at = now()->utc()->toIso8601String();
        $history = $old['history'] ?? [];
        $history[] = ['decision' => $action, 'actorId' => MongoId::parse((string) $actor->getKey()), 'actorName' => $actor->fullName, 'at' => $at,
            'remarks' => $data['remarks'], 'previousStatus' => $old['status'] ?? null,
            'previousHeader' => $old['header'] ?? [], 'previousAuthorization' => $archive->assignmentAuthorization ?? null,
            'previousClassification' => $archive->auditPlanClassification ?? null];
        $newStatus = match ($action) { 'submit' => 'submitted', 'approve' => 'accepted', 'return' => 'returned', default => 'draft' };
        $plan = ['status' => $newStatus, 'version' => $version + 1, 'header' => $header, 'history' => $history,
            'preparedBy' => $old['preparedBy'] ?? MongoId::parse((string) $actor->getKey()), 'updatedAt' => $at,
            'documentVersion' => $archive->versionNumber ?: 1, 'documentChecksum' => $archive->checksum,
            'approvedBy' => $action === 'approve' ? MongoId::parse((string) $actor->getKey()) : null, 'approvedAt' => $action === 'approve' ? $at : null];
        $authorization = ['status' => $action === 'approve' ? 'authorized' : $newStatus];
        if ($action === 'approve') {
            $authorization += $header + ['approvedBy' => MongoId::parse((string) $actor->getKey()), 'approvedAt' => $at, 'approvalVersion' => $version + 1];
            foreach (['unitIds', 'reviewerIds'] as $field) { $authorization[$field] = app(QmsArchiveAccess::class)->ids($authorization[$field]); }
        }
        $write = ArchiveDocument::where('_id', $archive->getKey());
        if ($version === 0) { $write->whereNull('auditPlan.version'); }
        else { $write->where('auditPlan.version', $version)->where('auditPlan.status', $status); }
        abort_unless($write->update(['auditPlan' => $plan, 'assignmentAuthorization' => $authorization, 'auditPlanClassification' => $classification]) === 1,
            409, 'The plan changed. Reload before saving.');
        app(AuditLogService::class)->record($request, 'Audit plan '.$action, 'archive_document', $archive->getKey());
        $fresh = $archive->fresh();
        if ($fresh->ownershipVerified) {
            app(AuditCycleCatalog::class)->syncPlan($fresh);
        }
        if ($action === 'approve' && isset($header['scheduleEntries'])) {
            app(AuditPlanAssignments::class)->generate($fresh, $actor, $request);
        }
        return $archive->fresh();
    }
}
