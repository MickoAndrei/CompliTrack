@if($editable)
<dialog id="workspace-question-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" aria-labelledby="aw-question-title" @cancel.prevent="closeModal($event)">
    <header class="aw-request-header">
        <div><h3 id="aw-question-title" x-text="editing < 0 ? 'Add Checklist Item' : 'Edit Checklist Item'">Add Checklist Item</h3></div>
        <button type="button" class="aw-request-close" aria-label="Close checklist item form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <form method="POST" class="aw-request-form">
        @csrf
        <input type="hidden" name="version" value="{{ $audit->version }}">
        <input type="hidden" name="action" :value="editing < 0 ? 'add' : 'edit'">
        <input type="hidden" name="item" :value="editing">
        <div class="aw-request-body aw-create-body">
            <label><span>Check item / question <b aria-hidden="true">*</b></span><textarea name="question" required maxlength="2000" x-model="question" autofocus></textarea></label>
            <label>Applicable criterion<textarea name="criteria" maxlength="1000" x-model="criteria" placeholder="Clause, procedure step, or other applicable requirement"></textarea></label>
            <label>Expected objective evidence<textarea name="expectedEvidence" maxlength="3000" x-model="expectedEvidence" placeholder="Records, logs, reports, forms, systems, observations, or physical originals to sample"></textarea></label>
            <fieldset>
                <legend>Exact pinned reference revisions @if(count($referenceRevisions))<b aria-hidden="true">*</b>@endif</legend>
                <div class="aw-reference-options">
                    @if(count($referenceRevisions))
                        <p class="aw-create-help">Select the exact authorized revision used to prepare this item. Preparation does not establish an N/C/O result.</p>
                    @endif
                    @forelse($referenceRevisions as $revision)
                        <label class="aw-choice">
                            <input type="checkbox" name="referenceRevisionIds[]" value="{{ $revision['revisionId'] ?? '' }}" x-model="referenceRevisionIds">
                            <strong>{{ $revision['reference'] ?? $revision['title'] ?? 'Authorized reference' }}</strong>
                            <small>Revision {{ $revision['revisionNumber'] ?? 'not recorded' }} · {{ $revision['revisionId'] ?? 'identity unavailable' }}</small>
                        </label>
                    @empty
                        <p class="aw-create-help">This legacy assignment has no exact pinned revision. Its reference identity remains unresolved and is not inferred from a filename or folder.</p>
                    @endforelse
                </div>
            </fieldset>
        </div>
        <footer class="aw-request-footer">
            <button type="button" class="aw-button" @click="closeModal($event)">Cancel</button>
            <button type="submit" class="aw-button aw-button-gold">Save checklist item</button>
        </footer>
    </form>
