<div class="audit-cycle-selector"
    x-data="{
        open: false,
        activeIndex: -1,
        get store() { return $store.auditCycleContext; },
        get options() {
            const list = [];
            if (this.store?.allowAll) {
                list.push({
                    id: 'all',
                    name: 'All Audit Cycles',
                    period: 'Consolidated university-wide view',
                    status: 'all',
                    statusLabel: 'All',
                    readOnly: false,
                    historical: false
                });
            }
            for (const cycle of (this.store?.availableAuditCycles || [])) {
                const status = String(cycle.status || (cycle.historical ? 'closed' : 'active')).toLowerCase();
                list.push({
                    id: cycle.id,
                    name: cycle.name,
                    code: cycle.code || '',
                    period: [cycle.startDate, cycle.endDate].filter(Boolean).join(' – '),
                    status,
                    statusLabel: status.charAt(0).toUpperCase() + status.slice(1),
                    readOnly: Boolean(cycle.readOnly),
                    historical: Boolean(cycle.historical)
                });
            }
            return list;
        },
        get currentOption() {
            const id = this.store?.selectedAuditCycleId;
            return this.options.find(item => item.id === id) || null;
        },
        get currentLabel() {
            if (!this.store?.ready) return this.store?.loading ? 'Loading cycles…' : 'Select audit cycle';
            if (this.currentOption) return this.currentOption.name;
            return 'No assigned audit cycles';
        },
        toggle() {
            if (!this.store?.ready || this.store?.loading || !this.options.length) return;
            this.open = !this.open;
            if (this.open) {
                const current = this.options.findIndex(item => item.id === this.store?.selectedAuditCycleId);
                this.activeIndex = current >= 0 ? current : 0;
                this.$nextTick(() => this.$refs.listbox?.focus());
            }
        },
        close(restoreFocus = true) {
            if (!this.open) return;
            this.open = false;
            this.activeIndex = -1;
            if (restoreFocus) this.$nextTick(() => this.$refs.trigger?.focus());
        },
        choose(id) {
            this.store?.setSelectedAuditCycle(id);
            this.close(true);
        },
        onKeydown(event) {
            if (!this.options.length) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                this.close(true);
                return;
            }
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.activeIndex = (this.activeIndex + 1) % this.options.length;
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.activeIndex = (this.activeIndex - 1 + this.options.length) % this.options.length;
            } else if (event.key === 'Home') {
                event.preventDefault();
                this.activeIndex = 0;
            } else if (event.key === 'End') {
                event.preventDefault();
                this.activeIndex = this.options.length - 1;
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                const option = this.options[this.activeIndex];
                if (option) this.choose(option.id);
            }
        }
    }"
    @click.outside="close(false)"
    @keydown.escape.window="close(true)">
    <label id="audit-cycle-label" class="sr-only">Audit Cycle</label>
    <button type="button"
        x-ref="trigger"
        class="audit-cycle-trigger"
        :class="{ 'is-open': open }"
        @click="toggle()"
        :disabled="!store?.ready || store?.loading || !options.length"
        aria-haspopup="listbox"
        :aria-expanded="open.toString()"
        aria-labelledby="audit-cycle-label audit-cycle-trigger-text"
        aria-controls="audit-cycle-listbox">
        <span class="audit-cycle-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/><path d="M8 18h.01"/><path d="M12 18h.01"/><path d="M16 18h.01"/></svg>
        </span>
        <span id="audit-cycle-trigger-text" class="audit-cycle-trigger-name" x-text="currentLabel"></span>
        <template x-if="currentOption">
            <span class="audit-cycle-status-pill" :class="`is-${currentOption.status}`" x-text="currentOption.statusLabel"></span>
        </template>
        <span class="audit-cycle-chevron" x-cloak x-show="options.length" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
        </span>
    </button>

    <div id="audit-cycle-listbox"
        x-ref="listbox"
        x-cloak
        x-show="open"
        x-transition:enter="audit-cycle-enter"
        x-transition:enter-start="audit-cycle-enter-start"
        x-transition:enter-end="audit-cycle-enter-end"
        x-transition:leave="audit-cycle-leave"
        x-transition:leave-start="audit-cycle-leave-start"
        x-transition:leave-end="audit-cycle-leave-end"
        class="audit-cycle-dropdown"
        role="listbox"
        tabindex="-1"
        aria-labelledby="audit-cycle-label"
        :aria-activedescendant="activeIndex >= 0 && options[activeIndex] ? `audit-cycle-opt-${options[activeIndex].id}` : null"
        @keydown="onKeydown($event)">
        <template x-for="(option, index) in options" :key="option.id">
            <button type="button"
                role="option"
                :id="`audit-cycle-opt-${option.id}`"
                class="audit-cycle-option"
                :class="{ 'is-selected': store?.selectedAuditCycleId === option.id, 'is-active': activeIndex === index }"
                :aria-selected="(store?.selectedAuditCycleId === option.id).toString()"
                @mouseenter="activeIndex = index"
                @click="choose(option.id)">
                <span class="audit-cycle-option-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/></svg>
                </span>
                <span class="audit-cycle-option-copy">
                    <span class="audit-cycle-option-name" x-text="option.name"></span>
                    <span class="audit-cycle-option-period" x-show="option.period" x-text="option.period"></span>
                </span>
                <span class="audit-cycle-status-pill" :class="`is-${option.status}`" x-text="option.statusLabel"></span>
                <span class="audit-cycle-option-check" aria-hidden="true" x-show="store?.selectedAuditCycleId === option.id">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                </span>
            </button>
        </template>
    </div>
</div>
