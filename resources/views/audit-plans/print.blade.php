@extends('layouts.app')
@section('title', 'Printable Internal Quality Audit Plan')
@section('body-class', 'audit-plan-print-page')
@push('styles')
<style>
    #main-content:has(.audit-plan-print) { padding:0!important; background:#fff; }
    .audit-plan-print { max-width:1100px; margin:0 auto; padding:24px; color:#111827; font:12px Inter,sans-serif; }
    .audit-plan-print header { text-align:center; border-bottom:2px solid #00205b; padding-bottom:12px; }
    .audit-plan-print h1 { margin:5px 0; color:#00205b; font-size:19px; }
    .audit-plan-print h2 { margin:16px 0 7px; color:#00205b; font-size:14px; }
    .audit-plan-print p { margin:4px 0; }
    .audit-plan-print .print-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:8px; margin-top:12px; }
    .audit-plan-print .print-field { border:1px solid #cbd5e1; padding:8px; min-height:40px; }
    .audit-plan-print .print-field strong { display:block; margin-bottom:4px; color:#334155; }
    .audit-plan-print ul,.audit-plan-print ol { margin:4px 0; padding-left:20px; }
    .audit-plan-print table { width:100%; border-collapse:collapse; }
    .audit-plan-print th,.audit-plan-print td { padding:6px; border:1px solid #94a3b8; text-align:left; vertical-align:top; }
    .audit-plan-print th { background:#eff3f8; }
    .audit-plan-print .signatures { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:18px; margin-top:28px; }
    .audit-plan-print .signature { min-height:85px; border-top:1px solid #475569; padding-top:7px; }
    .audit-plan-print .print-actions { display:flex; justify-content:flex-end; gap:8px; margin-bottom:14px; }
    @media print {
        body.audit-plan-print-page { background:#fff!important; }
        body.audit-plan-print-page .app-sidebar,body.audit-plan-print-page .top-header-bar,
        body.audit-plan-print-page .print-actions { display:none!important; }
        body.audit-plan-print-page .main-wrapper { height:auto!important; overflow:visible!important; }
        body.audit-plan-print-page #main-content { display:block!important; min-height:0!important; overflow:visible!important; }
        .audit-plan-print { max-width:none; padding:0; }
        .audit-plan-print .print-day { break-inside:avoid; }
        .audit-plan-print tr { break-inside:avoid; }
    }
    @media(max-width:640px) {
        .audit-plan-print { padding:12px; }
        .audit-plan-print .print-grid,.audit-plan-print .signatures { grid-template-columns:1fr; }
    }
</style>
@endpush
@section('content')
@php
    $planData = $planData ?? ($plan->auditPlan ?? (method_exists($plan, 'planPayload') ? $plan->planPayload() : []));
    $leaderId = (string) ($header['auditTeamLeaderId'] ?? ($header['reviewerIds'][0] ?? ''));
    $preparedBy = $people->get($leaderId)?->fullName ?? 'Not recorded';
    $approvedById = (string) ($planData['approvedBy'] ?? '');
    $approvedBy = $people->get($approvedById)?->fullName;
    $unitNames = \App\Models\Department::whereIn('_id', app(\App\Services\QmsArchiveAccess::class)->ids($header['unitIds'] ?? []))
        ->get(['departmentName'])->pluck('departmentName')->all();
    $memberNames = \App\Models\User::whereIn('_id', app(\App\Services\QmsArchiveAccess::class)->ids($header['teamMemberIds'] ?? []))
        ->get(['fullName'])->pluck('fullName')->all();
    $dateLabel = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->format('F j, Y') : 'Not recorded';
@endphp
<article class="audit-plan-print">
    <div class="print-actions"><button type="button" class="plan-secondary" onclick="window.print()">Print / Save PDF</button></div>
    <header>
        <strong>UNIVERSITY OF SCIENCE AND TECHNOLOGY OF SOUTHERN PHILIPPINES</strong>
        <p>USTP Claveria · College of Engineering and Technology</p>
        <p>Document Code No.: FM-USTP-007-2</p>
        <h1>INTERNAL QUALITY AUDIT (IQA) PLAN</h1>
    </header>
    <div class="print-grid">
        <div class="print-field"><strong>IQA No.</strong>{{ $header['iqaNo'] ?? 'Not recorded' }}</div>
        <div class="print-field"><strong>Type</strong>{{ $header['auditType'] ?? 'Not recorded' }}</div>
        <div class="print-field"><strong>Date(s) of Audit</strong>{{ $dateLabel($header['scheduleStart'] ?? null) }} – {{ $dateLabel($header['scheduleEnd'] ?? null) }}</div>
        <div class="print-field"><strong>Campus</strong>{{ $header['campus'] ?? 'Claveria' }}</div>
        <div class="print-field"><strong>College</strong>{{ $header['college'] ?? 'CET' }}</div>
        <div class="print-field"><strong>Audit Coverage</strong>{{ implode(', ', $unitNames) ?: 'Not recorded' }}</div>
    </div>
    <h2>Reference Standards</h2>
    <ul>@forelse($header['referenceStandards'] ?? [] as $reference)<li>{{ $reference }}</li>@empty<li>Not recorded</li>@endforelse</ul>
    <h2>Objectives</h2>
    <ol>@forelse($header['objectives'] ?? [] as $objective)<li>{{ $objective }}</li>@empty<li>Not recorded</li>@endforelse</ol>
    <h2>Scope</h2>
    <ul>@forelse($header['scopeItems'] ?? [] as $scope)<li>{{ $scope }}</li>@empty<li>{{ $header['scope'] ?? 'Not recorded' }}</li>@endforelse</ul>
    <h2>Audit Team</h2>
    <p><strong>Audit Team Leader:</strong> {{ $preparedBy }}</p>
    <p><strong>Audit Team Members:</strong> {{ implode(', ', $memberNames) ?: 'Not recorded' }}</p>
    <h2>Audit Schedule</h2>
    @forelse($header['scheduleDays'] ?? [] as $day)
        @php
            $secretaryId = (string) ($day['secretaryId'] ?? '');
            $secretary = $people->get($secretaryId)?->fullName ?? 'Not recorded';
            $entries = collect($header['scheduleEntries'] ?? [])->where('date', $day['date'])->sortBy('startTime');
        @endphp
        <section class="print-day">
            <h3>Audit Schedule — {{ $dateLabel($day['date'] ?? null) }}</h3>
            <p><strong>Assigned Audit Secretary:</strong> {{ $secretary }}</p>
            <table><thead><tr><th>Time</th><th>Process / Area</th><th>Auditor</th><th>Auditee</th></tr></thead><tbody>
                @forelse($entries as $entry)
                    @php
                        $auditors = collect($entry['auditorIds'] ?? [])->map(fn ($id) => $people->get((string) $id)?->fullName)->filter()->implode(', ');
                        $auditees = \App\Models\Department::whereIn('_id', app(\App\Services\QmsArchiveAccess::class)->ids($entry['departmentIds'] ?? []))
                            ->get(['departmentName'])->pluck('departmentName')->implode(', ');
                    @endphp
                    <tr><td>{{ $entry['startTime'] ?? '' }}–{{ $entry['endTime'] ?? '' }}</td>
                        <td>{{ ($entry['processArea'] ?? '') ?: ucfirst($entry['type'] ?? 'schedule entry') }}
                            @if(!empty($entry['referenceDocuments']))<ul>@foreach($entry['referenceDocuments'] as $reference)<li>{{ $reference['code'] }} — {{ $reference['title'] }}</li>@endforeach</ul>@endif
                            @if(!empty($entry['applicableReferenceStandards']))<small>{{ implode('; ', $entry['applicableReferenceStandards']) }}</small>@endif
                        </td><td>{{ $auditors ?: '—' }}</td><td>{{ $auditees ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="4">No schedule entries.</td></tr>
                @endforelse
            </tbody></table>
        </section>
    @empty
        <p>No audit days are recorded.</p>
    @endforelse
    <div class="signatures">
        <div class="signature"><strong>Prepared by:</strong><p>{{ $preparedBy }}</p><small>Audit Team Leader</small></div>
        <div class="signature"><strong>Reviewed by:</strong><p>IQA Coordinator / QMR</p><small>No separate review record is defined in the current configured workflow.</small></div>
        <div class="signature"><strong>Approved by:</strong><p>{{ $approvedBy ?: 'No approval recorded' }}</p><small>{{ $approvedBy ? 'Configured approver · '.($planData['approvedAt'] ?? '') : 'Campus Director / Chancellor authority mapping requires institutional confirmation.' }}</small></div>
    </div>
</article>
@endsection
