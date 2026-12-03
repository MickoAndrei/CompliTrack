@php
    $hasCar = $check->result === 'non_compliant' && filled($check->correctiveStatus);
    $needsEvidence = $hasCar && in_array($check->correctiveStatus, ['open', 'in_progress', 'returned_for_revision'], true);
    $canEditPart2 = $needsEvidence && ((int) ($check->workflowVersion ?? 1) < 2 || filled($check->issuedAt ?? null));
    $part2 = $check->part2 ?? [];
@endphp
<div data-result-detail class="result-detail">
    <header data-result-detail-header class="result-detail-header">
        <p class="result-detail-eyebrow">Audit Result Details</p>
        <h2 data-result-title>{{ $check->referenceStandard ?: $check->checkCode }}</h2>
        <p class="result-detail-reference">Reference: {{ $check->checkCode }}</p>
        <div class="result-detail-badges"><x-status-badge class="results-status-badge" :status="$check->result" :label="$check->result === 'compliant' ? 'C — Compliant' : 'N — Non-Conformance'"/><x-status-badge class="results-status-badge result-detail-car-badge" :data-status="$hasCar ? $check->correctiveStatus : 'none'" :status="$hasCar ? $check->correctiveStatus : 'none'" :label="$hasCar ? 'Corrective Action '.ucfirst(str_replace('_', ' ', $check->correctiveStatus)) : 'No corrective action'"/><span class="result-detail-review-date">Review date: Not recorded</span></div>
    </header>
    <div data-result-detail-body>
        <div class="result-detail-tabs" role="tablist" aria-label="Audit result sections">
            @foreach(['overview' => 'Overview', 'evidence' => 'Evidence Reviewed', 'corrective' => 'Corrective Action'] as $key => $label)
            <button type="button" role="tab" id="result-tab-{{ $key }}" aria-controls="result-panel-{{ $key }}" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}" tabindex="{{ $key === 'overview' ? '0' : '-1' }}" data-result-tab="{{ $key }}">{{ $label }}</button>
            @endforeach
        </div>
        <section role="tabpanel" id="result-panel-overview" aria-labelledby="result-tab-overview" data-result-panel="overview" tabindex="0">
            <h2>Overview</h2>
            <dl class="workflow-details"><dt>Audited department</dt><dd>{{ $departmentName ?? 'Not recorded' }}</dd><dt>Auditor</dt><dd>{{ $auditorName ?? 'Not recorded' }}</dd><dt>Reference Standard</dt><dd>{{ $check->referenceStandard ?: 'Not recorded' }}</dd><dt>Result recorded</dt><dd>{{ \App\Support\PortalDate::format($check->createdAt, true) }}</dd></dl>
            <div class="results-detail-block"><h3>Check item / requirement</h3><p>No separate audit question is recorded for this legacy compliance result.</p></div>
            <div class="results-detail-block"><h3>Auditor remarks</h3><p>{{ $check->remarks ?: 'No remarks recorded for this result.' }}</p></div>
            <div class="results-detail-block"><h3>Finding</h3><p>{{ $check->result === 'non_compliant' ? 'Non-conformance recorded against the reference standard. See the auditor remarks for the recorded explanation.' : 'Compliant result. No non-conformance finding is recorded.' }}</p></div>
        </section>
        <section role="tabpanel" id="result-panel-evidence" aria-labelledby="result-tab-evidence" data-result-panel="evidence" tabindex="0">
            <h2>Evidence Reviewed and References</h2>
            @forelse($archives as $archive)<article class="workflow-response evidence-file-row"><div><strong>{{ $archive->originalName }}</strong><p class="workflow-muted">Authorized linked evidence</p></div><div class="evidence-file-actions"><a class="workflow-secondary" data-evidence-preview data-file-name="{{ $archive->originalName }}" href="/api/v1/documents/{{ $archive->getKey() }}/download" aria-haspopup="dialog" aria-label="Preview {{ $archive->originalName }}">Preview</a><a href="/api/v1/documents/{{ $archive->getKey() }}/download" aria-label="Download {{ $archive->originalName }}">Download</a></div></article>@empty<p class="results-empty">No accessible files are linked to this result.</p>@endforelse
            @forelse($check->evidenceResponses ?? [] as $response)
            <article class="workflow-response"><h3>{{ ucfirst(str_replace('-', ' ', $response['method'])) }}</h3><p class="workflow-muted">Submitted {{ \App\Support\PortalDate::format($response['at'] ?? null) }}</p>@if(!empty($response['reference']))<p>Reference: {{ $response['reference'] }}</p>@endif<p>{{ $response['notes'] }}</p>@if($response['method'] === 'physical-original')<p>Original availability: {{ str_replace('-', ' ', $response['availability'] ?? 'not recorded') }}</p><p>Physical-original signature verification: Not recorded. Availability does not confirm verification.</p>@endif</article>
            @empty<p class="workflow-muted">No corrective evidence references submitted yet.</p>@endforelse
            <p class="workflow-muted">Only permitted linked files and references are shown. A submitted file or reference does not confirm auditor verification.</p>
        </section>
        <section role="tabpanel" id="result-panel-corrective" aria-labelledby="result-tab-corrective" data-result-panel="corrective" tabindex="0">
            <div class="results-section-heading"><h2>Corrective Action</h2><x-status-badge class="results-status-badge" :status="$hasCar ? $check->correctiveStatus : 'none'" :label="$hasCar ? ucfirst(str_replace('_', ' ', $check->correctiveStatus)) : 'No CAR'"/></div>
            <p>Deadline: {{ $check->dueDate?->format('M j, Y') ?? 'Not recorded' }}</p>
            @if($needsEvidence)<div class="results-next-action"><h3>Next action: prepare corrective action and evidence</h3><p>Record root cause, correction, corrective action, implementation and permitted evidence. Requesting verification does not close the CAR.</p></div>@else<p class="results-empty">{{ in_array($check->correctiveStatus, ['officially_closed','closed'], true) && $hasCar ? ($check->correctiveStatus === 'officially_closed' ? 'This CAR is officially closed.' : 'This legacy CAR is recorded as closed. Consult its history for authority evidence.') : ($hasCar ? 'This CAR is read-only in its current review stage.' : 'No corrective response is required for this result.') }}</p>@endif
            <div class="corrective-detail-grid">
            @include('auditee.car-timeline')
            @if($canEditPart2)
            <section class="results-detail-block"><h3>CAR Part 2 — Corrective Action</h3><p class="workflow-muted">Save a working draft or submit the completed response for independent verification.</p>
                <form method="POST" action="/auditee/finding-details/{{ $check->getKey() }}/corrective-action" class="corrective-plan-form">@csrf
                    <input type="hidden" name="version" value="{{ (int) ($check->recordVersion ?? 0) }}">
                    <label>Root-cause analysis <span aria-hidden="true">*</span><textarea name="rootCause" required maxlength="5000" rows="4">{{ $part2['rootCause'] ?? '' }}</textarea></label>
                    <label>Immediate correction <span aria-hidden="true">*</span><textarea name="correction" required maxlength="5000" rows="3">{{ $part2['correction'] ?? '' }}</textarea></label>
                    <label>Corrective action to prevent recurrence <span aria-hidden="true">*</span><textarea name="correctiveAction" required maxlength="5000" rows="4">{{ $part2['correctiveAction'] ?? '' }}</textarea></label>
                    <label>Implementation completed / observed <textarea name="implementation" maxlength="5000" rows="3">{{ $part2['implementation'] ?? '' }}</textarea></label>
                    <label>Target date <span aria-hidden="true">*</span><input type="date" name="targetDate" required value="{{ $part2['targetDate'] ?? $check->dueDate?->format('Y-m-d') }}"></label>
                    <div class="workflow-actions"><button class="workflow-secondary" type="submit" name="action" value="draft">Save draft</button><button class="workflow-primary" type="submit" name="action" value="submit">Request verification</button></div>
                </form>
            </section>
            @elseif((int) ($check->workflowVersion ?? 1) >= 2 && $check->correctiveStatus === 'proposed')
            <section class="results-detail-block"><h3>Draft CAR is not issued</h3><p>This draft remains confidential until matching external issuance authorization is recorded.</p></section>
            @endif
            @if($needsEvidence)
            <section id="corrective-evidence" class="results-detail-block"><h3>Provide Corrective Evidence</h3><p>Provide a reference or arrange an original for inspection, or <a href="/auditee/documents?checkId={{ $check->getKey() }}@if($check->departmentId)&amp;folder={{ $check->departmentId }}@endif">open Documents and upload an authorized file into the department folder</a>. Submission does not change the result or close the CAR.</p>
                <div data-corrective-reference>@include('auditee.evidence-response-form', ['entry' => [], 'responseAction' => '/auditee/finding-details/'.$check->getKey().'/response', 'canDraft' => false])</div>
            </section>
            @endif
            @if(!empty($check->verificationHistory))<section class="results-detail-block"><h3>Independent verification history</h3>@foreach($check->verificationHistory as $attempt)<article class="workflow-response"><strong>{{ ucfirst($attempt['result'] ?? 'Result') }}</strong><p>{{ $attempt['remarks'] ?? '' }}</p>@if(!empty($attempt['additionalAction']))<p>Further action: {{ $attempt['additionalAction'] }}</p>@endif<time>{{ \App\Support\PortalDate::format($attempt['verifiedAt'] ?? null, true) }}</time></article>@endforeach</section>@endif
            </div>
        </section>
    </div>
</div>
