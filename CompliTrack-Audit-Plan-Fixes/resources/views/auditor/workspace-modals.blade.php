@if($preparing)
@if($canCreateChecklist)
<dialog id="workspace-group-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" @cancel.prevent="closeModal($event)" aria-labelledby="group-heading">
    <header class="aw-request-header"><div><i data-lucide="clipboard-list" aria-hidden="true"></i><h3 id="group-heading">Create DPM Checklist</h3></div><button type="button" class="aw-request-close" aria-label="Close create DPM checklist" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button></header>
    <form method="POST" class="aw-form aw-request-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="action" value="create_checklist">
        <div class="aw-request-body aw-create-body">
            <div class="aw-create-context"><span>Department / Office</span><strong>{{ $audit->departmentName }}</strong></div>
            <p class="aw-create-help">Enter only permitted document references.</p>
            <label><span>Document / DPM code <b aria-hidden="true">*</b></span><input name="documentCode" placeholder="Enter the document or DPM code" required maxlength="160" value="{{ old('documentCode') }}" autofocus></label>
            <label><span>Document title <b aria-hidden="true">*</b></span><input name="documentTitle" placeholder="Enter the reference document title" required maxlength="500" value="{{ old('documentTitle') }}"></label>
            <fieldset x-data="{ auditeeSearch: '', auditeeNames: @js($auditees->pluck('fullName')->values()->all()), matches(name) { return (name || '').toLocaleLowerCase().includes(this.auditeeSearch.trim().toLocaleLowerCase()) } }">
                <legend>Auditee(s) <b aria-hidden="true">*</b></legend>
                <label class="aw-auditee-search"><span class="sr-only">Search auditees</span><input type="search" x-model="auditeeSearch" placeholder="Search auditees by name" aria-controls="aw-auditee-list" aria-describedby="aw-auditee-search-status" autocomplete="off"></label>
                <p id="aw-auditee-search-status" class="aw-create-help aw-auditee-status" aria-live="polite" x-cloak x-text="auditeeNames.filter(name => matches(name)).length + ' available' "></p>
                <div id="aw-auditee-list" class="aw-create-auditees" role="group" aria-label="Available auditees" tabindex="0">
                    @forelse($auditees as $person)<label class="aw-choice" data-auditee-name="{{ $person->fullName }}" x-show="matches($el.dataset.auditeeName)"><input type="checkbox" name="auditeeIds[]" value="{{ $person->getKey() }}" @checked(in_array((string)$person->getKey(), old('auditeeIds', [])))><span>{{ $person->fullName }}</span></label>@empty<p class="aw-create-help">No active auditees are available for this department or office.</p>@endforelse
                    <p class="aw-create-help" x-cloak x-show="auditeeNames.length && !auditeeNames.some(name => matches(name))">No matching auditees.</p>
                </div>
            </fieldset>
        </div>
        <footer class="aw-request-footer"><button type="button" class="aw-button" @click="closeModal($event)">Cancel</button><button type="submit" class="aw-button aw-button-gold">Create Checklist</button></footer>
    </form>
</dialog>
@endif
<dialog id="workspace-question-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" aria-labelledby="aw-question-title" @cancel.prevent="closeModal($event)" @keydown.escape.prevent.stop="closeModal($event)">
    <header class="aw-request-header"><div><i data-lucide="clipboard-list" aria-hidden="true"></i><h3 id="aw-question-title" x-text="editing < 0 ? 'Add Checklist Item' : 'Edit Checklist Item'"></h3></div><button type="button" class="aw-request-close" aria-label="Close checklist item form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button></header>
    <form method="POST" class="aw-form aw-request-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="action" :value="editing < 0 ? 'add' : 'edit'"><input type="hidden" name="item" :value="editing"><input type="hidden" name="checklistId" :value="group">
        <div class="aw-request-body">
            <label x-show="editing < 0"><span>Responsible auditee <b aria-hidden="true">*</b></span><select name="auditeeId" x-model="questionAuditee" :required="editing < 0" :disabled="editing >= 0"><option value="">Select auditee</option><template x-for="person in auditees" :key="person.id"><option :value="person.id" x-text="person.name"></option></template></select></label>
            <label><span>Check item / question <b aria-hidden="true">*</b></span><textarea name="question" placeholder="Enter the requirement or question to verify" required maxlength="2000" x-model="question" autofocus></textarea></label>
            <label><span>Applicable criterion reference</span><input name="reference" placeholder="Enter the applicable clause or criterion" maxlength="500" x-model="reference"></label>
        </div>
        <footer class="aw-request-footer"><button type="button" class="aw-button" @click="closeModal($event)">Cancel</button><button type="submit" class="aw-button aw-button-gold">Save checklist item</button></footer>
    </form>
