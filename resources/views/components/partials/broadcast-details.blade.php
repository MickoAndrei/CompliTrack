<dl class="broadcast-details">
    @foreach(['who' => ['users', 'Recipients'], 'what' => ['clipboard-list', 'Announcement'], 'when' => ['calendar-days', 'Schedule'], 'where' => ['map-pin', 'Location'], 'how' => ['settings', 'Instructions']] as $key => [$icon, $label])
        <div><dt><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $label }}</dt><dd x-text="({{ $expression }})?.{{ $key }} || '—'"></dd></div>
    @endforeach
</dl>
