<section class="plan-attachment" aria-labelledby="plan-attachment-heading"
    @dragover.prevent @drop.prevent="if (!uploading && !saving) selectAttachment($event.dataTransfer.files[0])">
    <h3 id="plan-attachment-heading">Please attach a certified true copy of the Audit Plan.</h3>
    <p class="plan-note">Required before submission. You may save an incomplete draft. Institutional timing and certification procedure remain unconfirmed; an upload is recorded as unverified.</p>
    <p class="plan-note" x-text="attachmentHint"></p>
    <p class="plan-note">Choose the campus and covered units first. Uploading saves your current draft.</p>
    <label class="plan-upload-label">Browse files or drag and drop
        <input type="file" x-ref="attachmentFile" :accept="attachmentAccept" :disabled="uploading || saving"
            @change="selectAttachment($el.files[0]); $el.value = ''">
    </label>
    <div x-show="uploading" role="status"><span x-text="uploadProgress < 100 ? 'Uploading... ' + uploadProgress + '%' : 'Upload received. Saving securely...'"></span>
        <progress max="100" :value="uploadProgress" aria-label="Attachment upload progress"></progress>
    </div>
    <button type="button" class="plan-secondary" x-show="uploadError && uploadFile" :disabled="uploading" @click="uploadAttachment()">Retry upload</button>
    <template x-if="attachment"><div class="plan-uploaded-file">
        <strong x-text="attachment.filename"></strong><span>Verification: unverified</span>
        <small x-text="'Revision ' + attachment.revisionNumber + ' - ' + attachment.revisionId"></small>
        <div class="plan-actions"><a class="plan-secondary" x-show="attachment.previewUrl" :href="attachment.previewUrl" target="_blank" rel="noopener">Preview</a>
            <button type="button" class="plan-secondary" :disabled="uploading || saving" @click="$refs.attachmentFile.click()">Replace</button>
            <button type="button" class="plan-secondary" :disabled="uploading || saving" @click="removeAttachment()">Remove</button></div>
    </div></template>
    <p class="plan-note" x-show="!attachment">No supporting copy attached. The attachment requirement is not yet satisfied.</p>
</section>
