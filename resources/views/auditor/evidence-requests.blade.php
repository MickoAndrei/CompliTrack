<section class="workflow-card" id="evidence-requests">
    <div class="aw-section-heading"><div><h3>Evidence Requests</h3><p>Requests and auditee responses. Internal checklist and interview notes are not shared.</p></div>
    @if($editable)<button type="button" class="aw-button aw-button-gold" @click="openModal('request')" @disabled(empty($audit->items)) :disabled="groupOpen && !itemGroups.includes(group)">＋ Request Evidence</button>@endif</div>
    @if((int) auth()->user()->roleId === 2 && in_array($audit->status, ['draft','ready','returned']))
    <dialog id="workspace-request-dialog" class="aw-dialog aw-request-dialog" aria-labelledby="aw-request-title" @cancel.prevent.stop="closeModal($event)" @keydown.escape.prevent.stop="closeModal($event)">
        <header class="aw-request-header"><div><i data-lucide="file-text" aria-hidden="true"></i><h3 id="aw-request-title">Request Evidence</h3></div><button type="button" class="aw-request-close" aria-label="Close evidence request form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <form method="POST" action="/audits/{{ $audit->getKey() }}/requests" class="aw-form aw-request-form" x-data="{ requestItem: @js(old('itemId', $items[0]['id'] ?? '')), recipient: @js(old('auditeeId', '')), description: @js(old('description', '')) }" x-effect="if (recipient && !requestRecipientAllowed(requestItem, recipient)) recipient = ''">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="workspaceAction" value="request">
            <div class="aw-request-body">
                <div class="aw-request-context">
                    <div><span>Audit</span><strong>{{ $audit->auditCode }}</strong></div>
                    <div><span>Department / Office</span><strong>{{ $audit->departmentName }}</strong></div>
                    <div><span>Reference Document / DPM</span><strong x-text="groups[(requestItem && [...($el.closest('form').querySelector('[name=itemId]')?.options || [])].find(option => option.value === requestItem)?.dataset.group) || group]?.code || 'Unassigned'"></strong><small x-text="groups[(requestItem && [...($el.closest('form').querySelector('[name=itemId]')?.options || [])].find(option => option.value === requestItem)?.dataset.group) || group]?.title || 'Not recorded'"></small></div>
                </div>
                <label class="aw-request-description"><span>Requested Evidence <b aria-hidden="true">*</b></span><textarea name="description" x-model="description" required maxlength="2000" placeholder="Describe the specific evidence or record to be provided, including any instructions.">{{ old('description') }}</textarea><small class="aw-request-count" x-text="description.length + ' / 2000'"></small></label>
                <div class="aw-request-fields">
                    <label><span>Related check item <b aria-hidden="true">*</b></span><select name="itemId" x-ref="requestItems" x-model="requestItem" required autofocus>@foreach($audit->items ?? [] as $itemIndex=>$item)<option data-group="{{ $itemGroups[$itemIndex] ?? 'legacy' }}" data-auditee="{{ $item['auditeeId'] ?? '' }}" :disabled="groupOpen && group !== $el.dataset.group" x-show="!groupOpen || group === $el.dataset.group" value="{{ $item['id'] }}" @selected(old('itemId') === $item['id'])>{{ $item['question'] }}</option>@endforeach</select></label>
                    <label><span>Request To <b aria-hidden="true">*</b></span><select name="auditeeId" x-model="recipient" required><option value="">Select auditee</option>@foreach($auditees as $person)<option :disabled="!requestRecipientAllowed(requestItem, @js((string) $person->getKey()))" value="{{ $person->getKey() }}" @selected(old('workspaceAction') === 'request' && old('auditeeId') === (string) $person->getKey())>{{ $person->fullName }}</option>@endforeach</select></label>
                    <label class="aw-request-standard"><span>Reference standard <b aria-hidden="true">*</b></span><select name="referenceStandard" required>@foreach(['ISO9001-9.2','ARTA-3days','ARTA-7days','ARTA-20days'] as $standard)<option @selected(old('referenceStandard') === $standard)>{{ $standard }}</option>@endforeach</select></label>
                </div>
                <label class="aw-request-upload"><input type="checkbox" name="allowUpload" value="1" @checked(old('allowUpload'))><span>Authorize file copying for this request, only if document-control rules permit.</span></label>
            </div>
            <footer class="aw-request-footer"><button type="button" class="aw-button" @click="closeModal($event)">Cancel</button><button type="submit" class="aw-button aw-button-gold"><i data-lucide="send" aria-hidden="true"></i>Send Request</button></footer>
        </form>
    </dialog>
    @endif
    @php
        $requestRows = collect($audit->evidenceRequests ?? [])->map(function ($entry) use ($items,$groups) {
            $linked = collect($items)->firstWhere('id', $entry['itemId'] ?? null);
            return array_replace($entry, ['displayGroup' => !empty($linked['checklistId']) && $groups->contains('id',$linked['checklistId']) ? $linked['checklistId'] : 'legacy']);
        });
        $requestScopes = collect(['all'])->merge($groups->pluck('id'))->unique();
    @endphp
    @foreach($requestScopes as $scopeId)
        @php($scoped = $scopeId === 'all' ? $requestRows : $requestRows->where('displayGroup',$scopeId))
        <div class="aw-dpm-counts" x-show="@if($scopeId === 'all') !groupOpen @else groupOpen && group === @js($scopeId) @endif">
            <div class="aw-dpm-metric aw-badge-pending"><span>Total Requests</span><strong>{{ $scoped->count() }}</strong></div>
            <div class="aw-dpm-metric aw-badge-O"><span>Pending Response</span><strong>{{ $scoped->whereIn('status',['requested','needs_information'])->count() }}</strong></div>
            <div class="aw-dpm-metric aw-badge-pending"><span>For Review</span><strong>{{ $scoped->where('status','response_submitted')->count() }}</strong></div>
            <div class="aw-dpm-metric aw-badge-C"><span>Reviewed</span><strong>{{ $scoped->where('status','reviewed')->count() }}</strong></div>
        </div>
    @endforeach
    <div class="aw-data-table aw-request-table"><table><thead><tr><th>Requested Evidence</th><th>Requested From</th><th>Due Date</th><th>Status</th><th>Action</th></tr></thead><tbody>
    @foreach($requestRows as $entry)
        @php($relatedIndex = collect($items)->search(fn ($item) => ($item['id'] ?? '') === ($entry['itemId'] ?? null)))
        <tr x-show="!groupOpen || group === @js($entry['displayGroup'])"><td><strong>{{ $entry['title'] ?? $entry['description'] }}</strong>@if($relatedIndex !== false)<small class="aw-cell-sub">{{ $items[$relatedIndex]['question'] }}</small>@endif</td><td>{{ $name($entry['auditeeId']) }}</td><td>{{ !empty($entry['dueDate']) ? $date($entry['dueDate']) : 'Not specified' }}</td><td><span class="aw-badge aw-request-status-{{ $entry['status'] }}">{{ \App\Support\EvidenceRequestStatus::label($entry['status'], $audit->status) }}</span></td><td><button type="button" class="aw-button {{ $entry['status'] === 'response_submitted' && $editable ? 'aw-button-gold' : '' }}" @click="openRequestDetail(@js($entry['id']))">{{ $entry['status'] === 'response_submitted' && $editable ? 'Review' : 'View' }}</button></td></tr>
    @endforeach
    @foreach($requestScopes as $scopeId)
        @if(($scopeId === 'all' ? $requestRows : $requestRows->where('displayGroup',$scopeId))->isEmpty())
        <tr x-show="@if($scopeId === 'all') !groupOpen @else groupOpen && group === @js($scopeId) @endif"><td colspan="5" class="aw-empty-cell">No evidence requests recorded.</td></tr>
        @endif
    @endforeach
    </tbody></table></div>
    @foreach($requestRows as $entry)
    @php($relatedIndex = collect($items)->search(fn ($item) => ($item['id'] ?? '') === ($entry['itemId'] ?? null)))
    <article class="workflow-request" x-show="requestDetail === @js($entry['id']) && (!groupOpen || group === @js($entry['displayGroup']))" x-cloak id="evidence-request-{{ $entry['id'] }}"><div class="aw-row"><div><small>Evidence Request Details</small><h4>{{ $entry['title'] ?? $entry['description'] }}</h4></div><button type="button" class="aw-button" @click="requestDetail = ''">Back to list</button></div><div class="aw-dpm-context aw-inline-context"><div><small>Requested From</small><strong>{{ $name($entry['auditeeId']) }}</strong></div><div><small>Reference Document / DPM</small><strong>{{ $groupMeta[$entry['displayGroup']]['code'] ?? 'Unassigned' }}</strong></div><div><small>Status</small><strong>{{ \App\Support\EvidenceRequestStatus::label($entry['status'], $audit->status) }}</strong></div><div><small>Requested On</small><strong>{{ $date($entry['createdAt'] ?? null) }}</strong></div></div>
        @if($relatedIndex !== false)<button type="button" class="aw-button" @click="go('checklist', {{ $relatedIndex }})">Check item: {{ $items[$relatedIndex]['question'] }} →</button>@endif
        <p class="aw-preserve">{{ $entry['description'] }}</p><p class="aw-muted">{{ count($entry['responses'] ?? []) ? count($entry['responses']).' response(s) received' : 'Awaiting response' }}</p>
        @if((int) auth()->user()->roleId === 2 && $audit->status === 'accepted' && empty($entry['published']))
        <form method="POST" action="/audits/{{ $audit->getKey() }}/requests/{{ $entry['id'] }}/publish" class="workflow-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="workspaceAction" value="request_publish"><input type="hidden" name="requestId" value="{{ $entry['id'] }}"><label>Permitted result summary for this auditee<textarea name="publicSummary" required maxlength="3000">{{ old('requestId') === $entry['id'] ? old('publicSummary') : '' }}</textarea></label><p>The saved N/C/O result is shared. Internal remarks and interviews stay private; the accepted checklist is unchanged.</p><button class="auditor-gold-button">Share accepted result</button></form>
        @endif
        @foreach($entry['responses'] ?? [] as $response)<div class="workflow-response"><p>{{ ucwords(str_replace('-', ' ', $response['method'])) }} · {{ $response['reference'] ?? '' }} · {{ $date($response['at'] ?? null) }}</p><p>{{ $response['notes'] }}</p>@if(isset($response['availability']))<p>Reported availability: {{ $response['availability'] }} — not a verification.</p>@endif @if(!empty($response['archiveId']) && ($attachment = $attachments->get((string) $response['archiveId']))) @if($attachment['canDownload'])<a href="/api/v1/documents/{{ $attachment['id'] }}/download" data-evidence-preview data-file-name="{{ $attachment['name'] }}" aria-haspopup="dialog" aria-label="Preview {{ $attachment['name'] }}">Preview file</a>@else<small>File download restricted</small>@endif @endif @if(isset($response['review']))<p>Feedback: {{ $response['review']['feedback'] }}</p>@endif</div>@endforeach
        @if((int) auth()->user()->roleId === 2 && $entry['status'] === 'response_submitted' && in_array($audit->status,['draft','ready','returned']))
        <form method="POST" action="/audits/{{ $audit->getKey() }}/requests/{{ $entry['id'] }}/review" class="workflow-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="workspaceAction" value="request_review"><input type="hidden" name="requestId" value="{{ $entry['id'] }}">
            <label>Permitted feedback / factual review notes<textarea name="feedback" required maxlength="3000" placeholder="Record the evidence reviewed and the verification outcome.">{{ old('requestId') === $entry['id'] ? old('feedback') : '' }}</textarea></label>
            <label>Physical-original signature outcome (only for physical evidence)<select name="signature"><option value="not-verified" @selected(old('requestId') === $entry['id'] && old('signature') === 'not-verified')>Not yet verified</option><option value="verified" @selected(old('requestId') === $entry['id'] && old('signature') === 'verified')>Verified</option><option value="missing-incomplete" @selected(old('requestId') === $entry['id'] && old('signature') === 'missing-incomplete')>Missing / incomplete</option><option value="not-required" @selected(old('requestId') === $entry['id'] && old('signature') === 'not-required')>Not required</option></select></label>
            <div class="workflow-actions"><button name="decision" value="reviewed" class="auditor-gold-button">Record review and link to item</button><button name="decision" value="needs_information" class="workflow-secondary">Request more information</button></div>
        </form>
        @endif
    </article>
    @endforeach
</section>
