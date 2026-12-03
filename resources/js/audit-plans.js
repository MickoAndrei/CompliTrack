import { portalDate } from './portal-date';

const errorMessage = error => Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || 'Unable to save. Please retry.';
const clone = value => JSON.parse(JSON.stringify(value));

document.addEventListener('alpine:init', () => {
    Alpine.data('auditPlans', () => ({
        data: { plans: [], archives: [], references: [], units: [], reviewers: [], auditors: [], campuses: [], organizationGroups: [], currentPreparer: null },
        loading: true, saving: false, error: '', loadError: '', notice: '', editing: null, selected: '', remarks: {}, evidence: {}, draft: {},
        date: portalDate, statusFilter: '', search: '', unitFilter: '', sortBy: 'newest', page: 1, perPage: 10, detailId: null,
        step: 1, dirty: false, scheduleDraft: {}, scheduleEditIndex: -1, dayPage: 0,
        steps: [
            { number: 1, label: 'Audit Details' }, { number: 2, label: 'Criteria & Scope' },
            { number: 3, label: 'Audit Team' }, { number: 4, label: 'Audit Schedule' }, { number: 5, label: 'Review & Submit' },
        ],
        init() {
            this.draft = this.blank(); this.load();
            window.addEventListener('beforeunload', event => { if (this.dirty) { event.preventDefault(); event.returnValue = ''; } });
        },
        blank() {
            return { preparationSchema: 2, iqaNumber: '', auditType: 'regular_full', cycle: '', campusId: '', organizationGroupIds: [], unitIds: [],
                scheduleStart: '', scheduleEnd: '', objectiveItems: [''], scopeItems: [''], applicableProcesses: [''],
                objectives: '', scope: '', criteria: '', referenceRevisionIds: [], reviewerIds: [], teamMembers: [],
                dailySecretaries: [], scheduleEntries: [], assignments: [], procedureReference: '', remarks: '' };
        },
        countStatus(status) { return (this.data.plans || []).filter(row => !status || row.plan.status === status).length; },
        unitNames(row) { return (row.plan.header.unitIds || []).map(id => this.unitName(id)).join(', ') || '—'; },
        unitName(id) { return this.data.units.find(unit => unit.id === id)?.name || id || 'Not selected'; },
        auditorName(id) { return this.data.auditors.find(person => person.id === id)?.name || this.data.reviewers.find(person => person.id === id)?.name || id || 'Not selected'; },
        referenceName(id) { const item = this.data.references.find(reference => reference.revisionId === id); return item ? `${item.reference || item.title} · R${item.revisionNumber || '?'}` : id; },
        timeLabel(entry) { return entry.startTime + (entry.endTime ? '–' + entry.endTime : ' (end not specified)'); },
        mappingLabel(entry) { return [{unitId:entry.unitId,auditorIds:entry.auditorIds || []},...(entry.additionalUnitMappings || [])]
            .map(mapping => this.unitName(mapping.unitId) + ': ' + mapping.auditorIds.map(id => this.auditorName(id)).join(', ')).join('; '); },
        meetingAudience(entry) { const labels={all_auditors:'All selected auditors',audit_team:'Audit team',top_management:'Top management',process_owners:'Process owners'};
            return (entry.participantGroups || []).map(group => labels[group]).join(', ') + (entry.participantNotes ? ' · ' + entry.participantNotes : ''); },
        schedule(row) { const h = row.plan.header; return h.scheduleStart && h.scheduleEnd ? `${h.scheduleStart} to ${h.scheduleEnd}` : '—'; },
        get filteredPlans() {
            const query = this.search.trim().toLowerCase();
            return (this.data.plans || []).filter(row => (!this.statusFilter || row.plan.status === this.statusFilter)
                && (!this.unitFilter || (row.plan.header.unitIds || []).includes(this.unitFilter))
                && (!query || `${row.title || ''} ${row.reference || ''}`.toLowerCase().includes(query))).sort((a, b) => {
                    if (this.sortBy === 'title') return (a.title || '').localeCompare(b.title || '');
                    const order = String(b.plan.updatedAt || '').localeCompare(String(a.plan.updatedAt || ''));
                    return this.sortBy === 'oldest' ? -order : order;
                });
        },
        get lastPage() { return Math.max(1, Math.ceil(this.filteredPlans.length / this.perPage)); },
        get visiblePlans() { return this.filteredPlans.slice((this.page - 1) * this.perPage, this.page * this.perPage); },
        get detailRow() { return (this.data.plans || []).find(row => row.id === this.detailId); },
        get documentChoices() { return (this.data.archives || []).filter(row => row.eligible); },
        get needsClassification() { return this.editing ? !this.editing.documentEligible : !!this.selected && !(this.data.archives || []).find(row => row.id === this.selected)?.eligible; },
        get campusUnits() { return (this.data.units || []).filter(unit => !this.draft.campusId || unit.campusId === this.draft.campusId); },
        get availableGroups() { return (this.data.organizationGroups || []).filter(group => !this.draft.campusId || group.campusId === this.draft.campusId); },
        get scheduleDays() {
            if (!this.draft.scheduleStart || !this.draft.scheduleEnd || this.draft.scheduleEnd < this.draft.scheduleStart) return [];
            const result = [], cursor = new Date(`${this.draft.scheduleStart}T00:00:00Z`), end = new Date(`${this.draft.scheduleEnd}T00:00:00Z`);
            cursor.setUTCDate(cursor.getUTCDate() + Math.min(this.dayPage, this.dayPageCount - 1) * 14);
            while (cursor <= end && result.length < 14) { result.push(cursor.toISOString().slice(0, 10)); cursor.setUTCDate(cursor.getUTCDate() + 1); }
            return result;
        },
        get dayPageCount() {
            const start = Date.parse(`${this.draft.scheduleStart}T00:00:00Z`), end = Date.parse(`${this.draft.scheduleEnd}T00:00:00Z`);
            return Number.isFinite(start) && Number.isFinite(end) && end >= start ? Math.max(1, Math.ceil(((end - start) / 86400000 + 1) / 14)) : 1;
        },
        get teamIds() { return (this.draft.teamMembers || []).map(member => member.auditorId); },
        openDetails(row) {
            this.detailId = row.id; this.error = ''; this.notice = '';
            this.evidence[row.id] ||= { evidenceDocumentId: '', authorizationReference: '', issuer: '', authorizationDate: '' };
            this.$refs.details.showModal();
        },
        async load() {
            this.loading = true; this.loadError = '';
            try {
                const { data } = await window.axios.get('/api/v1/audit-plans');
                if (this.detailId && !data.plans.some(row => row.id === this.detailId)) { if (this.$refs.details.open) this.$refs.details.close(); this.detailId = null; }
                this.data = data; this.page = Math.min(this.page, this.lastPage);
            } catch (error) { this.loadError = errorMessage(error); }
            finally { this.loading = false; }
        },
        toggleArray(field, id) {
            const values = this.draft[field] || [];
            this.draft[field] = values.includes(id) ? values.filter(value => value !== id) : [...values, id]; this.dirty = true;
        },
        toggleSelection(field, id) {
            if (field === 'unitIds' && this.campusUnits.some(item => item.id === id)) this.toggleArray(field, id);
            if (field === 'reviewerIds' && this.data.reviewers.some(item => item.id === id)) this.toggleArray(field, id);
        },
        changeCampus() {
            const allowedUnits = this.campusUnits.map(unit => unit.id), allowedGroups = this.availableGroups.map(group => group.id);
            this.draft.unitIds = this.draft.unitIds.filter(id => allowedUnits.includes(id));
            this.draft.organizationGroupIds = this.draft.organizationGroupIds.filter(id => allowedGroups.includes(id));
            this.draft.scheduleEntries = this.draft.scheduleEntries.filter(entry => !entry.unitId || allowedUnits.includes(entry.unitId)); this.dirty = true;
        },
        addItem(field) { this.draft[field].push(''); this.dirty = true; },
        removeItem(field, index) { if (this.draft[field].length > 1) this.draft[field].splice(index, 1); this.dirty = true; },
        toggleTeam(auditorId) {
            const index = this.draft.teamMembers.findIndex(member => member.auditorId === auditorId);
            if (index >= 0) {
                this.draft.teamMembers.splice(index, 1);
                this.draft.scheduleEntries.forEach(entry => { entry.auditorIds = (entry.auditorIds || []).filter(id => id !== auditorId); });
            } else this.draft.teamMembers.push({ auditorId, independenceNotes: '' });
            this.dirty = true;
        },
        secretaryFor(day) { return this.draft.dailySecretaries.find(item => item.date === day)?.userId || ''; },
        setSecretary(day, userId) {
            this.draft.dailySecretaries = this.draft.dailySecretaries.filter(item => item.date !== day);
            if (userId) this.draft.dailySecretaries.push({ date: day, userId }); this.dirty = true;
        },
        entriesForDay(day) { return this.draft.scheduleEntries.filter(entry => entry.date === day).sort((a, b) => a.startTime.localeCompare(b.startTime)); },
        newScheduleEntry(day = '') {
            return { id: '', date: day || this.draft.scheduleStart || '', startTime: '08:00', endTime: '09:00', type: 'audit_session',
                processArea: '', unitId: '', auditorIds: [], controlledRevisionIds: [], standardRevisionIds: [],
                additionalUnitMappings: [], participantGroups: [], participantNotes: '' };
        },
        openSchedule(day = '', index = -1) {
            this.scheduleEditIndex = index;
            this.scheduleDraft = index >= 0 ? {...this.newScheduleEntry(day), ...clone(this.draft.scheduleEntries[index])} : this.newScheduleEntry(day);
            this.$refs.scheduleEntry.showModal();
        },
        editSchedule(entry) { this.openSchedule('', this.draft.scheduleEntries.findIndex(item => item.id === entry.id)); },
        saveSchedule() {
            if (!this.$refs.scheduleForm.reportValidity()) return;
            if (!(this.scheduleDraft.type === 'break' && !this.scheduleDraft.endTime) && this.scheduleDraft.endTime <= this.scheduleDraft.startTime) {
                this.error = 'End time must be after start time. Only breaks may omit the end time.'; return;
            }
            if (this.scheduleDraft.type === 'audit_session' && (!this.scheduleDraft.unitId || !this.scheduleDraft.processArea.trim() || !this.scheduleDraft.auditorIds.length)) {
                this.error = 'Audit sessions require a unit, process or area, and at least one selected team member.'; return;
            }
            if (!this.scheduleDraft.id) this.scheduleDraft.id = `session_${Date.now()}_${Math.random().toString(36).slice(2, 9)}`;
            if (this.scheduleDraft.type !== 'audit_session') Object.assign(this.scheduleDraft, { unitId: '', auditorIds: [], controlledRevisionIds: [], standardRevisionIds: [], additionalUnitMappings: [] });
            if (this.scheduleDraft.type === 'break') Object.assign(this.scheduleDraft, { participantGroups: [], participantNotes: '' });
            if (this.scheduleEditIndex >= 0) this.draft.scheduleEntries.splice(this.scheduleEditIndex, 1, clone(this.scheduleDraft));
            else this.draft.scheduleEntries.push(clone(this.scheduleDraft));
            this.draft.preparationSchema = 2;
            this.error = ''; this.dirty = true; this.$refs.scheduleEntry.close();
        },
        removeSchedule(id) { this.draft.scheduleEntries = this.draft.scheduleEntries.filter(entry => entry.id !== id); this.dirty = true; },
        displayDate(value) { const parts = String(value || '').split('-'); return parts.length === 3 ? `${parts[1]}/${parts[2]}/${parts[0]}` : ''; },
        setDate(field, input) {
            const value = input.value.trim();
            if (!value) { this.draft[field] = ''; input.setCustomValidity(''); return; }
            const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value), iso = match ? `${match[3]}-${match[1]}-${match[2]}` : '';
            const date = new Date(`${iso}T00:00:00Z`);
            if (!match || match[3] === '0000' || Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== iso) { input.setCustomValidity('Enter a valid date in MM/DD/YYYY format.'); return; }
            if (field === 'scheduleStart' && this.data.earliestStartDate && iso < this.data.earliestStartDate) { input.setCustomValidity('Start date must be tomorrow or later.'); return; }
            input.setCustomValidity(''); this.draft[field] = iso; this.dirty = true;
        },
        edit(row = null) {
            this.editing = row; this.selected = row?.id || ''; this.error = ''; this.notice = ''; this.step = 1; this.dayPage = 0;
            const stored = clone(row?.plan?.header || {}); this.draft = { ...this.blank(), ...stored };
            if (row && !stored.preparationSchema) this.draft.preparationSchema = stored.scheduleEntries?.length ? 2 : 1;
            this.draft.objectiveItems = stored.objectiveItems?.length ? stored.objectiveItems : (String(stored.objectives || '').split(/\r?\n/).filter(Boolean).length ? String(stored.objectives).split(/\r?\n/).filter(Boolean) : ['']);
            this.draft.scopeItems = stored.scopeItems?.length ? stored.scopeItems : (String(stored.scope || '').split(/\r?\n/).filter(Boolean).length ? String(stored.scope).split(/\r?\n/).filter(Boolean) : ['']);
            this.draft.applicableProcesses = stored.applicableProcesses?.length ? stored.applicableProcesses : [''];
            this.draft.referenceRevisionIds = stored.referenceRevisionIds || (stored.referenceRevisions || []).map(item => item.revisionId).filter(Boolean);
            this.draft.teamMembers = stored.teamMembers || []; this.draft.scheduleEntries = stored.scheduleEntries || []; this.draft.dailySecretaries = stored.dailySecretaries || [];
            if (!row) { const currentId = String(this.data.currentPreparer?.id || document.body.dataset.userId || ''); this.draft.reviewerIds = currentId ? [currentId] : []; }
            this.dirty = false; this.$refs.editor.showModal();
            this.$nextTick(() => [['startText', 'scheduleStart'], ['endText', 'scheduleEnd']].forEach(([ref, field]) => {
                this.$refs[ref].setCustomValidity(''); this.$refs[ref].value = this.displayDate(this.draft[field]);
            }));
        },
        goStep(number) {
            this.error = ''; this.step = Math.min(5, Math.max(1, number)); this.$nextTick(() => this.$refs.stepHeading?.focus());
        },
        closeEditor() {
            if (this.saving) return;
            if (!this.dirty || window.confirm('Discard unsaved audit-plan changes?')) { this.dirty = false; this.$refs.editor.close(); }
        },
        showValidation(error) {
            this.error = errorMessage(error);
            const field = Object.keys(error.response?.data?.errors || {})[0] || '';
            if (/^(iqaNumber|auditType|cycle|campusId|organizationGroupIds|unitIds|scheduleStart|scheduleEnd)/.test(field)) this.step = 1;
            else if (/^(objectiveItems|scopeItems|criteria|reference|applicableProcesses)/.test(field)) this.step = 2;
            else if (/^(teamMembers|procedureReference)/.test(field)) this.step = 3;
            else if (/^(scheduleEntries|dailySecretaries|assignments)/.test(field)) this.step = 4;
            this.$nextTick(() => {
                this.$refs.editorForm?.querySelectorAll('[data-plan-field-error]').forEach(node => node.remove());
                for (const [key, messages] of Object.entries(error.response?.data?.errors || {})) {
                    const base = key.split('.')[0];
                    const input = [...(this.$refs.editorForm?.querySelectorAll('[x-model]') || [])].find(node => node.getAttribute('x-model') === `draft.${base}`);
                    if (!input) continue;
                    const note = document.createElement('span'); note.dataset.planFieldError = ''; note.className = 'plan-field-error';
                    note.id = `plan-error-${base}`; note.textContent = messages.join(' '); input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', note.id); input.after(note);
                }
                this.$refs.editorForm?.querySelector('.plan-form-error')?.focus();
            });
        },
        buildPayload() {
            const payload = clone(this.draft);
            payload.objectiveItems = payload.objectiveItems.map(item => item.trim()).filter(Boolean);
            payload.scopeItems = payload.scopeItems.map(item => item.trim()).filter(Boolean);
            payload.applicableProcesses = payload.applicableProcesses.map(item => item.trim()).filter(Boolean);
            payload.objectives = payload.objectiveItems.join('\n'); payload.scope = payload.scopeItems.join('\n');
            return payload;
        },
        async save(submit = false) {
            if (this.saving) return; this.error = ''; this.notice = '';
            if (!this.selected || !this.draft.unitIds.length || !this.draft.reviewerIds.length) { this.error = 'Select a working plan document, campus, and at least one covered unit.'; return; }
            if (this.needsClassification) { this.error = 'This document requires verified audit-plan classification through the authorized document workflow before preparation.'; return; }
            this.setDate('scheduleStart', this.$refs.startText); this.setDate('scheduleEnd', this.$refs.endText);
            if (!this.$refs.startText.reportValidity() || !this.$refs.endText.reportValidity()) { this.step = 1; return; }
            if (!this.draft.scheduleStart || !this.draft.scheduleEnd || this.draft.scheduleEnd < this.draft.scheduleStart) { this.error = 'Choose a valid audit schedule. End date must be on or after start date.'; this.step = 1; return; }
            const procedure = String(this.draft.procedureReference || '').trim();
            if (procedure.length < 5 || !/\p{L}/u.test(procedure) || ['none','na','notapplicable','nil','null','tbd','tobeconfirmed','unknown','pending','test','placeholder'].includes(procedure.toLowerCase().replace(/[^a-z0-9]/g,''))) { this.error = 'Provide the applicable independence/conflict procedure code or meaningful reference.'; this.step = 3; return; }
            if (submit && !this.draft.scheduleEntries.some(entry => entry.type === 'audit_session')) { this.error = 'Add at least one explicitly mapped audit session before submission.'; this.step = 4; return; }
            this.saving = true;
            try {
                const saved = await window.axios.post(`/api/v1/audit-plans/${this.selected}`, { ...this.buildPayload(), action: 'save', version: this.editing?.plan.version || 0 });
                // A successful save remains a persisted draft even if the subsequent submit request fails.
                this.editing = { ...(this.editing || {}), id: this.selected, documentEligible: true, canExport: true,
                    plan: { ...(this.editing?.plan || {}), version: saved.data.version, header: this.buildPayload() } };
                if (submit) await window.axios.post(`/api/v1/audit-plans/${this.selected}`, { action: 'submit', version: saved.data.version, remarks: this.draft.remarks || 'Submitted for external authorization.' });
                this.dirty = false; this.$refs.editor.close(); await this.load();
                this.notice = submit ? 'Plan submitted for external authorization preparation. No assignments were activated.' : 'Draft saved. Reopen it to continue preparation or submit when complete.';
            } catch (error) { this.showValidation(error); if (error.response?.status === 409) await this.load(); }
            finally { this.saving = false; }
        },
        async exportPlan(row) {
            if (this.saving) return; this.saving = true; this.error = '';
            try {
                const response = await window.axios.get(`/api/v1/audit-plans/${encodeURIComponent(row.id)}/export`, { responseType: 'blob' });
                const url = URL.createObjectURL(response.data);
                try { const link = document.createElement('a'); link.href = url; link.download = 'audit-plan-preparation.json'; document.body.appendChild(link); link.click(); link.remove(); }
                finally { URL.revokeObjectURL(url); }
                this.notice = 'Preparation snapshot downloaded. It is not an authorization or approval.';
            } catch { this.error = 'The preparation snapshot could not be downloaded. Please retry.'; }
            finally { this.saving = false; }
        },
        async act(row, action) {
            if (this.saving) return; this.saving = true; this.error = ''; this.notice = '';
            try { const { data } = await window.axios.post(`/api/v1/audit-plans/${row.id}`, { action, version: row.plan.version, remarks: this.remarks[row.id] || '' }); this.notice = data.message; this.remarks[row.id] = ''; await this.load(); }
            catch (error) { this.error = errorMessage(error); if (error.response?.status === 409) await this.load(); }
            finally { this.saving = false; }
        },
        async attachEvidence(row) {
            if (this.saving) return; const form = this.evidence[row.id] || {}, [issuerOrganizationType, issuerOrganizationId] = String(form.issuer || '').split('|');
            this.saving = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.post(`/api/v1/audit-plans/${encodeURIComponent(row.id)}/authorization-evidence`, { planVersion: row.plan.version,
                    snapshotHash: row.preparationSnapshotHash, evidenceDocumentId: form.evidenceDocumentId, authorizationReference: form.authorizationReference,
                    issuerOrganizationType, issuerOrganizationId, authorizationDate: form.authorizationDate });
                this.notice = data.message; this.evidence[row.id] = { evidenceDocumentId: '', authorizationReference: '', issuer: '', authorizationDate: '' }; await this.load();
            } catch (error) { this.error = errorMessage(error); if (error.response?.status === 409) await this.load(); }
            finally { this.saving = false; }
        },
    }));
});
