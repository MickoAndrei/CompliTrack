<dialog class="plan-editor plan-schedule-editor" x-ref="scheduleEntry" aria-labelledby="schedule-entry-title"
    @keydown.escape.prevent.stop="$refs.scheduleEntry.close()" @cancel.prevent="$refs.scheduleEntry.close()">
    <form x-ref="scheduleForm" @submit.prevent="saveSchedule()">
        <header class="plan-toolbar"><h2 id="schedule-entry-title" x-text="scheduleEditIndex >= 0 ? 'Edit Audit Schedule Entry' : 'Add Audit Schedule Entry'"></h2>
            <button type="button" class="plan-details-close" @click="$refs.scheduleEntry.close()" aria-label="Close schedule entry">&times;</button>
        </header>
        <div class="plan-schedule-body">
            <p x-page-notice role="alert" class="plan-form-error" x-show="error" x-text="error"></p>
            <p x-page-notice="'info'" role="status" x-show="scheduleNotice" x-text="scheduleNotice"></p>
            <div class="plan-two-columns">
                <label><span>Audit date <span class="plan-required">*</span></span><input type="date" x-model="scheduleDraft.date" :min="draft.scheduleStart" :max="draft.scheduleEnd" required></label>
                <label><span>Entry type <span class="plan-required">*</span></span><select x-model="scheduleDraft.type"><option value="audit_session">Audit session</option><option value="meeting">Meeting</option><option value="break" x-show="scheduleEditIndex >= 0 && scheduleDraft.type === 'break'">Break (existing)</option></select></label>
                <label><span>Start time (PHT) <span class="plan-required">*</span></span><select x-model="scheduleDraft.startTime" aria-describedby="plan-schedule-time-hint" required><option value="">Select start time</option><template x-for="time in scheduleTimeOptions('startTime')" :key="time.value"><option :value="time.value" :disabled="timeOptionDisabled(time.value, 'startTime')" x-text="time.label"></option></template></select></label>
                <label>End time (PHT; optional for existing breaks)<select x-model="scheduleDraft.endTime" aria-describedby="plan-schedule-time-hint" :required="scheduleDraft.type !== 'break'"><option value="">Select end time</option><template x-for="time in scheduleTimeOptions('endTime')" :key="time.value"><option :value="time.value" :disabled="timeOptionDisabled(time.value, 'endTime')" x-text="time.label"></option></template></select></label>
            </div>
            <p id="plan-schedule-time-hint" class="plan-note">Choose an end time after the start time. To move to a different time slot, clear either time first. Overlapping entries are unavailable.</p>
            <label x-show="scheduleDraft.type === 'meeting'">
                <span>Meeting title <span class="plan-required" aria-hidden="true">*</span></span>
                <input type="text" x-model="scheduleDraft.meetingTitle" maxlength="1000" :required="scheduleDraft.type === 'meeting'" :disabled="scheduleDraft.type !== 'meeting'" placeholder="Enter meeting title">
            </label>
            <fieldset x-show="scheduleDraft.type === 'audit_session'" :disabled="scheduleDraft.type !== 'audit_session'">
                <legend class="sr-only">Audit session details</legend>
                <h3>Process / Area</h3>
                <x-audit-plan-selector label="DPM / SCP revisions" field="controlledRevisionIds" :multiple="true"
                    options="selectedReferenceOptions" value="scheduleDraft.controlledRevisionIds"
                    on-change="setScheduleSelection('controlledRevisionIds', $event.detail.value)" placeholder="Search exact plan-selected revisions..." />
                <label>Applicable reference standards
                    <textarea x-model="scheduleDraft.referenceStandards" maxlength="2000" rows="2" placeholder="Enter applicable reference standards"></textarea>
                </label>
                <p class="plan-note" x-show="(scheduleDraft.standardRevisionIds || []).length" x-text="'Previously selected revisions: ' + (scheduleDraft.standardRevisionIds || []).map(id => referenceName(id)).join(', ')"></p>
                <x-audit-plan-selector label="Auditee" field="scheduleUnit" :required="true"
                    options="mappingUnitOptions()" value="scheduleDraft.unitId" on-change="setScheduleUnit($event.detail.value)" placeholder="Select Auditee" />
                <x-audit-plan-selector label="Auditor" field="scheduleAuditors" :required="true"
                    options="scheduledAuditorOptions(scheduleDraft.unitId)" value="scheduleDraft.auditorIds?.length === 1 ? scheduleDraft.auditorIds[0] : ''"
                    on-change="setScheduleSelection('auditorIds', [$event.detail.value])" placeholder="Select Auditor" />
                <p class="plan-note" x-show="scheduleDraft.auditorIds?.length > 1">This entry previously had multiple auditors. Select one auditor to update it.</p>
                <p class="plan-note">Only auditors selected for this audit plan on the Audit Team step are shown.</p>
            </fieldset>
        </div>
        <div class="plan-actions plan-schedule-footer"><button type="button" class="plan-secondary" @click="$refs.scheduleEntry.close()">Cancel</button><button type="submit" class="plan-primary">Save schedule entry</button></div>
    </form>
</dialog>
