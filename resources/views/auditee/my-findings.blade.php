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
    <div id="auditee-results-root">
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
        <details class="results-shared"><summary><span>{{ $entry['auditCode'] }} · Item {{ $entry['itemNumber'] ?? 'not recorded' }}</span><x-status-badge class="results-status-badge" :status="$resultStatus" :label="match($entry['result']) { 'C' => 'C — Compliant', 'N' => 'N — Non-Conformance', 'O' => 'O — Observation', default => 'Unknown result' }"/><span class="results-details-label">View Details</span></summary>
            <dl class="workflow-details"><dt>Checklist item</dt><dd>{{ $entry['question'] !== '' ? $entry['question'] : ($entry['questionRecorded'] ? 'Checklist item not shared' : 'Checklist item title not recorded') }}</dd><dt>Criterion</dt><dd>{{ $entry['criterion'] !== '' ? $entry['criterion'] : ($entry['criterionRecorded'] ? 'Criterion not shared' : 'No criterion recorded') }}</dd><dt>Finding description</dt><dd>{{ $entry['finding'] !== '' ? $entry['finding'] : ($entry['findingRecorded'] ? 'Finding description not shared' : 'No finding description provided') }}</dd><dt>Audit remarks</dt><dd>{{ $entry['remarks'] !== '' ? $entry['remarks'] : 'Not recorded' }}</dd><dt>Department</dt><dd>{{ $entry['department'] }}</dd><dt>Result status</dt><dd>Accepted and shared</dd><dt>Corrective action</dt><dd>{{ !empty($entry['carCode']) ? $entry['carCode'].' · '.ucfirst(str_replace('_', ' ', $entry['carStatus'])) : ($entry['result'] === 'N' ? 'No linked CAR is available to this account' : 'No CAR required for this result') }}</dd><dt>Shared on</dt><dd>{{ \App\Support\PortalDate::format($entry['at']) }}</dd>
                @if(!empty($entry['dpmReferences']))<dt>Assigned DPM</dt><dd>@foreach($entry['dpmReferences'] as $dpm)<span class="results-dpm-chip">{{ $dpm['code'] }} · Rev {{ $dpm['revision'] }}@if(!$loop->last), @endif</span>@endforeach</dd>@endif
                <dt>Evidence reviews</dt><dd>{{ $entry['evidenceCount'] }} recorded</dd></dl>
            <a href="/auditee/evidence-requests#request-{{ $entry['requestId'] }}">View permitted evidence request and responses</a>
        </details>
        @empty
        <p class="results-empty">{{ request()->hasAny(['search', 'result', 'actionable', 'archived']) ? 'No shared accepted results match these filters.' : 'No accepted workspace results have been shared with you yet.' }}</p>
        @endforelse
    </section>
    <section class="workflow-card" id="auditee-results-card" aria-labelledby="results-title" aria-busy="false">
        @php($rows = $resultRows ?? $checks)
        <div class="results-section-heading"><h2 id="results-title">Results and Findings</h2><span class="dashboard-badge">{{ $rows->total() }} {{ $rows->total() === 1 ? 'record' : 'records' }}</span></div>
        <form method="GET" action="/auditee/my-findings" class="results-filters ct-filter-toolbar">
            <label class="results-search ct-filter-search"><span class="sr-only">Search audit items</span><i data-lucide="search" aria-hidden="true"></i><input type="search" name="search" maxlength="120" placeholder="Search audit items…" value="{{ request('search') }}"></label>
            <button type="submit" name="result" value="{{ request('result', '') }}" class="sr-only" tabindex="-1">Search results</button>
            <x-filter-popover label="Filter results" :max-width="216">
            <ul class="results-filter-list" aria-label="Filter results">
                @foreach(['' => 'All', 'non_compliant' => 'Nonconformity', 'compliant' => 'Compliant', 'observation' => 'Observation'] as $value => $label)
                <li><button type="submit" name="result" value="{{ $value }}" @class(['results-filter-pill', 'is-active' => request('result', '') === $value]) aria-pressed="{{ request('result', '') === $value ? 'true' : 'false' }}">{{ $label }}</button></li>
                @endforeach
            </ul>
            </x-filter-popover>
        </form>
        <div x-page-notice data-results-error hidden role="alert">Results could not be updated. <button type="button" data-results-retry class="workflow-secondary">Retry</button></div>
        <span class="sr-only" data-results-status role="status"></span>
        <div class="results-table-wrapper" role="region" aria-label="Authorized audit results and findings" tabindex="0">
            <table class="data-table results-table"><caption class="sr-only">Shared audit results and historical compliance checks.</caption><thead><tr><th scope="col">Audit Item</th><th scope="col">Audit Result</th><th scope="col">Corrective Action Status</th><th scope="col">Action</th></tr></thead><tbody data-results-rows>
            @forelse($rows as $row)
            @if(is_array($row) && ($row['type'] ?? '') === 'workspace')
                @php($entry = $row['data'])
                @php($resultStatus = match($entry['result']) { 'C' => 'compliant', 'N' => 'non_compliant', 'O' => 'observation', default => 'unknown' })
                @php($carStatus = $entry['carStatus'] ?? null)
                <tr>
                    <td data-label="Audit Item">
                        <button type="button" class="results-item-button" data-result-modal-open="inline" aria-haspopup="dialog">
                            <strong>{{ $entry['auditCode'] }} · Item {{ $entry['itemNumber'] ?? 'not recorded' }}</strong>
                            <small>@if(filled($entry['question'])){{ $entry['question'] }} · @endif{{ $entry['department'] }}</small>
                        </button>
                        <template data-result-modal-content>
                            <section class="result-detail" data-result-panel="overview">
                                <h2>{{ $entry['auditCode'] }} · Item {{ $entry['itemNumber'] ?? 'not recorded' }}</h2>
                                <dl class="workflow-details">
                                    <dt>Checklist item</dt><dd>{{ $entry['question'] !== '' ? $entry['question'] : ($entry['questionRecorded'] ? 'Checklist item not shared' : 'Checklist item title not recorded') }}</dd>
                                    <dt>Criterion</dt><dd>{{ $entry['criterion'] !== '' ? $entry['criterion'] : ($entry['criterionRecorded'] ? 'Criterion not shared' : 'No criterion recorded') }}</dd>
                                    @if(!empty($entry['dpmReferences']))<dt>Assigned DPM</dt><dd>@foreach($entry['dpmReferences'] as $dpm)<span class="results-dpm-chip">{{ $dpm['code'] }} · Rev {{ $dpm['revision'] }}@if(!$loop->last), @endif</span>@endforeach</dd>@endif
                                    <dt>Finding description</dt><dd>{{ $entry['finding'] !== '' ? $entry['finding'] : ($entry['findingRecorded'] ? 'Finding description not shared' : 'No finding description provided') }}</dd>
                                    <dt>Audit remarks</dt><dd>{{ $entry['remarks'] !== '' ? $entry['remarks'] : 'Not recorded' }}</dd>
                                    <dt>Result status</dt><dd>{{ ($entry['status'] ?? null) === 'evaluation_shared' ? 'Shared by the auditor' : 'Accepted and shared' }}</dd>
                                    <dt>Corrective action</dt><dd>{{ !empty($entry['carCode']) ? $entry['carCode'].' · '.ucfirst(str_replace('_', ' ', $entry['carStatus'])) : ($entry['result'] === 'N' ? 'No linked CAR is available to this account' : 'No CAR required for this result') }}</dd>
                                    <dt>Evidence reviews</dt><dd>{{ $entry['evidenceCount'] }} recorded</dd>
                                    <dt>Uploaded evidence</dt><dd>@forelse($entry['evidenceFiles'] as $file)<span class="results-evidence-file"><strong>{{ $file['filename'] }}</strong> · {{ $file['type'] }} · {{ number_format($file['size'] / 1024, 1) }} KB · {{ \App\Support\PortalDate::format($file['uploadedAt'], true) }} @if($file['previewUrl'])<a href="{{ $file['previewUrl'] }}" target="_blank" rel="noopener">Preview</a>@endif <a href="{{ $file['downloadUrl'] }}">Download</a></span>@empty No accessible uploaded files are linked to this request. @endforelse</dd>
                                    <dt>Result shared</dt><dd>{{ \App\Support\PortalDate::format($entry['at'], true) }}</dd>
                                </dl>
                            </section>
                        </template>
                    </td>
                    <td data-label="Audit Result"><x-status-badge class="results-status-badge" :status="$resultStatus" :label="match($entry['result']) { 'C' => 'C — Compliant', 'N' => 'N — Non-Conformance', 'O' => 'O — Observation', default => 'Unknown' }"/></td>
                    <td data-label="Corrective Action Status"><x-status-badge class="results-status-badge results-car-badge" :data-status="$carStatus ?: 'none'" :status="$carStatus ?: 'none'" :label="$carStatus ? ucfirst(str_replace('_', ' ', $carStatus)) : 'None'"/></td>
                    <td data-label="Action">
                        @if($entry['carId'] ?? null)
                            <a class="results-check-link" data-result-modal-open aria-haspopup="dialog" href="/auditee/finding-details/{{ $entry['carId'] }}">Open CAR {{ $entry['carCode'] }}</a>
                        @elseif(filled($entry['requestId']))
                            <a href="/auditee/evidence-requests?auditId={{ urlencode($entry['auditId']) }}&amp;requestId={{ urlencode($entry['requestId']) }}">View evidence request</a>
                        @endif
                    </td>
                </tr>
            @else
                @php($check = is_array($row) && ($row['type'] ?? '') === 'legacy' ? $row['data'] : $row)
                @php($hasCar = $check->result === 'non_compliant' && in_array($check->correctiveStatus, ['open', 'in_progress', 'returned_for_revision', 'awaiting_verification', 'closure_recommended', 'atl_endorsed', 'pending_official_closure', 'officially_closed', 'closed'], true))
                <tr><td data-label="Audit Item"><a class="results-check-link" data-result-modal-open aria-haspopup="dialog" href="/auditee/finding-details/{{ $check->getKey() }}" aria-label="View Details for {{ $check->checkCode }}">{{ $check->checkCode }}</a><small>{{ $check->referenceStandard }} · {{ $check->createdAt?->format('M j, Y') ?? 'Date not recorded' }}</small></td>
                    <td data-label="Audit Result"><x-status-badge class="results-status-badge" :status="$check->result" :label="match($check->result) { 'compliant' => 'C — Compliant', 'non_compliant' => 'N — Non-Conformance', default => $check->result }"/></td>
                    <td data-label="Corrective Action Status"><x-status-badge class="results-status-badge results-car-badge" :data-status="$hasCar ? $check->correctiveStatus : 'none'" :status="$hasCar ? $check->correctiveStatus : 'none'" :label="$hasCar ? ucfirst(str_replace('_', ' ', $check->correctiveStatus)) : 'None'"/></td>
                    <td data-label="Action"><a class="results-check-link" data-result-modal-open aria-haspopup="dialog" href="/auditee/finding-details/{{ $check->getKey() }}">View Details</a></td></tr>
            @endif
            @empty
            <tr><td colspan="4" class="results-empty">
                <div class="results-empty-state">
                    <span class="results-empty-icon"><i data-lucide="{{ $summary['total'] ? 'search-x' : 'inbox' }}" aria-hidden="true"></i></span>
                    <strong>{{ request()->hasAny(['search', 'result', 'actionable', 'archived']) ? 'No audit results match your search or filters.' : ($summary['total'] ? 'No audit results are available in this view.' : 'No audit results are available yet.') }}</strong>
                    <span>{{ $summary['total'] ? 'Try another search or filter.' : 'Authorized results will appear here after they are released to you.' }}</span>
                </div>
            </td></tr>
            @endforelse
            </tbody>
            <tbody data-results-loading hidden aria-hidden="true">
                @for($row = 0; $row < 3; $row++)
                <tr><td data-label="Audit Item"><span class="results-skeleton results-skeleton-code"></span><small><span class="results-skeleton results-skeleton-meta"></span></small></td><td data-label="Audit Result"><span class="results-skeleton results-skeleton-badge"></span></td><td data-label="Corrective Action Status"><span class="results-skeleton results-skeleton-badge"></span></td><td data-label="Action"><span class="results-skeleton results-skeleton-badge"></span></td></tr>
                @endfor
            </tbody></table>
        </div>
        <div class="results-pagination" @if($rows->total() === 0) hidden @endif><x-server-pagination :paginator="$rows" /></div>
    </section>
    @endunless
    </div>
    @include('auditee.result-modal')
</div>
@endsection
