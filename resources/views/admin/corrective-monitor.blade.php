@extends('layouts.app')
@section('title', 'Corrective Action Monitoring')
@section('heading', 'Corrective Action Monitoring')
@section('subtitle', 'Track corrective actions, target closed-out dates, verification and history')
@push('styles')<link rel="stylesheet" href="{{ asset('css/car-register.css') }}?v={{ filemtime(public_path('css/car-register.css')) }}"><link rel="stylesheet" href="{{ asset('css/car-details.css') }}?v={{ filemtime(public_path('css/car-details.css')) }}"><link rel="stylesheet" href="{{ asset('css/user-management.css') }}?v={{ filemtime(public_path('css/user-management.css')) }}">@endpush
@section('content')
<section class="car-register">
    @include('auditor.audit-feedback')
    <div class="car-metrics">@foreach($summary as $label=>$count)<article><div class="car-metric-top"><span>{{ $label }}</span><svg class="car-metric-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">@switch($label)@case('Open')<path d="M8 3h8v4H8zM8 5H5v16h14V5h-3M8 12h8M8 16h5"/>@break @case('In Progress')<path d="M12 3a9 9 0 1 1-9 9M12 3v5M3 3l5 5M3 8V3h5M12 8v4l3 2"/>@break @case('Awaiting Verification')<path d="M9 3h6v4H9zM9 5H5v16h14V5h-4M8 14l3 3 5-6"/>@break @case('Overdue')<path d="M10.3 4.5 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.5a2 2 0 0 0-3.4 0ZM12 9v4M12 17h.01"/>@break @default<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>@endswitch</svg></div><strong>{{ $count }}</strong></article>@endforeach</div>
    <section class="car-panel" aria-label="Corrective action records"><div class="car-register-controls">
        <form method="GET" class="car-filters ct-filter-toolbar"><input type="hidden" name="monitor" value="1"><input type="hidden" name="perPage" value="{{ request('perPage', 10) }}">
            <label class="ct-filter-search"><span class="sr-only">Search</span><i data-lucide="search" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="CAR no., issue or responsible person"></label>
            <x-filter-popover>
            <label>Workflow status<select name="status"><option value="">All statuses</option>@foreach(['proposed'=>'Pending ATL Approval','open'=>'Issued / Open','in_progress'=>'In Progress','awaiting_verification'=>'Awaiting Verification','returned_for_revision'=>'Returned for Further Action','closure_review'=>'Closure review','closure_recommended'=>'Closure Recommended','atl_endorsed'=>'ATL Concurrence Recorded','pending_official_closure'=>'Official Closure Pending','officially_closed'=>'Officially Closed','closed'=>'Legacy Closed'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Department<select name="departmentId"><option value="">All departments</option>@foreach($departments as $unit)<option value="{{ $unit['id'] }}" @selected(request('departmentId')===$unit['id'])>{{ $unit['name'] }}</option>@endforeach</select></label>
            <label>Record type<select name="kind"><option value="">All records</option><option value="formal" @selected(request('kind')==='formal')>Issued CARs</option><option value="legacy" @selected(request('kind')==='legacy')>Legacy checks</option></select></label>
            <label>Sort by<select name="sort">@foreach(['target'=>'Target date','reference'=>'Reference','newest'=>'Newest first'] as $value=>$label)<option value="{{ $value }}" @selected(request('sort','target')===$value)>{{ $label }}</option>@endforeach</select></label>
            <label class="car-check ct-filter-check"><input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue'))>Overdue only</label><a class="car-reset" href="/admin/compliance-records?monitor=1">Reset Filter</a>
            </x-filter-popover>
            <a class="um-primary user-create-trigger car-export" target="_blank" rel="noopener" href="{{ request()->fullUrlWithQuery(['export'=>'log','car'=>null,'history'=>null,'page'=>null]) }}"><i data-lucide="download" aria-hidden="true"></i>Export CAR Log</a>
        </form></div>
        <div class="um-table-wrap"><table class="um-table"><thead><tr><th scope="col">CAR / Issue</th><th scope="col">Department / Responsible</th><th scope="col">Target close-out <small class="car-date-format">MM/DD/YYYY</small></th><th scope="col">Workflow status</th><th scope="col">Verification</th><th scope="col" class="car-action-cell" data-no-sort><span class="sr-only">Actions</span></th></tr></thead><tbody>
        @forelse($cars as $car)<tr>
            <td data-label="CAR / Issue"><strong>{{ $car['displayStatus'] === 'proposed' ? 'CAR Part 1' : ($car['formal'] ? $car['carNo'] : $car['checkCode']) }}</strong>@if(!$car['formal'] && $car['displayStatus'] !== 'proposed')<span class="car-badge legacy">Legacy check · CAR not recorded</span>@endif<p class="car-issue">{{ $car['official']['Issue'] }}</p></td>
            <td data-label="Department / Responsible"><strong>{{ $car['departmentName'] }}</strong><p>{{ $car['official']['Assigned To'] }}</p></td>
            @php($targetDate = \DateTimeImmutable::createFromFormat('!M j, Y', $car['official']['Target Closed-Out Date']))
            <td data-label="Target close-out">
                @if ($targetDate)
                    <time class="car-target-date" datetime="{{ $targetDate->format('Y-m-d') }}">{{ $targetDate->format('m/d/Y') }}</time>
                @else
                    {{ $car['official']['Target Closed-Out Date'] }}
                @endif
                @if ($car['overdue'])<span class="car-badge overdue">Overdue</span>@endif
            </td>
            <td data-label="Workflow Status"><span class="car-badge car-workflow-badge {{ $car['displayStatus'] }}">{{ $car['statusLabel'] ?: 'Not recorded' }}</span></td>
            <td data-label="Verification Results">{{ $car['verification'] }}</td>
            <td class="car-action-cell">
                <button type="button" class="car-action-trigger" data-car-actions popovertarget="car-actions-{{ $car['_id'] }}" aria-label="Actions for {{ $car['formal'] ? $car['carNo'] : $car['checkCode'] }}">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>
                </button>
                <div id="car-actions-{{ $car['_id'] }}" class="car-row-actions" popover="auto">
                    <a class="car-view" data-car-history href="{{ request()->fullUrlWithQuery(['car' => $car['_id'], 'carTab' => $car['inClosureReview'] ? 'verification' : null, 'export' => null]) }}#car-history">View details</a>
                </div>
            </td>
        </tr>@empty<tr><td colspan="6">
            <div class="car-register-empty">
                <span class="car-register-empty-icon"><i data-lucide="clipboard-check" aria-hidden="true"></i></span>
                <strong>No corrective actions match these filters.</strong>
            </div>
        </td></tr>@endforelse
    </tbody></table><footer class="car-register-pagination"><nav class="app-pagination" aria-label="Record pages"><span class="app-pagination-total">{{ $cars->total() }} {{ $cars->total() === 1 ? 'record' : 'records' }} · Page {{ $cars->currentPage() }} of {{ $cars->lastPage() }}</span><x-server-page-size :paginator="$cars" />@if($cars->onFirstPage())<span class="app-pagination-button" aria-disabled="true">Previous</span>@else<a class="app-pagination-button" href="{{ $cars->previousPageUrl() }}" rel="prev">Previous</a>@endif @if($cars->hasMorePages())<a class="app-pagination-button" href="{{ $cars->nextPageUrl() }}" rel="next">Next</a>@else<span class="app-pagination-button" aria-disabled="true">Next</span>@endif</nav></footer></div>
    </section>
    <dialog id="car-history-dialog" class="car-dialog" aria-labelledby="car-dialog-title" data-auto-open="{{ $detail ? 'true' : 'false' }}">
        <header><div><small>CORRECTIVE ACTION REPORT · FM-USTP-009-2</small><h2 id="car-dialog-title">{{ $detail ? (($detail['displayStatus'] === 'proposed' ? 'Part 1' : ($detail['formal'] ? $detail['carNo'] : $detail['checkCode'])).' · ') : '' }}Corrective Action Details</h2></div><button type="button" data-car-history-close aria-label="Close CAR details"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></header>
        <div class="car-dialog-body" data-car-history-body aria-busy="false">@if($detail) @include('admin.partials.car-history') @endif</div>
        <template data-car-details-skeleton><x-car-details-skeleton /></template>
        <span class="car-loading-status" role="status" aria-live="polite" data-car-loading-status></span>
        <footer><p>The designated ATL records official CAR closure.</p><div class="car-detail-actions"><button type="button" data-car-view-history>View History</button></div></footer>
    </dialog>
</section>
@endsection
