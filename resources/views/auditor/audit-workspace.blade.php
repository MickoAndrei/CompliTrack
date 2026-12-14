@extends('layouts.app')
@section('title', 'Audit Workspace')
@section('heading', 'Audit Workspace')
@section('body-class', 'audit-workspace-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/audit-workspace.css') }}?v={{ filemtime(public_path('css/audit-workspace.css')) }}">
@endpush
@section('content')
@php
    $editable = (int) auth()->user()->roleId === 2 && in_array($audit->status, ['draft', 'ready', 'returned']);
    $items = $audit->items ?? [];
    $evidenceReviewerId = (string) auth()->user()->getKey();
    $referenceRevisions = $audit->referenceRevisions ?? ($audit->planAuthorizationSnapshot['referenceRevisions'] ?? []);
    $referenceById = collect($referenceRevisions)->keyBy(fn ($revision) => (string) ($revision['revisionId'] ?? ''));
    $date = fn ($value) => \App\Services\AtlWorkspace::date($value);
    $name = fn ($id) => $people->get((string) $id)?->fullName ?? 'Former or unavailable user';
    $oldEvaluation = fn ($index, $field, $fallback = '') => old('action') === 'evaluate' && (int) old('item') === $index ? old($field, $fallback) : $fallback;
    $scheduledAuditDate = \App\Support\CarTimeline::date($audit->schedule)?->toDateString();
    $evidenceReviewCounts = [];
    $evidenceReadiness = [];
    foreach ($items as $index => $item) {
        $linkedRequests = collect($audit->evidenceRequests ?? [])->filter(fn ($entry) => (string) ($entry['itemId'] ?? '') === (string) ($item['id'] ?? ''));
        $fileIds = $linkedRequests->flatMap(fn ($entry) => collect($entry['responses'] ?? [])
            ->filter(fn ($response) => ($response['method'] ?? null) === 'file')->pluck('archiveId'))
            ->filter(fn ($id) => preg_match('/^[a-f0-9]{24}$/i', (string) $id))->map('strval')->unique();
        $fileReviews = collect($item['auditeeEvidenceReviews'] ?? [])->filter(fn ($review) =>
            (string) ($review['reviewerId'] ?? '') === $evidenceReviewerId
        )->pluck('attachmentId')->map('strval')->unique();
        if ($fileIds->isNotEmpty()) {
            $count = collect($item['evidence'] ?? [])->reject(fn ($record) => in_array((string) ($record['archiveId'] ?? ''), $fileIds->all(), true))->count()
                + $fileReviews->count();
        } else {
            $count = count($item['evidence'] ?? []) + $fileReviews->count();
            $recordedRequestIds = collect($item['evidence'] ?? [])->pluck('requestId')->filter()->map('strval')->all();
            $count += $linkedRequests->filter(function ($entry) use ($recordedRequestIds) {
                $responses = $entry['responses'] ?? [];
                $last = $responses ? $responses[array_key_last($responses)] : [];
                $hasFile = collect($responses)->contains(fn ($response) => ($response['method'] ?? null) === 'file' && filled($response['archiveId'] ?? null));
                return !$hasFile && !in_array((string) ($entry['id'] ?? ''), $recordedRequestIds, true)
                    && ($entry['status'] ?? '') === 'reviewed' && ($last['review']['decision'] ?? '') === 'reviewed';
            })->count();
        }
        $evidenceReviewCounts[$index] = $count;
        $evidenceReadiness[$index] = \App\Services\AuditChecklist::hasEvidenceReview($item, $audit->evidenceRequests ?? [], $evidenceReviewerId);
    }
    $eventNames = ['add' => 'Checklist item added', 'edit' => 'Checklist item updated', 'remove' => 'Checklist item removed', 'move' => 'Checklist reordered', 'ready' => 'Checklist marked ready', 'evaluate' => 'Evaluation saved', 'evidence' => 'Evidence review recorded', 'interview' => 'Interview recorded', 'submit' => 'Results submitted for review', 'accept' => 'Audit accepted', 'return' => 'Returned for revision', 'assigned' => 'Audit assigned', 'created' => 'Audit created', 'reassigned' => 'Assignment updated'];
    $nextSteps = match ($audit->status) {
        'draft', 'ready', 'returned' => ['Prepare checklist and conduct audit', 'Submit audit results', 'Audit Team Leader review', 'Audit completion'],
        'submitted' => ['Awaiting Audit Team Leader review', 'Audit completion'],
        default => [],
    };
