@props(['filter' => null])

<form class="dashboard-audit-filter" method="GET" action="{{ url()->current() }}" x-data="{ filter: @js($filter), waiting: true }"
    @dashboard-audit-filter.window="filter = $event.detail; waiting = false">
    <i data-lucide="calendar-days" aria-hidden="true"></i>
    <select name="cycle" aria-label="Internal quality audit" @disabled(!$filter) :disabled="!filter"
        onchange="this.form.requestSubmit()">
        @if($filter)
            @foreach($filter['options'] as $option)
                <option value="{{ $option['value'] }}" @selected($option['value'] === $filter['selected'])>{{ $option['label'] }}</option>
            @endforeach
        @else
            <option x-show="!filter" :disabled="!!filter" x-text="waiting ? 'Loading IQAs…' : 'IQAs unavailable'">Loading IQAs…</option>
            <template x-for="option in filter?.options || []" :key="option.value">
                <option :value="option.value" :selected="option.value === filter.selected" x-text="option.label"></option>
            </template>
        @endif
    </select>
    <i data-lucide="chevron-down" aria-hidden="true"></i>
</form>