</dialog>
@endif
@if($editable)
<dialog id="workspace-evidence-dialog" class="aw-dialog aw-request-dialog aw-create-dialog" aria-labelledby="aw-evidence-title" @cancel.prevent="closeModal($event)" @keydown.escape.prevent.stop="closeModal($event)">
    <header class="aw-request-header"><div><i data-lucide="clipboard-check" aria-hidden="true"></i><h3 id="aw-evidence-title">Add Evidence Review</h3></div><button type="button" class="aw-request-close" aria-label="Close evidence review form" @click="closeModal($event)"><i data-lucide="x" aria-hidden="true"></i></button></header>
    <form method="POST" class="aw-form aw-request-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="action" value="evidence"><input type="hidden" name="item" :value="evidenceTarget">
        <div class="aw-request-body">
            <div class="aw-create-context"><span>Linked to check item</span><strong x-text="evidenceTarget + 1"></strong></div>
            <p class="aw-create-help">Record only permitted facts; omit restricted titles and identifiers. No copy or upload is required.</p>
            <label><span>Evidence method</span><select name="method" x-model="method" autofocus><option value="digital">Digital</option><option value="physical-original">Physical original</option><option value="restricted">Restricted / controlled</option><option value="interview-process">Interview / observed process</option></select></label>
            <label><span>Permitted document reference (optional)</span><input name="reference" maxlength="500" value="{{ old('action') === 'evidence' ? old('reference') : '' }}"></label>
            <label><span>Verification summary <b aria-hidden="true">*</b></span><textarea name="notes" placeholder="Record what was reviewed, how it was verified, and the factual outcome." required maxlength="5000">{{ old('action') === 'evidence' ? old('notes') : '' }}</textarea></label>
            <label x-show="method === 'physical-original'"><span>Physical signature verification</span><select name="signature"><option value="not-required">Not required</option><option value="verified" @selected(old('signature') === 'verified')>Verified</option><option value="missing-incomplete" @selected(old('signature') === 'missing-incomplete')>Missing / incomplete</option><option value="not-verified" @selected(old('signature') === 'not-verified')>Not yet verified</option></select></label>
        </div>
        <footer class="aw-request-footer"><button type="button" class="aw-button" @click="closeModal($event)">Cancel</button><button type="submit" class="aw-button aw-button-gold">Record evidence review</button></footer>
    </form>
</dialog>
<dialog id="workspace-interview-dialog" class="aw-dialog" aria-labelledby="aw-interview-title" @cancel.prevent="closeModal($event)">
    <div class="aw-dialog-heading"><h3 id="aw-interview-title">Add Interview</h3><button type="button" class="aw-button" aria-label="Close interview form" @click="closeModal($event)">✕</button></div>
    <form method="POST" class="aw-form">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="action" value="interview">
        <label>Auditee<select name="auditeeId" required autofocus><option value="">Select departmental auditee</option>@foreach($auditees as $person)<option value="{{ $person->getKey() }}" @selected(old('action') === 'interview' && old('auditeeId') === (string) $person->getKey())>{{ $person->fullName }}</option>@endforeach</select></label>
        @foreach(['process' => 'Process / area', 'topics' => 'Questions / topics', 'responses' => 'Auditee responses', 'notes' => 'Factual notes (optional)'] as $field => $label)<label>{{ $label }}<textarea name="{{ $field }}" @required($field !== 'notes') maxlength="{{ $field === 'process' ? 500 : ($field === 'topics' ? 3000 : 5000) }}">{{ old('action') === 'interview' ? old($field) : '' }}</textarea></label>@endforeach
        <div class="aw-actions"><button type="button" class="aw-button" @click="closeModal($event)">Cancel</button><button class="aw-button aw-button-primary">Save interview</button></div>
    </form>
</dialog>
@endif
