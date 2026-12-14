@extends('layouts.app')
@section('title', 'My Dashboard')
@section('heading', 'My Dashboard')
@section('subtitle', 'Your audit results, evidence, and follow-ups.')
@section('dashboard-audit-filter')
<x-dashboard-audit-filter :filter="$auditFilter ?? null" />
@endsection
@section('body-class', 'auditee-dashboard-page')
@section('content')
@php
    extract(\App\Support\AuditeeDashboard::summary($checks, $published, $requests, $notifications), EXTR_SKIP);
@endphp
<div class="workflow-page auditee-dashboard">
    <div class="auditor-summary-grid">
        @foreach([['Audit Results', $decisionTotal, 'clipboard-check', 'blue', 'Audit results for the selected IQA'], ['Open CARs', $openCars->count(), 'triangle-alert', 'danger', 'Issued corrective actions awaiting resolution'], ['Pending Evidence', $pendingRequests->count(), 'files', 'purple', 'Evidence requests awaiting a response or review'], ['Closed CARs', $closedCars->count(), 'check-check', 'green', 'Closed corrective actions']] as [$label, $count, $icon, $color, $hint])
        <article class="auditee-metric-card metric-stat-card" title="{{ $hint }}"><div class="metric-info"><span class="metric-label">{{ $label }}</span><strong class="metric-number color-dark">{{ $count }}</strong><p class="sr-only">{{ $hint }}</p></div><div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div></article>
        @endforeach
    </div>
    <div class="workflow-grid">
        <section class="workflow-card" aria-labelledby="compliance-title">
            <div class="dashboard-section-heading"><h2 id="compliance-title">Compliance Summary</h2><a href="/auditee/my-findings">All results</a></div>
            <div class="auditor-compliance-chart dashboard-compliance-chart">
                <div class="auditor-donut" style="background: {{ $decisionTotal ? 'conic-gradient(#10b981 0% '.$compliantPercent.'%, #ef4444 '.$compliantPercent.'% '.$classifiedPercent.'%, #f5b942 '.$classifiedPercent.'% 100%)' : '#cbd5e1' }}" role="img" aria-label="Audit results: {{ $compliant }} compliant, {{ $nonConforming }} non-conforming, {{ $observations }} observations; {{ $decisionTotal }} total">
                    <div><strong>{{ $decisionTotal }}</strong></div>
                </div>
                <div class="auditor-chart-legend">
                    <p><span class="auditor-legend-dot compliant" aria-hidden="true"></span><span>C: {{ $compliant }}<span class="sr-only"> Compliant</span></span></p>
                    <p><span class="auditor-legend-dot noncompliant" aria-hidden="true"></span><span>N: {{ $nonConforming }}<span class="sr-only"> Non-Conformance</span></span></p>
                    <p><span class="auditor-legend-dot observation" aria-hidden="true"></span><span>O: {{ $observations }}<span class="sr-only"> Observation</span></span></p>
                </div>
            </div>
        </section>
        <section class="workflow-card dashboard-evidence-card" aria-labelledby="evidence-title">
            <div class="dashboard-section-heading"><h2 id="evidence-title">Evidence Requests</h2><a href="/auditee/evidence-requests">View all</a></div>
            @forelse($pendingRequests->sortByDesc('createdAt')->take(3) as $entry)
            <article class="dashboard-record"><h3><a href="/auditee/evidence-requests#request-{{ $entry['id'] }}">{{ $entry['auditCode'] }}</a></h3><p>{{ $entry['description'] }}</p><span class="dashboard-badge">{{ $entry['status'] !== 'response_submitted' && !in_array($entry['auditStatus'], ['draft', 'ready', 'returned']) ? 'Read-only: audit under review or locked' : \App\Support\EvidenceRequestStatus::label($entry['status'], $entry['auditStatus']) }}</span></article>
            @empty
            <div class="dashboard-empty"><i data-lucide="inbox" aria-hidden="true"></i><div><h3>No pending requests</h3><p>New audit evidence requests appear here.</p></div></div>
            @endforelse
        </section>
    </div>
    <section class="workflow-card" aria-labelledby="next-actions-title">
        <div class="dashboard-section-heading"><h2 id="next-actions-title">My Next Actions</h2><span class="dashboard-badge">{{ $actions->count() }} {{ $actions->count() === 1 ? 'action' : 'actions' }}</span></div>
        @forelse($actions->take(4) as $action)
        <article class="dashboard-record dashboard-action"><div><h3>{{ $action['title'] }}</h3><p>{{ $action['code'] }} <span class="dashboard-badge">{{ ucfirst(str_replace('_', ' ', $action['status'])) }}</span></p><p>{{ $action['description'] }}</p></div><a class="dashboard-action-link" @if(str_starts_with($action['url'], '/auditee/finding-details/')) data-result-modal-open data-result-modal-tab="corrective" aria-haspopup="dialog" @endif href="{{ $action['url'] }}{{ str_starts_with($action['url'], '/auditee/finding-details/') ? '#corrective' : '' }}">View action <span aria-hidden="true">&rarr;</span><span class="sr-only"> for {{ $action['code'] }}</span></a></article>
        @empty
        <div class="dashboard-empty"><i data-lucide="circle-check" aria-hidden="true"></i><div><h3>You're up to date</h3><p>No corrective actions or evidence requests are ready for your response.</p></div></div>
        @endforelse
        @if($actions->count() > 4)<div class="workflow-actions"><a href="/auditee/my-findings?actionable=1">All corrective actions</a><a href="/auditee/evidence-requests">All evidence requests</a></div>@endif
    </section>
    @include('auditee.organizational-oversight')
    <section class="workflow-card" aria-labelledby="activity-title" x-data="{ cleared: false }" @complitrack:notifications-cleared.window="cleared = true">
        <div class="dashboard-section-heading"><h2 id="activity-title">Recent Activity</h2><a href="/auditee/notifications">All notifications</a></div>
        @foreach($activity as $entry)
        @if($entry['url'] === '/auditee/notifications')<template x-if="!cleared">@endif
        <article class="dashboard-record"><div class="dashboard-section-heading"><h3><a @if(str_starts_with($entry['url'], '/auditee/finding-details/')) data-result-modal-open aria-haspopup="dialog" @endif href="{{ $entry['url'] }}">{{ $entry['title'] }}</a></h3>@if($entry['at'])<time datetime="{{ $entry['at']->toIso8601String() }}">{{ \App\Support\PortalDate::format($entry['at']) }}</time>@endif</div><p>{{ $entry['detail'] }}</p></article>
        @if($entry['url'] === '/auditee/notifications')</template>@endif
        @endforeach
        @if($activity->every(fn ($entry) => $entry['url'] === '/auditee/notifications'))
        <div @if($activity->isNotEmpty()) x-cloak x-show="cleared" @endif>
        <div class="dashboard-empty"><i data-lucide="bell" aria-hidden="true"></i><div><h3>No activity yet</h3><p>New results and audit updates will appear here.</p></div></div>
        </div>
        @endif
    </section>
</div>
@include('auditee.result-modal')
@endsection
