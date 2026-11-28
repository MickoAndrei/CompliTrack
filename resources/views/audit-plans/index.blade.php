@extends('layouts.app')
@section('title', 'Audit Plans')
@section('heading', 'Audit Plans')
@section('subtitle', 'Prepare audit plans and record explicit approval before assigning auditors.')
@push('styles')<link rel="stylesheet" href="{{ asset('css/audit-plans.css') }}?v={{ filemtime(public_path('css/audit-plans.css')) }}">@endpush
@section('content')
<section class="plan-page attention-page" x-data="auditPlans" :aria-busy="loading">
    <p x-page-notice role="alert" x-show="error" x-text="error"></p><p x-page-notice x-show="notice" x-text="notice"></p>
    <div class="attention-stats" aria-label="Audit plan summary" x-show="!preparing" :class="{'is-loading': loading}">
        @foreach ([['', 'Total Plans', 'clipboard-list', 'blue'], ['submitted', 'Pending Approval', 'clock', 'purple'], ['accepted', 'Approved', 'clipboard-check', 'blue'], ['returned', 'Returned', 'undo-2', 'danger']] as [$key, $label, $icon, $color])
            <article class="metric-stat-card"><div class="metric-info"><span class="metric-label">{{ $label }}</span><strong class="metric-number color-dark" x-text="loading ? '—' : countStatus('{{ $key }}')"></strong></div><div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div></article>
        @endforeach
    </div>
    <div class="plan-register" x-show="!preparing">
    <div class="attention-tabs" role="group" aria-label="Plan status">
        @foreach (['' => 'All Plans', 'draft' => 'Draft', 'submitted' => 'Pending Approval', 'accepted' => 'Approved', 'returned' => 'Returned'] as $key => $label)
            <button type="button" @click="statusFilter = '{{ $key }}'; page = 1" :aria-pressed="statusFilter === '{{ $key }}'" :class="{'is-active': statusFilter === '{{ $key }}'}">{{ $label }}</button>
        @endforeach
    </div>
    <div class="plan-filter-toolbar">
        <div class="attention-log-filters plan-filter-group">
            <label>Search audit plans<input type="search" placeholder="Search title or reference…" x-model="search" @input="page = 1"></label>
            <label>Filter by unit<select x-model="unitFilter" @change="page = 1"><option value="">All units</option><template x-for="unit in data.units" :key="unit.id"><option :value="unit.id" x-text="unit.name"></option></template></select></label>
            <label>Sort by<select x-model="sortBy" @change="page = 1"><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="title">Title A–Z</option></select></label>
        </div>
        <button type="button" class="plan-primary plan-prepare-button" x-cloak x-show="data.canPrepare" :disabled="loading || saving" @click="startPlan()"><i data-lucide="plus" aria-hidden="true"></i> Prepare Audit Plan</button>
    </div>
    <div class="plan-results">
    <p class="plan-loading-status" role="status" x-show="loading">Loading audit plans…</p>
    <div class="attention-empty" x-cloak x-show="!loading && !error && !filteredPlans.length"><i data-lucide="search-x" aria-hidden="true"></i><h3>No matching audit plans</h3><p>Try another filter.</p></div>
    <div class="attention-table-wrap" x-show="loading || filteredPlans.length">
        <table class="attention-log-table audit-plans-table"><thead><tr><th>Audit Plan</th><th>IQA No.</th><th>Audit Type</th><th>Covered Units</th><th>Schedule</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
            @for ($row = 0; $row < 5; $row++)
                <tr class="plan-skeleton-row" x-show="loading" aria-hidden="true">
                    <td><span class="plan-skeleton"></span><span class="plan-skeleton plan-skeleton-short"></span></td>
                    <td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td>
                </tr>
            @endfor
            <template x-for="row in visiblePlans" :key="row.id"><tr x-show="!loading">
                <td data-label="Audit Plan"><strong x-text="row.title"></strong><small x-text="row.reference"></small></td>
                <td data-label="IQA No." x-text="row.plan.header.iqaNo || '—'"></td>
                <td data-label="Audit Type" x-text="row.plan.header.auditType || '—'"></td>
                <td data-label="Covered Units" x-text="unitNames(row)"></td>
                <td data-label="Schedule" x-text="schedule(row)"></td>
                <td data-label="Status"><span class="plan-state" :class="'plan-state-' + row.plan.status" x-text="row.stateLabel"></span></td>
                <td data-label="Actions"><button type="button" class="plan-action-trigger" @click="togglePlanMenu(row, $el)" aria-haspopup="menu" :aria-expanded="planMenuTarget?.id === row.id" :aria-label="`Actions for ${row.title}`"><span aria-hidden="true">&#8942;</span></button></td>
            </tr></template>
        </tbody></table>
    </div>
    <div class="plan-action-menu" x-ref="planMenu" x-cloak x-show="planMenuTarget" role="menu" aria-label="Audit plan actions" @keydown="planMenuKey($event)" @keydown.escape.prevent="closePlanMenu()" @click.outside="if (!$event.target.closest('.plan-action-trigger')) closePlanMenu(false)">
        <button role="menuitem" type="button" @click="runPlanMenuAction('details')">View details</button>
        <button role="menuitem" type="button" x-show="planMenuTarget?.plan?.status === 'draft' && planMenuTarget?.canEdit" @click="runPlanMenuAction('edit')">Continue Draft</button>
        <button role="menuitem" class="plan-action-delete" type="button" x-show="planMenuTarget?.canDelete" @click="runPlanMenuAction('delete')">Delete Audit Plan</button>
    </div>
    </div>
    <nav class="attention-pagination" aria-label="Audit plan pages" x-cloak x-show="loading || (!error && filteredPlans.length)" :style="loading ? 'visibility:hidden' : ''">
        <span x-text="`${filteredPlans.length} record${filteredPlans.length === 1 ? '' : 's'} · Page ${page} of ${lastPage}`"></span>
        <div><x-page-size model="perPage" change="page = 1" /><button type="button" class="attention-button" @click="page--" :disabled="page <= 1">Previous</button><button type="button" class="attention-button" @click="page++" :disabled="page >= lastPage">Next</button></div>
    </nav>
    <p class="plan-note">Only explicitly approved plans are available for new auditor assignments. Approval requires explicit permission.</p>
    </div>
    <dialog class="plan-editor plan-details" x-ref="details" aria-labelledby="plan-details-heading" @cancel="if (saving) $event.preventDefault()">
        <template x-if="detailRow"><article x-data="{ get row() { return detailRow } }">
            <header class="plan-toolbar"><div class="plan-details-title"><h2 id="plan-details-heading" x-text="row.plan.status === 'draft' ? row.title.replace(/^Draft\s+/i, '') : row.title"></h2><span class="plan-state" :class="'plan-state-' + row.plan.status" x-text="row.stateLabel"></span><small x-text="row.reference"></small></div><button type="button" class="plan-details-close" aria-label="Close audit plan details" :disabled="saving" @click="$refs.details.close()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12" /></svg></button></header>
            <div class="plan-details-body">
            <p x-page-notice role="alert" x-show="error" x-text="error"></p>
            <p x-page-notice x-show="notice" x-text="notice"></p>
            <dl class="plan-summary"><dt>Scope</dt><dd x-text="row.plan.header.scope"></dd><dt>Criteria</dt><dd x-text="row.plan.header.criteria"></dd><dt>Schedule</dt><dd x-text="row.plan.header.scheduleStart + ' to ' + row.plan.header.scheduleEnd"></dd><dt>Covered units</dt><dd x-text="row.plan.header.unitIds.map(id => data.units.find(unit => unit.id === id)?.name || id).join(', ')"></dd><dt>Authorized Audit Team Leaders</dt><dd x-text="row.plan.header.reviewerIds.map(id => data.reviewers.find(person => person.id === id)?.name || id).join(', ')"></dd><dt>Independence procedure</dt><dd x-text="row.plan.header.procedureReference"></dd></dl>
            <section class="plan-review-preview" x-show="row.plan.header.iqaNo">
                <h3 x-text="`${row.plan.header.iqaNo} · ${row.plan.header.auditType}`"></h3>
                <p><strong>Reference standards:</strong> <span x-text="(row.plan.header.referenceStandards || []).join(' · ')"></span></p>
                <p><strong>Objectives:</strong> <span x-text="(row.plan.header.objectives || []).join(' · ')"></span></p>
                <p><strong>Audit Team Members:</strong> <span x-text="(row.plan.header.teamMemberIds || []).map(id => data.teamMembers.find(person => person.id === id)?.name || id).join(', ')"></span></p>
                <template x-for="day in row.plan.header.scheduleDays || []" :key="day.date">
                    <section><h4 x-text="`Audit Schedule · ${day.date}`"></h4><p><strong>Audit Secretary:</strong> <span x-text="personName(day.secretaryId)"></span></p>
                        <div class="plan-schedule-scroll"><table class="plan-schedule-table"><thead><tr><th>Time</th><th>Process / Area</th><th>Auditor(s)</th><th>Auditee(s)</th></tr></thead><tbody>
                            <template x-for="entry in (row.plan.header.scheduleEntries || []).filter(item => item.date === day.date)" :key="entry.id"><tr>
                                <td x-text="`${entry.startTime}–${entry.endTime}`"></td><td x-text="entry.processArea || (entry.type === 'break' ? 'Break' : 'Meeting')"></td>
                                <td x-text="(entry.auditorIds || []).map(id => personName(id)).join(', ') || '—'"></td>
                                <td x-text="(entry.departmentIds || []).map(id => unitName(id)).join(', ') || '—'"></td>
                            </tr></template>
                        </tbody></table></div>
                    </section>
                </template>
            </section>
            <p role="note" x-show="row.legacyWarning" x-text="row.legacyWarning"></p><section class="plan-history" aria-labelledby="plan-history-heading"><h3 id="plan-history-heading">Decision and revision history</h3><p x-show="!(row.plan.history || []).length">No decisions or revisions recorded yet.</p><template x-for="(entry, index) in row.plan.history" :key="index"><p><strong x-text="entry.decision"></strong> · <span x-text="entry.actorName"></span> · <time  :datetime="entry.at" :title="entry.at" x-text="date(entry.at, {precise:true})"></time><br><span x-text="entry.remarks"></span></p></template></section>
            <div class="plan-actions"><a class="plan-secondary" :href="'/audit-plans/' + row.id + '/print'" target="_blank" rel="noopener">Print / Save PDF</a><button type="button" class="plan-secondary" x-show="row.canEdit" :disabled="saving" @click="$refs.details.close(); edit(row)">Edit Draft</button><button type="button" class="plan-secondary" x-show="row.canRevise" :disabled="saving" @click="beginRevision(row)">Revise Plan</button><button type="button" class="plan-secondary" x-show="row.canGenerateAssignments" :disabled="saving || generating" @click="generateAssignments(row)" x-text="generating ? 'Generating…' : 'Retry schedule assignments'"></button></div>
            <form class="plan-action-form" x-show="row.canEdit || row.canDecide" @submit.prevent>
                <label>Remarks<textarea x-model="remarks[row.id]" required maxlength="3000" rows="2"></textarea></label>
                <div class="plan-actions">
                    <button type="submit" class="plan-primary" x-show="row.canEdit" :disabled="saving" @click="if ($el.form.reportValidity()) act(row, 'submit')">Submit for Approval</button>
                    <button type="submit" class="plan-secondary" x-show="row.canDecide" :disabled="saving" @click="if ($el.form.reportValidity()) act(row, 'return')">Return for Revision</button>
                    <button type="submit" class="plan-primary" x-show="row.canDecide" :disabled="saving" @click="if ($el.form.reportValidity()) act(row, 'approve')">Approve Plan</button>
                </div>
                <p class="plan-note" x-show="row.canRevise">Revising removes this plan from new assignment choices until it is approved again. Existing assignments retain their approved snapshot.</p>
            </form>
            </div>
        </article></template>
    </dialog>
    <dialog class="plan-prepare-screen plan-prepare-dialog" x-ref="prepareDialog" aria-labelledby="plan-editor-title" @cancel="if (saving) $event.preventDefault(); else exitEditor()">
        <header class="plan-page-heading"><div><h1 id="plan-editor-title" x-text="editing ? 'Edit Internal Quality Audit Plan' : 'Prepare Internal Quality Audit Plan'"></h1><p>Define the audit details, coverage, criteria, team, and schedule for your internal quality audit.</p></div><button type="button" class="plan-details-close" aria-label="Close audit plan editor" :disabled="saving" @click="exitEditor()">×</button></header>
        <div class="plan-prepare-dialog-content">
        <nav class="plan-steps" aria-label="Audit plan preparation sections">
            <template x-for="(label, index) in stepLabels" :key="label"><button type="button" :class="{'is-active': step === index, 'is-complete': step > index}" :aria-current="step === index ? 'step' : null" @click="step = index"><span x-text="`${index + 1}. ${label}`"></span></button></template>
        </nav>
        <form class="plan-wizard" @submit.prevent>
            <p x-page-notice class="plan-wizard-notice" role="alert" x-show="error" x-text="error"></p>
            <p x-page-notice class="plan-wizard-notice plan-wizard-success" role="status" x-show="notice" x-text="notice"></p>
            <section class="plan-wizard-panel" x-show="step === 0" x-ref="step0">
                <header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">01</span><div><h2>Audit Details</h2><p>Set the audit reference, dates, and authorized USTP Claveria CET coverage.</p></div></header>
                <div class="plan-field-grid">
                    <label><span class="plan-label-title">IQA No. <span aria-hidden="true">*</span></span><input type="text" x-model.trim="draft.iqaNo" placeholder="Enter a unique IQA reference number" maxlength="32"></label>
                    <label><span class="plan-label-title">Audit Type <span aria-hidden="true">*</span></span><select x-model="draft.auditType"><option value="Regular / Full">Regular / Full</option><option value="Special">Special</option></select></label>
                    <label><span class="plan-label-title">Audit Start Date <span aria-hidden="true">*</span></span><input class="plan-date-input" type="date" x-model="draft.scheduleStart" :max="draft.scheduleEnd || null" @click="$el.showPicker?.()"></label>
                    <label><span class="plan-label-title">Audit End Date <span aria-hidden="true">*</span></span><input class="plan-date-input" type="date" x-model="draft.scheduleEnd" :min="draft.scheduleStart || null" @click="$el.showPicker?.()"></label>
                    <label><span class="plan-label-title">Campus <span aria-hidden="true">*</span></span><input type="text" value="Claveria" readonly></label>
                    <label><span class="plan-label-title">College / Audit Coverage <span aria-hidden="true">*</span></span><input type="text" value="College of Engineering and Technology (CET)" readonly></label>
                </div>
                <div class="plan-field-block">
                    <div class="plan-field-heading"><strong>Departments / Offices Covered <span aria-hidden="true">*</span></strong><button type="button" class="plan-text-button" @click="draft.unitIds = data.units.map(item => item.id)">Select all authorized CET units</button></div>
                    <div class="plan-selection-list">
                        <template x-for="item in data.units" :key="item.id"><label class="plan-check-option"><input type="checkbox" :value="item.id" :checked="draft.unitIds.includes(item.id)" @change="toggleSelection('unitIds', item.id)"><span x-text="item.name"></span></label></template>
                        <p class="plan-note" x-show="!data.units.length">No authorized Claveria CET departments or offices are available.</p>
                    </div>
                </div>
                <p class="plan-info-note" x-show="editing?.legacyArchive">This historical plan remains linked to a controlled QMS archive record. Classification details are retained for the archive-linked history.</p>
            </section>
            <section class="plan-wizard-panel" x-show="step === 1" x-ref="step1">
                <header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">02</span><div><h2>Criteria &amp; Scope</h2><p>Choose reference standards and define objectives and audited processes.</p></div></header>
                <label class="plan-search-label"><span class="plan-label-title">Reference Standards <span aria-hidden="true">*</span></span><input type="search" x-model="standardSearch" placeholder="Search reference standards"></label>
                <div class="plan-selection-list plan-standard-list"><template x-for="standard in data.referenceStandards.filter(item => item.toLowerCase().includes(standardSearch.trim().toLowerCase()))" :key="standard"><label class="plan-check-option"><input type="checkbox" :value="standard" :checked="draft.referenceStandards.includes(standard)" @change="toggleSelection('referenceStandards', standard)"><span x-text="standard"></span></label></template></div>
                <div class="plan-custom-reference"><label>Additional Reference Standard<input type="text" x-model.trim="newStandard" maxlength="200" placeholder="Enter an authorized additional reference standard"></label><button type="button" class="plan-secondary" @click="addStandard()">Add Reference</button></div>
                <div class="plan-chip-list"><template x-for="standard in draft.referenceStandards" :key="standard"><span class="plan-chip"><span x-text="standard"></span><button type="button" @click="toggleSelection('referenceStandards', standard)" :aria-label="'Remove ' + standard">×</button></span></template></div>
                <div class="plan-repeat-section"><div class="plan-field-heading"><strong>Audit Objectives <span aria-hidden="true">*</span></strong><button type="button" class="plan-secondary" @click="draft.objectives.push('')">＋ Add Objective</button></div>
                    <template x-for="(objective, index) in draft.objectives" :key="`objective-${index}`"><div class="plan-repeat-row"><span x-text="index + 1"></span><textarea x-model="draft.objectives[index]" maxlength="2000" placeholder="Describe an audit objective" rows="2"></textarea><button type="button" class="plan-remove" @click="draft.objectives.splice(index, 1)" :aria-label="`Remove objective ${index + 1}`">Remove</button></div></template>
                </div>
                <div class="plan-repeat-section"><div class="plan-field-heading"><strong>Audit Scope <span aria-hidden="true">*</span></strong><button type="button" class="plan-secondary" @click="draft.scopeItems.push('')">＋ Add Scope</button></div>
                    <template x-for="(scopeItem, index) in draft.scopeItems" :key="`scope-${index}`"><div class="plan-repeat-row"><span x-text="index + 1"></span><textarea x-model="draft.scopeItems[index]" maxlength="1000" placeholder="Describe a process, department, or activity in scope" rows="2"></textarea><button type="button" class="plan-remove" @click="draft.scopeItems.splice(index, 1)" :aria-label="`Remove scope item ${index + 1}`">Remove</button></div></template>
                </div>
            </section>
            <section class="plan-wizard-panel" x-show="step === 2" x-ref="step2">
                <header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">03</span><div><h2>Audit Team</h2><p>The authenticated Audit Team Leader prepares this plan. Select active auditors within the authorized organizational scope.</p></div></header>
                <div class="plan-team-leader"><span>Audit Team Leader (ATL)</span><strong x-text="personName(draft.auditTeamLeaderId)"></strong><small>Identified from the authenticated account and existing ATL permissions.</small></div>
                <label class="plan-search-label">Search Audit Team Members<input type="search" x-model="memberSearch" placeholder="Search active audit team members"></label>
                <div class="plan-selection-list plan-team-list"><template x-for="person in data.teamMembers.filter(item => item.name.toLowerCase().includes(memberSearch.trim().toLowerCase()))" :key="person.id"><label class="plan-check-option"><input type="checkbox" :value="person.id" :checked="draft.teamMemberIds.includes(person.id)" @change="toggleSelection('teamMemberIds', person.id)"><span x-text="person.name"></span></label></template><p class="plan-note" x-show="!data.teamMembers.length">No eligible active auditor accounts are available in the authorized CET scope.</p></div>
                <div class="plan-selected-members"><strong>Selected Members (<span x-text="draft.teamMemberIds.length"></span>)</strong><div class="plan-chip-list"><template x-for="id in draft.teamMemberIds" :key="id"><span class="plan-chip"><span x-text="personName(id)"></span><button type="button" @click="toggleSelection('teamMemberIds', id)" :aria-label="'Remove ' + personName(id)">×</button></span></template></div></div>
                <p class="plan-info-note">Auditor eligibility is rechecked against active accounts, assigned units, and recorded organizational conflicts when the plan is saved and approved.</p>
            </section>
            <section class="plan-wizard-panel" x-show="step === 3" x-ref="step3">
                <header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">04</span><div><h2>Audit Schedule</h2><p>Set an Audit Secretary for each day, then add sessions, meetings, or breaks.</p></div></header>
                <div class="plan-add-day"><label>Audit Day<input type="date" x-model="newDayDate" :min="draft.scheduleStart || null" :max="draft.scheduleEnd || null"></label><button type="button" class="plan-secondary" @click="addScheduleDay()">＋ Add Audit Day</button></div>
                <template x-for="day in draft.scheduleDays" :key="day.date">
                    <article class="plan-day-card">
                        <header><div><h3 x-text="`Audit Day · ${displayLongDate(day.date)}`"></h3><label>Audit Secretary<select x-model="day.secretaryId"><option value="">Select Audit Secretary</option><template x-for="person in secretaryOptions" :key="person.id"><option :value="person.id" x-text="person.name"></option></template></select></label></div><button type="button" class="plan-remove" @click="removeScheduleDay(day.date)">Remove Day</button></header>
                        <div class="plan-schedule-scroll"><table class="plan-schedule-table"><thead><tr><th>Time</th><th>Process / Area</th><th>Auditor(s)</th><th>Auditee(s)</th><th>Action</th></tr></thead><tbody>
                            <template x-for="entry in draft.scheduleEntries.filter(item => item.date === day.date)" :key="entry.id"><tr><td x-text="`${entry.startTime}–${entry.endTime}`"></td><td><strong x-text="entry.processArea || entryTypeLabel(entry.type)"></strong><small class="plan-cell-sub" x-text="entry.type === 'session' ? (entry.referenceDocuments || []).map(doc => doc.code).join(', ') : entryTypeLabel(entry.type)"></small></td><td x-text="(entry.auditorIds || []).map(id => personName(id)).join(', ') || '—'"></td><td x-text="(entry.departmentIds || []).map(id => unitName(id)).join(', ') || '—'"></td><td><div class="plan-row-actions"><button type="button" class="plan-secondary" @click="openScheduleEntry(entry)">Edit</button><button type="button" class="plan-remove" @click="removeScheduleEntry(entry.id)">Remove</button></div></td></tr></template>
                            <tr x-show="!draft.scheduleEntries.some(item => item.date === day.date)"><td colspan="5" class="plan-empty-cell">No entries scheduled for this day.</td></tr>
                        </tbody></table></div>
                        <button type="button" class="plan-add-schedule" @click="openScheduleEntry(null, day.date)">＋ Add Schedule Entry</button>
                    </article>
                </template>
                <p class="plan-info-note">Parallel departmental sessions are allowed when different eligible auditors are assigned. Selecting multiple auditors and departments in one entry assigns every selected auditor to every selected department — use separate entries for different auditor-to-department mappings. Overlapping assignments for the same auditor are rejected.</p>
            </section>
            <section class="plan-wizard-panel" x-show="step === 4" x-ref="step4">
                <header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">05</span><div><h2>Review &amp; Submit</h2><p>Review the complete audit plan before submitting it for the configured approval process.</p></div></header>
                <div class="plan-preview-grid">
                    <section class="plan-preview-card"><h3>Audit Plan Summary</h3><dl><dt>IQA No.</dt><dd x-text="draft.iqaNo || 'Not entered'"></dd><dt>Audit Type</dt><dd x-text="draft.auditType"></dd><dt>Audit Dates</dt><dd x-text="`${displayLongDate(draft.scheduleStart)} – ${displayLongDate(draft.scheduleEnd)}`"></dd><dt>Campus / College</dt><dd>USTP Claveria · CET</dd><dt>Audit Coverage</dt><dd x-text="draft.unitIds.map(id => unitName(id)).join(', ') || 'Not selected'"></dd></dl></section>
                    <section class="plan-preview-card"><h3>Reference Standards</h3><ul><template x-for="standard in draft.referenceStandards" :key="standard"><li x-text="standard"></li></template></ul><p x-show="!draft.referenceStandards.length">No reference standards selected.</p></section>
                    <section class="plan-preview-card"><h3>Objectives</h3><ol><template x-for="(objective, index) in draft.objectives.filter(value => value.trim())" :key="index"><li x-text="objective"></li></template></ol><p x-show="!draft.objectives.some(value => value.trim())">No objectives entered.</p></section>
                    <section class="plan-preview-card"><h3>Scope</h3><ul><template x-for="(scopeItem, index) in draft.scopeItems.filter(value => value.trim())" :key="index"><li x-text="scopeItem"></li></template></ul><p x-show="!draft.scopeItems.some(value => value.trim())">No scope items entered.</p></section>
                    <section class="plan-preview-card"><h3>Audit Team</h3><dl><dt>Audit Team Leader</dt><dd x-text="personName(draft.auditTeamLeaderId)"></dd><dt>Audit Team Members</dt><dd x-text="draft.teamMemberIds.map(id => personName(id)).join(', ') || 'Not selected'"></dd></dl></section>
                    <section class="plan-preview-card plan-preview-schedule"><h3>Daily Audit Schedule</h3><template x-for="day in draft.scheduleDays" :key="day.date"><section><h4 x-text="`Day · ${displayLongDate(day.date)}`"></h4><p><strong>Audit Secretary:</strong> <span x-text="personName(day.secretaryId) || 'Not selected'"></span></p><div class="plan-schedule-scroll"><table class="plan-schedule-table"><thead><tr><th>Time</th><th>Process / Area</th><th>Auditor(s)</th><th>Auditee(s)</th></tr></thead><tbody><template x-for="entry in draft.scheduleEntries.filter(item => item.date === day.date)" :key="entry.id"><tr><td x-text="`${entry.startTime}–${entry.endTime}`"></td><td><strong x-text="entry.processArea || entryTypeLabel(entry.type)"></strong><template x-for="doc in (entry.referenceDocuments || [])" :key="doc.id"><small class="plan-cell-sub" x-text="`${doc.code} · ${doc.title}`"></small></template><small class="plan-cell-sub" x-text="(entry.applicableReferenceStandards || []).join(', ')"></small></td><td x-text="entry.auditorIds.map(id => personName(id)).join(', ') || '—'"></td><td x-text="entry.departmentIds.map(id => unitName(id)).join(', ') || '—'"></td></tr></template></tbody></table></div></section></template><p x-show="!draft.scheduleDays.length">No audit days scheduled.</p></section>
                    <section class="plan-preview-card plan-signatories"><h3>Plan Authorities</h3><div><strong>Prepared by</strong><b x-text="personName(draft.auditTeamLeaderId)"></b><span>Audit Team Leader</span></div><div><strong>Reviewed by</strong><b>IQA Coordinator / QMR</b><span>To be assigned under the configured approval process</span></div><div><strong>Approved by</strong><b>Campus Director / Chancellor</b><span>To be assigned under the configured approval process</span></div></section>
                </div>
                <p class="plan-info-note">Approval authority remains configurable. No reviewer, approver, approval date, or signature is recorded until an authorized decision is made.</p>
                <a x-show="planId" class="plan-text-button plan-print-link" :href="`/audit-plans/${planId}/print`" target="_blank" rel="noopener">Open printable audit plan</a>
            </section>
            <footer class="plan-wizard-footer">
                <button type="button" class="plan-secondary plan-save-button" :disabled="saving" @click="save()">Save Draft</button>
                <div><button type="button" class="plan-secondary" x-show="step > 0" :disabled="saving" @click="previousStep()">Previous</button><button type="button" class="plan-primary plan-next-button" x-show="step < 4" :disabled="saving" @click="nextStep()">Next</button><button type="button" class="plan-primary plan-submit-button" x-show="step === 4" :disabled="saving" @click="submitForReview()">Submit for Review</button></div>
            </footer>
        </form>
        <dialog class="plan-schedule-dialog" x-ref="scheduleDialog" aria-labelledby="schedule-dialog-title" @cancel.prevent="closeScheduleEntry()">
            <form @submit.prevent="saveScheduleEntry()"><header><div><span class="plan-section-icon" aria-hidden="true">+</span><h2 id="schedule-dialog-title" x-text="scheduleEditing ? 'Edit Audit Schedule Entry' : 'Add Audit Schedule Entry'"></h2></div><button type="button" class="plan-details-close" aria-label="Close schedule entry" @click="closeScheduleEntry()">×</button></header>
                <div class="plan-schedule-dialog-body">
                    <p x-page-notice class="plan-wizard-notice" role="alert" x-show="error" x-text="error"></p>
                    <fieldset class="plan-entry-types"><legend>Entry Type <span aria-hidden="true">*</span></legend><label><input type="radio" value="session" x-model="scheduleDraft.type">Audit Session</label><label><input type="radio" value="meeting" x-model="scheduleDraft.type">Meeting</label><label><input type="radio" value="break" x-model="scheduleDraft.type">Break</label></fieldset>
                    <div class="plan-field-grid plan-entry-time"><label>Audit Date <span aria-hidden="true">*</span><select x-model="scheduleDraft.date" required><option value="">Select audit date</option><template x-for="day in draft.scheduleDays" :key="day.date"><option :value="day.date" x-text="displayLongDate(day.date)"></option></template></select></label><label>Start Time <span aria-hidden="true">*</span><input type="time" x-model="scheduleDraft.startTime" required></label><label>End Time <span aria-hidden="true">*</span><input type="time" x-model="scheduleDraft.endTime" required></label></div>
                    <label x-show="scheduleDraft.type === 'session'">Process / Area <span aria-hidden="true">*</span><input type="text" x-model.trim="scheduleDraft.processArea" maxlength="500" placeholder="Describe the process or area to be audited"></label>
                    <label x-show="scheduleDraft.type === 'meeting'">Meeting Title<input type="text" x-model.trim="scheduleDraft.processArea" maxlength="500" placeholder="Describe the meeting"></label>
                    <div class="plan-field-block" x-show="scheduleDraft.type === 'session'"><strong>Reference Documents (DPM / SCP) <span aria-hidden="true">*</span></strong><input type="search" x-model="dpmSearch" placeholder="Search authorized reference codes or titles">
                        <div class="plan-selection-list plan-dpm-list"><template x-for="doc in data.dpmDocuments.filter(item => `${item.code} ${item.title}`.toLowerCase().includes(dpmSearch.trim().toLowerCase()))" :key="doc.id"><label class="plan-check-option"><input type="checkbox" :checked="scheduleDraft.referenceDocumentIds.includes(doc.id)" @change="toggleScheduleSelection('referenceDocumentIds', doc.id)"><span><strong x-text="doc.code"></strong><small x-text="doc.title"></small></span></label></template><p class="plan-note" x-show="!data.dpmDocuments.length">No authorized reference metadata is available. You may add metadata only; do not upload or copy restricted QMS documents.</p></div>
                        <div class="plan-custom-reference"><label>Document Code<input type="text" x-model.trim="newDpmCode" maxlength="160" placeholder="Enter the authorized document code"></label><label>Document Title<input type="text" x-model.trim="newDpmTitle" maxlength="500" placeholder="Enter the document title"></label><button type="button" class="plan-secondary" @click="addDpmMetadata()">Add Metadata Reference</button></div>
                    </div>
                    <div class="plan-field-block" x-show="scheduleDraft.type === 'session'"><strong>Applicable Reference Standards <span aria-hidden="true">*</span></strong><div class="plan-selection-list"><template x-for="standard in draft.referenceStandards" :key="standard"><label class="plan-check-option"><input type="checkbox" :checked="scheduleDraft.applicableReferenceStandards.includes(standard)" @change="toggleScheduleSelection('applicableReferenceStandards', standard)"><span x-text="standard"></span></label></template></div></div>
                    <div class="plan-field-block" x-show="scheduleDraft.type === 'session'"><strong>Assigned Auditor(s) <span aria-hidden="true">*</span></strong><div class="plan-selection-list"><template x-for="person in selectedTeamMembers" :key="person.id"><label class="plan-check-option"><input type="checkbox" :checked="scheduleDraft.auditorIds.includes(person.id)" @change="toggleScheduleSelection('auditorIds', person.id)"><span x-text="person.name"></span></label></template><p class="plan-note" x-show="!selectedTeamMembers.length">Select active Audit Team Members in the previous section.</p></div></div>
                    <div class="plan-field-block" x-show="scheduleDraft.type === 'session'"><strong>Auditee Department(s) / Office(s) <span aria-hidden="true">*</span></strong><p class="plan-info-note">Every selected auditor is assigned to every selected unit. For specific auditor-to-unit pairings, add separate schedule entries.</p><div class="plan-selection-list"><template x-for="unit in data.units.filter(item => draft.unitIds.includes(item.id))" :key="unit.id"><label class="plan-check-option"><input type="checkbox" :checked="scheduleDraft.departmentIds.includes(unit.id)" @change="toggleScheduleSelection('departmentIds', unit.id)"><span x-text="unit.name"></span></label></template></div></div>
                </div>
                <footer><button type="button" class="plan-secondary" @click="closeScheduleEntry()">Cancel</button><button type="submit" class="plan-primary plan-next-button">Save Entry</button></footer>
            </form>
        </dialog>
        </div>
    </dialog>
</section>
@endsection
