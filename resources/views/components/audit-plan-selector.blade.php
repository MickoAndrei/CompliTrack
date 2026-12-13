@props(['label', 'options', 'value', 'onChange', 'multiple' => false, 'required' => false, 'clearable' => false, 'field' => '', 'hint' => '', 'placeholder' => 'Search available options…'])
<div class="plan-selector" data-plan-selector="{{ $field }}"
    x-data="auditPlanSelector({multiple: @js($multiple), required: @js($required), clearable: @js($clearable), label: @js($label)})"
    x-id="['plan-selector-field', 'plan-selector-list', 'plan-selector-hint']"
    x-effect="sync({{ $options }}, {{ $value }})"
    @plan-selection-change.stop="{{ $onChange }}"
    @click.outside="dismiss()"
    @focusout="if (!$el.contains($event.relatedTarget)) dismiss()"
    @keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); dismiss(); }">
    <label :for="$id('plan-selector-field')" class="plan-selector-label">
        <span>{{ $label }} @if($required)<span class="plan-required">*</span>@endif</span>
    </label>
    <div class="plan-selector-control" :class="{'is-clearable': clearable}">
        <input type="search" x-ref="input" :id="$id('plan-selector-field')" x-model="query"
            placeholder="{{ $placeholder }}" autocomplete="off" role="combobox" aria-autocomplete="list" aria-haspopup="listbox"
            data-plan-field="{{ $field }}" :aria-required="required" :required="required && !ids.length"
            @if($hint) :aria-describedby="$id('plan-selector-hint')" @endif
            :aria-expanded="open" :aria-controls="$id('plan-selector-list')"
            :aria-activedescendant="open && matches[index] ? optionId(matches[index].id) : null"
            @focus="reveal()" @click="if (!open) reveal()" @input="term = query; index = -1; open = true"
            @keydown.tab="dismiss()"
            @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
            @keydown.enter.prevent="if (open && matches[index]) choose(matches[index].id)">
        @if($clearable)
            <button type="button" class="plan-selector-clear" x-show="ids.length" @click="clear()"
                :aria-label="'Clear ' + label">×</button>
        @endif
    </div>
    @if($hint)
        <p class="plan-note plan-selector-hint" :id="$id('plan-selector-hint')">{{ $hint }}</p>
    @endif
    <div class="plan-selector-chips" x-show="multiple && ids.length" aria-label="Selected options">
        <template x-for="id in ids" :key="id">
            <span class="plan-selector-chip"><span x-text="selectedName(id)"></span>
                <button type="button" @click="remove(id)" :aria-label="'Remove ' + selectedName(id)">×</button>
            </span>
        </template>
    </div>
    <p class="plan-field-error" x-show="unavailable" x-cloak>Some saved selections are unavailable. Remove or replace them before saving.</p>
    <div class="plan-selector-results" x-ref="results" popover="manual" hidden>
        <div :id="$id('plan-selector-list')" role="listbox" :aria-label="label" :aria-multiselectable="multiple">
            <template x-for="(option, optionIndex) in matches" :key="option.id">
                <button type="button" role="option" tabindex="-1" class="plan-selector-option"
                    :id="optionId(option.id)" :data-option-index="optionIndex" :aria-selected="ids.includes(option.id)"
                    :class="{'is-active': index === optionIndex}" @mousedown.prevent @pointermove="index = optionIndex" @click="choose(option.id)">
                    <span><span x-text="option.name"></span><small x-show="option.detail" x-text="option.detail"></small></span>
                    <span aria-hidden="true" x-show="ids.includes(option.id)">✓</span>
                </button>
            </template>
        </div>
        <p role="status" class="plan-selector-empty" x-show="!matches.length"
            x-text="selectorOptions.length ? 'No matching results.' : 'No authorized options are available.'"></p>
    </div>
</div>
