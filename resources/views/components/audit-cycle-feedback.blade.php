<div class="audit-cycle-feedback" x-data role="status" aria-live="polite">
    <div class="audit-cycle-error" x-cloak x-show="$store.auditCycleContext?.error">
        <span x-text="$store.auditCycleContext?.error"></span><button type="button" @click="$store.auditCycleContext?.fetchAuditCycles()">Retry</button>
    </div>
    <p x-cloak x-show="$store.auditCycleContext?.ready && $store.auditCycleContext?.selectedId === 'none'">No audit cycles are assigned to your account yet.</p>
    <p x-cloak x-show="$store.auditCycleContext?.ready && $store.auditCycleContext?.selectedId !== 'none' && !$store.auditCycleContext?.dashboardLoading && $store.auditCycleContext?.empty">No audit records available for the selected cycle.</p>
    <p x-cloak x-show="$store.auditCycleContext?.ready && $store.auditCycleContext?.selected?.readOnly">This historical audit cycle is read-only.</p>
    <div class="audit-cycle-skeleton" x-show="$store.auditCycleContext?.loading" aria-label="Loading audit cycle information"><span></span><span></span><span></span><span></span></div>
</div>
