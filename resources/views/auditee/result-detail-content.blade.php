@php
    $hasCar = $check->result === 'non_compliant' && filled($check->correctiveStatus);
    $phased = \App\Services\CorrectiveActionWorkflow::requiresPlanReview($check);
    $planDecision = $check->planReview['decision'] ?? null;
    $active = \App\Services\CorrectiveActionWorkflow::acceptsEvidence($check, true);
    $needsEvidence = \App\Services\CorrectiveActionWorkflow::acceptsEvidence($check);
    $canEditPart2 = $active && ((int) ($check->workflowVersion ?? 1) < 2 || filled($check->issuedAt))
        && (!$phased || !in_array($planDecision, ['pending', 'approved'], true));
    $immediateCorrection = $active && $phased && !$needsEvidence;
    $hasEvidence = $archives->isNotEmpty() || !empty($check->evidenceResponses);
    $isDraftCar = (int) ($check->workflowVersion ?? 1) >= 2 && $check->correctiveStatus === 'proposed';
    $carPart1 = $check->carPart1 ?? [];
    $part2 = $check->part2 ?? [];
    $planFields = [
        'rootCause' => ['Root Cause Analysis (RCA)', 'Identify why the problem happened. Use the 5 Whys if helpful.'],
        'correction' => ['Correction / Containment Action', 'Describe the immediate steps taken to correct or contain the problem.'],
        'correctiveAction' => ['Corrective Action Plan', 'Describe how you will address the root cause and prevent recurrence.'],
    ];
