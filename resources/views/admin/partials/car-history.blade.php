@php($activeTab = request()->query('carTab') === 'verification' ? 'verification' : 'issue')
<section id="car-history" class="car-detail" data-car-reference="{{ $detail['displayStatus'] === 'proposed' ? 'Part 1' : ($detail['formal'] ? $detail['carNo'] : $detail['checkCode']) }}">
    <aside class="car-overview" aria-label="CAR overview">
        <h3>CAR Overview</h3>
        <div class="car-overview-badges"><span class="car-badge {{ $detail['displayStatus'] }}">{{ $detail['statusLabel'] }}</span>@if($detail['overdue'])<span class="car-badge overdue">Overdue</span>@endif</div>
        @unless($detail['formal'])<p class="car-legacy-note">Legacy compliance check — no formal CAR number recorded</p>@endunless
        <dl class="car-overview-fields">
            @foreach(['CAR No.', 'Date Submitted', 'Type', 'Source', 'Process', 'Assigned To', 'Target Closed-Out Date', 'Actual Closed-Out Date'] as $label)
            <div data-car-field="{{ $label }}"><dt>{{ $label }}</dt><dd>{{ $detail['official'][$label] }}</dd></div>
            @endforeach
        </dl>
    </aside>
    <div class="car-detail-main">
        <div class="car-detail-tabs" role="tablist" aria-label="CAR detail sections">
            @foreach(['issue'=>'Issue & Assignment','verification'=>'Verification','history'=>'Evidence & History'] as $key=>$label)
            <button type="button" id="car-tab-{{ $key }}" role="tab" data-car-tab="{{ $key }}" aria-selected="{{ $key === $activeTab ? 'true' : 'false' }}" aria-controls="car-panel-{{ $key }}" tabindex="{{ $key === $activeTab ? '0' : '-1' }}">{{ $label }}</button>
            @endforeach
        </div>
        <section id="car-panel-issue" role="tabpanel" aria-labelledby="car-tab-issue" data-car-panel="issue" @if($activeTab !== 'issue') hidden @endif>
            <h3>Issue and Responsibility</h3>
            <dl class="car-assignment-fields car-issue-fields">
                @foreach(['Issue', 'Name of Person Submitting CAR', 'Assigned To', 'Target Closed-Out Date'] as $label)
                <div @class(['car-field-wide' => $label === 'Issue']) data-car-field="{{ $label }}"><dt>{{ $label }}</dt><dd>{{ $detail['official'][$label] }}</dd></div>
                @endforeach
            </dl>
            @if($detail['carPart1'] || $detail['canIssuePart1'])
                <h3>CAR Part 1</h3>
                <dl class="car-assignment-fields">
                    @foreach(['criterion' => 'Unmet requirement', 'evidence' => 'Objective evidence', 'proposedClassification' => 'Proposed classification', 'finalClassification' => 'Final classification'] as $key => $label)
                        @php($value = $detail['carPart1'][$key] ?? null)
                        @if(filled($value))
                            <div><dt>{{ $label }}</dt><dd>{{ in_array($value, ['minor', 'major'], true) && str_ends_with($key, 'Classification') ? ucfirst($value).' NC' : $value }}</dd></div>
                        @endif
                    @endforeach
                </dl>
            @endif
            @if($detail['canIssuePart1'])
                <form method="POST" action="/admin/compliance-records/{{ $detail['_id'] }}/issue-part-1" class="car-concurrence-form car-issue-form" aria-labelledby="car-issue-heading">
                    @csrf
                    <input type="hidden" name="version" value="{{ $detail['recordVersion'] }}">
                    <h4 id="car-issue-heading">Part 1 approval</h4>
                    @if($detail['part1Auditees'] !== null)
                        <label class="car-issue-auditee">Responsible auditee
                            <select name="auditeeId" required @error('auditeeId') aria-invalid="true" aria-describedby="car-issue-auditee-error" @enderror>
                                <option value="">Select an active auditee</option>
                                @foreach($detail['part1Auditees'] as $auditee)
                                    <option value="{{ $auditee->getKey() }}" @selected(old('auditeeId') === (string) $auditee->getKey())>{{ $auditee->fullName }}</option>
                                @endforeach
                            </select>
                            @error('auditeeId')<span class="car-issue-error" id="car-issue-auditee-error" role="alert">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    <label>Final classification
                        <select name="classification" required @error('classification') aria-invalid="true" aria-describedby="car-issue-classification-error" @enderror>
                            <option value="">Select a classification</option>
                            <option value="minor" @selected(old('classification', $detail['carPart1']['proposedClassification'] ?? '') === 'minor')>Minor NC</option>
                            <option value="major" @selected(old('classification', $detail['carPart1']['proposedClassification'] ?? '') === 'major')>Major NC</option>
                        </select>
                        @error('classification')<span class="car-issue-error" id="car-issue-classification-error" role="alert">{{ $message }}</span>@enderror
                    </label>
                    <label>Response due date
                        <input type="date" name="dueDate" required value="{{ old('dueDate') }}" @error('dueDate') aria-invalid="true" aria-describedby="car-issue-due-error" @enderror>
                        @error('dueDate')<span class="car-issue-error" id="car-issue-due-error" role="alert">{{ $message }}</span>@enderror
                    </label>
                    <div><button type="submit">{{ ($detail['carPart1']['auditorReleaseRequired'] ?? false) ? 'Approve for auditor release' : 'Issue CAR' }}</button></div>
                </form>
            @endif
            @if($detail['submittedPlan'] ?? null)
                <h3>Submitted CAR Part 2</h3>
                <dl class="car-assignment-fields">
                    @foreach(['rootCause' => 'Root Cause Analysis', 'correction' => 'Correction / Containment Action',
                        'correctiveAction' => 'Corrective Action Plan', 'implementation' => 'Implementation Completed'] as $field => $label)
                        @if(filled($detail['submittedPlan'][$field] ?? null))
                            <div><dt>{{ $label }}</dt><dd class="whitespace-pre-wrap">{{ $detail['submittedPlan'][$field] }}</dd></div>
                        @endif
                    @endforeach
                    <div><dt>Target Completion Date</dt><dd>{{ \App\Support\PortalDate::format($detail['submittedPlan']['targetDate'] ?? null, true) }}</dd></div>
                </dl>
            @endif
        </section>
        <section id="car-panel-verification" role="tabpanel" aria-labelledby="car-tab-verification" data-car-panel="verification" @if($activeTab !== 'verification') hidden @endif>
            <h3>Effectiveness Verification</h3><p class="car-muted">Verification results: {{ $detail['verification'] }}. After a pass and ATL concurrence, record the signed closure approval and actual closed-out date.</p>
            @forelse($detail['verificationHistory'] ?? [] as $attempt)<article class="car-event"><strong>{{ ucfirst($attempt['result'] ?? 'Result') }}</strong><p>{{ $attempt['remarks'] ?? '' }}</p>@if(!empty($attempt['additionalAction']))<p>Further action: {{ $attempt['additionalAction'] }}</p>@endif<time>{{ \App\Services\AtlWorkspace::date($attempt['verifiedAt'] ?? null) }}</time></article>@empty<p>No versioned independent verification attempt is recorded.</p>@endforelse
            @if($detail['canConcur'] ?? false)<form method="POST" action="/admin/compliance-records/{{ $detail['_id'] }}/concurrence" class="car-concurrence-form">@csrf<input type="hidden" name="version" value="{{ $detail['recordVersion'] }}"><label>ATL review remarks<textarea name="remarks" required minlength="10" maxlength="5000" rows="4"></textarea></label><div><button type="submit" name="decision" value="return">Return for clarification</button><button type="submit" name="decision" value="concur">Record ATL concurrence</button></div></form>@endif
            @if($detail['canRecordClosure'] ?? false)
                <form method="POST" action="/admin/compliance-records/{{ $detail['_id'] }}/closure" class="car-concurrence-form car-closure-form" aria-labelledby="car-closure-heading">
                    @csrf
                    <input type="hidden" name="version" value="{{ $detail['recordVersion'] }}">
                    <h4 id="car-closure-heading">Official Closure</h4>
                    @include('components.car-closure-fields')
                    <div><button type="submit">Record official closure</button></div>
                </form>
            @elseif(in_array($detail['displayStatus'], ['atl_endorsed', 'pending_official_closure'], true))
                <p class="car-muted">The designated ATL records official closure after passing verification and concurrence on the same review.</p>
            @endif
            @if($detail['officialClosure'] ?? null)
                <div class="car-event">
                    <h4>Official Closure</h4>
                    <dl class="car-assignment-fields">
                        <div><dt>Actual closed-out date</dt><dd>{{ \App\Support\PortalDate::format($detail['officialClosure']['closedDate'], true) }}</dd></div>
                        <div><dt>Signed closure approval reference</dt><dd>{{ $detail['officialClosure']['approvalReference'] }}</dd></div>
                        <div><dt>Recorded by</dt><dd>{{ $detail['officialClosure']['recordedByName'] }}</dd></div>
                        <div><dt>Closure remarks</dt><dd>{{ $detail['officialClosure']['remarks'] }}</dd></div>
                    </dl>
                </div>
            @endif
        </section>
        <section class="car-result-section" data-car-panel="issue verification" aria-label="Recorded verification results">
            <h3>Results — Pass / Fail / Action</h3>
            <dl class="car-result-fields">@foreach(['Pass'=>'pass','Fail'=>'fail','Action'=>'action'] as $label=>$class)<div class="car-result-{{ $class }}" data-car-field="Results — {{ $label }}"><dt>Results — {{ $label }}</dt><dd>{{ $detail['official']['Results — '.$label] }}</dd></div>@endforeach</dl>
            <dl class="car-assignment-fields car-remarks"><div data-car-field="Remarks"><dt>Remarks</dt><dd>{{ $detail['official']['Remarks'] }}</dd></div></dl>
        </section>
        <section id="car-panel-history" role="tabpanel" aria-labelledby="car-tab-history" data-car-panel="history" hidden>
            <h3>Corrective Evidence</h3>
            @forelse($detail['responses'] as $response)<article class="car-event"><strong>{{ $response['actor'] ?? 'Not recorded' }}</strong><p>{{ $response['method'] }} · {{ $response['reference'] }}</p><p>{{ $response['notes'] }}</p><p>{{ $response['availability'] }}</p><time>{{ \App\Services\AtlWorkspace::date($response['at']) }}</time>@if($response['review'])<p>{{ $response['review']['feedback'] }}</p><time>{{ \App\Services\AtlWorkspace::date($response['review']['at']) }}</time>@endif</article>@empty<p>No corrective evidence responses recorded.</p>@endforelse
            <h4>Permitted linked files</h4>@forelse($detail['evidence'] as $file)<p>@if($file['canDownload'])<a href="/api/v1/documents/{{ $file['id'] }}/download">{{ $file['name'] }}</a>@else{{ $file['name'] }} · Download not authorized @endif</p>@empty<p>No linked files available within your archive permissions.</p>@endforelse
            <h3>CAR Activity History</h3>
            @forelse($detail['timeline'] as $event)<article class="car-event"><strong>{{ $event['label'] }}</strong><p>{{ $event['remarks'] ?? 'No remarks recorded' }}</p><small>{{ $event['actor'] ?? 'Not recorded' }} · {{ $event['role'] }} · {{ \App\Services\AtlWorkspace::date($event['at']) }}</small></article>@empty<p>No CAR status history recorded.</p>@endforelse
        </section>
    </div>
</section>
