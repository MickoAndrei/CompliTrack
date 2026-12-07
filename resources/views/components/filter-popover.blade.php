@props(['label' => 'Filters & sort', 'maxWidth' => 520])

<details class="ct-filter-popover" x-data="{
    panelOffset: 0, panelWidth: 0,
    positionPanel() {
        const anchor = this.$el.getBoundingClientRect();
        const content = this.$el.closest('#main-content')?.getBoundingClientRect();
        const left = Math.max(0, content?.left ?? 0) + 8;
        const right = Math.min(window.innerWidth, content?.right ?? window.innerWidth) - 8;
        this.panelWidth = Math.max(0, Math.min(@js($maxWidth), right - left));
        this.panelOffset = Math.max(left, Math.min(anchor.left, right - this.panelWidth)) - anchor.left;
    }
}" @toggle="if ($event.target === $el && $el.open) $nextTick(() => positionPanel())" @resize.window="if ($el.open) positionPanel()" @click.outside="$el.open = false" @keydown.escape.stop="$el.open = false; $el.querySelector('summary').focus()">
    <summary><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M7 12h10M10 17h4"/></svg><span>{{ $label }}</span></summary>
    <div class="ct-filter-popover-panel" :style="panelWidth ? `left: ${panelOffset}px; width: ${panelWidth}px` : null">{{ $slot }}</div>
</details>
