@extends('layouts.app')
@section('title', 'Corrective Actions')
@section('heading', 'Corrective Actions')
@section('subtitle', 'Monitor findings, submitted evidence, and verification progress.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/corrective-actions.css') }}?v={{ filemtime(public_path('css/corrective-actions.css')) }}">
@endpush
@section('content')
<section class="car-page" x-data="correctiveActions" :aria-busy="loading">
    <div class="car-summary" aria-label="Corrective action summary">
        @foreach ([['total', 'Total Actions', 'clipboard-list'], ['inProgress', 'In Progress', 'clock'], ['awaitingVerification', 'Awaiting Verification', 'clipboard-check'], ['closed', 'Closed', 'circle-check']] as [$key, $label, $icon])
        <article class="car-metric"><div><p>{{ $label }}</p><strong x-text="summary?.{{ $key }} ?? '—'"></strong></div><span class="car-metric-icon" data-tone="{{ $key }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span></article>
        @endforeach
    </div>
    <div class="car-records">
        <header class="car-section-heading"><h2>Corrective Action Register</h2><span x-text="`${meta.total || 0} records`"></span></header>
        <div class="car-filter-tabs" role="group" aria-label="Corrective action status">
            @foreach (['' => 'All Actions', 'open' => 'Open', 'in_progress' => 'In Progress', 'awaiting_verification' => 'Awaiting Verification', 'returned_for_revision' => 'Returned for Revision', 'closed' => 'Closed'] as $value => $label)
                <button type="button" :aria-pressed="status === @js($value)" @click="status = @js($value); load(1)">{{ $label }}</button>
            @endforeach
        </div>
        <div class="car-filters">
            <label class="car-search"><span class="sr-only">Search corrective actions</span><i data-lucide="search" aria-hidden="true"></i><input type="search" x-model="search" @input.debounce.350ms="load(1)" maxlength="255" placeholder="Search audit item, department, auditee, or reference..."></label>
            <label><span class="sr-only">Department</span><select aria-label="Filter by department" x-model="departmentId" @change="load(1)"><option value="">All departments</option><template x-for="unit in departments" :key="unit.id"><option :value="unit.id" x-text="unit.name"></option></template></select></label>
            <button type="button" class="car-secondary" @click="clearFilters()">Clear filters</button>
        </div>
        <p class="car-summary-note">Summary totals follow your search and department filter across all pages.</p>
        <p x-page-notice="'success'" role="status" x-show="notice" x-cloak x-text="notice"></p>
        <div x-page-notice role="alert" x-show="error" x-cloak><p x-text="error"></p><button type="button" class="car-secondary" @click="load()">Retry</button></div>
        <div x-show="loading"><span class="sr-only" role="status">Loading corrective actions</span><x-dashboard-skeleton type="activity" /></div>
        <div class="car-list" x-show="!loading && !error" x-cloak>
            <div class="car-table-scroll" x-show="rows.length" tabindex="0" aria-label="Corrective action register">
                <table class="car-table"><thead><tr><th scope="col">Reference / Audit Item</th><th scope="col">Department / Auditee</th><th scope="col">Target Date</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
                    <template x-for="row in rows" :key="row._id"><tr>
                        <td><strong class="car-table-code" x-text="row.checkCode || 'Not recorded'"></strong><span class="car-table-item" x-text="row.auditItem"></span></td>
                        <td><strong x-text="row.departmentName"></strong><small x-text="row.auditeeName"></small></td>
                        <td x-text="row.dueDate ? shortDate(row.dueDate) : 'Not recorded'"></td>
                        <td><x-status-badge status="" class="car-status" ::data-status="row.displayStatus" x-text="row.statusLabel" /></td>
                        <td><button type="button" class="car-secondary" @click="openDetails(row)" aria-haspopup="dialog">View Details <span aria-hidden="true">→</span><span class="sr-only" x-text="` for ${row.checkCode}`"></span></button></td>
                    </tr></template>
                </tbody></table>
            </div>
            <div class="car-empty" x-show="!rows.length"><i data-lucide="clipboard-check" aria-hidden="true"></i><h3>No corrective actions match these filters</h3><p>Try another search, department, or status.</p><button type="button" class="car-secondary" @click="clearFilters()">Clear filters</button></div>
        </div>
        <x-pagination-controls label="Corrective action pages" />
    </div>
    <dialog class="car-dialog" x-ref="details" aria-labelledby="car-details-title" @close="closeDetails()" @cancel="if (saving) $event.preventDefault()">
        <header class="car-dialog-header"><div><h2 id="car-details-title">Corrective Action Details</h2><p x-text="detail ? `${detail.checkCode} · ${detail.departmentName}` : 'Loading audit item…'"></p></div><button type="button" class="car-close" aria-label="Close corrective action details" :disabled="saving" @click="$refs.details.close()">×</button></header>
        <div class="car-dialog-body">
            <p role="status" x-show="detailLoading">Loading corrective action details…</p>
            <p x-page-notice role="alert" x-show="detailError" x-text="detailError"></p>
            <template x-if="detail && !detailLoading"><div>
                <div class="car-detail-meta">
                    <div><span>Department</span><strong x-text="detail.departmentName"></strong></div><div><span>Assigned auditee</span><strong x-text="detail.auditeeName"></strong></div><div><span>Target date</span><strong x-text="shortDate(detail.dueDate)"></strong></div><div><span>Status</span><x-status-badge status="" class="car-status" ::data-status="detail.displayStatus" x-text="detail.statusLabel" /></div>
                </div>
                <div class="car-detail-tabs" role="group" aria-label="Corrective action details">
                    @foreach (['overview' => 'Overview', 'action' => 'Corrective Action', 'evidence' => 'Evidence', 'verification' => 'Verification', 'history' => 'History'] as $value => $label)
                        <button type="button" :aria-pressed="detailTab === @js($value)" @click="detailTab = @js($value)">{{ $label }}</button>
                    @endforeach
                </div>
                <section x-show="detailTab === 'overview'" class="car-tab-panel">
                    <div class="car-finding-panel"><span>Non-conformance / Finding</span><h3 x-text="detail.auditItem"></h3><p x-show="detail.finding !== detail.auditItem" x-text="detail.finding"></p></div>
                    <div class="car-detail-grid"><section><h3>Audit Information</h3><dl><dt>Applicable standard</dt><dd x-text="detail.referenceStandard || 'Not recorded'"></dd><dt>Auditor remarks</dt><dd x-text="detail.auditorRemarks || 'Not recorded'"></dd><dt>Assigned auditor</dt><dd x-text="detail.auditorName"></dd></dl></section><section><h3>Responsible Auditee</h3><dl><dt>Assigned person</dt><dd x-text="detail.auditeeName"></dd><dt>Department</dt><dd x-text="detail.departmentName"></dd><dt>Finding recorded</dt><dd x-text="date(detail.createdAt)"></dd><dt>Due date</dt><dd x-text="date(detail.dueDate)"></dd></dl></section></div>
                </section>
                <section x-show="detailTab === 'action'" class="car-tab-panel"><h3>Required corrective action</h3><p class="car-next-action" x-text="detail.nextAction"></p><p class="car-summary-note">Corrective submissions and verification records are available in the Evidence and History sections.</p><button type="button" class="car-secondary" @click="detailTab = 'evidence'">View submitted evidence</button></section>
                <section class="car-tab-panel" x-show="detailTab === 'evidence'"><h3>Permitted Evidence</h3><p class="car-summary-note">Evidence submissions require auditor review. Submission alone does not close a corrective action.</p>
                    <template x-for="(response, index) in detail.responses" :key="index"><article class="car-response"><strong x-text="label(response.method)"></strong><p x-text="response.reference"></p><p x-text="response.notes"></p><p x-show="response.availability" x-text="`Reported availability: ${label(response.availability)}. Physical inspection must be verified separately.`"></p><p x-show="response.review?.feedback" x-text="response.review?.feedback"></p><small x-text="`${date(response.at)} · ${response.actor || 'Actor not recorded'}`"></small></article></template>
                    <ul class="car-files"><template x-for="file in detail.evidence" :key="file.id"><li><span x-text="file.name"></span><a x-show="file.canDownload" :href="`/api/v1/documents/${file.id}/download`" :data-file-name="file.name" data-evidence-preview class="car-secondary">Preview evidence</a><small x-show="!file.canDownload">File preview is not permitted</small></li></template></ul>
                    <p x-show="!detail.responses.length && !detail.evidence.length">No permitted corrective evidence is recorded.</p>
                </section>
                <section class="car-tab-panel" x-show="detailTab === 'history'"><h3>CAR Status Timeline</h3><p class="car-summary-note">Recorded events include available timestamps and actors. Pending stages are expectations, not completed events.</p><ol class="car-timeline"><template x-for="(event, index) in detail.timeline" :key="index"><li :data-state="event.returned ? 'returned' : event.state"><span class="car-timeline-dot" aria-hidden="true"></span><div><strong x-text="event.label"></strong><span class="car-stage" x-text="event.returned ? 'Returned for revision' : ({current:'Current',completed:'Completed',upcoming:'Pending'}[event.state] || event.state)"></span><p x-text="event.kind === 'upcoming' ? 'Not yet recorded' : `${date(event.at)} · ${event.actor || 'Actor not recorded'}${event.role ? ` (${event.role})` : ''}`"></p><p x-show="event.remarks" x-text="event.remarks"></p></div></li></template></ol></section>
                <section class="car-tab-panel" x-show="detailTab === 'verification'"><h3>Auditor Verification</h3><p class="car-summary-note">Only the assigned auditor in the authorized department can use the existing CAR transitions. Record the verification performed before closure.</p>
                    <form @submit.prevent="submitTransition()" x-show="detail.allowedTransitions.length"><label>Verification / action notes<textarea x-model="remarks" maxlength="5000" rows="3" :required="detail.allowedTransitions[0] !== 'in_progress'" :disabled="saving" placeholder="Record evidence reviewed, checks performed, and the outcome."></textarea></label><div class="car-verification-actions"><button type="submit" class="car-primary" :disabled="saving" x-text="saving ? 'Saving…' : actionLabel(detail.allowedTransitions[0])"></button></div></form>
                    <p x-show="!detail.allowedTransitions.length" x-text="detail.transitionExplanation || 'No transition is available with your current permissions. Contact the authorized assigned auditor.'"></p>
                </section>
            </div></template>
        </div>
        <footer class="car-dialog-footer"><span x-text="detail?.checkCode || 'Corrective action record'"></span><button type="button" class="car-secondary" :disabled="saving" @click="$refs.details.close()">Close</button></footer>
    </dialog>
</section>
@include('auditee.evidence-preview-modal')
@endsection
