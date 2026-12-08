@if($preparing)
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
@if($editable)
<dialog id="workspace-evidence-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" aria-labelledby="aw-evidence-title" @cancel.prevent="closeModal($event)">
    <header class="aw-request-header">
        <div><h3 id="aw-evidence-title">Add Evidence Review</h3></div>
        <button type="button" class="aw-request-close" aria-label="Close evidence review form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <form method="POST" class="aw-request-form">
        @csrf
        <input type="hidden" name="version" value="{{ $audit->version }}">
        <input type="hidden" name="action" value="evidence">
        <input type="hidden" name="item" :value="evidenceTarget">
        <div class="aw-request-body">
            <p class="aw-create-help">Linked to check item <strong x-text="evidenceTarget + 1"></strong>. Record only permitted facts and omit restricted titles and identifiers. No copy or upload is required.</p>
            <label>
                Evidence method
                <select name="method" x-model="method" autofocus>
                    <option value="digital">Digital</option>
                    <option value="physical-original">Physical original</option>
                    <option value="restricted">Restricted / controlled</option>
                    <option value="interview-process">Interview / observed process</option>
                </select>
            </label>
            <div x-show="method === 'digital'" class="aw-stack">
                <label>
                    <span>Exact permitted document revision @if(!empty($audit->publicationKey))<b aria-hidden="true">*</b>@endif</span>
                    <select name="documentRevisionId" :disabled="method !== 'digital'" @required(!empty($audit->publicationKey))>
                        <option value="">Select an authorized revision</option>
                        @foreach($evidenceDocuments as $document)
                            <option value="{{ $document['revisionId'] }}" @selected(old('documentRevisionId') === $document['revisionId'])>{{ $document['title'] }} · {{ $document['reference'] ?: 'No reference code' }} · Revision {{ $document['revisionNumber'] ?? 'not recorded' }}</option>
                        @endforeach
                    </select>
                </label>
                @if($evidenceDocuments->isEmpty())
                    <p class="aw-phase">No permitted registered digital revision is available. Use physical-original, restricted-record, interview or process-observation evidence as applicable.</p>
                @endif
            </div>
            <label>
                Permitted document reference (optional)
                <input name="reference" maxlength="500" value="{{ old('action') === 'evidence' ? old('reference') : '' }}">
            </label>
            <label>
                <span>Verification summary <b aria-hidden="true">*</b></span>
                <textarea name="notes" required maxlength="5000">{{ old('action') === 'evidence' ? old('notes') : '' }}</textarea>
            </label>
            <label x-show="method === 'physical-original'">
                Physical signature verification
                <select name="signature">
                    <option value="not-required">Not required</option>
                    <option value="verified" @selected(old('signature') === 'verified')>Verified</option>
                    <option value="missing-incomplete" @selected(old('signature') === 'missing-incomplete')>Missing / incomplete</option>
                    <option value="not-verified" @selected(old('signature') === 'not-verified')>Not yet verified</option>
                </select>
            </label>
        </div>
        <footer class="aw-request-footer">
            <button type="button" class="aw-button" @click="closeModal($event)">Cancel</button>
            <button type="submit" class="aw-button aw-button-gold">Record evidence review</button>
        </footer>
    </form>
</dialog>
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