@endphp
<div class="audit-workspace" x-data="auditWorkspace({{ count($items) }})" data-audit-id="{{ $audit->getKey() }}" data-item-ids='@json(array_values(array_map(fn ($item) => (string) ($item['id'] ?? ''), $items)))' data-csrf-token="{{ csrf_token() }}" data-evidence-counts='@json($evidenceReviewCounts)' data-evidence-readiness='@json($evidenceReadiness)' data-version="{{ $audit->version }}" data-editable="{{ $editable ? 'true' : 'false' }}" data-recovery="{{ $errors->any() ? old('action', old('workspaceAction', '')) : '' }}" data-old-item="{{ old('item', 0) }}" data-old-question="{{ old('question') }}" data-old-criteria="{{ old('criteria') }}" data-old-expected-evidence="{{ old('expectedEvidence') }}" data-old-reference-revisions='@json(old('referenceRevisionIds', []))' data-old-method="{{ old('method', 'digital') }}">
    <a href="/audits" class="aw-back">Back to Assigned Audits</a>
    @include('auditor.audit-feedback')
    <div class="aw-shell">
        <header class="aw-header">
            <div class="aw-heading">
                <div class="aw-title-block">
                    <p class="aw-eyebrow">My Assigned Audits / Audit Workspace</p>
                    <div class="aw-title-row">
                        <h2>{{ $audit->title }}</h2>
                        <span class="aw-badge aw-status">{{ \App\Support\AuditStatus::label($audit->status) }}</span>
                    </div>
                    <div class="aw-header-context">
                        <p class="aw-muted">{{ $audit->auditCode }}</p>
                        <div class="aw-assigned-dpms" aria-label="Assigned DPMs">
                            @forelse($assignedDpmReferences as $dpm)
                                <span class="aw-dpm-chip">DPM: {{ $dpm['code'] }} · {{ $dpm['title'] }} <span aria-hidden="true">|</span> Rev {{ $dpm['revision'] }}</span>
                            @empty
                                <span class="aw-dpm-unassigned">DPM not assigned</span>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
            <div class="aw-meta">
                <span>Auditor <strong>{{ $name($audit->auditorId) }}</strong></span>
                <span>Cycle <strong>{{ $audit->cycle ?: 'Not recorded' }}</strong></span>
                <span>Scheduled <strong>{{ $audit->schedule ? \Carbon\Carbon::parse($audit->schedule)->format('M j, Y') : 'Not scheduled' }}</strong></span>
                <span>Reviewer <strong>{{ $name($audit->reviewerId) }}</strong></span>
                <span>Preparation <strong>{{ ucfirst($audit->preparationStatus ?: 'assigned') }}</strong></span>
                <span>Auditee <strong>{{ $auditedUnitName ?: 'Unit not recorded' }}</strong></span>
            </div>
            <div class="aw-stats"><div class="aw-stat"><span>Check items</span><strong>{{ $progress['total'] }}</strong></div><div class="aw-stat"><span>Evaluated</span><strong>{{ $progress['evaluated'] }} / {{ $progress['total'] }}</strong></div><div class="aw-stat"><span>Checklist completion</span><strong>{{ $progress['percent'] }}%</strong></div></div>
            <progress class="aw-progress" value="{{ $progress['evaluated'] }}" max="{{ max(1, $progress['total']) }}" aria-label="Checklist evaluation completion"></progress>
            <div class="aw-counts"><span class="aw-count-C">{{ $progress['C'] }} Compliant</span><span class="aw-count-N">{{ $progress['N'] }} Non-Conformance</span><span class="aw-count-O">{{ $progress['O'] }} Observation</span><span class="aw-count-pending">{{ $progress['pending'] }} Pending</span><span class="aw-unsaved" x-show="dirty.size" x-cloak role="status">Unsaved changes — kept while switching sections</span></div>
        </header>
        <div class="aw-workspace-panel">
            <nav class="aw-tabs" role="tablist" aria-label="Audit workspace sections" @keydown="tabKey($event)">
                @foreach(['overview' => 'Overview', 'checklist' => 'Audit Checklist', 'requests' => 'Evidence Requests', 'interviews' => 'Auditee Interviews', 'review' => 'Review & Submit'] as $key => $label)
                    <button type="button" role="tab" id="aw-tab-{{ $key }}" aria-controls="aw-panel-{{ $key }}" :aria-selected="tab === '{{ $key }}'" :tabindex="tab === '{{ $key }}' ? 0 : -1" @click="go('{{ $key }}')">{{ $label }}</button>
                @endforeach
            </nav>
            <div class="aw-content">
            <section x-show="tab === 'overview'" x-cloak id="aw-panel-overview" role="tabpanel" aria-labelledby="aw-tab-overview" tabindex="0">
                <div class="aw-section-heading"><div><h3>Audit overview</h3><p>Your assignment, scope, and next steps.</p></div></div>
                @if($audit->scheduleEntryId)<p class="aw-muted">Plan session {{ $audit->scheduleEntryId }} · {{ $audit->sessionStartTime }}–{{ $audit->sessionEndTime }} PHT (UTC+08:00)</p>@endif
                <div class="aw-grid">
                    <article class="aw-card aw-stack"><div><h4>Objectives</h4><p class="aw-preserve">{{ $audit->objectives ?: 'Not recorded in this assignment snapshot.' }}</p></div><div><h4>Scope</h4><p class="aw-preserve">{{ $audit->scope ?: 'Not recorded.' }}</p></div><div><h4>Applicable process</h4><p class="aw-preserve">{{ $audit->process ?: 'Not recorded.' }}</p></div><div><h4>Audit criteria</h4><p class="aw-preserve">{{ $audit->criteria ?: 'Not recorded.' }}</p></div><div><h4>Exact pinned reference revisions</h4>@forelse($referenceRevisions as $revision)<p><strong>{{ $revision['title'] ?? $revision['reference'] ?? 'Authorized reference' }}</strong><br><small>{{ $revision['reference'] ?? 'No reference code' }} · Revision {{ $revision['revisionNumber'] ?? 'not recorded' }} · {{ $revision['revisionId'] ?? 'identity unavailable' }}</small></p>@empty<p class="aw-muted">No exact reference revision is recorded. Do not infer one from a filename or folder.</p>@endforelse</div><div><h4>Authorized audit attachments</h4>@forelse($audit->planArchiveIds ?? [] as $id) @if($attachment = $attachments->get((string) $id))<p>@if($attachment['canDownload'])<a href="/api/v1/documents/{{ $attachment['id'] }}/download">{{ $attachment['name'] }}</a>@else{{ $attachment['name'] }} <small>Download restricted</small>@endif</p>@endif @empty<p class="aw-muted">No plan attachments.</p>@endforelse</div></article>
                    <article class="aw-card aw-stack"><h4>{{ $editable ? 'Prepare checklist and conduct audit' : 'Audit review' }}</h4><p class="aw-muted">{{ $editable ? 'Add checklist items, review evidence, and save evaluations as you work.' : 'Results are locked. Submitted audits await the authorized reviewer’s decision.' }}</p><button type="button" class="aw-button aw-button-primary" @click="go('{{ $editable ? 'checklist' : 'review' }}')">{{ $editable ? 'Open checklist' : 'View review & submission' }} →</button><p class="aw-muted">Checklist completion measures evaluated items. It is not a compliance percentage.</p></article>
                </div>
            </section>

            <section x-show="tab === 'checklist'" x-cloak id="aw-panel-checklist" role="tabpanel" aria-labelledby="aw-tab-checklist" tabindex="0">
                <div class="aw-section-heading">
                    <div><h3>Audit Checklist</h3><p>{{ $editable ? 'Add questions, review evidence, and record compliance evaluations.' : 'Review checklist items and recorded evaluations.' }}</p></div>
                </div>
                <div class="aw-phase">
                    @if($editable)
                        <strong>{{ \App\Support\AuditStatus::label($audit->status) }}.</strong> You can add checklist items until you submit results.
                    @else
                        <strong>{{ \App\Support\AuditStatus::label($audit->status) }} · Results locked.</strong>
                        @if($audit->status === 'submitted')
                            Awaiting the authorized ATL's review.
                        @else
                            This workspace is read-only.
                        @endif
                    @endif
                </div>
                <div @class(['aw-checklist' => count($items) > 0])>
                    @if(count($items))
                        <aside class="aw-list" aria-label="Checklist items">
                            <h4>Checklist items <small>({{ count($items) }})</small></h4>
                            <label class="aw-search"><span class="sr-only">Search checklist items</span><i data-lucide="search" aria-hidden="true"></i><input type="search" placeholder="Search questions or criteria…" x-model="search"></label>
                            <div class="aw-items">
                                @foreach($items as $index => $item)
                                <button type="button" class="aw-item" x-show="matches($el.dataset.search)" data-search="{{ ($index + 1).' '.$item['question'].' '.($item['criteria'] ?? $item['reference'] ?? '').' '.($item['result'] ?? 'Pending') }}" :aria-current="selected === {{ $index }}" @click="go('checklist', {{ $index }})" aria-controls="aw-item-{{ $index }}">
                                    <span class="aw-item-title">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }} · {{ $item['question'] }}</span>
                                    <span class="aw-item-meta"><span class="aw-badge aw-badge-{{ ($item['result'] ?? null) ?: 'pending' }}">{{ ($item['result'] ?? null) ?: 'Pending' }}</span><span x-text="reviewCount({{ $index }}) ? '✓ ' + reviewCount({{ $index }}) + ' evidence reviewed' : 'No evidence review'">{{ $evidenceReviewCounts[$index] ? '✓ '.$evidenceReviewCounts[$index].' evidence reviewed' : 'No evidence review' }}</span></span>
                                </button>
                                @endforeach
                            </div>
                            <p x-show="search && ![...$el.parentElement.querySelectorAll('.aw-item')].some(item => matches(item.dataset.search))" x-cloak class="aw-empty">No matching checklist items.</p>
                            @if($editable)
                                <button type="button" class="aw-button" @click="prepare()">＋ Add Checklist Item</button>
                            @endif
                        </aside>
                    @endif
                    <div>
                        @forelse($items as $index => $item)
                        <article class="aw-detail" id="aw-item-{{ $index }}" x-show="selected === {{ $index }}" aria-label="Check item {{ $index + 1 }}">
                            <div class="aw-detail-header">
                                <div class="aw-row">
                                    <span class="aw-eyebrow">Selected check item</span>
                                    <span class="aw-badge">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }} / {{ str_pad(count($items), 2, '0', STR_PAD_LEFT) }}</span>
                                </div>
                                <h4>{{ $item['question'] }}</h4>
                                <div class="aw-detail-meta"><p><strong>Criterion</strong> {{ ($item['criteria'] ?? $item['reference'] ?? '') ?: 'Not specified' }}</p>@if(!empty($item['expectedEvidence']))<p><strong>Expected objective evidence</strong> {{ $item['expectedEvidence'] }}</p>@endif</div>
                                <div class="aw-reference-list">@forelse($item['referenceRevisionIds'] ?? [] as $revisionId) @if($revision = $referenceById->get((string) $revisionId))<span class="aw-badge">{{ $revision['reference'] ?? $revision['title'] ?? 'Pinned revision' }} · R{{ $revision['revisionNumber'] ?? '?' }}</span>@endif @empty<span class="aw-badge aw-badge-N">Exact revision not linked</span>@endforelse</div>
                            </div>
                            <div class="aw-subtabs" role="tablist" aria-label="Selected item sections" @keydown="tabKey($event)">
                                @foreach(['evaluation' => 'Evaluation', 'evidence' => 'Auditee Evidence'] as $key => $label)<button type="button" role="tab" id="aw-{{ $key }}-tab-{{ $index }}" aria-controls="aw-{{ $key }}-{{ $index }}" :aria-selected="panel === '{{ $key }}'" :tabindex="panel === '{{ $key }}' ? 0 : -1" @click="go('checklist', {{ $index }}, '{{ $key }}')">{{ $label }}@if($key === 'evidence') (<span x-text="reviewCount({{ $index }})">{{ $evidenceReviewCounts[$index] }}</span>)@endif</button>@endforeach
                            </div>
                            <div x-show="panel === 'evaluation'" role="tabpanel" id="aw-evaluation-{{ $index }}" aria-labelledby="aw-evaluation-tab-{{ $index }}" tabindex="0">
                                @php
                                    $carPart1 = $item['carPart1'] ?? [];
                                @endphp
                                @if($editable)
                                @php
                                    $evaluationRecipients = app(\App\Services\AuditEvaluationShare::class)->recipients($audit, $item, $auditees);
                                    $recipientNames = $evaluationRecipients->mapWithKeys(fn ($person) => [(string) $person->getKey() => $person->fullName])->all();
                                    $decision = $oldEvaluation($index, 'result', $item['result'] ?? '');
                                    $recipientId = $oldEvaluation($index, 'evaluationAuditeeId', $item['sharedEvaluation']['auditeeId'] ?? (
                                        $evaluationRecipients->count() === 1 ? (string) $evaluationRecipients->first()->getKey() : ''
                                    ));
                                @endphp
                                <form method="POST" class="aw-form" x-data="{ result: @js($decision), auditeeId: @js($recipientId), auditeeNames: @js($recipientNames) }">@csrf
                                    <input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="action" value="evaluate"><input type="hidden" name="item" value="{{ $index }}">
                                    <fieldset x-bind:disabled="!hasEvidenceReview({{ $index }})" @disabled(!$evidenceReadiness[$index])><legend>Compliance decision</legend><div class="aw-choices">@foreach(['C' => 'Compliant', 'N' => 'Non-Conformance', 'O' => 'Observation'] as $value => $label)<label class="aw-choice"><input type="radio" name="result" value="{{ $value }}" x-model="result" required><span class="aw-badge aw-badge-{{ $value }}">{{ $value }}</span>{{ $label }}</label>@endforeach</div></fieldset>
                                    @if(!\App\Services\AuditChecklist::hasEvidenceReview($item, $audit->evidenceRequests ?? [], $evidenceReviewerId))<div class="aw-phase aw-evidence-guide"><p>Review all uploaded files, or the latest response when there are no files.</p><button type="button" class="aw-button" @click="go('checklist', {{ $index }}, 'evidence')">View auditee evidence →</button></div>@endif
                                    @if($evaluationRecipients->isNotEmpty())
                                        <input type="hidden" name="shareEvaluation" value="1">
                                        @if($evaluationRecipients->count() === 1)
                                            <input type="hidden" name="evaluationAuditeeId" value="{{ $evaluationRecipients->first()->getKey() }}">
                                            <p class="aw-muted aw-checklist-hint" x-show="result !== 'N'">Saving shares this evaluation with <strong>{{ $evaluationRecipients->first()->fullName }}</strong> in My Audit Results.</p>
                                        @else
                                            <label>Auditee to notify<select name="evaluationAuditeeId" x-model="auditeeId" required>
                                                <option value="">Select an auditee</option>
                                                @foreach($evaluationRecipients as $recipient)
                                                <option value="{{ $recipient->getKey() }}" @selected($recipientId === (string) $recipient->getKey())>{{ $recipient->fullName }}</option>
                                                @endforeach
                                            </select></label>
                                            <p class="aw-muted aw-checklist-hint" x-show="result !== 'N'">Saving shares this evaluation in the selected auditee's My Audit Results.</p>
                                        @endif
                                    @else
                                        <p class="aw-muted aw-checklist-hint">This item needs an active auditee before its evaluation can be shared.</p>
                                    @endif
                                    <fieldset class="aw-car-part1" x-cloak x-show="result === 'N'" :disabled="result !== 'N'" @disabled($decision !== 'N')>
                                        <legend>CAR Part 1 — Nonconformity</legend>
                                        <div class="aw-stack">
                                            <div class="aw-grid">
                                                <div><strong>Auditor</strong><p>{{ $name($audit->auditorId) }}</p></div>
                                                <div><strong>Auditee</strong><p x-text="auditeeNames[auditeeId] || 'No auditee selected'">{{ $recipientNames[$recipientId] ?? 'No auditee selected' }}</p></div>
                                            </div>
                                            <label>Audit date
                                                <input type="date" name="carPart1[auditDate]" value="{{ $oldEvaluation($index, 'carPart1.auditDate', $carPart1['auditDate'] ?? $scheduledAuditDate) }}" required>
                                            </label>
                                            <label>Audit scope
                                                <textarea name="carPart1[scope]" rows="2" maxlength="5000" required>{{ $oldEvaluation($index, 'carPart1.scope', $carPart1['scope'] ?? $audit->scope ?? '') }}</textarea>
                                            </label>
                                            <label>Unmet standard, DPM code, or ISO clause
                                                <input type="text" name="carPart1[criterion]" maxlength="2000" required value="{{ $oldEvaluation($index, 'carPart1.criterion', $carPart1['criterion'] ?? $item['criteria'] ?? $item['reference'] ?? '') }}">
                                            </label>
                                            <p class="aw-muted aw-checklist-hint">New CARs await ATL approval before the auditee receives them.</p>
                                            <label>Proposed classification
                                                <select name="carPart1[proposedClassification]" required>
                                                    <option value="">Select a classification</option>
                                                    @foreach(['minor' => 'Minor NC', 'major' => 'Major NC'] as $classification => $label)
                                                        <option value="{{ $classification }}" @selected($oldEvaluation($index, 'carPart1.proposedClassification', $carPart1['proposedClassification'] ?? '') === $classification)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label>Nonconformity statement
                                                <textarea name="finding" maxlength="5000" required>{{ $decision === 'N' ? $oldEvaluation($index, 'finding', ($item['result'] ?? '') === 'N' ? ($item['finding'] ?? '') : '') : '' }}</textarea>
                                            </label>
                                            <label>Objective evidence
                                                <textarea name="carPart1[evidence]" maxlength="5000" required placeholder="Describe the records, samples, or observations that support the finding.">{{ $oldEvaluation($index, 'carPart1.evidence', $carPart1['evidence'] ?? '') }}</textarea>
                                            </label>
                                        </div>
                                    </fieldset>
                                    <label x-cloak x-show="result === 'O'">Observation
                                        <textarea name="finding" :disabled="result !== 'O'" @disabled($decision !== 'O') maxlength="5000">{{ $decision === 'O' ? $oldEvaluation($index, 'finding', ($item['result'] ?? '') === 'O' ? ($item['finding'] ?? '') : '') : '' }}</textarea>
                                    </label>
                                    <label>Audit Remarks<textarea name="remarks" required maxlength="5000" placeholder="Record your audit remarks">{{ $oldEvaluation($index, 'remarks', $item['remarks'] ?? '') }}</textarea></label>
                                    <p class="aw-muted aw-checklist-hint"><span x-text="reviewCount({{ $index }})">{{ $evidenceReviewCounts[$index] }}</span> evidence review(s) linked to this item.</p>
                                    <div><button class="aw-button aw-button-primary" x-bind:disabled="!hasEvidenceReview({{ $index }})" @disabled(!$evidenceReadiness[$index])>Save Evaluation</button></div>
                                </form>
                                @else
                                <div class="aw-stack"><div><h4>Compliance decision</h4><span class="aw-badge aw-badge-{{ $item['result'] ?? '' }}">{{ $item['result'] ?? 'Not yet evaluated' }}</span></div><div><h4>Audit Remarks</h4><p class="aw-preserve aw-muted">{{ ($item['remarks'] ?? '') ?: 'No remarks recorded.' }}</p></div>@if(!empty($item['finding']))<div><h4>Finding description</h4><p class="aw-preserve">{{ $item['finding'] }}</p></div>@endif<div><h4>Evidence reviewed</h4><p class="aw-muted">{{ count($item['evidence'] ?? []) }} linked evidence review(s)</p></div></div>
                                @if(($item['result'] ?? '') === 'N' && $carPart1 !== [])
                                    <section class="aw-card aw-stack">
                                        <h4>CAR Part 1 — Nonconformity</h4>
                                        <dl class="aw-grid">
                                            @foreach(['Audit date' => \App\Support\PortalDate::format($carPart1['auditDate'] ?? null, true), 'Audit scope' => $carPart1['scope'] ?? null,
                                                'Auditor' => $carPart1['auditorName'] ?? null, 'Auditee' => $carPart1['auditeeName'] ?? null,
                                                'Unmet requirement' => $carPart1['criterion'] ?? null, 'Objective evidence' => $carPart1['evidence'] ?? null] as $label => $value)
                                                <div><dt class="aw-muted">{{ $label }}</dt><dd class="aw-preserve">{{ $value ?: 'Not recorded' }}</dd></div>
                                            @endforeach
                                        </dl>
                                    </section>
                                @endif
                                @endif
                            </div>
                            <div x-show="panel === 'evidence'" role="tabpanel" id="aw-evidence-{{ $index }}" aria-labelledby="aw-evidence-tab-{{ $index }}" tabindex="0" class="aw-stack">
                                <div class="aw-row aw-evidence-files-heading">
                                    <div><h4>Auditee Evidence Files</h4><p class="aw-muted aw-checklist-hint">Files are read from the auditee's response for this checklist item.</p></div>
                                    <button type="button" class="aw-button" @click="openModal('evidence')">View auditee evidence</button>
                                </div>
                                @if(!empty($item['evidence']))
                                    <details class="aw-previous-evidence"><summary>{{ count($item['evidence']) }} other recorded evidence review(s)</summary>
                                        @foreach($item['evidence'] as $evidence)<article class="aw-card"><span class="aw-badge">{{ ucwords(str_replace('-', ' ', $evidence['method'] ?? 'Evidence')) }}</span><p>{{ $evidence['reference'] ?? '' }}</p><p class="aw-preserve">{{ $evidence['notes'] ?? '' }}</p><small>{{ $date($evidence['reviewedAt'] ?? null) }} · {{ $name($evidence['reviewedBy'] ?? '') }}</small></article>@endforeach
                                    </details>
                                @endif
                                <p class="aw-muted aw-checklist-hint" x-show="reviewCount({{ $index }})">{{ $evidenceReviewCounts[$index] }} evidence review(s) linked to this item.</p>
                            </div>
                            <footer class="aw-footer"><button type="button" class="aw-button" @disabled($index === 0) @click="go('checklist', {{ max(0, $index - 1) }})">← Previous</button><button type="button" class="aw-button" @disabled($index === count($items) - 1) @click="go('checklist', {{ min(count($items) - 1, $index + 1) }})">Next item →</button></footer>
                        </article>
                        @empty
                        <div class="aw-empty">
                            <h4>No checklist items yet</h4>
                            @if($editable)
                                <button type="button" class="aw-button aw-button-primary" @click="prepare()">＋ Add first checklist item</button>
                            @endif
                        </div>
                        @endforelse
                    </div>
                </div>
                @if($editable && count($items))
                    <p class="aw-muted aw-checklist-hint aw-checklist-footer">{{ count($referenceRevisions) ? 'Use a question, criterion and exact pinned reference revision for each item.' : 'This assignment has no exact pinned reference revision.' }}</p>
                @endif
            </section>

            <section x-show="tab === 'requests'" x-cloak id="aw-panel-requests" role="tabpanel" aria-labelledby="aw-tab-requests" tabindex="0">@include('auditor.evidence-requests')</section>

            <section x-show="tab === 'interviews'" x-cloak id="aw-panel-interviews" role="tabpanel" aria-labelledby="aw-tab-interviews" tabindex="0">
                <div class="aw-section-heading"><div><h3>Auditee Interviews</h3><p>Optional supporting notes. Internal responses remain private.</p></div>@if($editable)<button type="button" class="aw-button" @click="openModal('interview')">＋ Add Interview</button>@endif</div>
                <div class="aw-stack">@forelse($audit->interviews ?? [] as $interview)<details class="aw-card"><summary><strong>{{ $interview['auditeeName'] }} · {{ $interview['process'] }}</strong><br><small>{{ $date($interview['at'] ?? null) }}</small></summary><div class="aw-stack"><div><h4>Questions / topics</h4><p class="aw-preserve">{{ $interview['topics'] }}</p></div><div><h4>Auditee responses</h4><p class="aw-preserve">{{ $interview['responses'] }}</p></div><div><h4>Factual notes</h4><p class="aw-preserve">{{ $interview['notes'] ?? 'None' }}</p></div></div></details>@empty<div class="aw-panel-empty"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 8.6 8.6 0 0 1-3.5-.7L3 21l1.7-6a8.5 8.5 0 1 1 16.3-3.5Z"/><path d="M8 10h8M8 14h5"/></svg><h4>No interviews recorded yet</h4><p>Interviews are optional and can be used to record supporting notes.</p></div>@endforelse</div>
            </section>

            <section x-show="tab === 'review'" x-cloak id="aw-panel-review" role="tabpanel" aria-labelledby="aw-tab-review" tabindex="0">
                <div class="aw-section-heading"><div><h3>Review & Submit</h3><p>Check completeness before submitting results to the authorized ATL.</p></div><span class="aw-badge {{ $readiness['eligible'] && $editable ? 'aw-badge-C' : '' }}">{{ $readiness['eligible'] && $editable ? 'Ready to submit' : ($editable ? 'Results incomplete' : \App\Support\AuditStatus::label($audit->status)) }}</span></div>
                <div class="aw-grid aw-review-grid">
                    <article class="aw-card aw-stack" data-submission-readiness><h4>Submission readiness</h4><p>Checklist completeness and evidence-request review are checked separately.</p><button type="button" class="aw-button" @click="go('requests')">Outstanding evidence requests / responses: {{ $readiness['pendingRequests'] }} →</button><ul class="aw-checks"><li>Total checklist items <strong>{{ $progress['total'] }}</strong></li><li>Evaluated items <strong>{{ $progress['evaluated'] }}</strong></li>@foreach(['decisions' => 'Missing N/C/O decisions', 'remarks' => 'Missing remarks', 'evidence' => 'Missing evidence reviews', 'findings' => 'Nonconformities requiring descriptions'] as $field => $label)<li>{{ $label }} <span class="aw-badge {{ $readiness[$field] ? 'aw-badge-N' : 'aw-badge-C' }}">{{ $readiness[$field] }}</span></li>@endforeach</ul>
                        @if(!$progress['total'])<p class="aw-phase">Prepare at least one checklist item.</p>@endif

                        @foreach($readiness['outstandingRequests'] as $entry)<button type="button" class="aw-button" data-request-target="evidence-request-{{ $entry['id'] ?? '' }}" @click="const target = $el.dataset.requestTarget; go('requests'); $nextTick(() => document.getElementById(target)?.scrollIntoView({block:'center'}))">{{ $entry['description'] ?? 'Evidence request requiring resolution' }} · {{ \App\Support\EvidenceRequestStatus::label($entry['status'] ?? '', $audit->status) }} →</button>@endforeach
                        @foreach($readiness['incomplete'] as $index => $reasons)<button type="button" class="aw-button" @click="go('checklist', {{ $index }}, '{{ in_array('evidence', $reasons) ? 'evidence' : 'evaluation' }}')">Item {{ $index + 1 }} · {{ implode(', ', $reasons) }} →</button>@endforeach
                        @if($readiness['hasPendingCar'] ?? false)<p class="aw-muted">Close all pending CARs for this audit before submitting for review.</p>@endif
                        @if($editable)<form method="POST" data-confirm="Submit these results to the designated reviewer? Editing will be locked.">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><button name="action" value="submit" class="aw-button aw-button-primary" @disabled(!$readiness['eligible'])>Submit audit results →</button></form><p class="aw-muted">Submission locks editing until the reviewer returns the audit for revision.</p>@endif
                        @if((int) auth()->user()->roleId === 1 && $audit->status === 'submitted')<form method="POST" class="aw-form" data-confirm="Record this review decision?">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><label>Review notes<textarea name="reviewNotes" required maxlength="5000">{{ old('reviewNotes') }}</textarea></label><div class="aw-actions"><button name="action" value="accept" class="aw-button aw-button-primary">Accept audit</button><button name="action" value="return" class="aw-button">Return for revision</button></div></form>@endif
                    </article>
                    <article class="aw-card aw-history"><h4 id="aw-history-title">Activity & submission history</h4>
                        <div class="aw-history-scroll" tabindex="0" role="region" aria-labelledby="aw-history-title">
                            <div class="aw-timeline">
                                @forelse($audit->history ?? [] as $event)
                                <div class="aw-event" data-state="completed"><span class="aw-event-node" aria-hidden="true"><i data-lucide="check"></i></span><span class="sr-only">Completed: </span><strong>{{ $eventNames[$event['action']] ?? ucwords(str_replace(['_', '-'], ' ', $event['action'])) }}</strong><small>{{ $date($event['at'] ?? null) }} · {{ $name($event['actor'] ?? '') }}</small>@if(!empty($event['notes']))<p class="aw-preserve">{{ $event['notes'] }}</p>@endif</div>
                                @empty<p class="aw-muted">No activity recorded.</p>@endforelse
                                @foreach($nextSteps as $step)
                                <div class="aw-event" data-state="{{ $loop->first ? 'current' : 'future' }}" @if($loop->first) aria-current="step" @endif><span class="aw-event-node" aria-hidden="true"></span><span class="sr-only">{{ $loop->first ? 'Current: ' : 'Upcoming: ' }}</span><strong>{{ $step }}</strong><small>{{ $loop->first ? 'Current stage' : 'Upcoming stage' }}</small></div>
                                @endforeach
                            </div>
                        </div>
                    </article>
                </div>
            </section>
            </div>
        </div>
    </div>
    @include('auditor.workspace-modals')
</div>
@include('auditee.evidence-preview-modal', ['closeLabel' => 'Back to evidence'])
@endsection
