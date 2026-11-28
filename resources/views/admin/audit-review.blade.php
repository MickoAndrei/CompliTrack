@php
    $date = fn ($value) => \App\Services\AtlWorkspace::date($value);
    $dpmGroups = collect($audit->checklists ?? [])->keyBy('id');
    $reviewItems = collect($audit->items ?? []);
    if ($reviewItems->contains(fn ($item) => empty($item['checklistId']) || !$dpmGroups->has($item['checklistId']))) {
        $dpmGroups->put('legacy',['id'=>'legacy','documentCode'=>'Unassigned','documentTitle'=>'Legacy checklist items','auditeeIds'=>[]]);
    }
    $reviewGroupId = fn ($item) => !empty($item['checklistId']) && $dpmGroups->has($item['checklistId']) ? $item['checklistId'] : 'legacy';
    $reviewName = fn ($id) => $people->get((string)$id)?->fullName ?? 'Not recorded';
@endphp
<link rel="stylesheet" href="{{ asset('css/audit-workspace.css') }}?v={{ filemtime(public_path('css/audit-workspace.css')) }}">
@php
    $submission = \App\Services\AuditReviewQueue::submission($audit);
@endphp
<div class="atl-review-record" data-audit-id="{{ $audit->getKey() }}">
    <h2 class="sr-only" data-review-dialog-title>Audit Results Review — {{ $audit->auditCode }}</h2>
    <p class="sr-only" data-review-dialog-meta>{{ \App\Support\AuditStatus::label($audit->status) }} · Version {{ $audit->version }}</p>
    <div class="atl-review-layout">
        <main class="atl-review-main">
            <header class="atl-review-overview">
                <div class="atl-review-overview-heading">
                    <div><p class="atl-eyebrow">{{ $audit->auditCode }}</p><h3>{{ $audit->departmentName }}</h3><p class="atl-review-audit-title">{{ $audit->title }}</p></div>
                    <span class="review-badge is-{{ $audit->status }}">{{ \App\Support\AuditStatus::label($audit->status) }}</span>
                </div>
                <div class="atl-review-meta">
                    <p><span>Assigned auditor</span><strong>{{ $people[(string) $audit->auditorId]?->fullName ?? 'Account unavailable' }}</strong></p>
                    <p><span>Submitted</span><strong>{{ $date($submission['at']) }}</strong></p>
                    <p><span>Scheduled</span><strong>{{ $date($audit->schedule) }}</strong></p>
                </div>
                <details class="atl-review-scope"><summary>Audit scope and criteria</summary><dl><dt>Scope</dt><dd>{{ $audit->scope }}</dd><dt>Criteria</dt><dd>{{ $audit->criteria }}</dd></dl></details>
            </header>
            <nav class="atl-review-tabs" role="tablist" aria-label="Review sections">
                <button type="button" id="review-tab-checklist" role="tab" aria-controls="review-checklist" aria-selected="true" tabindex="0">Checklist</button>
                <button type="button" id="review-tab-evidence" role="tab" aria-controls="review-evidence" aria-selected="false" tabindex="-1">Evidence</button>
                <button type="button" id="review-tab-findings" role="tab" aria-controls="review-findings" aria-selected="false" tabindex="-1">Findings</button>
                <button type="button" id="review-tab-history" role="tab" aria-controls="review-history" aria-selected="false" tabindex="-1">History</button>
            </nav>
            @if($submission['resubmitted'])<p class="review-revision">Resubmission. {{ $revisionBaseline !== null ? 'Revisions are compared with the latest returned evaluation snapshot.' : 'Historical snapshots are insufficient to identify revisions.' }}</p>@endif
            <section id="review-checklist" class="atl-review-section" role="tabpanel" aria-labelledby="review-tab-checklist" tabindex="0">
                <div class="atl-review-section-heading"><h3 id="review-checklist-title">Checklist Evaluation</h3><span>{{ $progress['total'] }} {{ $progress['total'] === 1 ? 'item' : 'items' }}</span></div>
                <div class="atl-review-dpm aw-dpm-register" x-data="{ active: '', section: 'checklist', opener: null, open(id, button) { this.active=id; this.section='checklist'; this.opener=button; this.$nextTick(() => this.$refs.dpm.showModal()) }, close() { this.$refs.dpm.close(); this.opener?.focus(); this.active='' } }">
                    <div class="aw-data-table"><table><thead><tr><th>Document / DPM</th><th>Auditee(s)</th><th>Progress</th><th>Action</th></tr></thead><tbody>
                    @forelse($dpmGroups as $g)
                    @php
                        $gp = \App\Services\AuditChecklist::progress($reviewItems->filter(fn ($item) => $reviewGroupId($item) === $g['id'])->values()->all());
                    @endphp
                    <tr><td><strong>{{ $g['documentCode'] }}</strong><small class="aw-cell-sub">{{ $g['documentTitle'] }}</small></td><td>{{ collect($g['auditeeIds'] ?? [])->map($reviewName)->implode(', ') ?: 'Not recorded' }}</td><td>{{ $gp['evaluated'] }} / {{ $gp['total'] }}</td><td><button type="button" class="aw-button aw-button-gold" @click="open(@js($g['id']), $el)">View Checklist</button></td></tr>
                    @empty<tr><td colspan="4" class="aw-empty-cell">No checklist questions recorded.</td></tr>@endforelse
                    </tbody></table></div>
                    <dialog x-ref="dpm" class="aw-dpm-dialog" aria-label="Document checklist review" @cancel.prevent.stop="close()" @keydown.escape.stop>
                    @foreach($dpmGroups as $g)
                    @php
                        $groupItems = $reviewItems->filter(fn ($item) => $reviewGroupId($item) === $g['id']);
                        $gp = \App\Services\AuditChecklist::progress($groupItems->values()->all());
                        $itemIds = $groupItems->pluck('id')->filter()->all();
                        $groupRequests = collect($audit->evidenceRequests ?? [])->filter(fn ($entry) => in_array($entry['itemId'] ?? null,$itemIds,true));
                        $groupEvents = collect($audit->history ?? [])->filter(fn ($event) => ($event['checklistId'] ?? null) === $g['id']);
                    @endphp
                    <div class="atl-dpm-content" x-show="active === @js($g['id'])">
                        <header class="aw-dpm-header"><div><small>{{ $audit->auditCode }} · {{ $g['documentCode'] }}</small><h3>{{ $g['documentTitle'] }}</h3></div><button type="button" class="aw-button aw-header-close" aria-label="Close checklist review" @click="close()">✕</button></header>
                        <div class="aw-dpm-context"><div><small>Auditee(s)</small><strong>{{ collect($g['auditeeIds'] ?? [])->map($reviewName)->implode(', ') ?: 'Not recorded' }}</strong></div><div><small>Department / Office</small><strong>{{ $audit->departmentName }}</strong></div><div><small>Reference Document</small><strong>{{ $g['documentCode'] }}</strong></div><div><small>Auditor</small><strong>{{ $reviewName($audit->auditorId) }}</strong></div></div>
                        <nav class="aw-subtabs aw-dpm-tabs" aria-label="Document review sections">@foreach(['checklist'=>'Checklist','requests'=>'Evidence Requests','findings'=>'Findings','history'=>'History'] as $k=>$label)<button type="button" :aria-pressed="section === '{{ $k }}'" @click="section='{{ $k }}'">{{ $label }}</button>@endforeach</nav>
                        <div class="aw-dpm-body">
                            <div x-show="section === 'checklist'" class="aw-stack">
                                <div class="aw-dpm-counts">@foreach(['N'=>'Non-Conformance','C'=>'Compliant','O'=>'Observation','pending'=>'Pending'] as $k=>$label)<div class="aw-dpm-metric aw-badge-{{ $k }}"><span>{{ $label }}</span><strong>{{ $gp[$k] }}</strong></div>@endforeach</div>
                                <div><div class="aw-row"><strong>Checklist Progress</strong><small>{{ $gp['evaluated'] }} / {{ $gp['total'] }} evaluated</small></div><div class="aw-dpm-progress">@foreach(['N','C','O','pending'] as $k)<span class="aw-progress-{{ $k }}" style="width:{{ $gp[$k]/max(1,$gp['total'])*100 }}%"></span>@endforeach</div></div>
                                <div class="aw-data-table"><table><thead><tr><th>Check Item</th><th>N/C/O</th><th>Audit Remarks</th><th>Evidence</th><th>Action</th></tr></thead><tbody>
                                @forelse($groupItems as $index=>$item)
                                @php($baseline = !empty($item['id']) ? $revisionBaseline?->get($item['id']) : null)
                                @php($revised = $baseline && collect(['question','reference','result','remarks','finding','evidence'])->contains(fn ($field) => ($item[$field] ?? null) != ($baseline[$field] ?? null)))
                                <tr><td><strong>{{ $item['question'] ?? 'Question not recorded' }}</strong><small class="aw-cell-sub">{{ $reviewName($item['auditeeId'] ?? '') }}</small>@if($revised)<small class="review-revision">Revised since return</small>@elseif($revisionBaseline !== null && !$baseline)<small class="review-revision">No matching historical question</small>@endif</td><td><span class="aw-badge aw-badge-{{ $item['result'] ?? 'pending' }}">{{ $item['result'] ?? '—' }}</span></td><td>{{ ($item['remarks'] ?? '') ?: '—' }}</td><td>{{ count($item['evidence'] ?? []) }} reviewed</td><td><details><summary>View</summary><p><strong>Criterion:</strong> {{ $item['reference'] ?? 'Not recorded' }}</p><p><strong>Finding:</strong> {{ $item['finding'] ?? 'Not recorded' }}</p>@if($revised)<p><strong>Previously returned evaluation:</strong> {{ $baseline['result'] ?? 'Pending' }} · {{ $baseline['remarks'] ?? '' }}</p><p>{{ $baseline['finding'] ?? '' }}</p>@endif @forelse($item['evidence'] ?? [] as $evidence)<div class="atl-evidence-note"><strong>{{ $evidence['method'] ?? 'Evidence review' }}</strong><p>{{ $evidence['reference'] ?? '' }}</p><p>{{ $evidence['notes'] ?? '' }}</p>@if(isset($evidence['signature']))<p>Signature: {{ $evidence['signature'] }}</p>@endif<time>{{ $date($evidence['reviewedAt'] ?? null) }}</time></div>@empty<p>No evidence reviews recorded.</p>@endforelse</details></td></tr>
                                @empty<tr><td colspan="5" class="aw-empty-cell">No check items recorded.</td></tr>@endforelse
                                </tbody></table></div>
                            </div>
                            <div x-show="section === 'requests'" class="aw-stack"><h4>Evidence Requests</h4><div class="aw-dpm-counts">@foreach(['Total Requests'=>$groupRequests->count(),'Pending Response'=>$groupRequests->whereIn('status',['requested','needs_information'])->count(),'For Review'=>$groupRequests->where('status','response_submitted')->count(),'Reviewed'=>$groupRequests->where('status','reviewed')->count()] as $label=>$count)<div class="aw-dpm-metric aw-badge-pending"><span>{{ $label }}</span><strong>{{ $count }}</strong></div>@endforeach</div><div class="aw-data-table"><table><thead><tr><th>Requested Evidence</th><th>Requested From</th><th>Status</th><th>Details</th></tr></thead><tbody>@forelse($groupRequests as $entry)<tr><td>{{ $entry['title'] ?? $entry['description'] ?? 'Evidence request' }}</td><td>{{ $reviewName($entry['auditeeId'] ?? '') }}</td><td>{{ \App\Support\EvidenceRequestStatus::label($entry['status'] ?? '',$audit->status) }}</td><td><details><summary>View</summary>@forelse($entry['responses'] ?? [] as $response)<div class="atl-evidence-note"><strong>{{ $response['method'] ?? 'Response' }}</strong><p>{{ $response['reference'] ?? '' }}</p><p>{{ $response['notes'] ?? '' }}</p><time>{{ $date($response['at'] ?? null) }}</time>@if(!empty($response['review']))<p>{{ $response['review']['feedback'] ?? '' }}</p><p>Signature: {{ $response['review']['signature'] ?? 'Not recorded' }}</p>@endif</div>@empty<p>No submitted responses.</p>@endforelse</details></td></tr>@empty<tr><td colspan="4" class="aw-empty-cell">No evidence requests recorded.</td></tr>@endforelse</tbody></table></div></div>
                            <div x-show="section === 'findings'" class="aw-stack"><div class="aw-dpm-counts aw-two-counts"><div class="aw-dpm-metric aw-badge-N"><span>Non-Conformances</span><strong>{{ $gp['N'] }}</strong></div><div class="aw-dpm-metric aw-badge-O"><span>Observations</span><strong>{{ $gp['O'] }}</strong></div></div>@foreach(['N'=>'Non-Conformances','O'=>'Observations'] as $k=>$label)<h4>{{ $label }}</h4><div class="aw-data-table"><table><thead><tr><th>Check Item / Finding</th><th>Auditee</th><th>Result</th></tr></thead><tbody>@forelse($groupItems->where('result',$k) as $item)<tr><td><strong>{{ $item['question'] }}</strong><small class="aw-cell-sub">{{ ($item['finding'] ?? '') ?: ($item['remarks'] ?? 'Not recorded') }}</small></td><td>{{ $reviewName($item['auditeeId'] ?? '') }}</td><td><span class="aw-badge aw-badge-{{ $k }}">{{ $k }}</span></td></tr>@empty<tr><td colspan="3" class="aw-empty-cell">No findings recorded.</td></tr>@endforelse</tbody></table></div>@endforeach<p class="aw-muted">Per-DPM CAR attribution is not available in this view; use Corrective Monitoring for verified CAR records.</p></div>
                            <div x-show="section === 'history'" class="aw-stack"><h4>Checklist History</h4><div class="aw-data-table"><table><thead><tr><th>Activity</th><th>Actor</th><th>Date / Time</th><th>Details</th></tr></thead><tbody>@forelse($groupEvents->sortByDesc('at') as $event)<tr><td>{{ ucwords(str_replace('_',' ',$event['action'] ?? 'Update')) }}</td><td>{{ $reviewName($event['actor'] ?? '') }}</td><td>{{ $date($event['at'] ?? null) }}</td><td><details><summary>View</summary><p>{{ ($event['notes'] ?? '') ?: 'No additional notes recorded.' }}</p></details></td></tr>@empty<tr><td colspan="4" class="aw-empty-cell">No tagged checklist activity.</td></tr>@endforelse</tbody></table></div><p class="aw-muted">Audit-level submission history remains in the main review window. Evidence response timestamps are available in Evidence Requests.</p></div>
                        </div>
                        <footer class="aw-dpm-footer"><small>Read-only review. Decisions apply to the entire audit.</small><button type="button" class="aw-button" @click="close()">Close</button></footer>
                    </div>
                    @endforeach
                    </dialog>
                </div>
            </section>
            <section id="review-evidence" class="atl-review-section" role="tabpanel" aria-labelledby="review-tab-evidence" tabindex="0" hidden>
                <h3 id="review-evidence-title">Evidence Reviewed</h3>
                <h4>Authorized Evidence References</h4>
                @forelse($attachments as $attachment)
                <p class="atl-review-attachment">@if($attachment['canDownload'])<a class="atl-review-document-link" href="/api/v1/documents/{{ $attachment['id'] }}/download"><i data-lucide="file-text" aria-hidden="true"></i><span>{{ $attachment['name'] }}</span><i data-lucide="download" aria-hidden="true"></i></a>@else{{ $attachment['name'] }} <span class="atl-muted">Download not authorized</span>@endif</p>
                @empty<p class="atl-muted">No linked files are available within your archive permissions. Recorded evidence reviews remain above.</p>@endforelse
                <h4>Submitted Evidence Responses</h4>
                @forelse($audit->evidenceRequests ?? [] as $entry)
                <article class="atl-review-item"><h4>{{ $entry['title'] ?? $entry['description'] ?? 'Evidence request' }}</h4><p class="atl-muted">{{ ucfirst(str_replace('_', ' ', $entry['status'] ?? 'Not recorded')) }}</p>
                    @forelse($entry['responses'] ?? [] as $response)<div class="atl-evidence-note"><strong>{{ $response['method'] ?? 'Response' }}</strong><p>{{ $response['reference'] ?? '' }}</p><p>{{ $response['notes'] ?? '' }}</p><time>{{ $date($response['at'] ?? null) }}</time>@if(!empty($response['review']))<p>Evidence review: {{ $response['review']['feedback'] ?? '' }}</p><p>Signature: {{ $response['review']['signature'] ?? 'Not recorded' }}</p>@endif</div>@empty<p class="atl-muted">No submitted responses recorded.</p>@endforelse
                </article>
                @empty<p class="atl-muted">No evidence requests recorded.</p>@endforelse
                <h4>Audit Interviews and Process Notes</h4>
                @forelse($audit->interviews ?? [] as $interview)<article class="atl-review-item"><h4>{{ $interview['auditeeName'] ?? 'Interview' }} · {{ $interview['process'] ?? '' }}</h4><p>{{ $interview['topics'] ?? '' }}</p><p>{{ $interview['responses'] ?? '' }}</p><p>{{ $interview['notes'] ?? '' }}</p><time>{{ $date($interview['at'] ?? null) }}</time></article>@empty<p class="atl-muted">No interview notes recorded.</p>@endforelse
            </section>
            <section id="review-findings" class="atl-review-section" role="tabpanel" aria-labelledby="review-tab-findings" tabindex="0" hidden>
                <h3 id="review-findings-title">Findings and Corrective Actions</h3>
                @forelse(collect($audit->items ?? [])->filter(fn ($item) => trim($item['finding'] ?? '') !== '') as $item)<article class="atl-review-item"><h4>{{ $item['question'] ?? 'Question not recorded' }}</h4><p>{{ $item['result'] ?? '' }} · {{ $item['finding'] }}</p></article>@empty<p class="atl-muted">No checklist findings recorded.</p>@endforelse
                <p class="atl-muted">{{ $linkedCars }} checklist-linked {{ $linkedCars === 1 ? 'CAR is' : 'CARs are' }} available in Corrective Monitoring. Review decisions do not change CAR status.</p>
            </section>
            <section id="review-history" class="atl-review-section" role="tabpanel" aria-labelledby="review-tab-history" tabindex="0" hidden>
                <h3 id="review-history-title">Submission and Review History</h3>
                @forelse($audit->history ?? [] as $event)
                <details class="atl-history"><summary>{{ ucfirst(str_replace('_', ' ', $event['action'] ?? 'Update')) }} · {{ $date($event['at'] ?? null) }}</summary><p>Actor: {{ $people[(string) ($event['actor'] ?? '')]?->fullName ?? 'Account unavailable' }}</p><p>{{ $event['notes'] ?? '' }}</p>
                    @if(!empty($event['previousAssignment']))<h4>Previous assignment</h4><p>{{ $event['previousAssignment']['title'] ?? '' }} · {{ $event['previousAssignment']['schedule'] ?? '' }}</p><p>Auditor: {{ (string) ($event['previousAssignment']['auditorId'] ?? '') }}</p><p>{{ $event['previousAssignment']['scope'] ?? '' }}</p><p>{{ $event['previousAssignment']['criteria'] ?? '' }}</p>@endif
                    @if(!empty($event['previousItems']))<h4>Previous evaluation snapshot</h4>@foreach($event['previousItems'] as $previous)<p><strong>{{ $previous['question'] ?? 'Question' }}</strong> · {{ $previous['result'] ?? 'Pending' }}</p><p>{{ $previous['remarks'] ?? '' }}</p><p>{{ $previous['finding'] ?? '' }}</p>@endforeach @endif
                </details>
                @empty<p class="atl-muted">No submission or review history recorded.</p>@endforelse
            </section>
        </main>
        <aside class="atl-review-sidebar" aria-label="Review summary and decision">
            <section class="atl-review-summary" aria-labelledby="review-summary-title">
                <h3 id="review-summary-title">Review Summary</h3>
                <div class="atl-review-progress-label"><span>Checklist progress</span><strong>{{ $progress['percent'] }}%</strong></div>
                <div class="atl-review-progress" role="progressbar" aria-label="Checklist progress" aria-valuemin="0" aria-valuemax="{{ max(1, $progress['total']) }}" aria-valuenow="{{ $progress['evaluated'] }}">
                    <span style="width:{{ $progress['percent'] }}%"></span>
                </div>
                <p class="atl-review-progress-copy">{{ $progress['evaluated'] }} of {{ $progress['total'] }} evaluated</p>
                <div class="atl-review-counts">
                    <p><span><i class="is-compliant"></i>Compliant</span><strong>{{ $progress['C'] }}</strong></p>
                    <p><span><i class="is-nonconformity"></i>Nonconformity</span><strong>{{ $progress['N'] }}</strong></p>
                    <p><span><i class="is-observation"></i>Observation</span><strong>{{ $progress['O'] }}</strong></p>
                </div>
                <div class="atl-review-car-count"><span>Linked CARs</span><strong>{{ $linkedCars }}</strong></div>
                <p class="atl-review-legend">C: Compliant · N: Nonconformity · O: Observation</p>
            </section>
            <section class="atl-review-decision" aria-labelledby="atl-review-decision-title">
                <h3 id="atl-review-decision-title">ATL Review Decision</h3>
                @if($audit->status === 'submitted')
                <form action="/audits/{{ $audit->getKey() }}" method="POST" data-atl-review-form>@csrf
                    <input type="hidden" name="version" value="{{ $audit->version }}">
                    <label for="atl-review-notes">Review notes <small>Required when returning an audit for revision.</small><textarea id="atl-review-notes" name="reviewNotes" maxlength="5000" rows="4" placeholder="Enter review notes..."></textarea></label>
                    <div class="atl-actions"><button type="submit" name="action" value="return" class="atl-secondary">Return for Revision</button><button type="submit" name="action" value="accept" class="atl-primary">Accept Results</button></div>
                </form>
                @else<p class="atl-muted">Review decisions are available only for submitted audits assigned to you.</p>@endif
            </section>
        </aside>
    </div>
</div>
