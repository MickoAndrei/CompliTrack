@props(['label', 'model', 'items', 'required' => 'false', 'disabled' => 'false', 'error' => '', 'after' => '', 'placeholder' => 'Search organizations...', 'emptyMessage' => 'No matching organizations.'])
<div class="um-org-picker" x-data="{ query: '', term: '', open: false, index: 0, results() { const q = this.term.trim().toLocaleLowerCase(); return ({{ $items }}).filter(item => !q || `${item.name} ${item.code || ''}`.toLocaleLowerCase().includes(q)).slice(0, 20); } }" x-effect="if (!open) query = ({{ $items }}).find(item => item._id === ({{ $model }}))?.name || ''" @click.outside="open = false">
    <label><span>{{ $label }}<span class="um-required" x-show="{{ $required }}" aria-hidden="true">&nbsp;*</span></span>
        <span class="um-search-control"><svg class="um-search-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"></circle><path d="m16 16 4 4"></path></svg>
            <input type="search" placeholder="{{ $placeholder }}" x-model="query" :disabled="{{ $disabled }}" :required="{{ $required }}"
                autocomplete="off" role="combobox" :aria-expanded="open" :aria-invalid="!!fieldErrors['{{ $error }}']"
                @focus="open = true; term = query; index = 0" @click="if (!open) { open = true; term = query; index = 0 }"
                @input="$el.setCustomValidity(query ? 'Choose an organization from the results.' : ''); {{ $model }} = ''; {{ $after }}; term = query; index = 0; open = true"
                @keydown.arrow-down.prevent="if (!open) { open = true; term = query; index = 0 } else index = Math.min(index + 1, Math.max(0, results().length - 1))"
                @keydown.arrow-up.prevent="index = Math.max(0, index - 1)"
                @keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); open = false }"
                @keydown.tab="open = false"
                @keydown.enter.prevent="if (open && !userOptionsLoading && results()[index]) { {{ $model }} = results()[index]._id; query = results()[index].name; $el.setCustomValidity(''); open = false; {{ $after }} }">
        </span>
        <span class="um-field-error" x-show="fieldErrors['{{ $error }}']" x-text="fieldErrors['{{ $error }}']?.join(' ')"></span>
    </label>
    <p role="status" x-show="userOptionsLoading">Loading organizations...</p>
    <div class="um-org-results" role="listbox" x-show="open && !userOptionsLoading" x-cloak>
        <template x-for="(item, i) in results()" :key="item._id"><button type="button" role="option" tabindex="-1" :aria-selected="i === index" @mousedown.prevent @click="{{ $model }} = item._id; query = item.name; $el.closest('.um-org-picker').querySelector('input').setCustomValidity(''); open = false; {{ $after }}" x-text="item.name"></button></template>
        <p x-show="!results().length">{{ $emptyMessage }}</p>
    </div>
</div>
