@extends('layouts.app')
@section('title', 'My Audit Results')
@section('heading', 'My Audit Results')
@section('subtitle', 'Review audit decisions, findings, and corrective actions')
@section('body-class', 'auditee-results-page')
@section('content')
<div class="workflow-page auditee-results">
    @include('auditor.audit-feedback')
    @if($loadError ?? false)
        <x-alert-banner>Audit results could not be loaded. Please try again. <a href="{{ request()->fullUrl() }}">Retry loading results</a></x-alert-banner>
    @endif
    <div class="auditor-summary-grid results-summary">
        @foreach([['Total Results', 'total', 'clipboard-check', 'blue'], ['Nonconformities', 'nonconformities', 'circle-alert', 'danger'], ['Open CARs', 'openCars', 'triangle-alert', 'danger']] as [$label, $key, $icon, $color])
        <article class="auditee-metric-card metric-stat-card"><div class="metric-info"><span class="metric-label">{{ $label }}</span><strong class="metric-number color-dark">{{ $summary[$key] ?? '—' }}</strong></div><div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div></article>
        @endforeach
    </div>
    @unless($loadError ?? false)
    <section class="workflow-card" aria-labelledby="shared-title">
        <div class="results-section-heading"><h2 id="shared-title">Shared Accepted Audit Results</h2><span class="dashboard-badge">{{ $published->count() }} shared</span></div>
        @forelse($published as $entry)
        @php($resultStatus = match($entry['result']) { 'C' => 'compliant', 'N' => 'non_compliant', 'O' => 'observation', default => 'unknown' })
        <details class="results-shared"><summary><span>{{ $entry['auditCode'] }}</span><x-status-badge class="results-status-badge" :status="$resultStatus" :label="match($entry['result']) { 'C' => 'C — Compliant', 'N' => 'N — Non-Conformance', 'O' => 'O — Observation', default => 'Unknown result' }"/><span class="results-details-label">View Details</span></summary>
            <dl class="workflow-details"><dt>Shared audit remarks</dt><dd>{{ $entry['summary'] }}</dd><dt>Department</dt><dd>{{ $entry['department'] }}</dd><dt>Shared on</dt><dd>{{ \App\Support\PortalDate::format($entry['at']) }}</dd><dt>Corrective action</dt><dd>A shared checklist decision does not automatically create a CAR.</dd></dl>
            <a href="/auditee/evidence-requests#request-{{ $entry['requestId'] }}">View permitted evidence request and responses</a>
        </details>
        @empty
        <p class="results-empty">{{ request()->hasAny(['search', 'result', 'actionable', 'archived']) ? 'No shared accepted results match these filters.' : 'No accepted workspace results have been shared with you yet.' }}</p>
        @endforelse
    </section>
    <section class="workflow-card" id="auditee-results-card" aria-labelledby="results-title" aria-busy="false">
        <div class="results-section-heading"><h2 id="results-title">Results and Findings</h2><span class="dashboard-badge">{{ $checks->total() }} {{ $checks->total() === 1 ? 'record' : 'records' }}</span></div>
        <form method="GET" action="/auditee/my-findings" class="results-filters ct-filter-toolbar">
            <label class="results-search ct-filter-search"><span class="sr-only">Search audit items</span><i data-lucide="search" aria-hidden="true"></i><input type="search" name="search" maxlength="120" placeholder="Search audit items…" value="{{ request('search') }}"></label>
            <button type="submit" name="result" value="{{ request('result', '') }}" class="sr-only" tabindex="-1">Search results</button>
            <x-filter-popover label="Filter results" :max-width="216">
            <ul class="results-filter-list" aria-label="Filter results">
                @foreach(['' => 'All', 'non_compliant' => 'Nonconformity', 'compliant' => 'Compliant'] as $value => $label)
                <li><button type="submit" name="result" value="{{ $value }}" @class(['results-filter-pill', 'is-active' => request('result', '') === $value]) aria-pressed="{{ request('result', '') === $value ? 'true' : 'false' }}">{{ $label }}</button></li>
                @endforeach
            </ul>
            </x-filter-popover>
        </form>
        <div x-page-notice data-results-error hidden role="alert">Results could not be updated. <button type="button" data-results-retry class="workflow-secondary">Retry</button></div>
        <span class="sr-only" data-results-status role="status"></span>
        <div class="results-table-wrapper" role="region" aria-label="Legacy results and findings" tabindex="0">
            <table class="data-table results-table"><caption class="sr-only">Legacy compliance checks; accepted workspace decisions are listed separately above.</caption><thead><tr><th scope="col">Audit Item</th><th scope="col">Audit Result</th><th scope="col">Corrective Action Status</th></tr></thead><tbody data-results-rows>
            @forelse($checks as $check)
            @php($hasCar = $check->result === 'non_compliant' && in_array($check->correctiveStatus, ['open', 'in_progress', 'closed'], true))
            <tr><td data-label="Audit Item"><a class="results-check-link" data-result-modal-open aria-haspopup="dialog" href="/auditee/finding-details/{{ $check->getKey() }}" aria-label="View Details for {{ $check->checkCode }}">{{ $check->checkCode }}</a><small>{{ $check->referenceStandard }} · {{ $check->createdAt?->format('M j, Y') ?? 'Date not recorded' }}</small></td>
                <td data-label="Audit Result"><x-status-badge class="results-status-badge" :status="$check->result" :label="$check->result === 'compliant' ? 'C' : 'N'" :title="$check->result === 'compliant' ? 'Compliant' : 'Non-Conformance'"/></td>
                <td data-label="Corrective Action Status"><x-status-badge class="results-status-badge results-car-badge" :data-status="$hasCar ? $check->correctiveStatus : 'none'" :status="$hasCar ? $check->correctiveStatus : 'none'" :label="$hasCar ? ucfirst(str_replace('_', ' ', $check->correctiveStatus)) : 'None'"/></td></tr>
            @empty
            <tr><td colspan="3" class="results-empty">
                <div class="results-empty-state">
                    <span class="results-empty-icon"><i data-lucide="{{ $summary['total'] ? 'search-x' : 'inbox' }}" aria-hidden="true"></i></span>
                    <strong>{{ $summary['total'] ? 'No legacy results match these filters.' : 'No legacy compliance results yet.' }}</strong>
                    <span>{{ $summary['total'] ? 'Try another search or filter.' : 'Your results will appear after an auditor completes a check.' }}</span>
                </div>
            </td></tr>
            @endforelse
            </tbody>
            <tbody data-results-loading hidden aria-hidden="true">
                @for($row = 0; $row < 3; $row++)
                <tr><td data-label="Audit Item"><span class="results-skeleton results-skeleton-code"></span><small><span class="results-skeleton results-skeleton-meta"></span></small></td><td data-label="Audit Result"><span class="results-skeleton results-skeleton-badge"></span></td><td data-label="Corrective Action Status"><span class="results-skeleton results-skeleton-badge"></span></td></tr>
                @endfor
            </tbody></table>
        </div>
        <div class="results-pagination" @if($checks->total() === 0) hidden @endif><x-server-pagination :paginator="$checks" /></div>
    </section>
    @endunless
    @include('auditee.result-modal')
</div>
@endsection
