@extends('layouts.app')
@section('title', 'Super Admin Dashboard')
@section('body-class', 'super-admin-dashboard-page')
@section('heading', 'Super Admin Dashboard')
@section('subtitle', 'College of Engineering and Technology · USTP Claveria')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/super-admin-dashboard.css') }}?v={{ filemtime(public_path('css/super-admin-dashboard.css')) }}">
@endpush
@section('content')
<section class="sa-overview" x-data="superAdminDashboard" :aria-busy="loading">
    <div class="sa-stats">
        @foreach ([['totalUsers', 'Total Users', 'users', 'purple', 'All registered accounts'], ['cetDepartments', 'CET Departments', 'building-2', 'slate', 'Academic departments only']] as [$key, $label, $icon, $color, $hint])
        <article class="sa-stat metric-stat-card" title="{{ $hint }}"><div class="metric-info"><span class="metric-label">{{ $label }}</span><span class="sa-skeleton sa-skeleton-value" x-show="loading" aria-hidden="true"></span><strong class="metric-number color-dark" x-show="!loading" x-cloak x-text="!data ? '—' : {{ 'data.stats.'.$key }}"></strong></div><div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div></article>
        @endforeach
    </div>
    <div class="sa-top-grid">
    <article class="sa-panel sa-growth-panel"><header><div><h3 id="sa-user-growth-title">User Growth Trend</h3><p>Cumulative registered accounts · last six months</p></div><a href="/super-admin/users">Manage users</a></header>
        <x-dashboard-skeleton type="chart" x-show="loading" />
        <p x-show="!loading && data && !data.userGrowth.length" x-cloak>No monthly user data yet.</p>
        <figure class="sa-user-growth" aria-labelledby="sa-user-growth-title" x-show="!loading && data?.userGrowth?.length" x-cloak>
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
    </div>
    <div class="sa-detail-grid">
        <article class="sa-panel sa-db-panel" x-data="{
            get mongo() { return (health?.components || []).find(s => /mongo|database/i.test(s.name)) },
            get mongoStatus() { return this.mongo?.status || 'Unknown' }
        }">
            <header><div><h3>Database Overview</h3><p>Storage · Health · Environment — live MongoDB</p></div></header>
            <x-dashboard-skeleton type="activity" x-show="loading" />
            <div class="sa-db-body" x-show="data && !loading" x-cloak>
                <div class="sa-db-env" x-data="databaseSwitchControl" :aria-busy="loading || busy || switching">
                    <div class="sa-db-env-left"><span class="sa-db-dot" :class="{'is-ok': !loading && state.databaseSwitch?.health === 'connected'}"></span><div><b x-text="databaseConnectionLabel()">Checking database...</b><small>USTP Database Server</small></div></div>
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
                <div class="sa-db-storage"><p>Storage capacity and utilization: Not monitored.</p><a href="/super-admin/documents/storage-status">View storage status</a></div>
                <div class="sa-db-health">
                    <h4>Current health</h4>
                    <div class="sa-db-row"><div class="sa-db-row-left"><span class="sa-db-dot" :class="{'is-ok': mongoStatus === 'Operational'}"></span><div>MongoDB<small>Live connection</small></div></div><span class="sa-db-pill is-green" x-text="mongoStatus"></span></div>
                    <div class="sa-db-row"><div class="sa-db-row-left"><div>Last backup<small>Database Control</small></div></div><span class="sa-db-pill">Not recorded</span></div>
                </div>
                <p class="sa-db-foot"><span x-show="health?.checkedAt" x-text="`Last checked: ${date(health.checkedAt)}`"></span><span>Switching restarts services and signs out all users.</span></p>
            </div>
        </article>
        <article id="system-health" class="sa-panel sa-health" :aria-busy="healthLoading"><header><div><h3>System Health</h3><p>Refreshes automatically every minute</p></div><button type="button" class="sa-health-refresh" @click="loadHealth()" :disabled="healthLoading" aria-label="Refresh system health"><i data-lucide="refresh-cw" :class="{'is-spinning': healthLoading}" aria-hidden="true"></i></button></header>
        <p x-page-notice class="sa-error" role="alert" x-show="healthError" x-cloak x-text="healthError"></p>
        <x-dashboard-skeleton type="health" x-show="healthLoading" />
        <dl class="system-health-list" x-show="!healthLoading" x-cloak><template x-for="service in health?.components || []" :key="service.name"><div class="system-health-row"><dt x-text="service.name"></dt><dd class="system-health-status" :class="{'is-operational': service.status === 'Operational', 'is-unavailable': service.status === 'Unavailable', 'is-not-configured': ['Not Configured', 'Unknown'].includes(service.status), 'is-configured': service.status === 'Configured'}"><span class="system-health-dot" aria-hidden="true"></span><span x-text="service.status"></span></dd></div></template></dl>
        <p class="sr-only" role="status" x-show="healthLoading">Checking system services…</p>
        <p class="sa-health-message" x-show="!healthLoading && !healthError && !health?.components?.length" x-cloak>No system health data available.</p>
        <div class="sa-health-foot">
            <p class="sa-health-note" x-show="health?.components?.some(service => service.name === 'FCM Push Service' && service.status === 'Not Configured')" x-cloak>FCM push is not configured. In-app realtime notifications use the existing polling service.</p>
            <p class="sa-health-updated" x-show="health?.checkedAt" x-cloak x-text="health ? `Updated ${date(health.checkedAt)}` : ''"></p>
        </div>
    </article>
    </div>

</section>
@endsection
