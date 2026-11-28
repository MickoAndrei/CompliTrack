import { portalDate } from './portal-date';

const errorMessage = error => Object.values(error.response?.data?.errors || {}).flat().join(' ')
    || error.response?.data?.message || 'Unable to save. Please retry.';
const scheduleUuid = () => {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

document.addEventListener('alpine:init', () => {
    Alpine.data('auditPlanPermissions', () => ({
        roles: [], selected: 0, permission: 'audit_plans.approve', enabled: false, password: '', remarks: '',
        loading: true, saving: false, error: '', notice: '',
        init() { this.load(); },
        current() { return this.roles.find(role => role.roleId === Number(this.selected)); },
        choose() { this.enabled = this.current()?.enabled || false; this.password = ''; this.remarks = ''; },
        async load() {
            this.loading = true; this.error = '';
            try {
                const { data } = await window.axios.get('/api/v1/roles', { params: { permission: this.permission } });
                this.roles = data.roles; this.choose();
            } catch (error) { this.error = errorMessage(error); }
            finally { this.loading = false; }
        },
        async save() {
            if (this.saving || !this.current()) return;
            this.saving = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.patch(`/api/v1/roles/${this.selected}/permissions`, {
                    permission: this.permission, enabled: this.enabled, version: this.current().version,
                    password: this.password, remarks: this.remarks,
                });
                this.roles = data.roles; this.choose(); this.notice = 'Permission updated.';
            } catch (error) { this.error = errorMessage(error); if (error.response?.status === 409) await this.load(); }
            finally { this.password = ''; this.saving = false; }
        },
    }));

    Alpine.data('auditPlans', () => ({
        data: { plans: [], archives: [], units: [], reviewers: [], teamMembers: [], dpmDocuments: [], referenceStandards: [] },
        loading: true, saving: false, generating: false, error: '', notice: '', preparing: false, step: 0,
        stepLabels: ['Audit Details', 'Criteria & Scope', 'Audit Team', 'Audit Schedule', 'Review & Submit'],
        editing: null, planId: '', remarks: {}, draft: {}, date: portalDate,
        statusFilter: '', search: '', unitFilter: '', sortBy: 'newest', page: 1, perPage: 10, detailId: null,
        planMenuTarget: null, planMenuTrigger: null,
        standardSearch: '', memberSearch: '', dpmSearch: '', newStandard: '', newDpmCode: '', newDpmTitle: '',
        newDayDate: '', scheduleDraft: {
            id: '', type: 'session', date: '', startTime: '', endTime: '', processArea: '',
            referenceDocumentIds: [], referenceDocuments: [], applicableReferenceStandards: [], auditorIds: [], departmentIds: [],
        }, scheduleEditing: null,

        init() { this.draft = this.blank(); this.load(); },
        blank() {
            const leaderId = String(document.body.dataset.userId || '');
            return {
                iqaNo: '', auditType: 'Regular / Full', campus: 'Claveria', college: 'CET',
                unitIds: [], reviewerIds: leaderId ? [leaderId] : [], auditTeamLeaderId: leaderId, teamMemberIds: [],
                scheduleStart: '', scheduleEnd: '', referenceStandards: [], objectives: [], scopeItems: [],
                scheduleDays: [], scheduleEntries: [], scope: '', criteria: '', legacyCriteria: '', remarks: '',
            };
        },
        countStatus(status) { return (this.data.plans || []).filter(row => !status || row.plan.status === status).length; },
        unitName(id) { return this.data.units.find(unit => unit.id === String(id))?.name || String(id || ''); },
        unitNames(row) { return (row.plan.header.unitIds || []).map(id => this.unitName(id)).join(', '); },
        personName(id) {
            if (!id) return '';
            return this.data.teamMembers.find(person => person.id === String(id))?.name
                || this.data.reviewers.find(person => person.id === String(id))?.name || String(id);
        },
        displayLongDate(value) {
            if (!value) return 'Not selected';
            const date = new Date(`${value}T12:00:00`);
            return Number.isNaN(date.getTime()) ? value
                : new Intl.DateTimeFormat('en', { year: 'numeric', month: 'short', day: 'numeric' }).format(date);
        },
        entryTypeLabel(type) { return ({ session: 'Audit Session', meeting: 'Meeting', break: 'Break' })[type] || 'Schedule Entry'; },
        schedule(row) {
            const header = row.plan.header;
            return header.scheduleStart && header.scheduleEnd ? `${header.scheduleStart} to ${header.scheduleEnd}` : '—';
        },
        get filteredPlans() {
            const search = this.search.trim().toLowerCase();
            return (this.data.plans || []).filter(row => (!this.statusFilter || row.plan.status === this.statusFilter)
                && (!this.unitFilter || (row.plan.header.unitIds || []).includes(this.unitFilter))
                && (!search || `${row.title || ''} ${row.reference || ''} ${row.plan?.header?.iqaNo || ''}`.toLowerCase().includes(search))).sort((a, b) => {
                if (this.sortBy === 'title') return (a.title || '').localeCompare(b.title || '');
                const order = String(b.plan.updatedAt || '').localeCompare(String(a.plan.updatedAt || ''));
                return this.sortBy === 'oldest' ? -order : order;
            });
        },
        get lastPage() { return Math.max(1, Math.ceil(this.filteredPlans.length / this.perPage)); },
        get visiblePlans() { return this.filteredPlans.slice((this.page - 1) * this.perPage, this.page * this.perPage); },
        get detailRow() { return (this.data.plans || []).find(row => row.id === this.detailId); },
        togglePlanMenu(row, trigger) {
            if (this.planMenuTarget?.id === row.id) { this.closePlanMenu(); return; }
            this.planMenuTarget = row;
            this.planMenuTrigger = trigger;
            const triggerRect = trigger.getBoundingClientRect();
            this.$nextTick(() => {
                const menu = this.$refs.planMenu;
                const menuRect = menu.getBoundingClientRect();
                menu.style.left = `${Math.max(8, Math.min(triggerRect.right - menuRect.width, innerWidth - menuRect.width - 8))}px`;
                menu.style.top = `${Math.max(8, Math.min(triggerRect.bottom + 4, innerHeight - menuRect.height - 8))}px`;
                menu.querySelector('button')?.focus();
            });
        },
        closePlanMenu(restoreFocus = true) {
            const trigger = this.planMenuTrigger;
            this.planMenuTarget = null;
            this.planMenuTrigger = null;
            if (restoreFocus) trigger?.focus();
        },
        runPlanMenuAction(action) {
            const row = this.planMenuTarget;
            this.closePlanMenu(false);
            if (!row) return;
            if (action === 'details') this.openDetails(row);
            else if (action === 'edit') this.edit(row);
            else if (action === 'delete') this.deletePlan(row);
        },
        planMenuKey(event) {
            const items = [...this.$refs.planMenu.querySelectorAll('button')]
                .filter(button => !button.disabled && button.getClientRects().length);
            if (!items.length || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const current = items.indexOf(document.activeElement);
            const next = event.key === 'Home' ? 0
                : event.key === 'End' ? items.length - 1
                    : (current + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
            items[next]?.focus();
        },
        get selectedTeamMembers() {
            return this.draft.teamMemberIds.map(id => this.data.teamMembers.find(person => person.id === id)).filter(Boolean);
        },
        get secretaryOptions() {
            const leader = this.data.reviewers.find(person => person.id === this.draft.auditTeamLeaderId);
            return [leader, ...this.selectedTeamMembers].filter((person, index, list) =>
                person && list.findIndex(item => item.id === person.id) === index);
        },
        openDetails(row) { this.detailId = row.id; this.error = ''; this.notice = ''; this.$refs.details.showModal(); },
        async load() {
            this.loading = true;
            try {
                const { data } = await window.axios.get('/api/v1/audit-plans');
                if (this.detailId && !data.plans.some(row => row.id === this.detailId)) {
                    if (this.$refs.details.open) this.$refs.details.close();
                    this.detailId = null;
                }
                this.data = data;
                this.page = Math.min(this.page, this.lastPage);
            } catch (error) { this.error = errorMessage(error); }
            finally { this.loading = false; }
        },
        toggleSelection(field, id) {
            if (!['unitIds', 'teamMemberIds', 'referenceStandards'].includes(field)) return;
            const options = field === 'unitIds' ? this.data.units
                : field === 'teamMemberIds' ? this.data.teamMembers : this.data.referenceStandards;
            if (field !== 'referenceStandards' && !options.some(item => item.id === id)) return;
            const values = this.draft[field] || [];
            this.draft[field] = values.includes(id) ? values.filter(value => value !== id) : [...values, id];
        },
        addStandard() {
            const value = String(this.newStandard || '').trim();
            if (!value) { this.error = 'Enter a reference standard before adding it.'; return; }
            if (this.draft.referenceStandards.some(item => item.toLowerCase() === value.toLowerCase())) {
                this.error = 'That reference standard is already selected.'; return;
            }
            this.draft.referenceStandards.push(value);
            this.newStandard = ''; this.error = '';
        },
        async addDpmMetadata() {
            const code = String(this.newDpmCode || '').trim();
            const title = String(this.newDpmTitle || '').trim();
            if (!/^(?:DPM|SCP)(?:-|$)/i.test(code) || !title) {
                this.error = 'Enter an authorized DPM/SCP code and document title.'; return;
            }
            if (this.data.dpmDocuments.some(item => item.code.toLowerCase() === code.toLowerCase())) {
                this.error = 'This reference code is already available in the reference list.'; return;
            }
            const normalized = `${code.toLowerCase()}|${title}`;
            if (!crypto.subtle) { this.error = 'Metadata references require HTTPS or localhost. Open a secure connection or select an existing reference.'; return; }
            const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(normalized));
            const id = `meta-${[...new Uint8Array(digest)].map(byte => byte.toString(16).padStart(2, '0')).join('')}`;
            const metadata = { id, code, title, metadataOnly: true };
            this.data.dpmDocuments.push(metadata);
            this.scheduleDraft.referenceDocumentIds.push(id);
            this.scheduleDraft.referenceDocuments.push(metadata);
            this.newDpmCode = ''; this.newDpmTitle = ''; this.error = '';
        },
        validateStep(index) {
            const fail = message => { this.error = message; this.step = index; return false; };
            if (index === 0) {
                if (!/^[A-Za-z0-9][A-Za-z0-9-]{2,31}$/.test(String(this.draft.iqaNo || '').trim())) return fail('Enter a valid IQA reference number.');
                if (!this.draft.scheduleStart || !this.draft.scheduleEnd || this.draft.scheduleEnd < this.draft.scheduleStart) {
                    return fail('Enter a valid audit date range. The end date cannot be before the start date.');
                }
                if (!this.draft.unitIds.length) return fail('Select at least one authorized Claveria CET department or office.');
            }
            if (index === 1) {
                if (!this.draft.referenceStandards.length) return fail('Select at least one reference standard.');
                if (!this.draft.objectives.some(value => String(value).trim())) return fail('Add at least one audit objective.');
                if (!this.draft.scopeItems.some(value => String(value).trim())) return fail('Add at least one audit scope item.');
            }
            if (index === 2 && !this.draft.teamMemberIds.length) return fail('Select at least one eligible Audit Team Member.');
            if (index === 3) {
                if (!this.draft.scheduleDays.length || !this.draft.scheduleEntries.some(entry => entry.type === 'session')) {
                    return fail('Add an audit day and at least one audit session.');
                }
                if (this.draft.scheduleDays.some(day => !day.secretaryId)) return fail('Assign an Audit Secretary to each audit day.');
                if (this.draft.scheduleEntries.some(entry => entry.type === 'session'
                    && (!entry.processArea || !entry.referenceDocumentIds.length || !entry.applicableReferenceStandards.length
                        || !entry.auditorIds.length || !entry.departmentIds.length))) {
                    return fail('Complete the process, DPM/SCP references, standards, auditors, and auditee units for each audit session.');
                }
            }
            this.error = '';
            return true;
        },
        nextStep() { if (this.validateStep(this.step) && this.step < 4) { this.step++; this.error = ''; } },
        previousStep() { if (this.step > 0) { this.step--; this.error = ''; } },
        startPlan() {
            const existingDraft = (this.data.plans || [])
                .filter(row => row.independent && row.plan?.status === 'draft' && row.canEdit
                    && !String(row.plan.header?.iqaNo || '').trim())
                .sort((a, b) => String(b.plan.updatedAt || '').localeCompare(String(a.plan.updatedAt || '')))[0];
            if (existingDraft) {
                this.edit(existingDraft);
                this.notice = 'Continuing your existing incomplete draft.';
                return;
            }
            this.edit();
        },
        async save() {
            if (this.saving) return false;
            if (this.draft.scheduleStart && this.draft.scheduleEnd && this.draft.scheduleEnd < this.draft.scheduleStart) {
                this.error = 'The audit end date cannot be before the audit start date.'; return false;
            }
            this.saving = true; this.error = ''; this.notice = '';
            const payload = {
                ...this.draft,
                objectives: this.draft.objectives.map(value => String(value).trim()).filter(Boolean),
                scopeItems: this.draft.scopeItems.map(value => String(value).trim()).filter(Boolean),
                criteria: [this.draft.legacyCriteria, ...this.draft.referenceStandards].filter(Boolean).join('\n'),
                remarks: this.draft.remarks || 'Draft saved.',
            };
            try {
                const isCreate = !this.planId;
                const { data } = isCreate
                    ? await window.axios.post('/api/v1/audit-plans', { ...payload, action: 'save' })
                    : await window.axios.post(`/api/v1/audit-plans/${this.planId}`, {
                        ...payload, action: 'save', version: this.editing?.plan?.version || 0,
                    });
                if (isCreate && data.id) { this.planId = data.id; }
                await this.load();
                this.editing = this.data.plans.find(row => row.id === this.planId) || this.editing;
                this.notice = 'Draft saved. Your information is preserved while you complete the remaining sections.';
                return true;
            } catch (error) { this.error = errorMessage(error); return false; }
            finally { this.saving = false; }
        },
        async deletePlan(row) {
            if (this.saving || !row?.canDelete) return;
            if (!window.confirm(`Delete "${row.title}"? This draft audit plan cannot be recovered.`)) return;
            this.saving = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.delete(`/api/v1/audit-plans/${row.id}`, {
                    data: { version: row.plan.version },
                });
                this.notice = data.message;
                await this.load();
            } catch (error) { this.error = errorMessage(error); }
            finally { this.saving = false; }
        },
        async submitForReview() {
            for (let index = 0; index < 4; index++) if (!this.validateStep(index)) return;
            if (!(await this.save()) || !this.editing || !this.planId) return;
            this.saving = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.post(`/api/v1/audit-plans/${this.planId}`, {
                    action: 'submit', version: this.editing.plan.version,
                    remarks: this.draft.remarks || 'Submitted for review.',
                });
                this.notice = data.message;
                this.detailId = this.planId;
                await this.load(); this.preparing = false; this.$refs.prepareDialog?.close();
                if (this.detailRow) this.$refs.details?.showModal();
            } catch (error) {
                this.error = errorMessage(error);
                if (error.response?.status === 409) await this.load();
            } finally { this.saving = false; }
        },
        addScheduleDay() {
            if (!this.newDayDate || this.newDayDate < this.draft.scheduleStart || this.newDayDate > this.draft.scheduleEnd) {
                this.error = 'Choose an audit day within the audit start and end dates.'; return;
            }
            if (this.draft.scheduleDays.some(day => day.date === this.newDayDate)) {
                this.error = 'That audit day is already on the schedule.'; return;
            }
            this.draft.scheduleDays.push({ date: this.newDayDate, secretaryId: '' });
            this.error = '';
        },
        removeScheduleDay(date) {
            this.draft.scheduleDays = this.draft.scheduleDays.filter(day => day.date !== date);
            this.draft.scheduleEntries = this.draft.scheduleEntries.filter(entry => entry.date !== date);
        },
        scheduleBlank(date = '') {
            return {
                id: '', type: 'session', date, startTime: '', endTime: '', processArea: '',
                referenceDocumentIds: [], referenceDocuments: [], applicableReferenceStandards: [], auditorIds: [], departmentIds: [],
            };
        },
        openScheduleEntry(entry = null, date = '') {
            this.scheduleEditing = entry?.id || null;
            this.scheduleDraft = entry ? JSON.parse(JSON.stringify(entry)) : this.scheduleBlank(date);
            this.dpmSearch = ''; this.newDpmCode = ''; this.newDpmTitle = ''; this.error = '';
            this.$refs.scheduleDialog.showModal();
        },
        closeScheduleEntry() { if (this.$refs.scheduleDialog?.open) this.$refs.scheduleDialog.close(); },
        toggleScheduleSelection(field, id) {
            if (!['referenceDocumentIds', 'applicableReferenceStandards', 'auditorIds', 'departmentIds'].includes(field)) return;
            const values = this.scheduleDraft[field] || [];
            this.scheduleDraft[field] = values.includes(id) ? values.filter(value => value !== id) : [...values, id];
            if (field === 'referenceDocumentIds') {
                this.scheduleDraft.referenceDocuments = this.data.dpmDocuments
                    .filter(doc => this.scheduleDraft.referenceDocumentIds.includes(doc.id))
                    .map(doc => ({ id: doc.id, code: doc.code, title: doc.title, ...(doc.metadataOnly ? { metadataOnly: true } : {}) }));
            }
        },
        saveScheduleEntry() {
            if (!this.scheduleDraft.date || !this.draft.scheduleDays.some(day => day.date === this.scheduleDraft.date)) {
                this.error = 'Select an audit date with an assigned Audit Secretary.'; return;
            }
            if (!this.scheduleDraft.startTime || !this.scheduleDraft.endTime || this.scheduleDraft.endTime <= this.scheduleDraft.startTime) {
                this.error = 'Enter a valid schedule time range.'; return;
            }
            if (this.scheduleDraft.type === 'session' && (!this.scheduleDraft.processArea
                || !this.scheduleDraft.referenceDocumentIds.length || !this.scheduleDraft.applicableReferenceStandards.length
                || !this.scheduleDraft.auditorIds.length || !this.scheduleDraft.departmentIds.length)) {
                this.error = 'Complete all required Audit Session fields.'; return;
            }
            if (this.scheduleDraft.type === 'session') {
                const overlap = this.draft.scheduleEntries.some(entry => entry.id !== this.scheduleEditing && entry.type === 'session' && entry.date === this.scheduleDraft.date && entry.startTime < this.scheduleDraft.endTime && this.scheduleDraft.startTime < entry.endTime && (entry.auditorIds.some(id => this.scheduleDraft.auditorIds.includes(id)) || (entry.departmentIds.some(id => this.scheduleDraft.departmentIds.includes(id)) && entry.referenceDocumentIds.some(id => this.scheduleDraft.referenceDocumentIds.includes(id)))));
                if (overlap) { this.error = 'This session overlaps an assigned auditor or duplicates a controlled reference for the same auditee unit.'; return; }
            }
            if (this.scheduleDraft.type !== 'session') {
                this.scheduleDraft.referenceDocumentIds = []; this.scheduleDraft.referenceDocuments = [];
                this.scheduleDraft.applicableReferenceStandards = []; this.scheduleDraft.auditorIds = []; this.scheduleDraft.departmentIds = [];
                if (this.scheduleDraft.type === 'break') this.scheduleDraft.processArea = '';
            }
            if (!this.scheduleDraft.id) {
                this.scheduleDraft.id = scheduleUuid();
            }
            if (this.scheduleEditing) {
                const index = this.draft.scheduleEntries.findIndex(entry => entry.id === this.scheduleEditing);
                if (index >= 0) this.draft.scheduleEntries.splice(index, 1, JSON.parse(JSON.stringify(this.scheduleDraft)));
            } else this.draft.scheduleEntries.push(JSON.parse(JSON.stringify(this.scheduleDraft)));
            this.closeScheduleEntry(); this.error = '';
        },
        removeScheduleEntry(id) { this.draft.scheduleEntries = this.draft.scheduleEntries.filter(entry => entry.id !== id); },
        async generateAssignments(row) {
            if (this.generating) return;
            this.generating = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.post(`/api/v1/audit-plans/${row.id}/assignments`);
                this.notice = `${data.message} ${data.created ? `${data.created} new assignment(s) created.` : ''}`.trim();
                await this.load();
            } catch (error) { this.error = errorMessage(error); }
            finally { this.generating = false; }
        },
        async beginRevision(row) {
            if (this.saving) return;
            this.saving = true; this.error = ''; this.notice = '';
            try {
                await window.axios.post(`/api/v1/audit-plans/${row.id}`, {
                    action: 'revise', version: row.plan.version, remarks: 'Plan revision started by the preparer.',
                });
                await this.load();
                const revision = this.data.plans.find(item => item.id === row.id);
                if (!revision) throw new Error('The revised plan could not be reloaded.');
                this.$refs.details.close();
                this.edit(revision);
            } catch (error) {
                this.error = errorMessage(error);
                if (error.response?.status === 409) await this.load();
            } finally { this.saving = false; }
        },
        edit(row = null) {
            const leaderId = String(document.body.dataset.userId || '');
            this.editing = row; this.planId = row?.id || '';
            this.preparing = true; this.step = 0; this.error = ''; this.notice = '';
            const saved = JSON.parse(JSON.stringify(row?.plan?.header || {}));
            const leader = saved.auditTeamLeaderId || saved.reviewerIds?.[0] || leaderId;
            this.draft = {
                ...this.blank(), ...saved,
                campus: saved.campus || 'Claveria', college: saved.college || 'CET',
                auditTeamLeaderId: leader, reviewerIds: leader ? [leader] : [],
                referenceStandards: saved.referenceStandards || [],
                objectives: saved.objectives || [],
                scopeItems: saved.scopeItems || (saved.scope ? [saved.scope] : []),
                legacyCriteria: saved.legacyCriteria || (saved.referenceStandards ? '' : saved.criteria || ''),
                teamMemberIds: saved.teamMemberIds || [],
                scheduleDays: saved.scheduleDays || [], scheduleEntries: saved.scheduleEntries || [],
            };
            this.draft.scheduleEntries.forEach(entry => (entry.referenceDocuments || []).forEach(reference => {
                if (reference.metadataOnly && !this.data.dpmDocuments.some(item => item.id === reference.id)) this.data.dpmDocuments.push(reference);
            }));
            this.newDayDate = this.draft.scheduleStart || '';
            this.$nextTick(() => {
                if (!this.$refs.prepareDialog.open) this.$refs.prepareDialog.showModal();
            });
        },
        exitEditor() {
            if (this.saving) return;
            if (this.$refs.prepareDialog?.open) this.$refs.prepareDialog.close();
            this.preparing = false; this.step = 0; this.planId = ''; this.editing = null;
            this.error = ''; this.notice = ''; this.draft = this.blank();
        },
        async act(row, action) {
            if (this.saving) return;
            this.saving = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.post(`/api/v1/audit-plans/${row.id}`, {
                    action, version: row.plan.version, remarks: this.remarks[row.id] || '',
                });
                this.notice = data.message; this.remarks[row.id] = ''; await this.load();
            } catch (error) {
                this.error = errorMessage(error);
                if (error.response?.status === 409 || error.response?.status >= 500 || action === 'approve') {
                    await this.load();
                    const current = this.data.plans.find(item => item.id === row.id);
                    if (action === 'approve' && current?.plan?.status === 'accepted') {
                        this.error = 'The plan was approved, but assignment generation did not finish successfully. Use Retry schedule assignments to recover safely. ' + this.error;
                    }
                }
            } finally { this.saving = false; }
        },
    }));
});