</dialog>
@endif
<dialog id="workspace-evidence-dialog" class="aw-dialog aw-evidence-dialog" aria-labelledby="aw-evidence-title" @cancel.prevent="closeModal($event)">
    <header class="aw-request-header">
        <div class="aw-evidence-heading"><h3 id="aw-evidence-title">Auditee Evidence</h3><p class="aw-eyebrow">Checklist item <span x-text="evidenceItem?.number || evidenceTarget + 1"></span></p><p class="aw-evidence-question" x-text="evidenceItem?.title || ''"></p></div>
        <button type="button" class="aw-request-close" aria-label="Close auditee evidence viewer" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <div class="aw-evidence-body">
        <p class="aw-phase" x-show="evidenceLoaded && evidencePendingCount > 0" x-text="evidencePendingCount + ' uploaded file(s) still need review.'"></p>
        <p class="aw-evidence-error" x-show="evidenceLoaded && evidenceUnavailableCount > 0" x-text="evidenceUnavailableCount + ' linked file record(s) are unavailable or inaccessible and were not marked reviewed.'" role="status"></p>
        <p class="aw-evidence-message" x-show="evidenceLoading" role="status">Loading auditee evidence…</p>
        <div class="aw-evidence-error" x-show="evidenceError" role="alert"><span x-text="evidenceError"></span> <button type="button" class="aw-button" @click="loadEvidence()">Retry</button></div>
        <section class="aw-evidence-responses" x-show="evidenceResponses.length > 0" aria-label="Auditee responses">
            <h4>Auditee responses</h4>
            <template x-for="(response, index) in evidenceResponses" :key="index">
                <article class="aw-card aw-evidence-response">
                    <div class="aw-evidence-file-heading"><h4 x-text="response.requestTitle"></h4><span class="aw-badge" x-text="response.method"></span></div>
                    <p x-show="response.reference"><strong>Reference</strong> · <span x-text="response.reference"></span></p>
                    <p class="aw-preserve" x-show="response.notes" x-text="response.notes"></p>
                    <small x-show="response.submittedAt" x-text="formatDate(response.submittedAt)"></small>
                </article>
            </template>
        </section>
        <div class="aw-empty aw-evidence-empty" x-show="evidenceLoaded && evidenceFiles.length === 0 && evidenceUnavailableCount === 0">
            <p x-text="evidenceResponses.length ? 'No evidence files have been submitted for this item yet.' : 'No auditee response or evidence file has been submitted for this item yet.'"></p>
            <button type="button" class="aw-button aw-button-primary" @click="goToEvidenceRequests($event)">Go to Evidence Requests</button>
        </div>
        <div class="aw-evidence-files" x-show="evidenceFiles.length > 0">
            <template x-for="file in evidenceFiles" :key="file.id">
                <article class="aw-card aw-evidence-file">
                    <div class="aw-evidence-file-heading"><h4 x-text="file.filename"></h4><span class="aw-badge" :class="file.reviewed ? 'aw-badge-C' : (file.available ? 'aw-badge-pending' : 'aw-badge-N')" x-text="file.status"></span></div>
                    <p><span x-text="file.type"></span> · <span x-text="formatBytes(file.size)"></span></p>
                    <dl class="aw-evidence-metadata">
                        <dt>Uploader</dt><dd x-text="file.uploader"></dd>
                        <dt>Uploaded</dt><dd><time :datetime="file.uploadedAt || ''" x-text="formatDate(file.uploadedAt)"></time></dd>
                        <dt>Checklist item</dt><dd><span x-text="file.itemNumber"></span> · <span x-text="file.itemTitle"></span></dd>
                        <dt>Linked request</dt><dd x-text="file.requestTitle"></dd>
                    </dl>
                    <p class="aw-evidence-action-message" x-show="evidenceActionMessages[file.id]" x-text="evidenceActionMessages[file.id]" role="status"></p>
                    <div class="aw-evidence-actions">
                        <a class="aw-button" x-show="file.previewUrl" :href="file.previewUrl" data-evidence-preview :data-file-name="file.filename" aria-haspopup="dialog" :aria-label="'Preview ' + file.filename">Preview</a>
                        <a class="aw-button" x-show="file.downloadUrl" :href="file.downloadUrl" :aria-label="'Download ' + file.filename">Download</a>
                        @if($editable)
                        <button type="button" class="aw-button aw-button-primary" x-show="file.available && !file.reviewed" :disabled="reviewingAttachment === file.id" @click="markEvidenceReviewed(file)"><span x-text="reviewingAttachment === file.id ? 'Saving…' : 'Mark reviewed'"></span></button>
                        @endif
                    </div>
                </article>
            </template>
        </div>
        <div x-show="evidenceLoaded || evidenceLoading">
            <button type="button" class="aw-button" :disabled="evidenceLoading || reviewingAttachment !== null" @click="loadEvidence()">Refresh evidence</button>
        </div>
    </div>
</dialog>
@if($editable)
<dialog id="workspace-interview-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" aria-labelledby="aw-interview-title" @cancel.prevent="closeModal($event)">
    <header class="aw-request-header">
        <div><h3 id="aw-interview-title">Add Interview</h3></div>
        <button type="button" class="aw-request-close" aria-label="Close interview form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <form method="POST" class="aw-request-form">
        @csrf
        <input type="hidden" name="version" value="{{ $audit->version }}">
        <input type="hidden" name="action" value="interview">
        <div class="aw-request-body">
            <label>
                <span>Auditee <b aria-hidden="true">*</b></span>
                <select name="auditeeId" required autofocus>
                    <option value="">Select departmental auditee</option>
                    @foreach($auditees as $person)
                        <option value="{{ $person->getKey() }}" @selected(old('action') === 'interview' && old('auditeeId') === (string) $person->getKey())>{{ $person->fullName }}</option>
                    @endforeach
                </select>
            </label>
            @foreach(['process' => 'Process / area', 'topics' => 'Questions / topics', 'responses' => 'Auditee responses', 'notes' => 'Factual notes (optional)'] as $field => $label)
                <label>
                    <span>{{ $label }} @if($field !== 'notes')<b aria-hidden="true">*</b>@endif</span>
                    <textarea name="{{ $field }}" @required($field !== 'notes') maxlength="{{ $field === 'process' ? 500 : ($field === 'topics' ? 3000 : 5000) }}">{{ old('action') === 'interview' ? old($field) : '' }}</textarea>
                </label>
            @endforeach
        </div>
        <footer class="aw-request-footer">
            <button type="button" class="aw-button" @click="closeModal($event)">Cancel</button>
            <button type="submit" class="aw-button aw-button-gold">Save interview</button>
        </footer>
    </form>
</dialog>
@endif
