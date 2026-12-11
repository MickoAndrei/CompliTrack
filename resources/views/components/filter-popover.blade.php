@props(['label' => 'Filters & sort', 'maxWidth' => 520])

<details class="ct-filter-popover" x-data="{
    panelOffset: 0, panelWidth: 0, panelAbove: false, panelMaxHeight: null,
    closePanel(trigger) {
        const disclosure = trigger.closest('.ct-filter-popover');
        disclosure.open = false;
        disclosure.querySelector('summary').focus();
    },
    positionPanel() {
        const anchor = this.$el.getBoundingClientRect();
        const scrollBody = this.$el.closest('.plan-details-body');
        const content = (scrollBody ?? this.$el.closest('dialog[open], #main-content'))?.getBoundingClientRect();
        const left = Math.max(0, content?.left ?? 0) + 8;
        const right = Math.min(window.innerWidth, content?.right ?? window.innerWidth) - 8;
        this.panelWidth = Math.max(0, Math.min(@js($maxWidth), right - left));
        this.panelOffset = Math.max(left, Math.min(anchor.left, right - this.panelWidth)) - anchor.left;
        if (scrollBody) {
            const above = Math.max(0, anchor.top - Math.max(0, content.top) - 8);
            const below = Math.max(0, Math.min(window.innerHeight, content.bottom) - anchor.bottom - 8);
            this.panelAbove = below < this.$refs.panel.scrollHeight + 2 && above > below;
            this.panelMaxHeight = Math.min(600, this.panelAbove ? above : below);
        }
    }
}" @toggle="if ($event.target === $el && $el.open) $nextTick(() => positionPanel())" @resize.window="if ($el.open) positionPanel()" @scroll.window.capture="if ($el.open && $event.target === $el.closest('.plan-details-body')) positionPanel()" @click.outside="$el.open = false" @keydown.escape="if ($el.open) { $event.preventDefault(); $event.stopPropagation(); closePanel($el); }">
    <summary><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M7 12h10M10 17h4"/></svg><span>{{ $label }}</span></summary>
    <div class="ct-filter-popover-panel" x-ref="panel" :style="{
        left: panelOffset + 'px',
        width: panelWidth ? panelWidth + 'px' : null,
        top: panelAbove ? 'auto' : null,
        bottom: panelAbove ? 'calc(100% + 8px)' : null,
        maxHeight: panelMaxHeight === null ? null : panelMaxHeight + 'px',
    }">{{ $slot }}</div>
</details>
