@php
    $roleId = (int) auth()->user()->roleId;
    $menus = [
        0 => [
            ['Dashboard', '/super-admin/dashboard', 'layout-dashboard'],
            ['Users', '/super-admin/users', 'users'],
            ['Roles', '/super-admin/roles', 'shield-check'],
            ['Departments', '/super-admin/departments', 'building-2'],
            ['Organization Registry', '/super-admin/organizations', 'network'],
            ['Document Storage', '/super-admin/documents', 'archive'],
            ['Notifications', '/super-admin/notifications', 'bell'],
            ['System Activity Logs', '/super-admin/logs', 'scroll-text'],
            ['Settings', '/super-admin/settings', 'settings-2'],
            ['Help & Standards', '/super-admin/help', 'circle-help'],
        ],
        1 => [
            ['Dashboard', '/admin/dashboard', 'layout-dashboard'],
            ['Audit Assignments', '/audits', 'clipboard-list'],
            ['Audit Reviews', '/audits?view=reviews', 'clipboard-check'],
            ['Corrective Monitoring', '/admin/compliance-records?monitor=1', 'triangle-alert'],
            ['Departments', '/admin/departments', 'building-2'],
            ['Users', '/admin/users', 'users'],
            ['Documents', '/admin/documents', 'archive'],
            ['Reports', '/admin/reports', 'chart-no-axes-combined'],
            ['Notifications', '/admin/notifications', 'bell'],
            ['Help & Standards', '/admin/help', 'circle-help'],
        ],
        2 => [
            ['Dashboard', '/auditor/dashboard', 'layout-dashboard'],
            ['My Assigned Audits', '/audits', 'clipboard-list'],
            ['Documents', '/auditor/documents', 'archive'],
            ['Corrective Actions', '/auditor/corrective-actions', 'kanban'],
            ['Notifications', '/auditor/notifications', 'bell'],
            ['Help & Standards', '/auditor/help', 'circle-help'],
        ],
        3 => [
            ['Dashboard', '/auditee/dashboard', 'layout-dashboard'],
            ['My Audit Results', '/auditee/my-findings', 'clipboard-list'],
            ['Evidence Requests', '/auditee/evidence-requests', 'clipboard-check'],
            ['Documents', '/auditee/documents', 'archive'],
            ['Notifications', '/auditee/notifications', 'bell'],
            ['Help & Standards', '/auditee/help', 'circle-help'],
        ],
    ];
    if ($roleId === 1 || app(\App\Services\AuditPlanPermissions::class)->allows(auth()->user(), false)) {
        array_splice($menus[$roleId], 1, 0, [['Audit Plans', '/audit-plans', 'clipboard-list']]);
    }
    $groups = [
        'audit' => ['Audit Management', 'clipboard-list', ['Audit Plans', 'Audit Assignments', 'Audit Reviews', 'Corrective Monitoring', 'My Assigned Audits', 'My Audit Results', 'Evidence Requests', 'Corrective Actions']],
        'administration' => ['Administration', 'building-2', ['Departments', 'Users', 'Roles', 'System Activity Logs', 'Settings']],
        'resources' => ['Resources', 'folder-open', ['Documents', 'Reports', 'Help & Standards']],
    ];
    $items = collect($menus[$roleId] ?? [])->map(function ($item) use ($roleId) {
        [$label, $href, $icon] = $item;
        $path = ltrim(parse_url($href, PHP_URL_PATH), '/');
        parse_str(parse_url($href, PHP_URL_QUERY) ?? '', $query);
        $active = request()->is($path, $path.'/*') && collect(['view', 'monitor'])->every(fn ($key) => (string) request()->query($key, '') === (string) ($query[$key] ?? ''));
        if ($roleId === 2 && $href === '/audits' && request()->is('auditor/historical-records', 'auditor/checks', 'auditor/checks/*')) $active = true;
        return compact('label', 'href', 'icon', 'active');
    });
