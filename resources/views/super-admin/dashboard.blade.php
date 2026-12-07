@extends('layouts.app')
@section('title', 'Super Admin Dashboard')
@section('body-class', 'super-admin-dashboard-page')
@section('heading', 'Super Admin Dashboard')
@section('subtitle', 'System operations and account access')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/super-admin-dashboard.css') }}?v={{ filemtime(public_path('css/super-admin-dashboard.css')) }}">
@endpush
@section('content')
<section class="sa-overview" x-data="superAdminDashboard" :aria-busy="loading">
    <p class="sa-error" role="alert" x-show="error" x-cloak><span x-text="error"></span> <button type="button" @click="load()" :disabled="loading">Retry dashboard</button></p>
    <div class="sa-stats">
        @foreach ([
            ['totalUsers', 'Total accounts', 'users', 'purple', 'Registered accounts including inactive; excludes flagged test and archived identities.'],
            ['activeUsers', 'Active accounts', 'users', 'blue', 'Enabled accounts, not currently online users.'],
            ['inactiveAccounts', 'Accounts not active', 'users', 'slate', 'Included accounts not counted as active, including inactive, suspended, pending and accounts with incomplete activation data.'],
            ['health', 'System health', 'activity', 'amber', 'Measured technical service status. Missing or stale evidence is Unknown.']
        ] as [$key, $label, $icon, $color, $hint])
        <article class="sa-stat metric-stat-card" @if (!in_array($key, ['inactiveAccounts', 'health'])) title="{{ $hint }}" @endif>
            @if ($key === 'inactiveAccounts') <a class="sa-stat-card-link" href="/super-admin/users" aria-label="Review accounts not active"></a> @endif
            <div class="metric-info">
                <div class="metric-label"><span>{{ $label }}</span>@if (in_array($key, ['inactiveAccounts', 'health'])) <details class="sa-stat-info"><summary aria-label="About {{ strtolower($label) }}">i</summary><div class="sa-stat-info-popup">@if ($key === 'health')<span x-text="healthExplanation"></span> <a href="#system-health">View service details</a>@else{{ $hint }}@endif</div></details> @endif</div>
                <span class="sa-skeleton sa-skeleton-value" x-show="{{ $key === 'health' ? 'initialHealthLoading' : 'initialLoading' }}" aria-hidden="true"></span>
                <strong class="metric-number color-dark" x-show="!{{ $key === 'health' ? 'initialHealthLoading' : 'initialLoading' }}" x-cloak x-text="{{ $key === 'health' ? 'overallStatus' : ($key === 'inactiveAccounts' ? 'inactiveAccounts' : "data?.stats?.$key ?? 'Unknown'") }}"></strong>
            </div>
            <div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div>
        </article>
        @endforeach
    </div>
    <div class="sa-panel-columns">
    <div class="sa-panel-column">
    <article class="sa-panel sa-growth-panel"><header><div><h3 id="sa-user-growth-title">User Growth Trend</h3><p>Cumulative included accounts · month end (UTC), current month to now</p></div><a href="/super-admin/users">Manage users</a></header>
        <x-dashboard-skeleton type="chart" x-show="initialLoading" />
        <p x-show="!initialLoading && data && !data.userGrowth.length" x-cloak>User growth unavailable: account creation dates are incomplete.</p>
        <figure class="sa-user-growth" aria-labelledby="sa-user-growth-title" x-show="!initialLoading && data?.userGrowth?.length" x-cloak>
            <div class="sa-trend-axis" aria-hidden="true"><template x-for="tick in [0, 1, 2, 3, 4]" :key="tick"><span :style="`top:${trendY(trendMax() * tick / 4) / 2}%`" x-text="trendMax() * tick / 4"></span></template></div>
            <div class="sa-trend-plot">
                <svg class="sa-trend-svg" viewBox="0 0 600 200" preserveAspectRatio="none" role="img" :aria-label="`User growth: ${(data?.userGrowth || []).map(month => `${month.month}: ${month.count} users`).join(', ')}`">
                    @foreach ([0, 1, 2, 3, 4] as $tick)
                    <line x1="0" x2="600" :y1="trendY(trendMax() * {{ $tick }} / 4)" :y2="trendY(trendMax() * {{ $tick }} / 4)" stroke="#e2e8f0" stroke-width="1" vector-effect="non-scaling-stroke" />
                    @endforeach
                    <polyline class="sa-trend-line" :points="trendPoints()" fill="none" stroke="#00205b" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <template x-for="(month, index) in data?.userGrowth || []" :key="month.month"><button type="button" class="sa-trend-point" :class="{'is-first': index === 0, 'is-last': index === data.userGrowth.length - 1}" :style="`left:${trendX(index) / 6}%; top:${trendY(month.count) / 2}%`" :aria-label="`${month.month}: ${month.count} users`"><span class="sa-trend-dot" aria-hidden="true"></span><span class="sa-trend-tooltip" aria-hidden="true" x-text="`${month.month}: ${month.count} users`"></span></button></template>
                <div class="sa-trend-labels" aria-hidden="true"><template x-for="(month, index) in data?.userGrowth || []" :key="month.month"><span :style="`left:${trendX(index) / 6}%`" :title="month.month" x-text="month.month.split(' ')[0]"></span></template></div>
            </div>
        </figure>
    </article>
        <article class="sa-panel sa-db-panel">
            <header><div><h3>Database Overview</h3><p>Allocation, connection and recovery evidence</p></div></header>
            <div class="sa-db-body">
                <div class="sa-db-env" x-data="databaseSwitchControl" :aria-busy="loading || busy || switching">
                    <div class="sa-db-env-left"><span class="sa-db-dot" :class="{'is-ok': !loading && state.databaseSwitch?.health === 'connected', 'is-unavailable': !loading && state.databaseSwitch?.health === 'unavailable'}"></span><div><b x-text="databaseConnectionLabel()">Checking database...</b><small>Active configured database</small></div></div>
                    <div class="sa-db-switch">
                        <button type="button" class="sa-db-badge" data-database-switch-button
                            @click="openDatabaseSwitch()"
                            :disabled="loading || busy || switching || !state.databaseSwitch?.targetConfigured || !!state.databaseSwitch?.pendingRequest"
                            :aria-label="databaseSwitchLabel()"
                            x-text="loading ? 'Checking...' : switching ? 'Switching...' : state.databaseSwitch?.pendingRequest?.stage === 'rollback_failed' ? 'Switch failed' : state.databaseSwitch?.targetEnvironment ? `Switch to ${state.databaseSwitch.targetEnvironment === 'local' ? 'Local' : 'Remote'}` : 'Switch unavailable'">Checking...</button>
                        <p class="sa-db-switch-message" role="status" aria-live="polite" x-show="switching" x-text="databaseSwitchStage()"></p>
                        <p class="sa-db-switch-message" role="status" x-show="!loading && !error && !state.databaseSwitch?.targetConfigured">Configure the target in .env to switch.</p>
                        <p class="sa-db-switch-message" role="alert" x-show="error" x-text="error"></p>
                        <x-database-switch-dialog />
                    </div>
                </div>
                <div class="sa-db-storage"><p>MongoDB allocation (storage and indexes): <strong x-text="bytes(healthFresh ? health?.database?.allocatedBytes : null)"></strong></p><p>Storage capacity and utilization: Not monitored.</p><p>Available database storage: Unknown</p></div>
                <div class="sa-db-health">
                    <h4>Current health</h4>
                    <div class="sa-db-row"><div class="sa-db-row-left"><span class="sa-db-dot" :class="{'is-ok': mongoStatus === 'Operational', 'is-unavailable': mongoStatus === 'Unavailable'}"></span><div>MongoDB<small>Live connection</small></div></div><span class="sa-db-pill" :class="{'is-green': mongoStatus === 'Operational', 'is-red': mongoStatus === 'Unavailable', 'is-amber': mongoStatus === 'Degraded'}" x-text="mongoStatus"></span></div>
                    <div class="sa-db-row"><div class="sa-db-row-left"><div>Last successful backup<small>Environment-specific evidence</small></div></div><span class="sa-db-pill">Not recorded</span></div>
                    <div class="sa-db-row"><div>Last successful restoration test</div><span class="sa-db-pill">Not recorded</span></div>
                </div>
                <p class="sa-db-foot"><span x-show="health?.checkedAt" x-text="health?.checkedAt ? `Last checked: ${date(health.checkedAt)}` : ''"></span><span>Switching restarts services and signs out all users.</span></p>
            </div>
        </article>
    </div>
    <div class="sa-panel-column">
    <article class="sa-panel sa-attention" aria-labelledby="sa-attention-title" :aria-busy="healthLoading">
        <header><div class="sa-attention-heading-copy"><div class="sa-attention-heading"><h3 id="sa-attention-title">Requires Attention</h3><span class="sa-attention-count" x-show="!initialHealthLoading" x-cloak x-text="`${attention.length} ${attention.length === 1 ? 'item' : 'items'}`"></span></div><p>Service issues and monitoring gaps</p></div><a class="sa-attention-settings" href="/super-admin/settings">System settings</a></header>
        <x-dashboard-skeleton type="activity" x-show="initialHealthLoading" />
        <ul class="sa-attention-list" x-show="!initialHealthLoading && attention.length" x-cloak x-effect="attention; $nextTick(() => window.renderIcons?.())">
            <template x-for="(item, index) in attention" :key="index"><li :class="{'is-warning': item.severity === 'warning'}">
                <a class="sa-attention-link" :href="item.href" :aria-label="`${item.label}. ${item.action}`">
                    <span class="sa-attention-icon" aria-hidden="true"><i data-lucide="circle-alert" x-show="item.severity === 'warning'"></i><i data-lucide="info" x-show="item.severity !== 'warning'"></i></span>
                    <span class="sa-attention-copy"><strong x-text="item.title"></strong><span class="sa-attention-detail" x-show="item.detail" x-text="item.detail"></span><span class="sa-attention-status" x-show="item.status" x-text="item.status"></span></span>
                    <span class="sa-attention-action" aria-hidden="true"><span x-text="item.action"></span><i data-lucide="arrow-right"></i></span>
                </a>
            </li></template>
        </ul>
        <div class="sa-attention-empty" x-show="!initialHealthLoading && !attention.length" x-cloak><i data-lucide="circle-check" aria-hidden="true"></i><div><strong>No attention items reported</strong><p>See System Health for current service status.</p><a href="#system-health">View system health</a></div></div>
    </article>
    <article id="system-health" class="sa-panel sa-health" :aria-busy="healthLoading"><header><div><h3>System Health</h3><p>Refreshes automatically every minute</p></div><button type="button" class="sa-health-refresh" @click="loadHealth()" :disabled="healthLoading" aria-label="Refresh system health"><i data-lucide="refresh-cw" :class="{'is-spinning': healthLoading}" aria-hidden="true"></i></button></header>
        <p x-page-notice class="sa-error" role="alert" x-show="healthError" x-cloak x-text="healthError"></p>
        <x-dashboard-skeleton type="health" x-show="initialHealthLoading" />
        <p class="sa-health-explanation" x-show="!initialHealthLoading" x-cloak x-text="healthExplanation"></p>
        <p class="sa-health-legend">Operational: check passed. Degraded: a check found a problem. Unavailable: the service failed its check or could not be reached. Unknown or Not monitored: its status cannot be confirmed.</p>
        <dl class="system-health-list" x-show="!initialHealthLoading" x-cloak><template x-for="service in health?.components || []" :key="service.name"><div class="system-health-row"><dt><span x-text="service.name"></span><small x-text="serviceExplanation(service)"></small></dt><dd class="system-health-status" :class="{'is-operational': serviceStatus(service.status) === 'Operational', 'is-unavailable': serviceStatus(service.status) === 'Unavailable', 'is-degraded': serviceStatus(service.status) === 'Degraded'}"><span class="system-health-dot" aria-hidden="true"></span><span x-text="serviceStatus(service.status)"></span></dd></div></template></dl>
        <p class="sr-only" role="status" x-show="initialHealthLoading">Checking system services…</p>
        <p class="sa-health-message" x-show="!initialHealthLoading && !healthError && !health?.components?.length" x-cloak>System health: Unknown. Use Refresh system health to retry.</p>
        <div class="sa-health-foot">
            <p class="sa-health-updated" x-show="health?.checkedAt" x-cloak x-text="health?.checkedAt ? `Updated ${date(health.checkedAt)}` : ''"></p>
        </div>
    </article>
    </div>
    </div>
    <article class="sa-panel sa-technical-activity"><header><div><h3>Recent Technical Activity</h3><p>Latest authorized account, administration and security events</p></div><a href="/super-admin/logs">View system logs</a></header>
        <x-dashboard-skeleton type="activity" x-show="initialLoading" />
        <p x-show="!initialLoading && data && !data.recentTechnicalActivity?.length" x-cloak>No recorded technical activity.</p>
        <ul class="sa-activity" x-show="!initialLoading && data" x-cloak><template x-for="(event, index) in data?.recentTechnicalActivity || []" :key="index"><li><strong x-text="event.label"></strong><time :datetime="event.at" x-text="date(event.at)"></time></li></template></ul>
    </article>
</section>
@endsection
