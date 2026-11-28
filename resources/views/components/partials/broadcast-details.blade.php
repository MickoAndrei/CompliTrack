<dl class="broadcast-details">
    @foreach(['who' => 'users', 'what' => 'clipboard-list', 'when' => 'calendar-days', 'where' => 'map-pin', 'how' => 'settings'] as $key => $icon)
        <div><dt><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ ucfirst($key) }}</dt><dd x-text="({{ $expression }})?.{{ $key }} || '—'"></dd></div>
    @endforeach
</dl>