@endphp
<aside id="app-sidebar" x-ref="sidebar" :class="{ 'open': sidebarOpen }" class="sidebar app-sidebar" aria-label="Sidebar" :role="isMobile ? 'dialog' : null" :aria-modal="isMobile && sidebarOpen ? 'true' : null" :inert="isMobile && !sidebarOpen" @keydown="trapSidebarFocus($event)">
    <div class="sidebar-primary">
        <div class="sidebar-brand-row">
            <div class="sidebar-header">
                <span class="brand-emblem-svg"><img src="{{ asset('images/complitrack-brand.png') }}" alt="" class="sidebar-brand-logo"></span>
                <template x-if="sidebarCompact">
                    <button type="button" class="sidebar-logo-open" x-ref="sidebarLogo" @click="setSidebarExpanded(true)"
                        aria-label="Open sidebar" title="Open sidebar" aria-controls="app-sidebar" aria-expanded="false"></button>
                </template>
                <template x-if="sidebarExpanded">
                    <span class="super-admin-brand-copy"><span class="brand-title">Compli<span class="track-highlight">Track</span></span><span class="brand-subtitle">CLAVERIA CAMPUS</span></span>
                </template>
            </div>
            <template x-if="sidebarExpanded">
                <button type="button" class="sidebar-header-toggle" x-ref="sidebarToggle" @click="setSidebarExpanded(false)"
                    aria-label="Close sidebar" title="Close sidebar" aria-controls="app-sidebar" aria-expanded="true">
                    <svg class="lucide lucide-panel-left-close" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="m16 15-3-3 3-3"/>
                    </svg>
                </button>
            </template>
        </div>
        <nav class="sidebar-nav" aria-label="Main navigation">
            @foreach($items->where('label', 'Dashboard') as $item)
                <a href="{{ $item['href'] }}" class="nav-link-item {{ $item['active'] ? 'active' : '' }}" aria-label="{{ $item['label'] }}" @if($item['active']) aria-current="page" @endif :title="sidebarCompact ? '{{ $item['label'] }}' : ''"><i data-lucide="{{ $item['icon'] }}" class="nav-icon" aria-hidden="true"></i><span class="nav-label">{{ $item['label'] }}</span></a>
            @endforeach
            @foreach($groups as $key => [$title, $icon, $labels])
                @php($groupItems = $items->filter(fn ($item) => in_array($item['label'], $labels, true)))
                @if($groupItems->isNotEmpty())
                <div class="sidebar-group" @mouseenter="showFlyout('{{ $key }}', $event)" @mouseleave="hideFlyout()" @focusin="showFlyout('{{ $key }}', $event)" @focusout="if (!$el.contains($event.relatedTarget)) flyout = null">
                    <button type="button" class="nav-link-item sidebar-group-toggle {{ $key === 'resources' ? 'sidebar-resources-toggle' : '' }} {{ $groupItems->contains('active', true) ? 'has-active' : '' }}" :class="{ 'is-open': openGroup === '{{ $key }}' }" @click="toggleGroup('{{ $key }}', $event)" :aria-expanded="(sidebarCompact ? flyout === '{{ $key }}' : openGroup === '{{ $key }}').toString()" aria-label="{{ $title }}" :title="sidebarCompact ? '{{ $title }}' : ''" aria-controls="sidebar-group-{{ $key }}"><i data-lucide="{{ $icon }}" class="nav-icon" aria-hidden="true"></i><span class="nav-label">{{ $title }}</span><i data-lucide="chevron-right" class="sidebar-chevron" aria-hidden="true"></i></button>
                    <div id="sidebar-group-{{ $key }}" class="sidebar-submenu" :class="{ 'is-open': openGroup === '{{ $key }}', 'is-flyout': sidebarCompact && flyout === '{{ $key }}' }" :style="sidebarCompact ? 'top:' + flyoutTop + 'px' : ''" :inert="sidebarCompact ? flyout !== '{{ $key }}' : openGroup !== '{{ $key }}'"><div class="sidebar-submenu-inner"><div class="sidebar-flyout-title">{{ $title }}</div>
                        @foreach($groupItems as $item)
                            <a href="{{ $item['href'] }}" class="nav-link-item sidebar-sub-link {{ $item['active'] ? 'active' : '' }}" @if($item['active']) aria-current="page" @endif><i data-lucide="{{ $item['icon'] }}" class="nav-icon" aria-hidden="true"></i><span>{{ $item['label'] }}</span></a>
                        @endforeach
                    </div></div>
                </div>
                @endif
            @endforeach
            @foreach($items->where('label', 'Notifications') as $item)
                <a href="{{ $item['href'] }}" class="nav-link-item {{ $item['active'] ? 'active' : '' }}" aria-label="{{ $item['label'] }}" @if($item['active']) aria-current="page" @endif :title="sidebarCompact ? '{{ $item['label'] }}' : ''"><i data-lucide="{{ $item['icon'] }}" class="nav-icon" aria-hidden="true"></i><span class="nav-label">{{ $item['label'] }}</span></a>
            @endforeach
        </nav>
    </div>
</aside>
