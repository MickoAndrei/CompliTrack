@extends('layouts.app')
@section('title', 'My Assigned Audits')
@section('heading', 'My Assigned Audits')
@section('subtitle', 'Manage your checklists, monitor progress, and track submissions.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/my-assigned-audits.css') }}?v={{ filemtime(public_path('css/my-assigned-audits.css')) }}">
@endpush
@section('content')
<div class="maa-page" data-my-audits>
    @include('auditor.audit-feedback')
    @if($loadError ?? false)
    <section class="maa-register maa-empty" role="alert"><h3>Assigned audits unavailable</h3><p>Your assignments could not be loaded. Please retry; no audit records have been changed.</p><a href="{{ request()->fullUrl() }}" class="maa-button">Retry loading audits</a></section>
    @else
    @include('auditor.partials.assigned-audit-summary')
    <div class="maa-error" role="alert" data-my-audit-error hidden><span data-my-audit-error-text></span><button type="button" class="maa-button" data-my-audit-retry>Retry</button></div>
    <section class="maa-register">
        <form action="/audits" method="GET" class="maa-filters ct-filter-toolbar" data-my-audit-filters role="search" aria-label="Filter assigned audits" style="margin-bottom: 16px;">
            <label class="maa-search ct-filter-search"><span class="sr-only">Search audit title, reference, or department</span><i data-lucide="search" aria-hidden="true"></i><input type="search" name="search" maxlength="160" placeholder="Search audits or departments…" value="{{ $filters['search'] }}"></label>
            <x-filter-popover :max-width="380">
            <label>Department / office<select name="departmentId"><option value="">All departments & offices</option>@foreach($departments as $department)<option value="{{ $department['id'] }}" @selected($filters['departmentId'] === $department['id'])>{{ $department['name'] }}</option>@endforeach</select></label>
            <label>Audit status<select name="status"><option value="">All statuses</option>@foreach(['draft' => \App\Support\AuditStatus::label('draft'), 'ready' => \App\Support\AuditStatus::label('ready').' — Checklist prepared', 'in_progress' => \App\Support\AuditStatus::label('in_progress').' — Evaluation started', 'submitted' => \App\Support\AuditStatus::label('submitted'), 'returned' => \App\Support\AuditStatus::label('returned'), 'accepted' => \App\Support\AuditStatus::label('accepted')] as $key => $label)<option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>@endforeach</select></label>
            <button type="button" class="maa-button" data-my-audit-reset>Clear Filters</button>
            </x-filter-popover>
            <a href="/auditor/historical-records" class="maa-history-link" style="margin-left: auto; white-space: nowrap;">Historical Compliance Records</a>
        </form>
        @include('auditor.partials.assigned-audit-results')
        <div class="maa-loading" role="status" data-my-audit-loading hidden>
            <span class="sr-only">Updating assigned audits…</span>
            <div class="maa-cards" aria-hidden="true">
                @for($i = 0; $i < 2; $i++)
                <div class="maa-skeleton-card">
                    <div class="maa-card-heading"><span class="maa-skeleton-title"></span><span class="maa-skeleton-badge"></span></div>
                    <span class="maa-skeleton-reference"></span><span class="maa-skeleton-meta"></span>
                    <span class="maa-skeleton-progress"></span><span class="maa-skeleton-action"></span>
                </div>
                @endfor
            </div>
        </div>
    </section>
    @endif
</div>
@endsection
