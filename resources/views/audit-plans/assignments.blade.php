<section class="plan-assignment-register" :aria-busy="assignmentsLoading" aria-label="Persisted assignment register">
    <p class="plan-note" x-show="!historicalView">These are persisted assignments, including any retained from earlier published versions. Proposed selections in the editor stay inactive until authorized publication.</p>
    <p class="plan-note" x-show="historicalView">Scoped historical records without a recorded plan relationship. These records are read only; no plan relationship has been inferred.</p>
    <div class="plan-actions" x-show="!historicalView && !assignmentsError" aria-live="polite">
        <span class="plan-note" x-show="assignmentData.planContext" x-text="`Plan status: ${detailRow?.stateLabel || assignmentData.planContext?.status || 'Unknown'}`"></span>
        <button type="button" class="plan-secondary" @click="loadAssignments()" :disabled="assignmentsLoading">
            <span x-text="assignmentsLoading ? 'Loading…' : 'Refresh assignments'"></span>
        </button>
    </div>
    <p role="status" x-show="assignmentsLoading">Loading audit assignments...</p>
    <div x-show="assignmentsError"><p x-page-notice role="alert" x-text="assignmentsError"></p>
        <button type="button" class="plan-secondary" x-show="assignmentsRetryable" :disabled="assignmentsLoading" @click="retryAssignments()">
            <span x-text="assignmentsLoading ? 'Loading…' : 'Retry loading assignments'"></span>
        </button>
    </div>
    <div x-show="!assignmentsLoading && !assignmentsError">
        <dl class="plan-assignment-counts" aria-label="Assignment summary">
            <div><dt>Total records</dt><dd x-text="assignmentData.summary.total || 0"></dd></div>
            <div><dt>Assigned auditors</dt><dd x-text="assignmentData.summary.auditors || 0"></dd></div>
            <div><dt>Departments / offices</dt><dd x-text="assignmentData.summary.departments || 0"></dd></div>
            <div><dt>Preparing</dt><dd x-text="assignmentData.summary.draft || 0"></dd></div>
            <div><dt>In progress</dt><dd x-text="(assignmentData.summary.ready || 0) + (assignmentData.summary.in_progress || 0)"></dd></div>
            <div><dt>Submitted</dt><dd x-text="assignmentData.summary.submitted || 0"></dd></div>
            <div><dt>Completed</dt><dd x-text="(assignmentData.summary.accepted || 0) + (assignmentData.summary.completed || 0)"></dd></div>
        </dl>
        <form class="plan-assignment-filters" @submit.prevent="loadAssignments(1)">
            <label>Search assignments<input type="search" maxlength="160" x-model="assignmentFilters.search" placeholder="Reference, auditor, unit or process"></label>
            <label>Status<select x-model="assignmentFilters.status" @change="loadAssignments(1)"><option value="">All statuses</option>@foreach(['draft'=>'Draft / preparing','ready'=>'In progress','in_progress'=>'In progress (recorded)','submitted'=>'Submitted','returned'=>'Returned','accepted'=>'Accepted / completed','completed'=>'Completed','cancelled'=>'Cancelled','revoked'=>'Revoked'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
            <label>Department / office<select x-model="assignmentFilters.departmentId" @change="loadAssignments(1)"><option value="">All departments / offices</option><template x-for="unit in assignmentData.filters.units" :key="unit.id"><option :value="unit.id" x-text="unit.name"></option></template></select></label>
            <label>Assigned auditor<select x-model="assignmentFilters.auditorId" @change="loadAssignments(1)"><option value="">All auditors</option><template x-for="person in assignmentData.filters.auditors" :key="person.id"><option :value="person.id" x-text="person.name"></option></template></select></label>
            <div class="plan-actions"><button type="submit" class="plan-secondary">Search</button><button type="button" class="plan-secondary" @click="clearAssignmentFilters()">Reset filters</button></div>
        </form>
        <p role="status" x-show="!assignmentData.data.length && historicalView">No historical assignments match your search or filters.</p>
        <p role="status" x-show="!assignmentData.data.length && !historicalView && assignmentData.summary.total > 0">No assignments match your search or filters.</p>
        <p role="status" x-show="!assignmentData.data.length && !historicalView && !assignmentData.summary.total && assignmentData.planContext?.hasPublishedAssignments">No retained assignments are available within your current authorized scope.</p>
        <p role="status" x-show="!assignmentData.data.length && !historicalView && !assignmentData.summary.total && !assignmentData.planContext?.hasPublishedAssignments">No published assignments yet. Proposed assignments will become active after authorized publication.</p>
        <div class="plan-assignment-records">
            <template x-for="assignment in assignmentData.data" :key="assignment.id"><article class="plan-assignment-record" :class="{'is-linked-record': linkedAssignmentId === assignment.id}">
                <header><div><h3 x-text="assignment.code || assignment.title"></h3><p x-text="assignment.title"></p></div><span class="plan-state" x-text="assignment.statusLabel"></span></header>
                <dl class="plan-summary">
                    <dt>Assigned auditor</dt><dd x-text="assignment.auditor"></dd><dt>Department / office</dt><dd x-text="assignment.department"></dd>
                    <dt>Process</dt><dd x-text="assignment.process || 'Not recorded'"></dd><dt>Schedule</dt><dd x-text="[assignment.schedule, [assignment.startTime, assignment.endTime].filter(Boolean).join('–')].filter(Boolean).join(' · ') || 'Not recorded'"></dd>
                    <dt>Scope</dt><dd x-text="assignment.scope || 'Not recorded'"></dd><dt>Criteria</dt><dd x-text="assignment.criteria || 'Not recorded'"></dd>
                    <dt x-show="!historicalView">Published plan version / session</dt><dd x-show="!historicalView" x-text="`${assignment.planVersion || 'Historical version not recorded'} · ${assignment.scheduleEntryId || 'Session not recorded'}`"></dd>
                </dl>
                <p class="plan-note" x-text="assignment.changeRestriction"></p>
                <button type="button" class="plan-secondary" x-show="!historicalView && !assignment.readOnly" @click="selectedAssignment = assignment">Review amendment requirements</button>
                <details class="plan-assignment-history"><summary>Assignment history</summary><p x-show="!assignment.history.length">No assignment events recorded.</p><template x-for="(event, index) in assignment.history" :key="index"><p><strong x-text="event.action.replaceAll('_', ' ')"></strong> · <span x-text="event.actor"></span> · <time :datetime="event.at" x-text="date(event.at, {precise:true})"></time><br><span x-text="event.notes"></span></p></template></details>
            </article></template>
        </div>
        <nav class="plan-assignment-pagination" aria-label="Assignment pages" x-show="assignmentData.meta.total">
            <span x-text="`${assignmentData.meta.total} records · Page ${assignmentData.meta.page} of ${assignmentData.meta.lastPage}`"></span><div><button type="button" class="plan-secondary" :disabled="assignmentData.meta.page <= 1" @click="loadAssignments(assignmentData.meta.page - 1)">Previous</button><button type="button" class="plan-secondary" :disabled="assignmentData.meta.page >= assignmentData.meta.lastPage" @click="loadAssignments(assignmentData.meta.page + 1)">Next</button></div>
        </nav>
        <section class="plan-amendment-guidance" x-show="selectedAssignment && !historicalView" aria-label="Controlled amendment requirements">
            <h3>Controlled amendment</h3><p x-text="selectedAssignment?.code"></p><p>Tactical reassignment is unavailable until delegated authority and its bounds are confirmed. It requires justification, effective date, eligibility and conflict checks, a versioned handover and history. Original deadlines, unfinished work, signed records and CAR duties must be preserved.</p>
            <p>For a material change, revise the plan, obtain matching external authorization and use the authorized publication workflow. The signed plan and existing assignments remain unchanged here. Submitted and completed work is protected.</p>
            <button type="button" class="plan-secondary" x-show="detailRow?.canRevise" @click="detailTab = 'overview'; selectedAssignment = null">Open plan revision controls</button>
        </section>
    </div>
</section>
