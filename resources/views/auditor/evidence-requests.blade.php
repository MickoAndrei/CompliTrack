<section class="workflow-card" id="evidence-requests">
    <div class="aw-section-heading"><div><h3>Auditee Evidence Requests</h3><p>Requests and auditee responses. Internal checklist and interview notes are not shared.</p></div>
    @if($editable)<button type="button" class="aw-button" @click="openEvidenceRequest()" @disabled(empty($audit->items))>＋ New Evidence Request</button>@endif</div>
    @if((int) auth()->user()->roleId === 2 && in_array($audit->status, ['draft','ready','returned']))
    <dialog id="workspace-request-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" aria-labelledby="aw-request-title" @cancel.prevent="closeModal($event)">
        <header class="aw-request-header">
            <div><h3 id="aw-request-title">New Evidence Request</h3></div>
            <button type="button" class="aw-request-close" aria-label="Close evidence request form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button>
        </header>
        <form method="POST" action="/audits/{{ $audit->getKey() }}/requests" class="aw-request-form">
            @csrf
            <input type="hidden" name="version" value="{{ $audit->version }}">
            <input type="hidden" name="workspaceAction" value="request">
            <input type="hidden" name="referenceStandard" value="ISO9001-9.2">
            <div class="aw-request-body">
                <label>
                    <span>Related check item <b aria-hidden="true">*</b></span>
                    <select name="itemId" required autofocus>
                        @foreach($audit->items ?? [] as $item)
                            <option value="{{ $item['id'] }}" @selected(old('itemId') === $item['id'])>{{ $item['question'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    <span>Auditee <b aria-hidden="true">*</b></span>
                    <select name="auditeeId" required>
                        @foreach($auditees as $person)
                            <option value="{{ $person->getKey() }}" @selected(old('workspaceAction') === 'request' && old('auditeeId') === (string) $person->getKey())>{{ $person->fullName }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Request title (optional)
                    <input name="title" maxlength="200" value="{{ old('title') }}" placeholder="Short evidence request label">
                </label>
                <label>
                    <span>Permitted evidence request <b aria-hidden="true">*</b></span>
                    <textarea name="description" required maxlength="2000">{{ old('description') }}</textarea>
                </label>
                <label>
                    Response due date (optional)
                    <input type="date" name="dueDate" value="{{ old('dueDate') }}">
                </label>
                <p class="aw-create-help">The request inherits the selected check item's applicable criterion and exact pinned reference revisions. No filename or folder is used to infer a revision.</p>
                <label class="aw-request-upload">
                    <input type="checkbox" name="allowUpload" value="1" @checked(old('allowUpload'))>
                    <span>Authorize file copying for this request (only if document-control rules permit).</span>
                </label>
            </div>
            <footer class="aw-request-footer">
                <button type="button" class="aw-button" @click="closeModal($event)">Cancel</button>
                <button type="submit" class="aw-button aw-button-gold">Send evidence request</button>
            </footer>
        </form>
    </dialog>
    @endif
    @forelse($audit->evidenceRequests ?? [] as $entry)
    @php($responses = $entry['responses'] ?? [])
    <article class="workflow-request" id="evidence-request-{{ $entry['id'] }}">
        <header class="aw-row aw-request-card-heading">
            <h4>{{ $entry['description'] }}</h4>
            <span class="aw-badge">{{ \App\Support\EvidenceRequestStatus::label($entry['status'], $audit->status) }}</span>
        </header>
        @php($relatedIndex = collect($items)->search(fn ($item) => ($item['id'] ?? '') === ($entry['itemId'] ?? null)))
        <div class="aw-request-card-meta">
            <p class="aw-muted">Recipient: {{ $name($entry['auditeeId']) }} · {{ $date($entry['createdAt'] ?? null) }}</p>
            @if($relatedIndex !== false)
                <button type="button" class="aw-button" @click="go('checklist', {{ $relatedIndex }})">Check item {{ $relatedIndex + 1 }} · {{ $items[$relatedIndex]['question'] }}</button>
            @endif
        </div>
        <p class="aw-muted aw-request-response-count">{{ count($responses) ? count($responses).' '.\Illuminate\Support\Str::plural('response', count($responses)).' received' : 'Awaiting response' }}</p>
        @if((int) auth()->user()->roleId === 2 && $audit->status === 'accepted' && (($entry['published']['submissionId'] ?? '') !== (string) ($audit->currentSubmissionId ?? '')))
        @php($shareItem = collect($audit->items ?? [])->firstWhere('id', $entry['itemId'] ?? null))
        <form method="POST" action="/audits/{{ $audit->getKey() }}/requests/{{ $entry['id'] }}/publish" class="workflow-form" @if(($shareItem['result'] ?? '') === 'N') data-confirm="Save this accepted nonconformity for CAR Part 1 review?" @endif>@csrf<input type="hidden" name="version" value="{{ $audit->version }}">
            <label>Permitted result summary for this auditee<textarea name="publicSummary" required maxlength="3000"></textarea></label>
            <details><summary>Choose checklist details to share</summary><p>These fields are private by default. Add only details approved for this addressed auditee. Internal remarks, evidence notes, and interviews stay private.</p>
                <label>Checklist item or question (optional)<textarea name="publicQuestion" maxlength="2000" placeholder="Enter the wording approved for this auditee."></textarea></label>
                <label>Criterion (optional)<textarea name="publicCriterion" maxlength="1000" placeholder="Enter the criterion approved for this auditee."></textarea></label>
                @if(($shareItem['result'] ?? '') === 'N')<label>Finding description (optional)<textarea name="publicFinding" maxlength="5000" placeholder="Enter the finding details approved for this auditee."></textarea></label>@endif
            </details>
            <p>The accepted N/C/O result will be shared with the addressed auditee. Sharing details here does not alter the accepted checklist.</p>@if(($shareItem['result'] ?? '') === 'N')<p>A new CAR for this finding awaits ATL approval before release.</p>@endif<button class="auditor-gold-button">Share accepted result</button></form>
        @endif
        @foreach($responses as $response)
            <div class="workflow-response">
                <p class="aw-request-response-meta"><strong>{{ ucwords(str_replace('-', ' ', $response['method'])) }}</strong>@if(filled($response['reference'] ?? null)) <span>{{ $response['reference'] }}</span>@endif <span class="aw-muted">{{ $date($response['at'] ?? null) }}</span></p>
                <p class="aw-preserve">{{ $response['notes'] }}</p>
                @if(isset($response['availability']))<p>Reported availability: {{ $response['availability'] }} — not a verification.</p>@endif
                @if(!empty($response['archiveId']) && ($attachment = $attachments->get((string) $response['archiveId'])))
                    @if($attachment['canDownload'])<a href="/api/v1/documents/{{ $attachment['id'] }}/download" data-evidence-preview data-file-name="{{ $attachment['name'] }}" aria-haspopup="dialog" aria-label="Preview {{ $attachment['name'] }}">Preview file</a>@else<small>File download restricted</small>@endif
                @endif
                @if(isset($response['review']))<p>Feedback: {{ $response['review']['feedback'] }}</p>@endif
            </div>
        @endforeach
        @if((int) auth()->user()->roleId === 2 && $entry['status'] === 'response_submitted' && in_array($audit->status,['draft','ready','returned']))
        <form method="POST" action="/audits/{{ $audit->getKey() }}/requests/{{ $entry['id'] }}/review" class="workflow-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}">
            <label>Permitted feedback / factual review notes<textarea name="feedback" required maxlength="3000"></textarea></label>
            <label>Physical-original signature outcome (only for physical evidence)<select name="signature"><option value="not-verified">Not yet verified</option><option value="verified">Verified</option><option value="missing-incomplete">Missing / incomplete</option><option value="not-required">Not required</option></select></label>
            <div class="workflow-actions"><button name="decision" value="reviewed" class="auditor-gold-button">Record review and link to item</button><button name="decision" value="needs_information" class="workflow-secondary">Request more information</button></div>
        </form>
        @endif
    </article>
    @empty
    <div class="aw-panel-empty">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
        <h4>No evidence requests yet</h4>
        <p>{{ $editable ? (empty($audit->items) ? 'Add a checklist item before requesting evidence.' : 'Create a request to ask an auditee for evidence.') : 'Evidence requests will appear here when available.' }}</p>
    </div>
    @endforelse
</section>
