<div x-page-notice="'warning'" class="plan-selection-changes" role="status" x-show="selectionChanges.length" x-cloak>
    <strong>Dependent selections updated</strong>
    <ul><template x-for="(message, changeIndex) in selectionChanges" :key="changeIndex"><li x-text="message"></li></template></ul>
    <p>Session identities, times and descriptive process text are retained. Repair any mapping marked for review before saving.</p>
    <button type="button" class="plan-secondary" @click="selectionChanges = []">Dismiss update notice</button>
</div>
