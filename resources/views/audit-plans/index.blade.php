@extends('layouts.app')
@section('title', 'Audit Plans')
@section('heading', 'Audit Plans')
@section('subtitle', 'Prepare audit plans and export an exact snapshot for external authorization.')
@push('styles')<link rel="stylesheet" href="{{ asset('css/audit-plans.css') }}?v={{ filemtime(public_path('css/audit-plans.css')) }}">@endpush
@section('content')
<section class="plan-page attention-page" x-data="auditPlans" :aria-busy="loading" @keydown.window="confirmReloadShortcut($event)">
    <p x-page-notice role="alert" x-show="loadError" x-text="loadError"></p><p x-page-notice role="alert" x-show="error" x-text="error"></p><p x-page-notice x-show="notice" x-text="notice"></p>
    <div class="attention-stats" aria-label="Audit plan summary" :class="{'plan-stats-loading': initialLoading}">
        @foreach ([['', 'Total Plans', 'clipboard-list', 'blue'], ['submitted', 'Submitted', 'clock', 'purple'], ['published', 'Published', 'clipboard-check', 'blue'], ['returned', 'Returned', 'undo-2', 'danger']] as [$key, $label, $icon, $color])
            <article class="metric-stat-card"><div class="metric-info"><span class="metric-label">{{ $label }}</span><strong class="metric-number color-dark" x-text="initialLoading || loadError ? '—' : countStatus('{{ $key }}')"></strong></div><div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div></article>
        @endforeach
    </div>
    <div class="plan-register">
    <div class="attention-tabs" role="group" aria-label="Plan status">
        @foreach (['' => 'All Plans', 'draft' => 'Draft', 'submitted' => 'Submitted', 'published' => 'Published', 'returned' => 'Returned'] as $key => $label)
            <button type="button" @click="statusFilter = '{{ $key }}'; page = 1" :aria-pressed="statusFilter === '{{ $key }}'" :class="{'is-active': statusFilter === '{{ $key }}'}">{{ $label }}</button>
        @endforeach
    </div>
    <div class="plan-filter-toolbar">
        <div class="attention-log-filters plan-filter-group ct-filter-toolbar">
            <label class="ct-filter-search"><span class="sr-only">Search audit plans</span><i data-lucide="search" aria-hidden="true"></i><input type="search" placeholder="Search title, IQA no. or reference…" x-model="search" @input="page = 1"></label>
            <x-filter-popover>
            <label>Filter by unit<select x-model="unitFilter" @change="page = 1"><option value="">All units</option><template x-for="unit in data.units" :key="unit.id"><option :value="unit.id" x-text="unit.name"></option></template></select></label>
            <label>Sort by<select x-model="sortBy" @change="page = 1"><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="title">Title A–Z</option></select></label>
            </x-filter-popover>
            <button type="button" class="plan-primary plan-prepare-button" x-cloak x-show="data.canPrepare && !loadError" :disabled="loading || saving" @click="edit()"><i data-lucide="plus" aria-hidden="true"></i> Prepare Audit Plan</button>
        </div>
    </div>
    <div class="plan-results">
    <p class="plan-loading-status" role="status" x-show="initialLoading">Loading audit plans…</p>
    <div class="attention-empty" x-cloak x-show="!initialLoading && !loadError && !filteredPlans.length"><i data-lucide="search-x" aria-hidden="true"></i><h3>No matching audit plans</h3><p>Try another filter.</p></div>
    <div class="attention-table-wrap" x-show="!loadError && (initialLoading || filteredPlans.length)">
        <table class="attention-log-table audit-plans-table"><thead><tr><th>IQA No.</th><th>Audit Title</th><th>Covered Units</th><th class="plan-schedule-heading">Schedule <small>(MM/DD/YYYY)</small></th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>
            @for ($row = 0; $row < 5; $row++)
                <tr class="plan-skeleton-row" x-show="initialLoading" aria-hidden="true">
                    <td><span class="plan-skeleton"></span><span class="plan-skeleton plan-skeleton-short"></span></td>
                    <td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td><td><span class="plan-skeleton"></span></td>
                </tr>
            @endfor
            <template x-for="row in visiblePlans" :key="row.id"><tr x-show="!initialLoading">
                <td data-label="IQA No." x-text="row.plan.header.iqaNumber || '—'"></td>
                <td data-label="Audit Title"><strong x-text="planTitle(row)"></strong><small x-text="row.reference"></small></td>
                <td data-label="Covered Units"><div class="plan-units" x-data="{ expanded: false }"><button type="button" class="plan-units-toggle" :title="unitNames(row)" :aria-label="'Covered units: ' + unitNames(row)" :aria-expanded="expanded" @click="expanded = !expanded"><span x-text="unitNames(row)"></span></button><div class="plan-units-expanded" x-cloak x-show="expanded" x-text="unitNames(row)"></div></div></td>
                <td class="plan-schedule-cell" data-label="Schedule (MM/DD/YYYY)" x-text="schedule(row)"></td>
                <td data-label="Status"><span class="plan-state" :class="'plan-state-' + row.plan.status" x-text="row.stateLabel"></span></td>
                <td data-label="Actions" x-data="{
                    open: false,
                    toggleMenu() {
                        const menu = this.$refs.menu, trigger = this.$refs.trigger;
                        if (menu.matches(':popover-open')) { this.closeMenu(); return; }
                        menu.showPopover(); this.open = true;
                        const anchor = trigger.getBoundingClientRect(), bounds = menu.getBoundingClientRect();
                        menu.style.left = `${Math.max(8, Math.min(anchor.right - bounds.width, window.innerWidth - bounds.width - 8))}px`;
                        const below = anchor.bottom + 4;
                        menu.style.top = `${Math.max(8, below + bounds.height <= window.innerHeight - 8 ? below : anchor.top - bounds.height - 4)}px`;
                        menu.querySelector('[role=menuitem]')?.focus();
                    },
                    closeMenu() {
                        if (this.$refs.menu.matches(':popover-open')) this.$refs.menu.hidePopover();
                        this.open = false; this.$refs.trigger.focus();
                    }
                }">
                    <button type="button" class="plan-menu-trigger" x-ref="trigger" @click="toggleMenu()" aria-haspopup="menu" :aria-expanded="open" :aria-label="'Actions for ' + planTitle(row)"><span aria-hidden="true">&#8942;</span></button>
                    <div class="plan-row-menu" x-ref="menu" popover="auto" role="menu" aria-label="Audit plan actions" @toggle="if ($event.newState === 'closed') open = false" @keydown.escape.prevent.stop="closeMenu()"><button type="button" role="menuitem" @click="closeMenu(); openDetails(row)">View plan details</button></div>
                </td>
            </tr></template>
        </tbody></table>
    </div>
    </div>
    <nav class="attention-pagination" aria-label="Audit plan pages" x-cloak x-show="!loadError && (initialLoading || filteredPlans.length)" :style="initialLoading ? 'visibility:hidden' : ''">
        <span x-text="`${filteredPlans.length} record${filteredPlans.length === 1 ? '' : 's'} · Page ${page} of ${lastPage}`"></span>
        <div><x-page-size model="perPage" change="page = 1" /><button type="button" class="attention-button" @click="page--" :disabled="page <= 1">Previous</button><button type="button" class="attention-button" @click="page++" :disabled="page >= lastPage">Next</button></div>
    </nav>
    <p class="plan-note">A submitted draft does not activate assignments. Existing historical assignments are retained; new plans require matched external authorization and publication.</p>
    </div>
    <dialog class="plan-editor plan-details plan-historical-dialog" x-ref="historical" aria-labelledby="plan-historical-heading" @close="cancelAssignmentLoad()">
        <article><header class="plan-toolbar"><div><h2 id="plan-historical-heading">Historical assignments</h2><small>Authorized scope · read only</small></div><button type="button" class="plan-details-close" aria-label="Close historical assignments" @click="$refs.historical.close()">×</button></header><div class="plan-details-body">@include('audit-plans.assignments', ['showAssignmentHistory' => true])</div></article>
    </dialog>
    <dialog class="plan-editor plan-details" x-ref="details" @close="cancelAssignmentLoad()" aria-labelledby="plan-details-heading" @cancel="if (saving) $event.preventDefault()">
        <template x-if="detailRow"><article x-data="{ get row() { return detailRow } }">
            <header class="plan-toolbar"><div><h2 id="plan-details-heading" x-text="planTitle(row)"></h2><small x-text="row.reference"></small></div><button type="button" class="plan-details-close" aria-label="Close audit plan details" :disabled="saving || uploading" @click="$refs.details.close()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12" /></svg></button></header>
            <div class="plan-details-tabs attention-tabs" role="tablist" aria-label="Audit plan details" @keydown="changeDetailTab($event)">
                @foreach(['overview'=>'Overview','schedule'=>'Audit Schedule','assignments'=>'Assignments','history'=>'History'] as $key=>$label)
                    <button type="button" role="tab" id="plan-tab-{{ $key }}" aria-controls="plan-panel-{{ $key }}" :aria-selected="detailTab === '{{ $key }}'" :class="{ 'is-active': detailTab === '{{ $key }}' }" :tabindex="detailTab === '{{ $key }}' ? 0 : -1" @click="{{ $key === 'assignments' ? 'openAssignmentsTab()' : "detailTab = '$key'" }}">{{ $label }}</button>
                @endforeach
            </div>
            <div class="plan-details-body" x-effect="detailTab &amp;&amp; ($el.scrollTop = 0)">
            <p x-page-notice role="alert" x-show="error" x-text="error"></p>
            <p x-page-notice x-show="notice" x-text="notice"></p>
            <section id="plan-panel-overview" class="plan-detail-stack" role="tabpanel" aria-labelledby="plan-tab-overview" x-show="detailTab === 'overview'">
                <header class="plan-detail-intro">
                    <span class="plan-detail-intro-icon" aria-hidden="true" x-init="$nextTick(() => window.renderIcons?.())"><i data-lucide="file-text"></i></span>
                    <h3>Plan overview</h3>
                    <span class="plan-state" x-text="row.stateLabel"></span>
                </header>
                <p class="plan-detail-empty" role="note" x-show="row.legacyWarning" x-text="row.legacyWarning"></p>
                <div class="plan-detail-grid">
                    <section class="plan-detail-card">
                        <h4>Plan details</h4>
                        <dl class="plan-detail-facts">
                            <div><dt>Audit title</dt><dd x-text="row.plan.header.cycle || 'Not recorded'"></dd></div>
                            <div><dt>Schedule</dt><dd x-text="[row.plan.header.scheduleStart, row.plan.header.scheduleEnd].filter(Boolean).join(' to ') || 'Not recorded'"></dd></div>
                            <div><dt>Supporting copy</dt><dd x-text="row.attachment ? row.attachment.filename + ' · Unverified' : 'No supporting copy recorded'"></dd></div>
                            <div><dt>Independence procedure</dt><dd x-text="row.plan.header.procedureReference || 'Not recorded'"></dd></div>
                        </dl>
                    </section>
                    <section class="plan-detail-card">
                        <h4>Coverage &amp; team</h4>
                        <dl class="plan-detail-facts">
                            <div><dt>Campuses</dt><dd x-text="campusNames(row.plan.header.campusIds || (row.plan.header.campusId ? [row.plan.header.campusId] : [])) || 'Not recorded'"></dd></div>
                            <div><dt>IQA Cluster snapshot</dt><dd x-text="Object.values(row.plan.header.iqaContext?.unitMemberships || {}).map(m => (m.clusterName || 'Unresolved') + ' · ' + m.verificationStatus).filter((v,i,a)=>a.indexOf(v)===i).join(', ') || 'Not recorded'"></dd></div>
                            <div><dt>Covered units</dt><dd x-text="unitNames(row)"></dd></div>
                            <div><dt>Authorized Audit Team Leaders</dt><dd x-text="(row.plan.header.reviewerIds || []).map(id => data.reviewers.find(person => person.id === id)?.name || id).join(', ') || 'Not recorded'"></dd></div>
                        </dl>
                    </section>
                </div>
                <section class="plan-detail-card" x-data="{
                    get objectives() { return this.planItems(row.plan.header.objectiveItems, row.plan.header.objectives); },
                    get scope() { return this.planItems(row.plan.header.scopeItems, row.plan.header.scope); },
                    planItems(items, legacyText) {
                        const saved = (items || []).filter(item => item.trim());
                        return saved.length ? saved : this.readNumberedItems(String(legacyText || '').replace(/\r\n?/g, '\n')).map(line => line.trim()).filter(Boolean);
                    }
                }">
                    <h4>Objectives &amp; scope</h4>
                    <dl class="plan-detail-objectives">
                        @foreach (['objectives' => 'Objectives', 'scope' => 'Scope'] as $field => $label)
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd>
                                    <ol class="plan-detail-numbered-list" x-show="{{ $field }}.length">
                                        <template x-for="(item, index) in {{ $field }}" :key="index">
                                            <li x-text="item"></li>
                                        </template>
                                    </ol>
                                    <span x-show="!{{ $field }}.length">Not recorded</span>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
                <section class="plan-detail-card" x-data="{
                    get revisions() { return row.plan.header.referenceRevisions || []; },
                    showRevisionId(item) {
                        return item.revisionId && this.revisions.some(other => other.revisionId !== item.revisionId
                            && other.reference === item.reference && other.title === item.title && other.revisionNumber === item.revisionNumber);
                    }
                }">
                    <h4>Criteria &amp; references</h4>
                    <dl class="plan-detail-facts plan-detail-reference-facts">
                        <div><dt>Criteria</dt><dd x-text="row.plan.header.criteria || 'Not recorded'"></dd></div>
                        <div>
                            <dt>Exact controlled-reference revisions</dt>
                            <dd class="plan-detail-reference-value">
                                <span x-show="!revisions.length">None selected</span>
                                <ul class="plan-detail-reference-list" x-show="revisions.length">
                                    <template x-for="(item, index) in revisions" :key="index">
                                        <li>
                                            <div class="plan-detail-reference-identity">
                                                <strong x-text="item.reference || item.title || item.documentId || 'Unidentified reference'"></strong>
                                                <span x-show="item.reference && item.title && item.title !== item.reference" x-text="item.title"></span>
                                                <span x-show="item.revisionNumber && showRevisionId(item)" x-text="`Revision ID ${item.revisionId}`"></span>
                                            </div>
                                            <span class="plan-detail-reference-revision" x-text="item.revisionNumber ? `Revision ${item.revisionNumber}` : (item.revisionId || 'Revision not recorded')"></span>
                                        </li>
                                    </template>
                                </ul>
                            </dd>
                        </div>
                    </dl>
                </section>
                <section class="plan-detail-card" aria-labelledby="plan-authorization-heading">
                    <h4 id="plan-authorization-heading">External authorization evidence</h4>
                    <p class="plan-detail-empty" x-show="!(row.authorizationEvidence || []).length">No authorization evidence has been recorded for this plan.</p>
                    <ul class="plan-detail-entries" x-show="(row.authorizationEvidence || []).length">
                        <template x-for="entry in row.authorizationEvidence || []" :key="entry.id">
                            <li>
                                <div class="plan-detail-entry-heading">
                                    <div><strong x-text="entry.authorizationReference"></strong><p x-text="entry.evidenceTitle"></p></div>
                                    <span class="plan-state" x-text="!entry.matchesCurrentSnapshot ? 'Historical — does not match current plan' : (entry.verificationStatus === 'verified' ? 'Verified' : 'Recorded — verification pending')"></span>
                                </div>
                                <dl class="plan-detail-facts plan-detail-facts-inline">
                                    <div><dt>Plan version</dt><dd x-text="entry.planVersion"></dd></div>
                                    <div><dt>Issuer</dt><dd x-text="entry.issuerName"></dd></div>
                                    <div><dt>Authorization date</dt><dd x-text="entry.authorizationDate"></dd></div>
                                </dl>
                            </li>
                        </template>
                    </ul>
                </section>
            <template x-if="row.canPublish">
                <form class="plan-evidence-form plan-detail-card" @submit.prevent="publishPlan(row, $el)">
                    <h3>Verify authorization and publish</h3>
                    <p>Compare the institution’s signed authorization with the submitted plan snapshot supplied by the preparing ATL. Publishing activates the planned assignments and sends an in-app notice to active users.</p>
                    <label>Authorization evidence
                        <select name="evidenceId" required>
                            <option value="">Select the evidence you reviewed</option>
                            <template x-for="item in row.authorizationEvidence.filter(entry => entry.matchesCurrentSnapshot)" :key="item.id">
                                <option :value="item.id" x-text="`${item.authorizationReference} · ${item.evidenceTitle} · ${item.issuerName}`"></option>
                            </template>
                        </select>
                    </label>
                    <label>Verification remarks <textarea name="remarks" required maxlength="3000" rows="2"></textarea></label>
                    <label class="plan-check"><input name="confirmed" type="checkbox" required><span>I reviewed the evidence and confirmed that the issuing authority approved this exact submitted version.</span></label>
                    <button type="submit" class="plan-primary" :disabled="saving">Verify and publish</button>
                </form>
            </template>
            <form class="plan-evidence-form plan-detail-card" x-show="row.canAttachEvidence" @submit.prevent="attachEvidence(row)">
                <h3>Record returned authorization evidence</h3>
                <label>Registered evidence revision<select x-model="evidence[row.id].evidenceDocumentId" required><option value="">Select exact evidence revision</option><template x-for="item in row.evidenceCandidates || []" :key="item.id"><option :value="item.id" x-text="`${item.reference} · ${item.title} · revision ${item.revisionNumber}`"></option></template></select></label>
                <label>Authorization document reference<input x-model="evidence[row.id].authorizationReference" required maxlength="500"></label>
                <label>Recorded issuing organization<select x-model="evidence[row.id].issuer" required><option value="">Select registered organization</option><template x-for="item in row.recordedIssuers || []" :key="item.type + item.id"><option :value="item.type + '|' + item.id" x-text="item.name + ' · ' + item.type"></option></template></select></label>
                <label>Authorization date<input type="date" x-model="evidence[row.id].authorizationDate" :max="data.today" required></label>
                <button type="submit" class="plan-primary" :disabled="saving || uploading">Record as unverified evidence</button>
                <p class="plan-note">The selected file, reference and issuer are recorded against this exact submitted snapshot. Recording evidence does not verify, approve or publish the plan.</p>
            </form>
            <div class="plan-actions plan-detail-actions" x-show="row.canExport || row.canEdit"><button type="button" class="plan-secondary" x-show="row.canExport" :disabled="saving || uploading" @click="exportPlan(row)">Download verification snapshot</button><a class="plan-secondary" x-show="row.canExport" :href="`/api/v1/audit-plans/${row.id}/export/print`" target="_blank" rel="noopener">Open readable draft</a><button type="button" class="plan-secondary" x-show="row.canEdit" :disabled="saving || uploading" @click="$refs.details.close(); edit(row)">Edit Draft</button></div>
            <p class="plan-detail-empty" x-show="row.publicationBlocker" x-text="row.publicationBlocker"></p>
            <form class="plan-action-form plan-detail-card" x-show="row.canEdit || row.canRevise || row.canDecide" @submit.prevent>
                <h4>Plan actions</h4>
                <label>Remarks<textarea x-model="remarks[row.id]" required maxlength="3000" rows="2"></textarea></label>
                <div class="plan-actions">
                    <button type="submit" class="plan-primary" x-show="row.canEdit" :disabled="saving || uploading" @click="if ($el.form.reportValidity()) act(row, 'submit')">Submit for external authorization</button>
                    <button type="submit" class="plan-secondary" x-show="row.canRevise" :disabled="saving || uploading" @click="if ($el.form.reportValidity()) act(row, 'revise')">Revise Plan</button>
                    <button type="submit" class="plan-secondary" x-show="row.canDecide" :disabled="saving || uploading" @click="if ($el.form.reportValidity()) act(row, 'return')">Return for Revision</button>
                    <button type="submit" class="plan-primary" x-show="row.canApprove" :disabled="saving || uploading" @click="if ($el.form.reportValidity()) act(row, 'approve')">Approve Plan</button>
                </div>
                <p class="plan-note" x-show="row.canDecide && !row.canApprove && !row.canPublish && !row.publicationBlocker">You can return this plan for revision.</p>
                <p class="plan-note" x-show="row.canRevise">Revising creates an inactive draft for external authorization. Existing assignments retain their published or historical snapshots; saving a revision does not reassign work.</p>
            </form>
            </section>
            <section id="plan-panel-schedule" role="tabpanel" aria-labelledby="plan-tab-schedule" x-show="detailTab === 'schedule'">
                @include('audit-plans.schedule-table', ['scheduleMode' => 'details'])
            </section>
            <section id="plan-panel-assignments" role="tabpanel" aria-labelledby="plan-tab-assignments" x-show="detailTab === 'assignments'">
                @include('audit-plans.assignments')
            </section>
            <section id="plan-panel-history" class="plan-detail-stack" role="tabpanel" aria-labelledby="plan-tab-history" x-show="detailTab === 'history'">
                <header class="plan-detail-intro">
                    <span class="plan-detail-intro-icon" aria-hidden="true" x-init="$nextTick(() => window.renderIcons?.())"><i data-lucide="history"></i></span>
                    <h3>Plan history</h3>
                    <span class="plan-state" x-text="row.stateLabel"></span>
                </header>
                <section class="plan-detail-card" aria-labelledby="plan-history-heading">
                    <h4 id="plan-history-heading">Decisions &amp; revisions</h4>
                    <p class="plan-detail-empty" x-show="!(row.plan.history || []).length">No decisions or revisions recorded yet.</p>
                    <ol class="plan-detail-timeline" x-show="(row.plan.history || []).length">
                        <template x-for="(entry, index) in row.plan.history || []" :key="index">
                            <li>
                                <div class="plan-detail-event"><strong x-text="(entry.decision || '').replaceAll('_', ' ')"></strong><time :datetime="entry.at" :title="entry.at" x-text="date(entry.at, {precise:true})"></time></div>
                                <p class="plan-detail-event-actor" x-show="entry.actorName" x-text="entry.actorName"></p>
                                <p class="plan-detail-event-notes" x-show="entry.remarks" x-text="entry.remarks"></p>
                            </li>
                        </template>
                    </ol>
                </section>
                <section class="plan-detail-card" aria-labelledby="plan-assignment-history-heading">
                    <div class="plan-detail-entry-heading">
                        <div>
                            <h4 id="plan-assignment-history-heading">Assignment history</h4>
                            <p class="plan-note">Events for the assignments on the currently filtered page.</p>
                        </div>
                        <button type="button" class="plan-secondary" @click="openAssignmentsTab(); $nextTick(() => document.getElementById('plan-tab-assignments')?.focus())">Open assignment filters</button>
                    </div>
                    <p class="plan-detail-empty" role="status" x-show="assignmentsLoading">Loading assignment history…</p>
                    <p x-page-notice role="alert" x-show="assignmentsError" x-text="assignmentsError"></p>
                    <div x-show="!assignmentsLoading && !assignmentsError">
                        <p class="plan-detail-empty" x-show="!assignmentData.data.length">No assignment events in this register view.</p>
                        <ul class="plan-detail-entries" x-show="assignmentData.data.length">
                            <template x-for="assignment in assignmentData.data" :key="assignment.id">
                                <li>
                                    <h5 x-text="assignment.code || assignment.title"></h5>
                                    <p class="plan-detail-empty" x-show="!assignment.history.length">No assignment events recorded.</p>
                                    <ol class="plan-detail-timeline" x-show="assignment.history.length">
                                        <template x-for="(event,index) in assignment.history" :key="index">
                                            <li>
                                                <div class="plan-detail-event"><strong x-text="event.action.replaceAll('_', ' ')"></strong><time :datetime="event.at" x-text="date(event.at, {precise:true})"></time></div>
                                                <p class="plan-detail-event-actor" x-show="event.actor" x-text="event.actor"></p>
                                                <p class="plan-detail-event-notes" x-show="event.notes" x-text="event.notes"></p>
                                            </li>
                                        </template>
                                    </ol>
                                </li>
                            </template>
                        </ul>
                    </div>
                </section>
            </section>
            </div>
        </article></template>
    </dialog>
    <dialog class="plan-editor plan-prepare-editor" x-ref="editor" aria-labelledby="plan-editor-title" @cancel.prevent="closeEditor()">
        <form @submit.prevent="save()" class="plan-prepare-form" x-ref="editorForm" novalidate @input="dirty = true" @change="dirty = true">
            <header class="plan-toolbar"><div><h2 id="plan-editor-title" x-text="editing ? 'Edit Audit Plan' : 'Prepare Audit Plan'"></h2><small>Working draft · External authorization required</small></div><button type="button" class="plan-details-close" aria-label="Close audit plan editor" :disabled="saving || uploading" @click="closeEditor()">×</button></header>
            <nav class="plan-step-nav" aria-label="Audit plan preparation steps"><template x-for="item in steps" :key="item.number"><button type="button" :aria-current="step === item.number ? 'step' : null" :class="{'is-active':step===item.number}" @click="goStep(item.number)"><span x-text="item.number"></span><span x-text="item.label"></span></button></template></nav>
            <p class="plan-note plan-required-note"><span class="plan-required">*</span> Required field · Dates and times use PHT (UTC+08:00).</p>
            <div class="plan-prepare-body"><fieldset class="plan-form-fields" :disabled="uploading || saving"><p x-page-notice role="alert" class="plan-form-error" x-show="error" x-text="error"></p>
            @include('audit-plans.selection-changes')
            <span class="sr-only" x-ref="stepHeading" tabindex="-1" x-text="steps[step-1].label"></span><nav class="plan-actions" x-show="step >= 4 && dayPageCount > 1" aria-label="Schedule day pages"><button type="button" class="plan-secondary" :disabled="dayPage <= 0" @click="dayPage--">Previous days</button><span x-text="'Schedule days · Page ' + (Math.min(dayPage,dayPageCount-1)+1) + ' of ' + dayPageCount + ' · 14 days per page'"></span><button type="button" class="plan-secondary" :disabled="dayPage >= dayPageCount-1" @click="dayPage++">Next days</button></nav>
            <section class="plan-form-section plan-wizard-panel" x-show="step === 1"><header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">01</span><div><h2>Audit Details</h2><p>Set the audit reference, dates and authorized organizational coverage.</p></div></header>
                <div class="plan-two-columns"><label>IQA No. <span class="plan-required">*</span><input x-model="draft.iqaNumber" maxlength="100" placeholder="Enter IQA reference number"></label><label>Audit type <span class="plan-required">*</span><select x-model="draft.auditType"><option value="regular_full">Regular / Full</option><option value="special">Special</option></select></label><label>Audit title <span class="plan-required">*</span><input x-model="draft.cycle" maxlength="200" placeholder="Internal Quality Audit..."></label>@include('audit-plans.campus-picker')<p class="plan-note" x-show="draft.campusId && !campusUnits.length">No eligible departments or offices are available for the selected campuses. Ask a Super Admin to check its organizations and your coverage.</p></div>
                @include('audit-plans.dates')
                <div class="plan-coverage-toggle">
                    <label class="plan-check"><input type="checkbox" :checked="selectAllUnits" @change="setSelectAllUnits($event.target.checked)"><span>Select all departments and offices in the selected campuses</span></label>
                    <p class="plan-note plan-coverage-count" x-show="selectAllUnits" x-text="campusUnits.length ? `${draft.unitIds.length} eligible department${draft.unitIds.length === 1 ? '' : 's'} / office${draft.unitIds.length === 1 ? '' : 's'} selected.` : 'Select a campus to include its eligible departments and offices.'"></p>
                </div>
                <template x-if="!selectAllUnits"><div class="plan-custom-coverage">
                    <x-audit-plan-selector label="Applicable college / registered group" field="organizationGroupIds" :multiple="true"
                        options="availableGroups" value="draft.organizationGroupIds" on-change="setPlanSelection('organizationGroupIds', $event.detail.value)" placeholder="Search registered colleges / groups..." />
                    <p class="plan-note">Standalone campus offices do not require a college. Campus coverage follows the registered cluster assigned to the ATL account.</p>
                    <x-audit-plan-selector label="Covered departments / offices" field="unitIds" :multiple="true" :required="true"
                        options="discoverableUnits" value="draft.unitIds" on-change="setPlanSelection('unitIds', $event.detail.value)" placeholder="Search covered departments / offices..." />
                </div></template>
                @include('audit-plans.attachment')</section>
            <section class="plan-form-section plan-wizard-panel" x-show="step === 2"><header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">02</span><div><h2>Criteria &amp; Scope</h2><p>Choose exact references and define objectives, scope and processes.</p></div></header>
                <x-audit-plan-selector label="DPM / SCP and reference revisions" field="referenceRevisionIds" :multiple="true"
                    options="referenceOptions" value="draft.referenceRevisionIds" on-change="setPlanSelection('referenceRevisionIds', $event.detail.value)" placeholder="Search reference codes, titles or revisions..." />
                <p class="plan-note">Working copies can be selected for a draft. Submission requires an accessible active official revision, including an ATL-registered external copy.</p><p class="plan-note" x-show="!data.references.length">No accessible references are available yet.</p><label for="plan-objectives-text">Objectives
                    <textarea id="plan-objectives-text" x-ref="objectivesText" data-plan-field="objectiveItems" rows="4" aria-describedby="plan-objectives-help"
                        @beforeinput="protectNumberedPrefix($event)" @input="if (!$event.isComposing) syncNumberedItems('objectiveItems', $el)" @compositionend="syncNumberedItems('objectiveItems', $el)"
                        @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); insertNumberedItem('objectiveItems', $el) }" @keydown.backspace="mergeNumberedItem('objectiveItems', $event)"></textarea>
                    <small id="plan-objectives-help" class="plan-note">Press Enter to add another objective.</small>
                </label>
                <label for="plan-scope-text">Scope
                    <textarea id="plan-scope-text" x-ref="scopeText" data-plan-field="scopeItems" rows="4" aria-describedby="plan-scope-help"
                        @beforeinput="protectNumberedPrefix($event)" @input="if (!$event.isComposing) syncNumberedItems('scopeItems', $el)" @compositionend="syncNumberedItems('scopeItems', $el)"
                        @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); insertNumberedItem('scopeItems', $el) }" @keydown.backspace="mergeNumberedItem('scopeItems', $event)"></textarea>
                    <small id="plan-scope-help" class="plan-note">Press Enter to add another scope item.</small>
                </label><label>Audit criteria <span class="plan-required">*</span><textarea x-ref="criteriaText" x-model="draft.criteria" maxlength="3000" rows="3" placeholder="Describe the applicable audit criteria"></textarea></label></section><section class="plan-form-section plan-wizard-panel" x-show="step === 3"><header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">03</span><div><h2>Audit Team</h2><p>Select eligible team members without activating assignments.</p></div></header><div class="plan-preparer">
                    <div class="plan-preparer-summary">
                        <div class="plan-preparer-identity">
                            <span class="plan-note">Preparing Audit Team Leader</span>
                            <strong x-text="data.currentPreparer?.name || 'Current authorized account'"></strong>
                        </div>
                        <span class="plan-preparer-coverage" x-text="data.iqaRegistryVersion &amp;&amp; teamOptionsResult &amp;&amp; teamOptionsResult.preparerUnitIds.length !== draft.unitIds.length ? 'No access to this campus and covered units' : preparingClusterLabel"></span>
                    </div>
                    <small class="plan-note">Preparation permission does not confer approval authority.</small>
                </div>
                <div class="plan-team-check" x-show="data.iqaRegistryVersion && (teamOptionsLoading || teamOptionsError)">
                    <p class="plan-note" role="status" x-show="teamOptionsLoading">Checking current campus, account scope and covered-unit eligibility…</p>
                    <p x-page-notice role="alert" x-show="teamOptionsError" x-text="teamOptionsError"></p>
                </div>
                <x-audit-plan-selector label="Audit team members" field="teamMembers" :multiple="true"
                    options="eligibleTeamOptions" value="teamIds" on-change="setTeamSelection($event.detail.value)" placeholder="Search eligible auditors..."
                    hint="Team selection creates no active access. Review each auditor's independence when preparing the plan." />
                <template x-for="member in draft.teamMembers" :key="member.auditorId"><label><span x-text="auditorName(member.auditorId) + ' — independence review notes (optional)'"></span><textarea x-model="member.independenceNotes" maxlength="2000" rows="2"></textarea></label></template>
                <div class="plan-procedure-field" x-data="{helpOpen:false}">
                    <div class="plan-procedure-heading">
                        <label for="plan-procedure-reference">Applicable independence / conflict procedure <span class="plan-required">*</span></label>
                        <button type="button" class="plan-procedure-info" aria-label="Help with the independence / conflict procedure" aria-controls="plan-procedure-help" :aria-expanded="helpOpen" @click="helpOpen = !helpOpen">
                            <span aria-hidden="true">i</span>
                        </button>
                    </div>
                    <input id="plan-procedure-reference" x-model="draft.procedureReference" maxlength="1000" placeholder="Procedure code, title and revision" aria-details="plan-procedure-help">
                    <div id="plan-procedure-help" class="plan-procedure-help" x-show="helpOpen" x-cloak>
                        <p>Enter the official code or title of the procedure your audit team follows to check auditor independence and handle conflicts of interest. Include the revision if it is listed.</p>
                        <p><strong>Example format</strong> QMS-07 — Auditor Independence and Conflict of Interest, Rev. 2</p>
                    </div>
                </div>
            </section>
            <section class="plan-form-section plan-wizard-panel" x-show="step === 4">
                <header class="plan-section-heading">
                    <span class="plan-section-icon" aria-hidden="true">04</span>
                    <div><h2>Audit Schedule</h2><p>Set an Audit Secretary and explicitly mapped daily sessions.</p></div>
                </header>
                <x-audit-plan-selector label="Select secretary" field="secretaryId" :clearable="true"
                    options="secretaryOptions" value="planSecretaryId" on-change="setSecretary($event.detail.value)"
                    placeholder="Search preparing ATL or selected team..." hint="One secretary applies to every day of this audit plan." />
                <p class="plan-note" x-show="legacySecretaryConflict">This older plan has different secretaries on individual days. Select one to use for the entire plan.</p>
                <p x-show="!scheduleDays.length">Set valid audit dates in Audit Details to prepare the daily schedule.</p>
                <div class="plan-edit-schedule-days" x-show="scheduleDays.length">
                    <p class="plan-note">Schedule entries cannot overlap on the same day. Meetings and breaks do not create tasks.</p>
                    @include('audit-plans.schedule-table', ['scheduleMode' => 'edit'])
                </div>
                <div x-show="!draft.scheduleEntries.length && draft.assignments.length" class="plan-classification"><strong>Legacy proposed assignments retained</strong><p>These saved date-only assignments have no session times. They remain preserved until you explicitly replace them with schedule entries.</p><template x-for="(item,index) in draft.assignments" :key="index"><p x-text="item.schedule + ' · ' + unitName(item.unitId) + ' · ' + auditorName(item.auditorId) + ' · ' + (item.process || 'Process not recorded')"></p></template></div></section>
            <section class="plan-form-section plan-wizard-panel" x-show="step === 5"><header class="plan-section-heading"><span class="plan-section-icon" aria-hidden="true">05</span><div><h2>Review &amp; Submit</h2><p>Review the exact draft before external authorization.</p></div></header><dl class="plan-summary"><dt>IQA No. / Type</dt><dd x-text="(draft.iqaNumber || 'Not recorded') + ' · ' + (draft.auditType==='special' ? 'Special' : 'Regular / Full')"></dd><dt>Audit title / Campus</dt><dd x-text="draft.cycle + ' · ' + campusNames(selectedCampusIds)"></dd><dt>Audit dates</dt><dd x-text="displayDate(draft.scheduleStart) + '–' + displayDate(draft.scheduleEnd)"></dd><dt>Supporting copy</dt><dd x-text="attachment ? attachment.filename + ' - Unverified' : 'Not attached - required before submission'"></dd><dt>Covered units</dt><dd x-text="draft.unitIds.map(id=>unitName(id)).join(', ')"></dd><dt>Criteria</dt><dd x-text="draft.criteria"></dd><dt>Objectives</dt><dd x-text="draft.objectiveItems.filter(item => item.trim()).map((item, index) => `${index + 1}. ${item}`).join('\n')"></dd><dt>Scope</dt><dd x-text="draft.scopeItems.filter(item => item.trim()).map((item, index) => `${index + 1}. ${item}`).join('\n')"></dd><dt x-show="draft.applicableProcesses.some(Boolean)">Previously recorded processes</dt><dd x-show="draft.applicableProcesses.some(Boolean)" x-text="draft.applicableProcesses.filter(Boolean).join(', ')"></dd><dt>Exact references</dt><dd x-text="draft.referenceRevisionIds.map(id=>referenceName(id)).join('\n') || 'None selected'"></dd><dt>Team members</dt><dd x-text="teamIds.map(id=>auditorName(id)).join(', ') || 'None selected'"></dd></dl>@include('audit-plans.schedule-table', ['scheduleMode' => 'review'])<div class="plan-signatories"><p><strong>Prepared by</strong><span x-text="data.currentPreparer?.name"></span></p><p><strong>Reviewed by</strong><span>External procedure — not established here</span></p><p><strong>Approved by</strong><span>External authorization required</span></p></div><p class="plan-note">Historical signatory labels are template information. This draft provides no institutional approval or publication.</p><label>Revision remarks <span class="plan-required">*</span><textarea x-model="draft.remarks" maxlength="3000" rows="2" placeholder="Describe this draft or revision"></textarea></label><div class="plan-actions plan-export-actions" x-show="editing?.canExport"><button type="button" class="plan-secondary" @click="exportPlan(editing)">JSON snapshot of saved version</button><a class="plan-secondary" :href="editing ? `/api/v1/audit-plans/${editing.id}/export/print` : '#'" target="_blank" rel="noopener">Print / PDF saved draft</a></div><p class="plan-note" x-show="dirty">Save changes before exporting the updated version.</p></section></fieldset></div>
            <footer class="plan-prepare-footer"><button type="button" class="plan-secondary" x-show="step > 1" @click="goStep(step-1)" :disabled="saving || uploading">Back</button><div class="plan-actions"><button type="button" class="plan-secondary" @click="save()" :disabled="saving || uploading">Save Draft</button><button type="button" class="plan-primary" x-show="step < 5" @click="goStep(step+1)" :disabled="saving || uploading">Continue</button><button type="button" class="plan-primary" x-show="step === 5" @click="save(true)" :disabled="saving || uploading">Submit for External Authorization</button></div></footer>
        </form>
    </dialog>
    @include('audit-plans.schedule-entry')
    <dialog x-ref="exitConfirmation" class="attention-dialog attention-confirmation"
        aria-labelledby="audit-plan-exit-title" aria-describedby="audit-plan-exit-description">
        <header><h2 id="audit-plan-exit-title" x-text="exitAction === 'reload' ? 'Reload Audit Plans?' : 'Discard audit plan changes?'"></h2></header>
        <div class="attention-dialog-body">
            <p id="audit-plan-exit-description">Your unsaved audit plan changes will be discarded.</p>
        </div>
        <footer>
            <button type="button" class="attention-button" autofocus @click="$refs.exitConfirmation.close()">Keep editing</button>
            <button type="button" class="attention-button is-primary" @click="confirmEditorExit()" x-text="exitAction === 'reload' ? 'Reload' : 'Discard'"></button>
        </footer>
    </dialog>
</section>
@endsection
