<dialog class="qms-dialog qms-upload" x-ref="referenceUploadDialog" aria-labelledby="qms-reference-upload-title"
    @cancel="if (saving) $event.preventDefault()">
    <form x-ref="referenceUploadForm" @submit.prevent="saveReference($el)">
        <header>
            <h2 id="qms-reference-upload-title">Upload DPM or reference standard</h2>
            <button type="button" class="qms-close" aria-label="Close reference upload" :disabled="saving" @click="$el.closest('dialog').close()">×</button>
        </header>
        <div class="qms-dialog-body">
            <p x-page-notice class="qms-alert" role="alert" x-show="referenceError" x-text="referenceError"></p>
            <div class="qms-form-grid">
                <label>Reference type<select name="referenceKind" required><option value="dpm">DPM</option><option value="standard">Reference standard</option></select></label>
                <label>Upload as<select name="registrationMode" x-model="referenceRegistrationMode"><option value="working">Working copy</option><option value="external_approved">Already-approved external copy</option></select></label>
                <label>Owning department / office<select name="unitId" required><option value="">Select a department or office</option><template x-for="unit in tree.folderOptions?.units || []" :key="unit._id"><option :value="unit._id" x-text="unit.name"></option></template></select></label>
                <label>Document code<input name="documentReference" required maxlength="500"></label>
                <label class="qms-full">Document title<input name="title" required maxlength="255"></label>
                <template x-if="referenceRegistrationMode === 'external_approved'">
                    <div class="qms-form-grid qms-full">
                        <label>Source or issuing organization<input name="source" required maxlength="1000"></label>
                        <label>External revision / edition<input name="sourceRevision" required maxlength="255"></label>
                        <label>Approving authority<input name="approvalAuthority" required maxlength="255"></label>
                        <label>Approval reference number<input name="approvalReference" required maxlength="500"></label>
                        <label>Approval date<input name="approvalDate" type="date" required></label>
                        <label>Effective date<input name="effectiveDate" type="date" required></label>
                        <label class="qms-full qms-checkbox"><input name="approvalAttested" type="checkbox" value="1" required>I attest that this exact copy is already approved and currently effective, and that I am authorized to register it.</label>
                    </div>
                </template>
                <label class="qms-full">File<input name="file" type="file" accept=".pdf,.docx,.xlsx,.pptx,.png,.jpg,.jpeg" required><small>PDF, Word, Excel, PowerPoint, PNG, or JPEG, up to 20 MB.</small></label>
                <label class="qms-full qms-checkbox"><input name="copyAuthorized" type="checkbox" value="1" required>I am authorized to upload this copy.</label>
            </div>
        </div>
        <footer>
            <button type="button" class="qms-button" :disabled="saving" @click="$el.closest('dialog').close()">Cancel</button>
            <button type="submit" class="qms-button qms-gold" :disabled="saving" x-text="saving ? 'Uploading…' : 'Upload reference'"></button>
        </footer>
    </form>
</dialog>