@endphp
<div data-result-detail class="result-detail">
    <header data-result-detail-header class="result-detail-header">
        <p class="result-detail-eyebrow">Audit Result Details</p>
        <h2 data-result-title>{{ $check->referenceStandard ?: $check->checkCode }}</h2>
        <div class="result-detail-badges">
            <span class="result-detail-reference">Reference: {{ $check->checkCode }}</span>
            <x-status-badge class="results-status-badge" :status="$check->result" :label="$check->result === 'compliant' ? 'C — Compliant' : 'N — Non-Conformance'"/>
            <x-status-badge class="results-status-badge result-detail-car-badge" :data-status="$hasCar ? $check->correctiveStatus : 'none'" :status="$hasCar ? $check->correctiveStatus : 'none'" :label="$hasCar ? 'CAR '.ucfirst(str_replace('_', ' ', $check->correctiveStatus)) : 'No corrective action'"/>
            <span class="result-detail-review-date">{{ $check->evaluationSharedAt ? 'Shared '.\App\Support\PortalDate::format($check->evaluationSharedAt, true) : 'Review date: Not recorded' }}</span>
        </div>
    </header>
    <div data-result-detail-body>
        <div class="result-detail-tabs" role="tablist" aria-label="Audit result sections">
            @foreach(['overview' => 'Overview', 'evidence' => 'Evidence Reviewed', 'corrective' => 'Corrective Action'] as $key => $label)
            <button type="button" role="tab" id="result-tab-{{ $key }}" aria-controls="result-panel-{{ $key }}" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}" tabindex="{{ $key === 'overview' ? '0' : '-1' }}" data-result-tab="{{ $key }}">{{ $label }}</button>
            @endforeach
        </div>
        <section role="tabpanel" id="result-panel-overview" aria-labelledby="result-tab-overview" data-result-panel="overview" tabindex="0">
            <h2>Overview</h2>
            <dl class="workflow-details">
                <dt>Audited department</dt><dd>{{ $departmentName ?? 'Not recorded' }}</dd>
                <dt>Auditor</dt><dd>{{ $carPart1['auditorName'] ?? $auditorName ?? 'Not recorded' }}</dd>
                @if($carPart1 !== [])
                    <dt>Auditee</dt><dd>{{ $carPart1['auditeeName'] ?? 'Not recorded' }}</dd>
                    <dt>Audit date</dt><dd>{{ \App\Support\PortalDate::format($carPart1['auditDate'] ?? null, true) }}</dd>
                    <dt>Audit scope</dt><dd>{{ $carPart1['scope'] ?? 'Not recorded' }}</dd>
                @endif
                <dt>Reference Standard</dt><dd>{{ $check->referenceStandard ?: 'Not recorded' }}</dd>
                <dt>Result recorded</dt><dd>{{ \App\Support\PortalDate::format($check->createdAt, true) }}</dd>
            </dl>
            @unless($check->evaluationSharedAt)
            <div class="results-detail-block"><h3>Check item / requirement</h3><p>No separate audit question is recorded for this legacy compliance result.</p></div>
            @endunless
            <div class="results-detail-block"><h3>Auditor remarks</h3><p>{{ $check->remarks ?: 'No remarks recorded for this result.' }}</p></div>
            <div class="results-detail-block"><h3>Finding</h3><p>{{ $check->evaluationSharedAt ? ($check->carLog['issue'] ?? '') : ($check->result === 'non_compliant' ? 'Non-conformance recorded against the reference standard. See the auditor remarks for the recorded explanation.' : 'Compliant result. No non-conformance finding is recorded.') }}</p></div>
            @if(filled($carPart1['evidence'] ?? null))
                <div class="results-detail-block"><h3>Objective evidence</h3><p class="whitespace-pre-wrap">{{ $carPart1['evidence'] }}</p></div>
            @endif
        </section>
        <section role="tabpanel" id="result-panel-evidence" aria-labelledby="result-tab-evidence" data-result-panel="evidence" tabindex="0">
            <h2>Evidence Reviewed and References</h2>
            @forelse($archives as $archive)<article class="workflow-response evidence-file-row"><div><strong>{{ $archive->originalName }}</strong><p class="workflow-muted">{{ in_array((string) $archive->getKey(), array_map('strval', $check->immediateCorrectionArchiveIds ?? []), true) ? 'Immediate correction evidence' : 'Authorized linked evidence' }}</p>@if(filled($archive->description))<p>{{ $archive->description }}</p>@endif</div><div class="evidence-file-actions"><a class="workflow-secondary" data-evidence-preview data-file-name="{{ $archive->originalName }}" href="/api/v1/documents/{{ $archive->getKey() }}/download" aria-haspopup="dialog" aria-label="Preview {{ $archive->originalName }}">Preview</a><a href="/api/v1/documents/{{ $archive->getKey() }}/download" aria-label="Download {{ $archive->originalName }}">Download</a></div></article>@empty<p class="results-empty">No accessible files are linked to this result.</p>@endforelse
            @forelse($check->evidenceResponses ?? [] as $response)
            <article class="workflow-response"><h3>{{ ucfirst(str_replace('-', ' ', $response['method'])) }}</h3>@if($response['immediateCorrection'] ?? false)<p class="workflow-muted">Immediate correction evidence</p>@endif<p class="workflow-muted">Submitted {{ \App\Support\PortalDate::format($response['at'] ?? null) }}</p>@if(!empty($response['reference']))<p>Reference: {{ $response['reference'] }}</p>@endif<p>{{ $response['notes'] }}</p>@if($response['method'] === 'physical-original')<p>Original availability: {{ str_replace('-', ' ', $response['availability'] ?? 'not recorded') }}</p><p>Physical-original signature verification: Not recorded. Availability does not confirm verification.</p>@endif</article>
            @empty<p class="workflow-muted">No corrective evidence references submitted yet.</p>@endforelse
            <p class="workflow-muted">Only permitted linked files and references are shown. A submitted file or reference does not confirm auditor verification.</p>
        </section>
        <section role="tabpanel" id="result-panel-corrective" aria-labelledby="result-tab-corrective" data-result-panel="corrective" tabindex="0">
            @if($check->dueDate)<p class="workflow-muted">Deadline: {{ $check->dueDate->format('M j, Y') }}</p>@endif
            @if($active && $phased)
                <div class="results-next-action">
                    @switch($planDecision)
                        @case('pending')
                            <h2>Awaiting action plan approval</h2>
                            <p>The assigned auditor is reviewing the proposed actions and target date.</p>
                            @break
                        @case('approved')
                            <h2>Phase 2 — Implement the approved plan</h2>
                            <p>After completing the work, attach evidence and request verification. Target completion {{ \App\Support\PortalDate::format($part2['targetDate'] ?? null, true) }}.</p>
                            @if(filled($check->planReview['remarks'] ?? null))<p>{{ $check->planReview['remarks'] }}</p>@endif
                            @break
                        @case('returned')
                            <h2>Revise the action plan</h2>
                            <p>{{ $check->planReview['remarks'] ?? '' }}</p>
                            @break
                        @default
                            <h2>Phase 1 — Submit an action plan</h2>
                            <p>Send the proposed actions and target completion date to the auditor for approval.</p>
                    @endswitch
                </div>
            @elseif($needsEvidence)
                <div class="results-next-action">
                    <h2>Next action: prepare corrective action and evidence</h2>
                    <p>Complete CAR Part 2 and submit your evidence before requesting verification.</p>
                </div>
            @elseif($check->correctiveStatus === 'officially_closed' && $check->closedAt)
                <section class="results-next-action" aria-labelledby="official-car-closure-title">
                    <h2 id="official-car-closure-title">CAR officially closed</h2>
                    <p>Actual closed-out date {{ \App\Support\PortalDate::format($check->closedAt, true) }}.</p>
                </section>
            @else
                <p class="results-empty">{{ in_array($check->correctiveStatus, ['officially_closed','closed'], true) && $hasCar ? ($check->correctiveStatus === 'officially_closed' ? 'This CAR is officially closed.' : 'This legacy CAR is recorded as closed. Consult its history for authority evidence.') : ($hasCar ? 'This CAR is read-only in its current review stage.' : 'No corrective response is required for this result.') }}</p>
            @endif
            <div class="corrective-detail-grid">
                @if($active || $isDraftCar || ($hasCar && $part2 !== []))
                    <div class="corrective-detail-forms">
                        @if($canEditPart2)
                            <section class="corrective-form-card" aria-labelledby="corrective-plan-title">
                                <h3 id="corrective-plan-title">CAR Part 2 — Auditee Action Plan</h3>
                                <form method="POST" action="/auditee/finding-details/{{ $check->getKey() }}/corrective-action" class="corrective-plan-form">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ (int) ($check->recordVersion ?? 0) }}">
                                    @foreach($planFields as $field => [$label, $help])
                                        <label @class(['corrective-plan-wide' => $field === 'correctiveAction'])>
                                            <span><span id="corrective-plan-{{ $field }}-label">{{ $label }}</span> <span aria-hidden="true">*</span><small id="corrective-plan-{{ $field }}-help" class="corrective-plan-help">{{ $help }}</small></span>
                                            <textarea name="{{ $field }}" required minlength="5" maxlength="5000" rows="3" aria-labelledby="corrective-plan-{{ $field }}-label" aria-describedby="corrective-plan-{{ $field }}-help">{{ $part2[$field] ?? '' }}</textarea>
                                        </label>
                                    @endforeach
                                    @unless($phased)
                                        <div class="corrective-plan-wide corrective-plan-verification">
                                            <h4>Verification details</h4>
                                            <label><span>Implementation completed <span aria-hidden="true">*</span></span>
                                                <textarea name="implementation" required minlength="5" maxlength="5000" rows="3">{{ $part2['implementation'] ?? '' }}</textarea>
                                            </label>
                                        </div>
                                    @endunless
                                    <div class="corrective-plan-footer">
                                        <label><span>Target date <span aria-hidden="true">*</span></span><input type="date" name="targetDate" required value="{{ $part2['targetDate'] ?? $check->dueDate?->format('Y-m-d') }}"></label>
                                        <div class="workflow-actions">
                                            <button class="workflow-secondary" type="submit" name="action" value="draft" formnovalidate>Save draft</button>
                                            <button class="auditor-gold-button" type="submit" name="action" value="{{ $phased ? 'submit_plan' : 'submit' }}">{{ $phased ? 'Submit plan for approval' : 'Request verification' }}</button>
                                        </div>
                                    </div>
                                </form>
                            </section>
                        @elseif($isDraftCar)
                            <section class="corrective-form-card">
                                <h3>Draft CAR is not issued</h3>
                                <p>This draft remains confidential until matching external issuance authorization is recorded.</p>
                            </section>
                        @elseif($hasCar && $part2 !== [])
                            <section class="corrective-form-card" aria-labelledby="corrective-plan-title">
                                <h3 id="corrective-plan-title">CAR Part 2 — Auditee Action Plan</h3>
                                <dl class="workflow-details">
                                    @foreach($planFields as $field => [$label])
                                        <dt>{{ $label }}</dt><dd class="whitespace-pre-wrap">{{ ($part2[$field] ?? '') ?: 'Not recorded' }}</dd>
                                    @endforeach
                                    @if($planDecision !== 'pending' && filled($part2['implementation'] ?? null))
                                        <dt>Implementation completed</dt><dd class="whitespace-pre-wrap">{{ $part2['implementation'] }}</dd>
                                    @endif
                                    <dt>Target date</dt><dd>{{ \App\Support\PortalDate::format($part2['targetDate'] ?? null, true) }}</dd>
                                </dl>
                            </section>
                        @endif
                        @if($phased && ($needsEvidence || $immediateCorrection))
                            <section id="corrective-evidence" class="corrective-form-card">
                                <details @if($needsEvidence) open @endif>
                                    <summary>{{ $immediateCorrection ? 'Document an immediate correction' : 'Attach implementation evidence' }}</summary>
                                    <p class="workflow-muted">{{ $immediateCorrection ? 'Use this for a correction already completed during the audit.' : 'Attach evidence of the work completed under the approved plan.' }}</p>
                                    <form method="POST" action="/api/v1/documents/upload" enctype="multipart/form-data" class="workflow-form">
                                        @csrf
                                        <input type="hidden" name="purpose" value="qms">
                                        <input type="hidden" name="unitId" value="{{ $check->departmentId }}">
                                        <input type="hidden" name="checkId" value="{{ $check->getKey() }}">
                                        <input type="hidden" name="recordType" value="file">
                                        <input type="hidden" name="visibility" value="owner">
                                        @if($immediateCorrection)<input type="hidden" name="immediateCorrection" value="1">@endif
                                        <label>Evidence title<input name="title" maxlength="255" required></label>
                                        <label>{{ $immediateCorrection ? 'What was corrected during the audit?' : 'What completed action does this file show?' }}
                                            <textarea name="description" maxlength="3000" rows="2" required></textarea>
                                        </label>
                                        <label>Evidence file<input type="file" name="file" accept=".pdf,.docx,.xlsx,.pptx,.png,.jpg,.jpeg" required></label>
                                        <label><input type="checkbox" name="copyAuthorized" value="1" required> I have permission to store this file in CompliTrack.</label>
                                        <div class="workflow-actions"><button type="submit" class="auditor-gold-button">Attach file</button></div>
                                    </form>
                                    <details class="results-detail-block">
                                        <summary>Provide an evidence reference or physical original</summary>
                                        @include('auditee.evidence-response-form', ['entry' => [], 'responseAction' => '/auditee/finding-details/'.$check->getKey().'/response', 'canDraft' => false, 'immediateCorrection' => $immediateCorrection])
                                    </details>
                                </details>
                            </section>
                            @if($needsEvidence)
                                <section class="corrective-form-card" aria-labelledby="implementation-verification-title">
                                    <h3 id="implementation-verification-title">Submit evidence for verification</h3>
                                    @unless($hasEvidence)<p class="workflow-muted">Attach a file or record an evidence reference to continue.</p>@endunless
                                    <form method="POST" action="/auditee/finding-details/{{ $check->getKey() }}/corrective-action" class="corrective-plan-form">
                                        @csrf
                                        <input type="hidden" name="version" value="{{ (int) ($check->recordVersion ?? 0) }}">
                                        <label class="corrective-plan-wide">Implementation completed
                                            <textarea name="implementation" required minlength="5" maxlength="5000" rows="3">{{ $part2['implementation'] ?? '' }}</textarea>
                                        </label>
                                        <div class="corrective-plan-footer">
                                            <div class="workflow-actions"><button class="auditor-gold-button" type="submit" name="action" value="submit" @disabled(!$hasEvidence)>Request verification</button></div>
                                        </div>
                                    </form>
                                </section>
                            @endif
                        @elseif($needsEvidence)
                            <section id="corrective-evidence" class="corrective-form-card" aria-labelledby="corrective-evidence-title">
                                <h3 id="corrective-evidence-title">Provide Corrective Evidence</h3>
                                <p class="workflow-muted">Provide a reference or arrange an original for inspection. To share an authorized file, <a href="/auditee/documents?checkId={{ $check->getKey() }}@if($check->departmentId)&amp;folder={{ $check->departmentId }}@endif">upload it in Documents</a>.</p>
                                <div data-corrective-reference>
                                    @include('auditee.evidence-response-form', ['entry' => [], 'responseAction' => '/auditee/finding-details/'.$check->getKey().'/response', 'canDraft' => false])
                                </div>
                            </section>
                        @endif
                    </div>
                @endif
                <div class="corrective-detail-history">
                    @include('auditee.car-timeline')
                    @if(!empty($check->verificationHistory))
                        <section class="results-detail-block" aria-labelledby="corrective-verification-title">
                            <h3 id="corrective-verification-title">Independent verification history</h3>
                            @foreach($check->verificationHistory as $attempt)
                                <article class="workflow-response">
                                    <strong>{{ ucfirst($attempt['result'] ?? 'Result') }}</strong>
                                    <p>{{ $attempt['remarks'] ?? '' }}</p>
                                    @if(!empty($attempt['additionalAction']))<p>Further action: {{ $attempt['additionalAction'] }}</p>@endif
                                    <time>{{ \App\Support\PortalDate::format($attempt['verifiedAt'] ?? null, true) }}</time>
                                </article>
                            @endforeach
                        </section>
                    @endif
                </div>
            </div>
        </section>
    </div>
</div>
