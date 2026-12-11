@extends('layouts.app')
@section('title', 'Audit Reviews')
@section('heading', 'Audit Reviews')
@section('subtitle', 'Review audit results and track submitted corrective action plans.')
@section('content')
<div class="review-queue">
    @include('auditor.audit-feedback')
    @if($loadError ?? false)
    <div role="alert" class="atl-error">Unable to load audit reviews. <a href="{{ request()->fullUrl() }}">Retry</a></div>
    @else
    <div class="review-summary stats-grid">
        @foreach([
            'submitted' => [\App\Support\AuditStatus::label('submitted'), 'Ready for your decision', 'clipboard-check', 'blue'],
            'returned' => [\App\Support\AuditStatus::label('returned'), 'With the assigned auditor', 'rotate-ccw', 'amber'],
            'accepted' => [\App\Support\AuditStatus::label('accepted'), 'Accepted audit results', 'check-check', 'green'],
        ] as $state => [$label, $description, $icon, $color])
        <a class="stat-card" href="{{ request()->fullUrlWithQuery(['status' => $state, 'page' => 1]) }}"><div class="admin-stat-info"><span class="admin-stat-label">{{ $label }}</span><strong class="admin-stat-number">{{ $counts[$state] }}</strong><small>{{ $description }}</small></div><span class="stat-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span></a>
        @endforeach
    </div>
    @if (isset($carReviews) && $carReviews->isNotEmpty())
        <div class="review-panel">
            <div class="review-table-wrap">
                <table class="review-table">
                    <caption class="sr-only">Five most recently updated active CARs with submitted plans</caption>
                    <thead><tr><th scope="col">CAR</th><th scope="col">Department</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                        @foreach ($carReviews as $car)
                            <tr>
                                <td data-label="CAR"><strong>{{ $car['code'] }}</strong></td>
                                <td data-label="Department">{{ $car['department'] }}</td>
                                <td data-label="Status">{{ $car['status'] }}</td>
                                <td><a class="atl-secondary" href="/admin/compliance-records?monitor=1&amp;car={{ $car['id'] }}#car-history" aria-label="View {{ $car['code'] }}">View CAR</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
    <section class="review-panel review-register" aria-label="Audit review queue">
        <form method="GET" action="/audits" class="review-filters ct-filter-toolbar" aria-label="Filter review queue" data-review-filters>
            <input type="hidden" name="view" value="reviews">
            <label class="review-search ct-filter-search"><span class="sr-only">Search</span><i data-lucide="search" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Audit reference, title or department" maxlength="160"></label>
            <x-filter-popover>
            <label>Audit plan<select name="planId"><option value="">All plans</option>@foreach($plans as $plan)<option value="{{ $plan['id'] }}" @selected(request('planId') === $plan['id'])>{{ $plan['name'] }}</option>@endforeach</select></label>
            <label>Auditor<select name="auditorId"><option value="">All auditors</option>@foreach($people as $id => $person)<option value="{{ $id }}" @selected(request('auditorId') === $id)>{{ $person->fullName }}</option>@endforeach</select></label>
            <label>Department / office<select name="departmentId"><option value="">All units</option>@foreach($departments as $id => $name)<option value="{{ $id }}" @selected(request('departmentId') === $id)>{{ $name }}</option>@endforeach</select></label>
            <label>Status<select name="status">@foreach(['submitted' => \App\Support\AuditStatus::label('submitted'), 'returned' => \App\Support\AuditStatus::label('returned'), 'accepted' => \App\Support\AuditStatus::label('accepted')] as $state => $label)<option value="{{ $state }}" @selected($status === $state)>{{ $label }}</option>@endforeach</select></label>
            <a href="/audits?view=reviews" class="atl-secondary" data-review-reset>Reset Filter</a>
            </x-filter-popover>
        </form>
        <p data-review-filter-error role="alert" hidden class="atl-error review-sort"></p>
        <div data-review-results aria-live="polite" aria-busy="false" tabindex="-1">
        <div class="review-results-summary">
            <p>{{ $audits->total() }} matching {{ $audits->total() === 1 ? 'audit' : 'audits' }}</p>
            <p class="atl-muted">Default order is oldest submission first, with undated audits last.</p>
        </div>
        <div class="review-table-wrap">
            <table class="review-table review-register-table">
                <colgroup>
                    <col class="review-col-auditee"><col class="review-col-auditor"><col class="review-col-dpm"><col class="review-col-submitted">
                    <col class="review-col-status"><col class="review-col-checklist"><col class="review-col-action">
                </colgroup>
                <thead><tr><th scope="col">Auditee</th><th scope="col">Assigned auditor</th><th scope="col">DPM</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col" class="review-heading-nowrap">Checklist</th><th scope="col">Action</th></tr></thead>
                <tbody>
            @forelse($audits as $audit)
            @php($submission = \App\Services\AuditReviewQueue::submission($audit))
            @php($progress = \App\Services\AuditChecklist::progress($audit->items ?? []))
            <tr><td data-label="Auditee"><strong>{{ $audit->departmentName ?: 'Unit not recorded' }}</strong><span class="review-audit-title">{{ $audit->title }}</span><small>{{ $audit->auditCode }}</small></td>
                <td data-label="Auditor">{{ $people[(string) $audit->auditorId]?->fullName ?? 'Account unavailable' }}</td>
                <td data-label="DPM">
                    @forelse ($assignedDpms->get((string) $audit->getKey(), []) as $dpm)
                        <div class="review-dpm">
                            <strong>{{ $dpm['code'] }}</strong>
                            <span>{{ $dpm['title'] }} · {{ $dpm['revision'] }}</span>
                        </div>
                    @empty
                        <span class="atl-muted">No DPM assigned</span>
                    @endforelse
                </td>
                <td data-label="Submitted">
                    @php($submittedAt = \App\Support\CarTimeline::date($submission['at'])?->timezone('Asia/Manila'))
                    @if ($submittedAt)
                        <time class="review-submitted-time" datetime="{{ $submittedAt->toIso8601String() }}">
                            <span>{{ \App\Support\PortalDate::format($submission['at'], dateOnly: true) }}</span>
                            @unless (is_string($submission['at']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $submission['at']))
                                <span>{{ $submittedAt->format('g:i:s A') }} <abbr title="Philippine Time (UTC+08:00)">PHT</abbr></span>
                            @endunless
                        </time>
                    @endif
                    <small class="{{ $submission['resubmitted'] ? 'review-revision' : '' }}">{{ $submission['resubmitted'] ? 'Resubmission' : ($submittedAt ? 'First submission' : 'Submission history unavailable') }}</small>
                </td>
                <td data-label="Status"><span class="review-badge is-{{ $audit->status }}">{{ \App\Support\AuditStatus::label($audit->status) }}</span></td>
                <td data-label="Checklist"><strong>{{ $progress['evaluated'] }}/{{ $progress['total'] }}</strong><small>evaluated</small></td>
                <td class="review-row-action"><a class="atl-primary" href="/audits/{{ $audit->getKey() }}?review=1" data-atl-review aria-haspopup="dialog" aria-label="Review {{ $audit->auditCode }}">{{ $status === 'submitted' ? 'Review' : 'View review' }}</a></td></tr>
            @empty<tr><td colspan="7" class="review-empty">No audits match this queue. Adjust the filters or choose another category.</td></tr>@endforelse
        </tbody></table></div>
        <footer class="review-pagination"><nav class="app-pagination" aria-label="Audit review pages"><span class="app-pagination-total">{{ $audits->total() }} {{ $audits->total() === 1 ? 'record' : 'records' }} · Page {{ $audits->currentPage() }} of {{ $audits->lastPage() }}</span><x-server-page-size :paginator="$audits" />@if($audits->onFirstPage())<span class="app-pagination-button" aria-disabled="true">Previous</span>@else<a class="app-pagination-button" href="{{ $audits->previousPageUrl() }}" rel="prev">Previous</a>@endif @if($audits->hasMorePages())<a class="app-pagination-button" href="{{ $audits->nextPageUrl() }}" rel="next">Next</a>@else<span class="app-pagination-button" aria-disabled="true">Next</span>@endif</nav></footer>
        </div>
        <template data-review-skeleton><div class="review-loading" role="status"><span class="sr-only">Loading audit reviews</span>@for($row = 0; $row < 5; $row++)<div class="review-loading-row" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>@endfor</div></template>
    </section>
    <section class="review-panel review-consolidation" aria-labelledby="review-consolidation-heading">
        <header class="review-panel-heading">
            <h2 id="review-consolidation-heading">Scoped accepted-result consolidation</h2>
            <p class="atl-muted">Working analytics group accepted results by cycle, campus, unit, and process. Checklist totals use submitted result versions where available. For internal review only.</p>
        </header>
        <div class="review-table-wrap">
            <table class="review-table">
                <thead><tr><th scope="col">Cycle</th><th scope="col" class="review-heading-nowrap">Campus</th><th scope="col">Unit</th><th scope="col">Process</th><th scope="col" class="review-heading-nowrap">Audits</th>
                        @foreach (['N' => 'Non-compliant', 'C' => 'Compliant', 'O' => 'Observation'] as $result => $label)
                            <th scope="col"><abbr class="review-result-count is-{{ strtolower($result) }}" title="{{ $label }}">{{ $result }}</abbr></th>
                        @endforeach</tr></thead>
                <tbody>
                    @forelse ($consolidation as $row)
                        <tr><td data-label="Cycle">{{ $row['cycle'] }}</td><td data-label="Campus">{{ $row['campus'] }}</td><td data-label="Unit">{{ $row['unit'] }}</td><td data-label="Process">{{ $row['process'] }}</td><td data-label="Audits">{{ $row['audits'] }}</td>@foreach (['N', 'C', 'O'] as $result)<td data-label="{{ $result }}"><span class="review-result-count is-{{ strtolower($result) }}">{{ $row[$result] }}</span></td>@endforeach</tr>
                    @empty
                        <tr><td colspan="8" class="review-empty">No accepted audits are available in your authorized scope.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>
@endsection
