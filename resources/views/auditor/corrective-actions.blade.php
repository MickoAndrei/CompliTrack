@extends('layouts.app')
@section('title', 'Corrective Actions')
@section('heading', 'Corrective Actions')
@section('subtitle', 'Review action plans, submitted evidence, and verification progress.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/corrective-actions.css') }}?v={{ filemtime(public_path('css/corrective-actions.css')) }}">
@endpush
@section('content')
<section class="car-page" x-data="correctiveActions" :aria-busy="loading">
    @include('auditor.audit-feedback')
    <div class="car-summary" aria-label="Corrective action summary">
        @foreach ([['total', 'Total Actions', 'clipboard-list'], ['inProgress', 'In Progress', 'clock'], ['awaitingVerification', 'Awaiting Verification', 'clipboard-check'], ['closed', 'Closed', 'circle-check']] as [$key, $label, $icon])
        <article class="car-metric"><div><p>{{ $label }}</p><strong x-text="summary?.{{ $key }} ?? '—'"></strong></div><span class="car-metric-icon" data-tone="{{ $key }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span></article>
        @endforeach
    </div>
    <section class="car-records" aria-label="Corrective action records">
        <div class="car-filters ct-filter-toolbar">
            <label class="car-search ct-filter-search"><span class="sr-only">Search corrective actions</span><i data-lucide="search" aria-hidden="true"></i><input type="search" aria-describedby="car-summary-note" x-model="search" @input.debounce.350ms="load(1)" maxlength="255" placeholder="Search audit item, department, auditee, or reference..."></label>
            <x-filter-popover>
            <label>Department<select aria-label="Filter by department" x-model="departmentId" @change="load(1)"><option value="">All departments</option><template x-for="unit in departments" :key="unit.id"><option :value="unit.id" x-text="unit.name"></option></template></select></label>
            <label>Status<select aria-label="Filter by status" x-model="status" @change="load(1)"><option value="">All statuses</option><option value="open">Issued / Open</option><option value="in_progress">In Progress</option><option value="awaiting_verification">Awaiting Verification</option><option value="returned_for_revision">Returned for Further Action</option><option value="closure_recommended">Closure Recommended</option><option value="atl_endorsed">ATL Concurrence Recorded</option><option value="pending_official_closure">Official Closure Pending</option><option value="officially_closed">Officially Closed</option><option value="closed">Legacy Closed</option></select></label>
            <label>Sort by<select x-model="sort" @change="load(1)"><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="due">Due date</option><option value="reference">Reference</option></select></label>
            <button type="button" class="car-secondary" @click="clearFilters()">Clear filters</button>
            </x-filter-popover>
        </div>
        <p id="car-summary-note" class="car-summary-note">Summary totals follow your search and department filter across all pages.</p>
        <p x-page-notice="'success'" role="status" x-show="notice" x-cloak x-text="notice"></p>
        <div x-page-notice role="alert" x-show="error" x-cloak><p x-text="error"></p><button type="button" class="car-secondary" @click="load()">Retry</button></div>
        <div x-show="initialLoading"><span class="sr-only" role="status">Loading corrective actions</span><x-dashboard-skeleton type="activity" /></div>
        <div class="car-list" x-show="!initialLoading && (!error || telemetryHasData)" x-cloak>
            <template x-for="row in rows" :key="row._id">
                <article class="car-record">
                    <div class="car-record-main">
                        <div class="car-record-heading">
                            <h3 x-text="row.auditItem"></h3>
                            <p class="car-reference" x-text="row.checkCode"></p>
                        </div>
                        <p class="car-assignment">
                            <span><i data-lucide="building-2" aria-hidden="true"></i><span x-text="row.departmentName"></span></span>
                            <span><i data-lucide="user-round" aria-hidden="true"></i><span x-text="row.auditeeName"></span></span>
                        </p>
                        <p class="car-finding" x-show="row.finding" x-text="row.finding"></p>
                    </div>
                    <div class="car-record-status">
                        <x-status-badge status="" class="car-status" ::data-status="row.displayStatus" x-text="row.statusLabel" />
                        <p class="car-record-due" x-text="row.dueDate ? `Due ${date(row.dueDate)}` : 'Due date not recorded'"></p>
                    </div>
                    <button type="button" class="car-secondary" @click="openDetails(row)" aria-haspopup="dialog">View Details<span class="sr-only" x-text="` for ${row.checkCode}`"></span></button>
                </article>
            </template>
            <div class="car-empty" x-show="!rows.length"><i data-lucide="clipboard-check" aria-hidden="true"></i><h3>No corrective actions match these filters</h3><p>Try another search, department, or status.</p><button type="button" class="car-secondary" @click="clearFilters()">Clear filters</button></div>
        </div>
        <x-pagination-controls compact total-expression="meta.total || 0" label="Corrective action pages" />
    </section>
    <dialog class="car-dialog" x-ref="details" aria-labelledby="car-details-title" @close="closeDetails()" @cancel="if (saving) $event.preventDefault()">
        <header class="car-dialog-header">
            <div>
                <h2 id="car-details-title">Corrective Action Details</h2>
                <p x-show="detail"><strong x-text="detail?.checkCode"></strong><span aria-hidden="true">·</span><span x-text="detail?.departmentName"></span></p>
            </div>
            <button type="button" class="car-close" aria-label="Close corrective action details" :disabled="saving" @click="$refs.details.close()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <div class="car-dialog-body">
            <p role="status" x-show="detailLoading">Loading corrective action details…</p>
            <p x-page-notice role="alert" x-show="detailError" x-text="detailError"></p>
            <template x-if="detail && !detailLoading"><div>
                <div class="car-detail-overview">
                    <div class="car-detail-title">
                        <h3 x-text="detail.auditItem"></h3>
                        <x-status-badge status="" class="car-status" ::data-status="detail.displayStatus" x-text="detail.statusLabel" />
                    </div>
                    <div class="car-detail-overview-footer">
                        <p x-show="detail.nextAction" x-text="detail.nextAction"></p>
                        <button type="button" class="car-secondary" @click="$refs.carEvidence.focus()">View evidence<span x-text="detail.evidence.length ? ' (' + detail.evidence.length + ')' : ''"></span></button>
                    </div>
                </div>
                <div class="car-detail-grid"><section class="car-detail-card car-card-finding"><h3>Finding Details</h3><dl><dt>Original finding</dt><dd x-text="detail.finding"></dd><dt>Applicable standard</dt><dd x-text="detail.referenceStandard || 'Not recorded'"></dd><dt>Auditor remarks</dt><dd x-text="detail.auditorRemarks || 'Not recorded'"></dd><dt>Assigned auditor</dt><dd x-text="detail.auditorName"></dd></dl></section><section class="car-detail-card car-card-auditee"><h3>Responsible Auditee</h3><dl><dt>Assigned person</dt><dd x-text="detail.auditeeName"></dd><dt>Department</dt><dd x-text="detail.departmentName"></dd><dt>Finding recorded</dt><dd x-text="date(detail.createdAt)"></dd><dt>Due date</dt><dd x-text="date(detail.dueDate)"></dd></dl></section></div>
                <template x-if="detail.carPart1">
                    <section class="car-detail-section car-detail-card car-card-audit">
                        <h3>CAR Part 1 — Audit Details</h3>
                        <dl>
                            <dt>Audit date</dt><dd x-text="date(detail.carPart1.auditDate)"></dd>
                            <dt>Audit scope</dt><dd x-text="detail.carPart1.scope"></dd>
                            <dt>Objective evidence</dt><dd x-text="detail.carPart1.evidence"></dd>
                        </dl>
                    </section>
                </template>
                <template x-if="detail.part2 && (detail.planReview || !['open', 'in_progress'].includes(detail.correctiveStatus))">
                    <section class="car-detail-section car-detail-card car-card-plan">
                        <h3>CAR Part 2 — Auditee Action Plan</h3>
                        <dl>
                            <dt>Root Cause Analysis (RCA)</dt><dd x-text="detail.part2.rootCause || 'Not recorded'"></dd>
                            <dt>Correction / Containment Action</dt><dd x-text="detail.part2.correction || 'Not recorded'"></dd>
                            <dt>Corrective Action Plan</dt><dd x-text="detail.part2.correctiveAction || 'Not recorded'"></dd>
                            <dt x-show="detail.planReview?.decision !== 'pending' && detail.part2.implementation">Implementation completed</dt><dd x-show="detail.planReview?.decision !== 'pending' && detail.part2.implementation" x-text="detail.part2.implementation"></dd>
                            <dt>Target date</dt><dd x-text="date(detail.part2.targetDate)"></dd>
                        </dl>
                        <template x-if="detail.canReviewPlan">
                            <form method="POST" :action="`/auditor/corrective-actions/${detail._id}/plan-review`">
                                @csrf
                                <input type="hidden" name="version" :value="detail.recordVersion">
                                <label>Review notes (required when returning the plan)<textarea name="remarks" maxlength="5000" rows="3"></textarea></label>
                                <div class="car-verification-actions workflow-actions">
                                    <button type="submit" class="car-secondary" name="decision" value="return">Return for revision</button>
                                    <button type="submit" class="car-primary" name="decision" value="approve">Approve plan</button>
                                </div>
                            </form>
                        </template>
                    </section>
                </template>
                <section class="car-detail-section car-detail-card car-evidence-section" x-ref="carEvidence" tabindex="-1" aria-labelledby="car-evidence-heading"><h3 id="car-evidence-heading">Attached evidence and responses</h3><p class="car-summary-note">Evidence submissions require auditor review. Submission alone does not close a corrective action.</p>
                    <template x-for="(response, index) in detail.responses" :key="index"><article class="car-response"><strong x-text="label(response.method)"></strong><small x-show="response.immediateCorrection">Immediate correction evidence</small><p x-text="response.reference"></p><p x-text="response.notes"></p><p x-show="response.availability" x-text="`Reported availability: ${label(response.availability)}. Physical inspection must be verified separately.`"></p><small x-text="`${date(response.at)} · ${response.actor || 'Actor not recorded'}`"></small></article></template>
                    <ul class="car-files" x-show="detail.evidence.length">
                        <template x-for="file in detail.evidence" :key="file.id">
                            <li>
                                <div class="car-file-summary">
                                    <svg class="car-file-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/></svg>
                                    <div>
                                        <strong x-text="file.name"></strong>
                                        <small x-show="detail.immediateCorrectionArchiveIds?.includes(file.id)">Immediate correction evidence</small>
                                    </div>
                                </div>
                                <a x-show="file.canDownload" :href="`/api/v1/documents/${file.id}/download`" :data-file-name="file.name" data-evidence-preview class="car-secondary">Preview evidence</a>
                                <small x-show="!file.canDownload">File preview is not permitted</small>
                            </li>
                        </template>
                    </ul>
                    <p x-show="!detail.responses.length && !detail.evidence.length">No permitted corrective evidence is recorded.</p>
                </section>
                <section class="car-detail-section car-detail-card car-card-timeline"><h3>CAR Status Timeline</h3><p class="car-summary-note">Recorded events include available timestamps and actors. Pending stages are expectations, not completed events.</p><ol class="car-timeline"><template x-for="(event, index) in detail.timeline" :key="index"><li :data-state="event.returned ? 'returned' : event.state"><span class="car-timeline-dot" aria-hidden="true"></span><div><strong x-text="event.label"></strong><span class="car-stage" x-text="event.returned ? 'Returned for revision' : ({current:'Current',completed:'Completed',upcoming:'Pending'}[event.state] || event.state)"></span><p x-text="event.kind === 'upcoming' ? 'Not yet recorded' : `${date(event.at)} · ${event.actor || 'Actor not recorded'}${event.role ? ` (${event.role})` : ''}`"></p><p x-show="event.remarks" x-text="event.remarks"></p></div></li></template></ol></section>
                <section class="car-detail-section car-detail-card car-card-verification"><h3>Effectiveness Verification</h3><p class="car-summary-note">Record whether the implemented actions corrected the problem and addressed its root cause. A pass goes to the ATL for concurrence. A fail returns the CAR to the auditee.</p>
                    <template x-for="(attempt, index) in (detail.verificationHistory || [])" :key="attempt.id || index">
                        <article class="car-verification-entry">
                            <div class="car-verification-entry-header">
                                <strong class="car-verification-result" :data-result="attempt.result" x-text="attempt.result === 'pass' ? 'Pass — effective' : 'Fail — further action required'"></strong>
                                <small class="car-verification-meta">
                                    <span x-text="label(attempt.method)"></span>
                                    <time :datetime="attempt.verifiedAt" x-text="date(attempt.verifiedAt)"></time>
                                </small>
                            </div>
                            <p x-show="attempt.remarks" x-text="attempt.remarks"></p>
                            <p x-show="attempt.additionalAction"><strong>Further action</strong> <span x-text="attempt.additionalAction"></span></p>
                        </article>
                    </template>
                    <form @submit.prevent="submitTransition()" x-show="detail.canVerify || detail.allowedTransitions.length">
                        <div x-show="detail.canVerify" class="car-verification-grid"><label>Result<select x-model="verificationResult" :disabled="saving"><option value="pass">Pass — recommend closure</option><option value="fail">Fail — further action required</option></select></label><label>Verification method<select x-model="verificationMethod" :disabled="saving"><option value="documentary">Documentary review</option><option value="on-site">On-site verification</option><option value="physical-original">Physical-original verification</option><option value="interview-process">Process demonstration / interview</option></select></label></div>
                        <label>Verification / action notes<textarea x-model="remarks" maxlength="5000" rows="3" :required="detail.canVerify || detail.correctiveStatus !== 'open'" :disabled="saving" placeholder="Record evidence reviewed, checks performed, effectiveness and the factual outcome."></textarea></label>
                        <label x-show="detail.canVerify && verificationResult === 'fail'">Further action required<textarea x-model="additionalAction" maxlength="5000" rows="3" :required="detail.canVerify && verificationResult === 'fail'" :disabled="saving"></textarea></label>
                        <div class="car-verification-actions"><button type="submit" class="car-primary" :disabled="saving" x-text="saving ? 'Saving…' : (detail.canVerify ? (verificationResult === 'pass' ? 'Recommend closure' : 'Return for further action') : actionLabel(detail.allowedTransitions[0]))"></button></div>
                    </form>
                    <p x-show="!detail.canVerify && !detail.allowedTransitions.length && !detail.officialClosure" x-text="detail.transitionExplanation || detail.nextAction"></p>
                </section>
                <template x-if="detail.officialClosure">
                    <section class="car-detail-section car-detail-card car-card-closure">
                        <h3>Official Closure</h3>
                        <dl>
                            <dt>Actual closed-out date</dt><dd x-text="date(detail.officialClosure.closedDate)"></dd>
                            <dt>Signed closure approval reference</dt><dd x-text="detail.officialClosure.approvalReference"></dd>
                            <dt>Recorded by</dt><dd x-text="detail.officialClosure.recordedByName"></dd>
                            <dt>Closure remarks</dt><dd x-text="detail.officialClosure.remarks"></dd>
                        </dl>
                    </section>
                </template>
            </div></template>
        </div>
    </dialog>
</section>
@include('auditee.evidence-preview-modal')
@endsection
