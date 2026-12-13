<div class="plan-dates">
    <p id="plan-date-rule" class="plan-note plan-date-rule">New or edited drafts must start tomorrow or later. End date must be on or after start date.</p>
@foreach (['Start' => 'scheduleStart', 'End' => 'scheduleEnd'] as $label => $field)
    @php($short = strtolower($label))
    <div class="plan-date-field">
        <label for="plan-{{ $short }}-text">{{ $label }} date <span class="plan-required">*</span> <small class="plan-date-guide">MM/DD/YYYY</small></label>
        <span class="plan-date-control">
            <input id="plan-{{ $short }}-text" x-ref="{{ $short }}Text" data-plan-field="{{ $field }}"
                type="text" inputmode="numeric" autocomplete="off" spellcheck="false" maxlength="10" placeholder="MM/DD/YYYY"
                aria-describedby="plan-{{ $short }}-help plan-date-rule plan-{{ $short }}-error"
                @beforeinput="editDate('{{ $field }}', $event)" @paste.prevent="pasteDate('{{ $field }}', $event)"
                @input="validateDate('{{ $field }}', $el)" @blur="validateDate('{{ $field }}', $el)"
                @focus="if ($el.value === 'MM/DD/YYYY') $el.setSelectionRange(0,0)"
                @click="if ($el.value === 'MM/DD/YYYY') $el.setSelectionRange(0,0)">
            <span class="plan-calendar"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
                <input type="date" aria-label="Choose {{ $short }} date" :value="draft.{{ $field }}"
                    :min="{{ $short === 'start' ? 'data.earliestStartDate' : 'draft.scheduleStart' }}"
                    @change="calendarDate('{{ $field }}', $el)">
            </span>
        </span>
        <small id="plan-{{ $short }}-help" class="plan-note plan-date-hint">Type month, day, year or use the calendar.</small>
        <small id="plan-{{ $short }}-error" class="plan-field-error" role="alert" x-show="dateErrors.{{ $field }}" x-text="dateErrors.{{ $field }}"></small>
    </div>
@endforeach
</div>
