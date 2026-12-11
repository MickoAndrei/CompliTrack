@php($scheduleHeader = $scheduleMode === 'details' ? 'row.plan.header' : 'draft')
@if($scheduleMode !== 'edit')
    <div @class(['plan-schedule-header' => $scheduleMode === 'details'])
        x-data="{
            get scheduleSecretaryId() {
                const header = {{ $scheduleHeader }};
                if (Object.hasOwn(header, 'secretaryId')) return header.secretaryId;
                const secretaries = [...new Set((header.dailySecretaries || []).map(item => item.userId).filter(Boolean))];
                return secretaries.length === 1 ? secretaries[0] : '';
            }
        }">
        @if ($scheduleMode === 'details')
            <div class="plan-schedule-heading">
                <span class="plan-schedule-heading-icon" aria-hidden="true" x-init="$nextTick(() => window.renderIcons?.())"><i data-lucide="calendar-days"></i></span>
                <div>
                    <div class="plan-schedule-title">
                        <h3>Audit Schedule</h3>
                        <span class="plan-state" x-text="row.stateLabel"></span>
                    </div>
                    <p class="plan-note">Proposed sessions become active assignments after publication. Each published assignment keeps its plan version and session details.</p>
                </div>
            </div>
            <dl class="plan-schedule-secretary" x-show="scheduleSecretaryId">
                <dt>Secretary</dt>
                <dd x-text="auditorName(scheduleSecretaryId)"></dd>
            </dl>
        @else
            <p x-show="scheduleSecretaryId"><strong>Secretary:</strong> <span x-text="auditorName(scheduleSecretaryId)"></span></p>
        @endif
    </div>
@endif
<template x-for="day in {{ $scheduleMode === 'details' ? 'scheduleDaysFor(row.plan.header)' : 'scheduleDays' }}" :key="day">
    <article class="plan-day plan-day-table" x-data="{ get scheduleHeader() { return {{ $scheduleHeader }} } }">
        @if($scheduleMode === 'edit')
        <div class="plan-day-controls">
            <button type="button" class="plan-secondary" @click="openSchedule(day)">Add entry</button>
        </div>
        @endif
        <div class="plan-schedule-table-wrap">
            <table class="plan-schedule-table">
                <colgroup><col style="width:18%"><col style="width:38%"><col style="width:22%"><col style="width:22%"></colgroup>
                <thead>
                    <tr><th class="plan-schedule-day-heading" colspan="4" scope="colgroup" x-text="scheduleDayLabel(day, scheduleHeader)"></th></tr>
                    <tr><th scope="col">Time</th><th scope="col">Process / Area</th><th scope="col">Auditor</th><th scope="col">Auditee</th></tr>
                </thead>
                <tbody><template x-for="entry in scheduleRows(day, scheduleHeader)" :key="entry.id">
                    <tr>
                        <td class="plan-schedule-time" x-text="entry.automaticLunch ? '12:00 NOON' : timeLabel(entry)"></td>
                        <template x-if="entry.type === 'audit_session'"><td>
                            <div x-show="(entry.controlledRevisionIds || []).length" x-text="(entry.controlledRevisionIds || []).map(id => scheduleReferenceName(id, scheduleHeader)).join(', ')"></div>
                            <div class="plan-schedule-preserve" x-show="entry.referenceStandards" x-text="entry.referenceStandards"></div>
                            <div x-show="(entry.standardRevisionIds || []).length" x-text="(entry.standardRevisionIds || []).map(id => scheduleReferenceName(id, scheduleHeader)).join(', '"></div>
                            <div x-show="entry.processArea" x-text="entry.processArea"></div>
                            <span x-show="!(entry.controlledRevisionIds || []).length && !entry.referenceStandards && !(entry.standardRevisionIds || []).length && !entry.processArea">—</span>
                            <p class="plan-field-error" x-show="scheduleNeedsReview(entry)">Select an auditee and auditor.</p>
                        </td></template>
                        <template x-if="entry.type === 'audit_session'"><td x-text="scheduleAuditors(entry)"></td></template>
                        <template x-if="entry.type === 'audit_session'"><td>
                            <span x-text="scheduleAuditees(entry)"></span>
                            @if($scheduleMode === 'edit')
                                <div class="plan-schedule-row-actions"><button type="button" class="plan-secondary" @click="editSchedule(entry)">Edit</button><button type="button" class="plan-secondary" @click="removeSchedule(entry.id)">Remove</button></div>
                            @endif
                        </td></template>
                        <template x-if="entry.type !== 'audit_session'"><td colspan="3" class="plan-schedule-meeting">
                            <span x-text="entry.automaticLunch ? 'Lunch Break' : meetingTitle(entry)"></span>
                            @if($scheduleMode === 'edit')
                                <div class="plan-schedule-row-actions" x-show="!entry.automaticLunch"><button type="button" class="plan-secondary" @click="editSchedule(entry)">Edit</button><button type="button" class="plan-secondary" @click="removeSchedule(entry.id)">Remove</button></div>
                            @endif
                        </td></template>
                    </tr>
                </template></tbody>
            </table>
        </div>
    </article>
</template>
