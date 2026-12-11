<section class="plan-attachment" aria-labelledby="plan-attachment-heading"
    @dragover.prevent @drop.prevent="if (!uploading && !saving) selectAttachment($event.dataTransfer.files[0])">
    <h3 id="plan-attachment-heading">Please attach a certified true copy of the Audit Plan.</h3>
    <p class="plan-note">Required for submission. You can save a draft without a file. Uploaded copies are recorded as unverified.</p>
    <p class="plan-note">Choose the campus and covered units first. Uploading saves your current draft.</p>
    <input type="file" hidden x-ref="attachmentFile" :accept="attachmentAccept" :disabled="uploading || saving"
        @change="selectAttachment($el.files[0]); $el.value = ''">
    <div class="plan-upload-zone" x-show="!attachment">
        <span class="plan-upload-icon" aria-hidden="true"><i data-lucide="file-text"></i></span>
        <div>
            <p id="plan-upload-drop-hint">Drag and drop a file here</p>
            <p id="plan-upload-format" class="plan-note" x-text="attachmentHint"></p>
        </div>
        <button type="button" class="plan-secondary" aria-describedby="plan-upload-drop-hint plan-upload-format"
            :disabled="uploading || saving" @click="$refs.attachmentFile.click()">Browse files</button>
    </div>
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
</section>
