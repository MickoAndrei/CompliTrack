import { portalDate } from './portal-date';

const errorMessage = (error, fallback = 'Unable to save. Please retry.') => Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || fallback;
const clone = value => JSON.parse(JSON.stringify(value));
const comparableRecord = value => Array.isArray(value) ? value.map(comparableRecord) : value && typeof value === 'object'
    ? Object.fromEntries(Object.keys(value).sort().map(key => [key, comparableRecord(value[key])])) : value;
const sameRecord = (left, right) => JSON.stringify(comparableRecord(left)) === JSON.stringify(comparableRecord(right));
const planTimeOption = minute => {
    const hour = Math.floor(minute / 60), part = minute % 60;
    return {value: `${String(hour).padStart(2, '0')}:${String(part).padStart(2, '0')}`,
        label: `${hour % 12 || 12}:${String(part).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`};
};
const planTimeOptions = Array.from({length: 9}, (_, index) => planTimeOption((8 + index) * 60));

// Fixed slots preserve caret positions during replacement and deletion, including mobile beforeinput.
const datePattern = 'MM/DD/YYYY';
const dateSlots = [0, 1, 3, 4, 6, 7, 8, 9];
const maskDate = value => {
    const iso = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    if (iso) return `${iso[2]}/${iso[3]}/${iso[1]}`;
    const parts = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(value || '');
    if (parts) return `${parts[1].padStart(2,'0')}/${parts[2].padStart(2,'0')}/${parts[3]}`;
    const digits = String(value || '').replace(/\D/g, '');
    const result = datePattern.split(''); dateSlots.forEach((position, index) => { if (digits[index]) result[position] = digits[index]; });
    return result.join('');
};
const dateIso = text => {
    if (text === datePattern || !text) return '';
    const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text);
    if (!match || match[3] === '0000') return null;
    const iso = `${match[3]}-${match[1]}-${match[2]}`, date = new Date(`${iso}T00:00:00Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0,10) === iso ? iso : null;
};

document.addEventListener('alpine:init', () => {
    Alpine.data('auditPlanSelector', (configuration = {}) => ({
        ...configuration, selectorOptions: [], ids: [], query: '', term: '', open: false, index: -1,
        init() {
            this.reposition = () => { if (this.open) this.position(); };
            window.addEventListener('resize', this.reposition);
            window.addEventListener('scroll', this.reposition, true);
            window.visualViewport?.addEventListener('resize', this.reposition);
            window.visualViewport?.addEventListener('scroll', this.reposition);
            this.dialog = this.$el.closest('dialog'); this.onDialogClose = () => this.dismiss();
            this.dialog?.addEventListener('close', this.onDialogClose);
            this.$watch('open', () => this.$nextTick(() => this.displayResults()));
            this.$watch('term', () => this.$nextTick(() => this.position()));
        },
        destroy() {
            window.removeEventListener('resize', this.reposition);
            window.removeEventListener('scroll', this.reposition, true);
            window.visualViewport?.removeEventListener('resize', this.reposition);
            window.visualViewport?.removeEventListener('scroll', this.reposition);
            this.dialog?.removeEventListener('close', this.onDialogClose);
            if (this.$refs.results.hidePopover && this.$refs.results.matches(':popover-open')) this.$refs.results.hidePopover();
        },
        get matches() {
            const term = this.term.trim().toLocaleLowerCase();
            return this.selectorOptions.filter(option => `${option.name} ${option.detail || ''}`.toLocaleLowerCase().includes(term));
        },
        get unavailable() { return this.ids.some(id => !this.selectorOptions.some(option => option.id === id)); },
        selectedName(id) { return this.selectorOptions.find(option => option.id === id)?.name || 'Unavailable selection'; },
        optionId(id) { return this.$id('plan-selector-list') + '-' + id; },
        sync(options, value) {
            this.selectorOptions = options || [];
            this.ids = this.multiple ? [...new Set(value || [])] : (value ? [value] : []);
            if (!this.open) this.query = this.multiple ? '' : (this.ids.length ? this.selectedName(this.ids[0]) : '');
            this.$nextTick(() => {
                this.$refs.input.setCustomValidity(this.unavailable ? 'Remove or replace unavailable selections.'
                    : this.required && !this.ids.length ? 'Choose ' + this.label.toLocaleLowerCase() + ' from the results.' : '');
                if (this.open) this.position();
            });
        },
        reveal() { this.term = ''; this.index = -1; this.open = true; },
        dismiss() { this.open = false; this.term = ''; this.index = -1; this.query = this.multiple ? '' : (this.ids.length ? this.selectedName(this.ids[0]) : ''); },
        choose(id) {
            const option = this.selectorOptions.find(item => item.id === id);
            if (!option) return;
            if (!this.ids.includes(id)) this.$dispatch('plan-selection-change', {value: this.multiple ? [...this.ids, id] : id});
            this.$refs.input.focus({preventScroll: true});
            this.query = this.multiple ? '' : option.name; this.term = ''; this.index = -1;
            this.open = false;
        },
        remove(id) {
            this.$dispatch('plan-selection-change', {value: this.ids.filter(value => value !== id)});
            this.$refs.input.focus({preventScroll: true}); this.reveal();
        },
        clear() {
            if (!this.clearable) return;
            this.$dispatch('plan-selection-change', {value: ''}); this.$refs.input.focus({preventScroll: true}); this.dismiss();
        },
        move(direction) {
            if (!this.open) this.reveal();
            const count = this.matches.length;
            this.index = count ? (this.index < 0 ? (direction > 0 ? 0 : count - 1) : Math.max(0, Math.min(this.index + direction, count - 1))) : -1;
            this.$nextTick(() => this.$refs.results.querySelector('[data-option-index="' + this.index + '"]')?.scrollIntoView({block: 'nearest'}));
        },
        displayResults() {
            const results = this.$refs.results;
            if (this.open) {
                if (!this.$refs.input.getClientRects().length) { this.dismiss(); return; }
                results.hidden = false;
                if (results.showPopover && !results.matches(':popover-open')) results.showPopover();
                this.position();
            } else {
                if (results.hidePopover && results.matches(':popover-open')) results.hidePopover();
                results.hidden = true;
            }
        },
        position() {
            if (!this.open || !this.$refs.results) return;
            const results = this.$refs.results;
            // Older engines keep results in document flow; native popovers escape modal clipping.
            if (!results.showPopover) { results.style.position = 'static'; return; }
            const rect = this.$refs.input.getBoundingClientRect(), viewport = window.visualViewport;
            const left = viewport?.offsetLeft || 0, top = viewport?.offsetTop || 0;
            const width = viewport?.width || window.innerWidth, height = viewport?.height || window.innerHeight;
            if (!this.$refs.input.getClientRects().length || rect.bottom <= top || rect.top >= top + height) { this.dismiss(); return; }
            const below = top + height - rect.bottom - 8, above = rect.top - top - 8;
            const upward = below < 180 && above > below, space = Math.max(44, upward ? above : below);
            const maxHeight = Math.min(256, space), popupWidth = Math.min(rect.width, width - 16);
            results.style.width = popupWidth + 'px'; results.style.maxHeight = maxHeight + 'px';
            results.style.left = Math.max(left + 8, Math.min(rect.left, left + width - popupWidth - 8)) + 'px';
            results.style.top = (upward ? Math.max(top + 8, rect.top - Math.min(results.scrollHeight, maxHeight) - 4) : rect.bottom + 4) + 'px';
        },
    }));
    Alpine.data('auditPlans', () => ({
        data: { plans: [], archives: [], references: [], units: [], reviewers: [], auditors: [], campuses: [], organizationGroups: [], currentPreparer: null },
        dateErrors: {scheduleStart: '', scheduleEnd: ''},
        dateText: {scheduleStart: datePattern, scheduleEnd: datePattern},
        attachment: null, uploadFile: null, uploadAttempt: null, uploadError: '', uploading: false, uploadProgress: 0, createRequestId: '',

        loading: true, saving: false, error: '', loadError: '', notice: '', editing: null, selected: '', remarks: {}, evidence: {}, draft: {},
        date: portalDate, statusFilter: '', search: '', unitFilter: '', sortBy: 'newest', page: 1, perPage: 10, detailId: null,
        step: 1, dirty: false, exitAction: 'discard', selectAllUnits: true, scheduleDraft: {}, scheduleEditIndex: -1, dayPage: 0, selectionChanges: [], scheduleNotice: '',
        detailTab: 'overview', detailTabs: ['overview', 'schedule', 'assignments', 'history'], historicalView: false,
        assignmentsLoading: false, assignmentsError: '', assignmentsAccessDenied: false, assignmentsRetryable: false, assignmentRequest: 0, assignmentAbort: null,
        assignmentLoadedTarget: '',
        assignmentData: { data: [], summary: {}, filters: { units: [], auditors: [] }, meta: {} },
        assignmentFilters: { search: '', status: '', departmentId: '', auditorId: '', sort: 'schedule_asc' }, selectedAssignment: null,
        linkedAssignmentId: '', openedLink: false,
        steps: [
            { number: 1, label: 'Audit Details' }, { number: 2, label: 'Criteria & Scope' },
            { number: 3, label: 'Audit Team' }, { number: 4, label: 'Audit Schedule' }, { number: 5, label: 'Review & Submit' },
        ],
        teamKnownAuditors:[], teamOptionsLoading:false, teamOptionsError:'', teamOptionsResult:null, teamOptionsRequest:0, teamOptionsAbort:null, editorGeneration:0,
        get teamOptionsKey() { return JSON.stringify([this.editorGeneration,this.selectedCampusIds,this.draft.unitIds,this.draft.scheduleStart,this.draft.scheduleEnd]); },
        init() {
            this.draft = this.blank(); this.load();
            this.$watch('teamOptionsKey', () => { if (this.data.iqaRegistryVersion && this.$refs.editor.open) this.refreshTeamOptions(); });
            window.addEventListener('beforeunload', event => { if (this.dirty) { event.preventDefault(); event.returnValue = ''; } });
        },
        blank() {
            return { preparationSchema: 2, iqaNumber: '', auditType: 'regular_full', cycle: '', campusId: '', campusIds: [], organizationGroupIds: [], unitIds: [],
                scheduleStart: '', scheduleEnd: '', objectiveItems: [''], scopeItems: [''], applicableProcesses: [''],
                objectives: '', scope: '', criteria: '', referenceRevisionIds: [], reviewerIds: [], teamMembers: [],
                secretaryId: '', dailySecretaries: [], scheduleEntries: [], assignments: [], procedureReference: '', remarks: '' };
        },
        countStatus(status) { return (this.data.plans || []).filter(row => !status || row.plan.status === status).length; },
        planTitle(row) { return row.plan?.header?.cycle || row.title || 'Untitled audit plan'; },
        unitNames(row) { return (row.plan.header.unitIds || []).map(id => this.unitName(id)).join(', ') || '—'; },
        unitName(id) { return this.data.units.find(unit => unit.id === id)?.name || id || 'Not selected'; },
        auditorName(id) { return [...this.teamKnownAuditors,...this.data.auditors].find(person => person.id === id)?.name || this.data.reviewers.find(person => person.id === id)?.name || id || 'Not selected'; },
        referenceName(id) { const item = this.data.references.find(reference => reference.revisionId === id); return item ? `${item.reference || item.title} · R${item.revisionNumber || '?'}${item.revisionKind === 'working' ? ' · Working draft' : ''}${item.externalReferenceRegistration ? ' · ATL-attested external approval' : ''}` : id; },
        timeLabel(entry) { return entry.startTime + (entry.endTime ? '–' + entry.endTime : ' (end not specified)'); },
        mappingLabel(entry) { return [{unitId:entry.unitId,auditorIds:entry.auditorIds || []},...(entry.additionalUnitMappings || [])]
            .map(mapping => this.unitName(mapping.unitId) + ': ' + mapping.auditorIds.map(id => this.auditorName(id)).join(', ')).join('; '); },
        meetingAudience(entry) { const labels={all_auditors:'All selected auditors',audit_team:'Audit team',top_management:'Top management',process_owners:'Process owners'};
            return (entry.participantGroups || []).map(group => labels[group]).join(', ') + (entry.participantNotes ? ' · ' + entry.participantNotes : ''); },
        meetingTitle(entry) { return entry.meetingTitle || entry.participantNotes || entry.processArea || (entry.type === 'break' ? (entry.startTime === '12:00' ? 'Lunch Break' : 'Break') : 'Meeting'); },
        scheduleDayLabel(day, header = this.draft) {
            const start = Date.parse(`${header.scheduleStart}T00:00:00Z`), date = new Date(`${day}T00:00:00Z`);
            if (!Number.isFinite(date.getTime())) return day;
            const number = Number.isFinite(start) ? Math.floor((date.getTime() - start) / 86400000) + 1 : 1;
            const monthDate = new Intl.DateTimeFormat('en-US', {timeZone: 'UTC', month: 'long', day: 'numeric', year: 'numeric'}).format(date);
            const weekday = new Intl.DateTimeFormat('en-US', {timeZone: 'UTC', weekday: 'long'}).format(date);
            return `Day ${number}: ${monthDate} ${weekday}`;
        },
        scheduleDaysFor(header) {
            const start = Date.parse(`${header.scheduleStart}T00:00:00Z`), end = Date.parse(`${header.scheduleEnd}T00:00:00Z`);
            if (!Number.isFinite(start) || !Number.isFinite(end) || end < start) return [...new Set((header.scheduleEntries || []).map(entry => entry.date).filter(Boolean))].sort();
            const days = []; for (let time = start; time <= end; time += 86400000) days.push(new Date(time).toISOString().slice(0, 10));
            return days;
        },
        scheduleRows(day, header = this.draft) {
            const entries = (header.scheduleEntries || []).filter(entry => entry.date === day);
            if (!entries.some(entry => entry.type === 'break' && entry.startTime === '12:00')) entries.push({id: `lunch-${day}`, type: 'break', startTime: '12:00', automaticLunch: true});
            return entries.sort((a, b) => (a.startTime || '').localeCompare(b.startTime || '') || Number(!!a.automaticLunch) - Number(!!b.automaticLunch));
        },
        scheduleReferenceName(id, header = this.draft) {
            const reference = (header.referenceRevisions || []).find(item => item.revisionId === id);
            return reference ? [reference.reference || reference.title, reference.revisionNumber ? `R${reference.revisionNumber}` : ''].filter(Boolean).join(' · ') : this.referenceName(id);
        },
        scheduleAuditors(entry) {
            const ids = [entry, ...(entry.additionalUnitMappings || [])].flatMap(mapping => mapping.auditorIds || []);
            return [...new Set(ids)].map(id => this.auditorName(id)).join(', ') || 'Not selected';
        },
        scheduleAuditees(entry) {
            return [entry, ...(entry.additionalUnitMappings || [])].map(mapping => this.unitName(mapping.unitId)).join(', ');
        },
        schedule(row) {
            const h = row.plan.header;
            if (!h.scheduleStart || !h.scheduleEnd) return '\u2014';
            const format = value => { const formatted = this.displayDate(value); return dateIso(formatted) ? formatted : value; };
            return `${format(h.scheduleStart)} to ${format(h.scheduleEnd)}`;
        },
        get filteredPlans() {
            const query = this.search.trim().toLowerCase();
            return (this.data.plans || []).filter(row => (!this.statusFilter || row.plan.status === this.statusFilter)
                && (!this.unitFilter || (row.plan.header.unitIds || []).includes(this.unitFilter))
                && (!query || `${this.planTitle(row)} ${row.plan.header.iqaNumber || ''} ${row.title || ''} ${row.reference || ''}`.toLowerCase().includes(query))).sort((a, b) => {
                    if (this.sortBy === 'title') return this.planTitle(a).localeCompare(this.planTitle(b));
                    const order = String(b.plan.updatedAt || '').localeCompare(String(a.plan.updatedAt || ''));
                    return this.sortBy === 'oldest' ? -order : order;
                });
        },
        get lastPage() { return Math.max(1, Math.ceil(this.filteredPlans.length / this.perPage)); },
        get visiblePlans() { return this.filteredPlans.slice((this.page - 1) * this.perPage, this.page * this.perPage); },
        get detailRow() { return (this.data.plans || []).find(row => row.id === this.detailId); },
        get selectedCampusIds() { return this.draft.campusIds?.length ? this.draft.campusIds : (this.draft.campusId ? [this.draft.campusId] : []); },
        campusNames(ids) { return (ids || []).map(id => this.data.campuses.find(campus => campus.id === id)?.name || id).join(', ') || 'Not selected'; },
        get campusUnits() { return (this.data.units || []).filter(unit => this.selectedCampusIds.includes(unit.campusId)); },
        get availableGroups() { return (this.data.organizationGroups || []).filter(group => this.selectedCampusIds.includes(group.campusId)); },
        get discoverableUnits() { return this.campusUnits.filter(unit => !this.draft.organizationGroupIds.length || !unit.collegeId || this.draft.organizationGroupIds.includes(unit.collegeId) || this.draft.unitIds.includes(unit.id)); },
        get attachmentAccept() { return (this.data.attachmentPolicy?.extensions || []).map(extension => '.' + extension).join(','); },
        get attachmentHint() { return (this.data.attachmentPolicy?.extensions || []).join(', ').toUpperCase() + ' - Up to ' + ((this.data.attachmentPolicy?.maxKilobytes || 20480) / 1024) + ' MB'; },
        get eligibleTeamOptions() {
            return this.teamOptionsResult?.key === this.teamOptionsKey && !this.teamOptionsError
                ? this.teamOptionsResult.auditors : (this.data.auditors || []);
        },
        get campusClusterLabel() {
            return [...new Set(this.selectedCampusIds.map(id => {
                const context=this.data.campuses?.find(c=>c.id===id)?.iqaCluster;
                const relation=context?.governanceEnforced === false ? context?.recorded : (context?.authorization || context?.recorded);
                if (context?.governanceEnforced === false) return relation?.clusterName || 'IQA Cluster not assigned';
                return relation ? (relation.clusterName || 'Unresolved membership')+' · '+relation.verificationStatus : 'IQA Cluster not recorded / unresolved';
            }))].join(', ');
        },
        get preparingClusterLabel() {
            const names=Object.values(this.teamOptionsResult?.iqaContext?.designations || {}).filter(d=>d.personId===this.data.currentPreparer?.id)
                .map(d=>d.clusterName+(d.crossClusterException?' (explicit cross-cluster exception)':''));
            return [...new Set(names)].join(', ') || this.campusClusterLabel;
        },
        async refreshTeamOptions() {
            if (!this.data.iqaRegistryVersion) return;
            this.teamOptionsAbort?.abort(); const request=++this.teamOptionsRequest, key=this.teamOptionsKey;
            this.teamOptionsAbort=new AbortController(); this.teamOptionsError=''; this.teamOptionsResult=null;
            if (!this.draft.campusId || !this.draft.unitIds.length || !this.draft.scheduleStart || !this.draft.scheduleEnd || this.draft.scheduleEnd<this.draft.scheduleStart) { this.teamOptionsLoading=false; return; }
            this.teamOptionsLoading=true;
            try {
                const {data}=await window.axios.get('/api/v1/audit-plans/team-options',{params:{campusId:this.draft.campusId,campusIds:[...this.selectedCampusIds],unitIds:[...this.draft.unitIds],scheduleStart:this.draft.scheduleStart,scheduleEnd:this.draft.scheduleEnd},signal:this.teamOptionsAbort.signal});
                if (request!==this.teamOptionsRequest || key!==this.teamOptionsKey || !this.$refs.editor.open) return;
                this.teamKnownAuditors=[...new Map([...this.teamKnownAuditors,...data.auditors].map(p=>[p.id,p])).values()];
                this.teamOptionsResult={...data,key};
                if (data.preparerUnitIds.length!==this.draft.unitIds.length) {
                    this.teamOptionsError='One or more covered units are outside the preparing ATL account assignment or its current authorized coverage.';
                    this.recordSelectionChange('The campus relationship or preparing ATL designation requires review. No assignments have been activated.');
                }
                // Only editable draft selections are revalidated here. Persisted signed records remain unchanged.
                const currentMemberships=Object.fromEntries(Object.entries(data.unitContexts).filter(([,c])=>c.authorization || c.recorded).map(([id,c])=>[id,c.authorization || c.recorded]));
                if (this.draft.iqaContext && !sameRecord(this.draft.iqaContext.unitMemberships,currentMemberships)) {
                    this.recordSelectionChange('The registered IQA Cluster relationship changed. Revalidated the editable draft team and explicit session mappings; saved historical snapshots remain unchanged.');
                    delete this.draft.iqaContext; this.dirty=true;
                }
                const preparingId=this.data.currentPreparer?.id;
                if (this.draft.iqaContext && !sameRecord(Object.fromEntries(Object.entries(this.draft.iqaContext.designations || {}).filter(([,d])=>d.personId===preparingId)),data.iqaContext?.designations || {})) {
                    this.recordSelectionChange('The preparing ATL designation changed. Revalidated this editable draft; authorization and publication still require the existing workflow.');delete this.draft.iqaContext;this.dirty=true;
                }
                // Preserve saved history; refresh only the editable draft's proposed snapshot.
                if (this.draft.iqaContext) {
                    const selected=Object.values(this.draft.iqaContext.designations || {}).filter(d=>d.personId!==this.data.currentPreparer?.id);
                    const available=data.auditors.flatMap(p=>p.designations || []);
                    if (selected.some(old=>!available.some(now=>sameRecord(now,old)))) {
                        this.recordSelectionChange('A saved auditor designation is no longer available. Revalidated the draft team and affected sessions.'); delete this.draft.iqaContext;this.dirty=true;
                    }
                }
                this.teamOptionsLoading=false; const changesBefore=this.selectionChanges.length; this.cleanSelectionDependencies(true);
                if(this.selectionChanges.length>changesBefore) this.dirty=true;
            } catch(error) { if(request===this.teamOptionsRequest && error.code!=='ERR_CANCELED') this.teamOptionsError=errorMessage(error,'Team eligibility could not be checked. Select the Audit Team step to try again.'); }
            finally { if(request===this.teamOptionsRequest) this.teamOptionsLoading=false; }
        },
        get secretaryOptions() { return [...new Map([this.data.currentPreparer, ...this.eligibleTeamOptions.filter(person => this.teamIds.includes(person.id))].filter(Boolean).map(person => [person.id, person])).values()]; },
        get planSecretaryId() { return this.draft.secretaryId || ''; },
        get legacySecretaryConflict() { return !Object.hasOwn(this.draft, 'secretaryId') && new Set((this.draft.dailySecretaries || []).map(item => item.userId)).size > 1; },
        scheduleTimeOptions(field) {
            const original = this.scheduleEditIndex >= 0 ? this.draft.scheduleEntries[this.scheduleEditIndex]?.[field] : '';
            if (!/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(original || '') || planTimeOptions.some(option => option.value === original)) return planTimeOptions;
            const [hours, minutes] = original.split(':').map(Number);
            const option = planTimeOption(hours * 60 + minutes);
            option.label += ' (existing)';
            return [...planTimeOptions, option].sort((left, right) => left.value.localeCompare(right.value));
        },
        get referenceOptions() { return (this.data.references || []).map(reference => ({id: reference.revisionId,
            name: [reference.reference, reference.title, 'R' + reference.revisionNumber].filter(Boolean).join(' · '),
            detail: [reference.referenceKind === 'dpm' ? 'DPM' : reference.referenceKind === 'standard' ? 'Reference standard' : '',
                reference.externalReferenceRegistration ? 'ATL-attested external approval' : '',
                ...[reference.revisionKind, reference.revisionState].filter(Boolean).map(value => value[0].toUpperCase() + value.slice(1))].filter(Boolean).join(' · ')})); },
        get selectedReferenceOptions() { return this.referenceOptions.filter(reference => this.draft.referenceRevisionIds.includes(reference.id)); },
        scheduledAuditorOptions() { return this.eligibleTeamOptions.filter(person => this.teamIds.includes(person.id)); },
        mappingUnitOptions(mapping = this.scheduleDraft) { return this.campusUnits.filter(unit => this.draft.unitIds.includes(unit.id)
            && (mapping === this.scheduleDraft || unit.id !== this.scheduleDraft.unitId)
            && !(this.scheduleDraft.additionalUnitMappings || []).some(other => other !== mapping && other.unitId === unit.id)); },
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
            this.cancelAssignmentLoad(); this.historicalView = false; this.detailTab = 'overview'; this.resetAssignmentRegister();
            this.detailId = typeof row?.id === 'string' ? row.id : null; this.error = ''; this.notice = '';
            this.evidence[row.id] ||= { evidenceDocumentId: '', authorizationReference: '', issuer: '', authorizationDate: '' };
            this.$refs.details.showModal();
            this.loadAssignments();
        },
        cancelAssignmentLoad() { this.assignmentRequest++; this.assignmentAbort?.abort(); this.assignmentsLoading = false; },
        resetAssignmentRegister() {
            this.assignmentFilters = { search: '', status: '', departmentId: '', auditorId: '', sort: 'schedule_asc' };
            this.assignmentData = { data: [], summary: {}, filters: { units: [], auditors: [] }, meta: {} };
            this.assignmentsError = ''; this.assignmentsAccessDenied = false; this.assignmentsRetryable = false;
            this.assignmentLoadedTarget = ''; this.selectedAssignment = null;
        },
        openHistorical() {
            this.cancelAssignmentLoad(); this.historicalView = true; this.detailId = null; this.resetAssignmentRegister();
            this.$refs.historical.showModal(); this.loadAssignments();
        },
        changeDetailTab(event) {
            const index = this.detailTabs.indexOf(this.detailTab);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? 3
                : ['ArrowRight', 'ArrowLeft'].includes(event.key) ? (index + (event.key === 'ArrowRight' ? 1 : 3)) % 4 : null;
            if (next === null) return;
            event.preventDefault(); this.detailTab = this.detailTabs[next];
            this.$nextTick(() => document.getElementById(`plan-tab-${this.detailTab}`)?.focus());
        },
        clearAssignmentFilters() {
            this.assignmentFilters = { search: '', status: '', departmentId: '', auditorId: '', sort: 'schedule_asc' }; this.loadAssignments(1);
        },
        openAssignmentsTab() {
            this.detailTab = 'assignments';
            const target = this.historicalView ? 'historical' : this.detailId;
            if (!this.assignmentsLoading && !this.assignmentsError && this.assignmentLoadedTarget !== target) return this.loadAssignments(1);
        },
        retryAssignments() { if (!this.assignmentsLoading && this.assignmentsRetryable) return this.loadAssignments(); },
        async loadAssignments(page = 1) {
            this.assignmentAbort?.abort(); const request = ++this.assignmentRequest;
            const abort = new AbortController(); this.assignmentAbort = abort;
            const historical = this.historicalView, planId = historical ? null : this.detailId;
            const target = historical ? 'historical' : planId;
            this.assignmentsLoading = true; this.assignmentsError = ''; this.assignmentsAccessDenied = false;
            this.assignmentsRetryable = false; this.selectedAssignment = null;
            if (!historical && (typeof planId !== 'string' || !/^[a-f0-9]{24}$/i.test(planId))) {
                this.assignmentData = { data: [], summary: {}, filters: { units: [], auditors: [] }, meta: {} };
                this.assignmentLoadedTarget = ''; this.assignmentsError = 'The selected audit plan is unavailable. Reopen it and try again.';
                this.assignmentsLoading = false; this.assignmentAbort = null; return;
            }
            const url = historical ? '/api/v1/audit-plans/historical-assignments' : `/api/v1/audit-plans/${planId}/assignments`;
            try {
                const { data } = await window.axios.get(url, { params: { ...this.assignmentFilters, page, perPage: 10 }, signal: abort.signal });
                if (request === this.assignmentRequest) {
                    this.assignmentData = {
                        ...data, data: Array.isArray(data?.data) ? data.data : [], summary: data?.summary || {},
                        filters: { units: [], auditors: [], ...(data?.filters || {}) }, meta: data?.meta || {},
                        planContext: data?.planContext || null,
                    };
                    this.assignmentLoadedTarget = target;
                }
            } catch (error) {
                if (request === this.assignmentRequest && error.code !== 'ERR_CANCELED' && error.name !== 'CanceledError') {
                    this.assignmentData = { data: [], summary: {}, filters: { units: [], auditors: [] }, meta: {} };
                    this.assignmentLoadedTarget = '';
                    const status = error.response?.status;
                    this.assignmentsAccessDenied = [401, 403].includes(status);
                    this.assignmentsRetryable = !this.assignmentsAccessDenied && status !== 404;
                    this.assignmentsError = this.assignmentsAccessDenied ? 'Your account is not authorized to view these assignments.'
                        : status === 404 ? 'This audit plan is no longer available.'
                            : 'Unable to load assignments. Please try again.';
                }
            } finally { if (request === this.assignmentRequest) this.assignmentsLoading = false; }
        },
        async load() {
            this.loading = true; this.loadError = '';
            try {
                const { data } = await window.axios.get('/api/v1/audit-plans');
                if (this.detailId && !data.plans.some(row => row.id === this.detailId)) { if (this.$refs.details.open) this.$refs.details.close(); this.detailId = null; }
                this.data = data; this.page = Math.min(this.page, this.lastPage);
                if (this.$refs.details.open && this.detailId) this.loadAssignments();
                if (!this.openedLink) {
                    this.openedLink = true; const parameters = new URLSearchParams(window.location.search);
                    this.linkedAssignmentId = parameters.get('assignment') || '';
                    const linked = data.plans.find(row => row.id === parameters.get('plan'));
                    if (linked) { this.openDetails(linked); this.detailTab = this.detailTabs.includes(parameters.get('tab')) ? parameters.get('tab') : 'overview'; }
                    else if (parameters.get('history') === '1' && data.canPrepare) this.openHistorical();
                    else if (parameters.has('plan')) this.loadError = 'The linked plan is unavailable in your current scope.';
                }
            } catch (error) { this.loadError = errorMessage(error); }
            finally { this.loading = false; }
        },
        setCampuses(ids) {
            if (!Array.isArray(ids) || new Set(ids).size !== ids.length || ids.some(id => !this.data.campuses.some(campus => campus.id === id) && !this.selectedCampusIds.includes(id))) {
                this.error = 'Choose campuses available in your current scope.'; return;
            }
            this.draft.campusIds = [...ids]; this.draft.campusId = ids[0] || '';
            this.changeCampus();
        },
        setSelectAllUnits(enabled) {
            this.selectAllUnits = enabled;
            if (enabled) {
                this.draft.organizationGroupIds = [];
                this.setPlanSelection('unitIds', this.campusUnits.map(unit => unit.id));
            }
            this.dirty = true;
        },
        changeCampus() {
            delete this.draft.iqaContext;
            if (this.attachment) { this.attachment = null; this.recordSelectionChange('Campus changed. Attach a supporting copy for the new coverage; the previous revision remains in saved history.'); }
            const allowedUnits = this.campusUnits.map(unit => unit.id), allowedGroups = this.availableGroups.map(group => group.id);
            const removedUnits = this.draft.unitIds.filter(id => !allowedUnits.includes(id));
            removedUnits.forEach(id => this.recordSelectionChange('Removed covered unit ' + this.unitName(id) + ' after the campus change.'));
            this.draft.organizationGroupIds.filter(id => !allowedGroups.includes(id)).forEach(id => this.recordSelectionChange('Removed college / registered group ' + (this.data.organizationGroups.find(group => group.id === id)?.name || 'Unavailable selection') + ' after the campus change.'));
            this.draft.unitIds = this.selectAllUnits ? allowedUnits : this.draft.unitIds.filter(id => allowedUnits.includes(id));
            this.draft.organizationGroupIds = this.draft.organizationGroupIds.filter(id => allowedGroups.includes(id));
            this.cleanSelectionDependencies(true); this.dirty = true;
            if(this.data.iqaRegistryVersion) this.refreshTeamOptions();
        },
        recordSelectionChange(message) { if (!this.selectionChanges.includes(message)) this.selectionChanges.push(message); },
        setPlanSelection(field, ids) {
            const choices = {organizationGroupIds: this.availableGroups, unitIds: this.campusUnits, referenceRevisionIds: this.referenceOptions}[field];
            if (!choices || !Array.isArray(ids) || new Set(ids).size !== ids.length || ids.some(id => !choices.some(choice => choice.id === id) && !(this.draft[field] || []).includes(id))) {
                this.error = 'Choose registered options available in the current scope.'; return;
            }
            const removed = (this.draft[field] || []).filter(id => !ids.includes(id));
            if (field === 'unitIds' && this.attachment && !sameRecord(this.draft.unitIds, ids)) { this.attachment = null; this.recordSelectionChange('Covered units changed. Attach a supporting copy for the new coverage; the previous revision remains in saved history.'); }
            this.draft[field] = [...ids]; this.dirty = true; if(field==='unitIds') delete this.draft.iqaContext;
            if (field === 'unitIds' || field === 'referenceRevisionIds') this.cleanSelectionDependencies(field === 'unitIds' && removed.length > 0);
        },
        setTeamSelection(ids) {
            if (!Array.isArray(ids) || new Set(ids).size !== ids.length || ids.some(id => !this.eligibleTeamOptions.some(person => person.id === id) && !this.teamIds.includes(id))) {
                this.error = 'Choose eligible auditors for the covered departments / offices.'; return;
            }
            delete this.draft.iqaContext;
            this.draft.teamMembers = ids.map(id => this.draft.teamMembers.find(member => member.auditorId === id) || {auditorId: id, independenceNotes: ''});
            this.cleanSelectionDependencies(); this.dirty = true;
        },
        cleanSelectionDependencies(pruneGroups = false) {
            if (pruneGroups) {
                const collegeIds = this.campusUnits.filter(unit => this.draft.unitIds.includes(unit.id)).map(unit => unit.collegeId);
                this.draft.organizationGroupIds = this.draft.organizationGroupIds.filter(id => {
                    if (collegeIds.includes(id)) return true;
                    this.recordSelectionChange('Removed college / registered group ' + (this.data.organizationGroups.find(group => group.id === id)?.name || 'Unavailable selection') + ' because no covered unit has that registered parent.'); return false;
                });
            }
            const eligibilityReady = !this.data.iqaRegistryVersion || (!this.teamOptionsLoading && this.teamOptionsResult?.key===this.teamOptionsKey);
            const eligible = eligibilityReady ? this.eligibleTeamOptions.map(person => person.id) : this.teamIds;
            this.draft.teamMembers = this.draft.teamMembers.filter(member => {
                if (eligible.includes(member.auditorId)) return true;
                this.recordSelectionChange('Removed team member ' + this.auditorName(member.auditorId) + ' because they are no longer eligible for a covered unit.'); return false;
            });
            const secretaryIds = eligibilityReady ? this.secretaryOptions.map(person => person.id) : [this.data.currentPreparer?.id,...this.teamIds];
            if (this.draft.secretaryId && !secretaryIds.includes(this.draft.secretaryId)) {
                this.recordSelectionChange('Cleared Audit Secretary ' + this.auditorName(this.draft.secretaryId) + ' after the team change.');
                this.draft.secretaryId = '';
            }
            this.draft.dailySecretaries = this.draft.dailySecretaries.filter(secretary => {
                if (secretaryIds.includes(secretary.userId)) return true;
                this.recordSelectionChange('Cleared Audit Secretary ' + this.auditorName(secretary.userId) + ' on ' + this.displayDate(secretary.date) + ' after the team change.'); return false;
            });
            this.draft.scheduleEntries.forEach(entry => {
                if (entry.type !== 'audit_session') return;
                const context = this.displayDate(entry.date) + ' ' + this.timeLabel(entry) + ' (' + entry.id + ')';
                if (entry.unitId && !this.draft.unitIds.includes(entry.unitId)) {
                    this.recordSelectionChange('Cleared ' + this.unitName(entry.unitId) + ' and its auditors from session ' + context + '. Select a covered unit and auditors again.');
                    entry.unitId = ''; entry.auditorIds = [];
                }
                entry.additionalUnitMappings = (entry.additionalUnitMappings || []).filter(mapping => {
                    if (this.draft.unitIds.includes(mapping.unitId)) return true;
                    this.recordSelectionChange('Removed additional mapping for ' + this.unitName(mapping.unitId) + ' from session ' + context + '.'); return false;
                });
                [entry, ...entry.additionalUnitMappings].forEach(mapping => {
                    const allowed = this.teamIds;
                    mapping.auditorIds = (mapping.auditorIds || []).filter(id => {
                        if (allowed.includes(id)) return true;
                        this.recordSelectionChange('Removed auditor ' + this.auditorName(id) + ' from ' + this.unitName(mapping.unitId) + ' in session ' + context + '. Review this mapping.'); return false;
                    });
                });
                ['controlledRevisionIds', 'standardRevisionIds'].forEach(field => {
                    entry[field] = (entry[field] || []).filter(id => {
                        if (this.draft.referenceRevisionIds.includes(id)) return true;
                        this.recordSelectionChange('Removed exact reference ' + this.referenceName(id) + ' from session ' + context + ' because it was removed from the plan.'); return false;
                    });
                });
            });
        },
        scheduleNeedsReview(entry) { return entry.type === 'audit_session' && (!entry.unitId || !entry.auditorIds?.length || (entry.additionalUnitMappings || []).some(mapping => !mapping.unitId || !mapping.auditorIds?.length)); },
        setScheduleUnit(unitId, mapping = this.scheduleDraft) {
            if (!this.mappingUnitOptions(mapping).some(unit => unit.id === unitId)) { this.error = 'Select a distinct covered unit for this mapping.'; return; }
            if (mapping.unitId !== unitId) {
                mapping.unitId = unitId; mapping.auditorIds = [];
                this.scheduleNotice = 'Unit changed. Previous auditor selections for this mapping were cleared. Select eligible auditors for this unit.';
            }
        },
        setScheduleSelection(field, ids, mapping = this.scheduleDraft) {
            const choices = field === 'auditorIds' ? this.scheduledAuditorOptions(mapping.unitId) : this.selectedReferenceOptions;
            if (!['auditorIds', 'controlledRevisionIds', 'standardRevisionIds'].includes(field) || !Array.isArray(ids) || new Set(ids).size !== ids.length || ids.some(id => !choices.some(choice => choice.id === id) && !(mapping[field] || []).includes(id))) {
                this.error = 'Select eligible auditors or exact revisions selected for this plan.'; return;
            }
            mapping[field] = [...ids];
        },
        numberedItemsText(items) {
            return (items?.length ? items : ['']).flatMap(item => String(item).split(/\r?\n/))
                .map((item, index) => `${index + 1}. ${item}`).join('\n');
        },
        readNumberedItems(value) {
            return value.split('\n').map(line => line.replace(/^\s*\d+[.)][ \t]*/, ''));
        },
        syncNumberedItems(field, input) {
            const source = input.value, lines = source.split('\n');
            const items = this.readNumberedItems(source);
            const formatted = items.map((item, index) => `${index + 1}. ${item}`);
            const translate = position => {
                const before = source.slice(0, position), index = before.split('\n').length - 1;
                const column = before.length - (before.lastIndexOf('\n') + 1);
                const oldPrefix = lines[index].length - items[index].length;
                const offset = formatted.slice(0, index).reduce((total, line) => total + line.length + 1, 0);
                return offset + `${index + 1}. `.length + Math.max(0, column - oldPrefix);
            };
            const start = translate(input.selectionStart ?? source.length), end = translate(input.selectionEnd ?? source.length);
            input.value = formatted.join('\n'); input.setSelectionRange(start, end);
            this.draft[field] = items; this.dirty = true;
        },
        insertNumberedItem(field, input) {
            input.setRangeText('\n', input.selectionStart, input.selectionEnd, 'end');
            this.syncNumberedItems(field, input);
        },
        protectNumberedPrefix(event) {
            const input = event.target, start = input.selectionStart;
            if (start !== input.selectionEnd) return;
            const lineStart = input.value.lastIndexOf('\n', start - 1) + 1;
            const prefix = /^\d+\. /.exec(input.value.slice(lineStart))?.[0] || '';
            if (prefix && start < lineStart + prefix.length) input.setSelectionRange(lineStart + prefix.length, lineStart + prefix.length);
        },
        mergeNumberedItem(field, event) {
            const input = event.target, start = input.selectionStart;
            if (start !== input.selectionEnd) return;
            const lineStart = input.value.lastIndexOf('\n', start - 1) + 1;
            const prefix = /^\d+\. /.exec(input.value.slice(lineStart))?.[0] || '';
            if (lineStart > 0 && start === lineStart + prefix.length) {
                event.preventDefault(); input.setRangeText('', lineStart - 1, start, 'end');
                this.syncNumberedItems(field, input);
            }
        },
        secretaryFor(day, header = this.draft) { return Object.hasOwn(header, 'secretaryId') ? (header.secretaryId || '') : ((header.dailySecretaries || []).find(item => item.date === day)?.userId || ''); },
        setSecretary(userId) {
            if (userId && !this.secretaryOptions.some(person => person.id === userId)) { this.error = 'Choose the preparing ATL or an eligible selected team member as Audit Secretary.'; return; }
            this.draft.secretaryId = userId || ''; this.draft.dailySecretaries = []; this.dirty = true;
        },
        entriesForDay(day) { return this.draft.scheduleEntries.filter(entry => entry.date === day).sort((a, b) => a.startTime.localeCompare(b.startTime)); },
        scheduleTimeConflict(entry) {
            if (!entry.date || !entry.startTime) return false;
            return this.draft.scheduleEntries.some(other => other.id !== entry.id && other.date === entry.date && other.startTime
                && (other.endTime && entry.endTime
                    ? entry.startTime < other.endTime && entry.endTime > other.startTime
                    : entry.startTime === other.startTime));
        },
        timeOptionDisabled(value, field) {
            const entry = this.scheduleDraft;
            const isStart = field === 'startTime';
            const otherField = isStart ? 'endTime' : 'startTime';
            const otherTime = entry[otherField];
            if (otherTime && (isStart ? value >= otherTime : value <= otherTime)) return true;
            if (!entry.date) return false;
            const previous = this.scheduleEditIndex >= 0 ? this.draft.scheduleEntries[this.scheduleEditIndex] : null;
            if (previous && entry.date === previous.date && value === previous[field] && (otherTime || '') === (previous[otherField] || '')) return false;
            if (otherTime) return this.scheduleTimeConflict({...entry, [field]: value});
            return this.draft.scheduleEntries.some(other => {
                if (other.id === entry.id || other.date !== entry.date || !other.startTime) return false;
                if (!other.endTime) return isStart && value === other.startTime;
                return isStart ? value >= other.startTime && value < other.endTime : value > other.startTime && value < other.endTime;
            });
        },
        newScheduleEntry(day = '') {
            return { id: '', date: day || this.draft.scheduleStart || '', startTime: '08:00', endTime: '09:00', type: 'audit_session',
                processArea: '', referenceStandards: '', unitId: '', auditorIds: [], controlledRevisionIds: [], standardRevisionIds: [],
                additionalUnitMappings: [], participantGroups: [], participantNotes: '' };
        },
        openSchedule(day = '', index = -1) {
            this.scheduleEditIndex = index; this.scheduleNotice = ''; this.error = '';
            this.scheduleDraft = index >= 0 ? {...this.newScheduleEntry(day), ...clone(this.draft.scheduleEntries[index])} : this.newScheduleEntry(day);
            if (index < 0 && this.scheduleTimeConflict(this.scheduleDraft)) { this.scheduleDraft.startTime = ''; this.scheduleDraft.endTime = ''; }
            if (this.scheduleDraft.type === 'meeting' && !this.scheduleDraft.meetingTitle) this.scheduleDraft.meetingTitle = this.scheduleDraft.participantNotes || this.scheduleDraft.processArea || '';
            this.$refs.scheduleEntry.showModal();
        },
        editSchedule(entry) { this.openSchedule('', this.draft.scheduleEntries.findIndex(item => item.id === entry.id)); },
        saveSchedule() {
            if (!this.$refs.scheduleForm.reportValidity()) return;
            if (!(this.scheduleDraft.type === 'break' && !this.scheduleDraft.endTime) && this.scheduleDraft.endTime <= this.scheduleDraft.startTime) {
                this.error = 'End time must be after start time. Only breaks may omit the end time.'; return;
            }
            const previousEntry = this.scheduleEditIndex >= 0 ? this.draft.scheduleEntries[this.scheduleEditIndex] : null;
            const unchangedTime = previousEntry && ['date', 'startTime', 'endTime'].every(field => (previousEntry[field] || '') === (this.scheduleDraft[field] || ''));
            if (!unchangedTime && this.scheduleTimeConflict(this.scheduleDraft)) { this.error = 'The selected time overlaps another entry on this day.'; return; }
            if (this.scheduleDraft.type === 'meeting' && !String(this.scheduleDraft.meetingTitle || '').trim()) {
                this.error = 'Enter a meeting title.'; return;
            }
            if (this.scheduleDraft.type === 'audit_session' && (!this.scheduleDraft.unitId || this.scheduleDraft.auditorIds.length !== 1)) {
                this.error = 'Audit sessions require an auditee and exactly one selected auditor.'; return;
            }
            if (this.scheduleDraft.type === 'audit_session' && !this.teamIds.includes(this.scheduleDraft.auditorIds[0])) {
                this.error = 'Select an auditor from the audit team.'; return;
            }
            if (!this.scheduleDraft.id) this.scheduleDraft.id = `session_${Date.now()}_${Math.random().toString(36).slice(2, 9)}`;
            if (this.scheduleDraft.type !== 'audit_session') Object.assign(this.scheduleDraft, { unitId: '', auditorIds: [], controlledRevisionIds: [], standardRevisionIds: [], referenceStandards: '', additionalUnitMappings: [] });
            if (this.scheduleDraft.type === 'break') Object.assign(this.scheduleDraft, { participantGroups: [], participantNotes: '' });
            if (this.scheduleEditIndex >= 0) this.draft.scheduleEntries.splice(this.scheduleEditIndex, 1, clone(this.scheduleDraft));
            else this.draft.scheduleEntries.push(clone(this.scheduleDraft));
            this.draft.preparationSchema = 2;
            this.error = ''; this.dirty = true; this.$refs.scheduleEntry.close();
        },
        removeSchedule(id) { this.draft.scheduleEntries = this.draft.scheduleEntries.filter(entry => entry.id !== id); this.dirty = true; },
        displayDate(value) { const parts = String(value || '').split('-'); return parts.length === 3 ? `${parts[1]}/${parts[2]}/${parts[0]}` : ''; },
        validateDate(field, input) {
            if (!input.value) input.value = datePattern;
            const iso = dateIso(input.value);
            let error = iso === null ? 'Enter a complete, real date in MM/DD/YYYY format.' : '';
            if (iso && field === 'scheduleStart' && this.data.earliestStartDate && iso < this.data.earliestStartDate) error = 'Start date must be tomorrow or later.';
            if (iso && field === 'scheduleEnd' && this.draft.scheduleStart && iso < this.draft.scheduleStart) error = 'End date must be on or after start date.';
            this.dateErrors[field] = error; input.setCustomValidity(error); input.setAttribute?.('aria-invalid', error ? 'true' : 'false');
            this.dateText[field] = input.value; this.draft[field] = error ? '' : iso;
            return !error;
        },
        editDate(field, event) {
            const input = event.target, type = event.inputType || '';
            if (!type.startsWith('insert') && !type.startsWith('delete')) return;
            event.preventDefault();
            let start = input.selectionStart ?? 0, end = input.selectionEnd ?? start;
            const chars = [...datePattern].map((hint, position) => dateSlots.includes(position) && /\d/.test(input.value[position] || '') ? input.value[position] : hint);
            if (start === end && type.startsWith('delete')) {
                const position = type.includes('Backward') ? [...dateSlots].reverse().find(p => p < start) : dateSlots.find(p => p >= start);
                if (position !== undefined) { chars[position] = datePattern[position]; start = position; }
            } else {
                dateSlots.filter(p => p >= start && p < end).forEach(p => { chars[p] = datePattern[p]; });
                if (type.startsWith('insert')) {
                    const digits = String(event.data || '').replace(/\D/g, '');
                    for (const digit of digits) { const position = dateSlots.find(p => p >= start); if (position === undefined) break; chars[position] = digit; start = dateSlots.find(p => p > position) ?? 10; }
                    if (event.data === '/') start = start < 3 ? 3 : start < 6 ? 6 : start;
                }
            }
            input.value = chars.join(''); this.validateDate(field, input); this.dirty = true;
            input.setSelectionRange(start, start);
        },
        pasteDate(field, event) {
            const value = event.clipboardData.getData('text').trim(), input = event.target;
            if (/^(\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{4}|\d{8})$/.test(value)) {
                input.value = maskDate(value); this.validateDate(field, input); this.dirty = true;
                input.setSelectionRange(10,10);
            } else if (/^\d{1,7}$/.test(value)) {
                this.editDate(field, {target: input, inputType: 'insertText', data: value, preventDefault(){}});
            } else { input.value = value; this.validateDate(field, input); this.dirty = true; }
        },
        calendarDate(field, input) {
            const text = field === 'scheduleStart' ? this.$refs.startText : this.$refs.endText;
            text.value = maskDate(input.value); this.validateDate(field, text); this.dirty = true;
        },
        acceptDraft(data) {
            this.selected = data.id || this.selected;
            this.editing = {...(this.editing || {}), id: this.selected, inlinePreparation: data.inlinePreparation ?? this.editing?.inlinePreparation ?? true,
                canEdit: true, canExport: true, plan: data.plan || {...(this.editing?.plan || {}), version: data.version, header: this.buildPayload()}};
            this.attachment = data.attachment ?? null;
            if (data.plan?.header?.supportingAttachment !== undefined) this.draft.supportingAttachment = data.plan.header.supportingAttachment;
        },
        attachmentDraftKey() { const payload = this.buildPayload(); delete payload.supportingAttachment; return JSON.stringify(payload); },
        async persistDraft() {
            const payload = {...this.buildPayload(), remarks: this.draft.remarks || 'Saved incomplete working draft.', action: 'save', version: this.editing?.plan.version || 0};
            const response = await window.axios.post(this.selected ? `/api/v1/audit-plans/${this.selected}` : '/api/v1/audit-plans', {...payload, requestId: this.createRequestId});
            this.acceptDraft(response.data); return response.data;
        },
        async selectAttachment(file) {
            if (!file || this.uploading || this.saving) return;
            this.uploadError = ''; this.uploadFile = file; this.uploadAttempt = null;
            const extension = file.name.split('.').at(-1).toLowerCase();
            if (!(this.data.attachmentPolicy?.extensions || []).includes(extension) || file.size > (this.data.attachmentPolicy?.maxKilobytes || 20480) * 1024) {
                this.reportUploadError('Choose a permitted file within the size limit.'); this.uploadFile = null; return;
            }
            await this.uploadAttachment();
        },
        reportUploadError(message) {
            this.uploadError = message;
            window.notify?.(message, 'error');
        },
        async uploadAttachment() {
            if (!this.uploadFile || this.uploading || this.saving) return;
            if (this.legacySecretaryConflict) {
                this.step = 4; this.reportUploadError('Select one secretary for this audit plan before saving.'); return;
            }
            if (!this.uploadAttempt && (!this.draft.campusId || !this.draft.unitIds.length)) {
                this.step = 1;
                this.reportUploadError('Select a campus and at least one covered unit before uploading the Audit Plan.');
                return;
            }
            this.uploading = true; this.uploadError = ''; this.uploadProgress = 0;
            try {
                if (!this.uploadAttempt) {
                    if (!this.validateDate('scheduleStart', this.$refs.startText) || !this.validateDate('scheduleEnd', this.$refs.endText)) throw new Error('Correct the dates before uploading.');
                    await this.persistDraft();
                    this.uploadAttempt = {requestId: crypto.randomUUID(), version: this.editing.plan.version, draftKey: this.attachmentDraftKey()};
                }
                const form = new FormData(); form.append('file', this.uploadFile);
                ['requestId', 'version'].forEach(key => form.append(key, this.uploadAttempt[key]));
                const {data} = await window.axios.post(`/api/v1/audit-plans/${this.selected}/attachment`, form, {onUploadProgress: event => {
                    if (event.total) this.uploadProgress = Math.round(event.loaded / event.total * 100);
                }});
                const newerEdits = this.attachmentDraftKey() !== this.uploadAttempt.draftKey;
                this.acceptDraft(data); this.uploadFile = null; this.uploadAttempt = null; this.dirty = newerEdits;
                this.notice = newerEdits ? 'Supporting copy saved. Your newer edits remain unsaved.' : 'Supporting copy saved with the draft. Certification remains unverified.';
            } catch(error) { this.reportUploadError(errorMessage(error, error.message || 'Upload failed. Retry with the same file.')); }
            finally { this.uploading = false; }
        },
        async removeAttachment() {
            if (this.uploading || this.saving || !this.attachment) return;
            this.uploading = true; this.uploadError = '';
            try {
                const {data} = await window.axios.delete(`/api/v1/audit-plans/${this.selected}/attachment`, {data: {version: this.editing.plan.version}});
                this.acceptDraft(data); this.uploadFile = null; this.uploadAttempt = null;
                this.notice = 'Supporting copy removed from the draft.';
            } catch(error) { this.reportUploadError(errorMessage(error)); }
            finally { this.uploading = false; }
        },
        edit(row = null) {
            if (row?.canEdit === false) { this.error='Only an editable draft can be changed.'; return; }
            this.teamOptionsAbort?.abort(); this.teamOptionsRequest++; this.teamOptionsResult=null; this.teamOptionsError=''; this.teamOptionsLoading=false;
            this.editorGeneration++; this.scheduleDraft = {}; this.scheduleEditIndex = -1; this.scheduleNotice = '';
            this.attachment = row?.attachment || row?.plan?.header?.supportingAttachment || null; this.uploadFile = null; this.uploadAttempt = null; this.uploadError = ''; this.createRequestId = globalThis.crypto?.randomUUID?.() || '';

            this.editing = row; this.selected = row?.id || ''; this.error = ''; this.notice = ''; this.step = 1; this.dayPage = 0; this.selectionChanges = [];
            const stored = clone(row?.plan?.header || {}); this.draft = { ...this.blank(), ...stored };
            this.draft.campusIds = stored.campusIds?.length ? [...stored.campusIds] : (stored.campusId ? [stored.campusId] : []);
            const eligibleUnitIds = this.campusUnits.map(unit => unit.id);
            this.selectAllUnits = !row || (stored.selectAllUnits !== false && eligibleUnitIds.length > 0
                && eligibleUnitIds.length === this.draft.unitIds.length && eligibleUnitIds.every(id => this.draft.unitIds.includes(id)));
            if (row && !stored.preparationSchema) this.draft.preparationSchema = stored.scheduleEntries?.length ? 2 : 1;
            this.draft.objectiveItems = stored.objectiveItems?.length ? stored.objectiveItems : (String(stored.objectives || '').split(/\r?\n/).filter(Boolean).length ? String(stored.objectives).split(/\r?\n/).filter(Boolean) : ['']);
            this.draft.scopeItems = stored.scopeItems?.length ? stored.scopeItems : (String(stored.scope || '').split(/\r?\n/).filter(Boolean).length ? String(stored.scope).split(/\r?\n/).filter(Boolean) : ['']);
            this.draft.applicableProcesses = stored.applicableProcesses?.length ? stored.applicableProcesses : [''];
            this.draft.referenceRevisionIds = stored.referenceRevisionIds || (stored.referenceRevisions || []).map(item => item.revisionId).filter(Boolean);
            this.draft.teamMembers = stored.teamMembers || []; this.draft.scheduleEntries = stored.scheduleEntries || []; this.draft.dailySecretaries = stored.dailySecretaries || [];
            if (row && !Object.hasOwn(stored, 'secretaryId')) {
                const secretaries = [...new Set(this.draft.dailySecretaries.map(item => item.userId).filter(Boolean))];
                if (secretaries.length === 1) { this.draft.secretaryId = secretaries[0]; this.draft.dailySecretaries = []; }
                else if (secretaries.length > 1) delete this.draft.secretaryId;
            }
            if (!row) { const currentId = String(this.data.currentPreparer?.id || document.body.dataset.userId || ''); this.draft.reviewerIds = currentId ? [currentId] : []; }
            this.dirty = false; this.$refs.editor.showModal();
            if(this.data.iqaRegistryVersion) this.refreshTeamOptions();
            this.$nextTick(() => {
                this.clearPlanFieldErrors();
                this.$refs.objectivesText.value = this.numberedItemsText(this.draft.objectiveItems);
                this.$refs.scopeText.value = this.numberedItemsText(this.draft.scopeItems);
                [['startText', 'scheduleStart'], ['endText', 'scheduleEnd']].forEach(([ref, field]) => {
                    this.$refs[ref].setCustomValidity(''); this.$refs[ref].value = maskDate(this.draft[field]); this.dateText[field] = this.$refs[ref].value; this.dateErrors[field] = '';
                });
            });
        },
        goStep(number) {
            this.error = '';
            this.step = Math.min(5, Math.max(1, number));
            if (this.step === 3 && this.teamOptionsError && !this.teamOptionsResult && !this.teamOptionsLoading) {
                this.refreshTeamOptions();
            }
            this.$nextTick(() => this.$refs.stepHeading?.focus());
        },
        closeEditor() {
            if (this.saving || this.uploading) return;
            if (this.dirty) this.showExitConfirmation('discard');
            else this.$refs.editor.close();
        },
        confirmReloadShortcut(event) {
            if (!this.dirty || event.defaultPrevented || event.altKey || event.shiftKey) return;
            const modifier = event.ctrlKey || event.metaKey;
            if (modifier ? event.key.toLowerCase() !== 'r' : event.key !== 'F5') return;
            event.preventDefault();
            this.showExitConfirmation('reload');
        },
        showExitConfirmation(action) {
            if (this.$refs.exitConfirmation.open) return;
            this.exitAction = action;
            this.$refs.exitConfirmation.showModal();
        },
        confirmEditorExit() {
            this.dirty = false;
            this.$refs.exitConfirmation.close();
            if (this.exitAction === 'reload') window.location.reload();
            else this.$refs.editor.close();
        },
        clearPlanFieldErrors() {
            this.$refs.editorForm?.querySelectorAll('[data-plan-field-error]').forEach(node => node.remove());
            this.$refs.editorForm?.querySelectorAll('[aria-invalid="true"]').forEach(node => { node.removeAttribute('aria-invalid'); node.removeAttribute('aria-describedby'); });
        },
        showValidation(error) {
            this.error = errorMessage(error);
            const field = Object.keys(error.response?.data?.errors || {})[0] || '';
            if (/^(iqaNumber|auditType|cycle|campusIds?|organizationGroupIds|unitIds|scheduleStart|scheduleEnd)/.test(field)) this.step = 1;
            else if (/^(objectiveItems|scopeItems|criteria|reference|applicableProcesses)/.test(field)) this.step = 2;
            else if (/^(teamMembers|procedureReference)/.test(field)) this.step = 3;
            else if (/^(scheduleEntries|secretaryId|dailySecretaries|assignments)/.test(field)) this.step = 4;
            this.$nextTick(() => {
                this.clearPlanFieldErrors();
                const fieldMessages = new Map();
                for (const [key, messages] of Object.entries(error.response?.data?.errors || {})) {
                    const base = key.split('.')[0];
                    fieldMessages.set(base, [...new Set([...(fieldMessages.get(base) || []), ...messages])]);
                }
                for (const [base, messages] of fieldMessages) {
                    const input = [...(this.$refs.editorForm?.querySelectorAll('[data-plan-field], [x-model]') || [])]
                        .find(node => node.dataset.planField === base || node.getAttribute('x-model') === `draft.${base}`)
                        || (base === 'campusId' ? this.$refs.editorForm?.querySelector('[data-plan-field="campusIds"]') : null);
                    if (!input) continue;
                    const note = document.createElement('span'); note.dataset.planFieldError = ''; note.className = 'plan-field-error';
                    note.id = `plan-error-${base}`; note.textContent = messages.join(' '); input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', note.id); input.after(note);
                }
                this.$refs.editorForm?.querySelector('[aria-invalid="true"]')?.focus();
            });
        },
        buildPayload() {
            const payload = clone(this.draft);
            const objectiveText = this.$refs?.objectivesText?.value;
            const scopeText = this.$refs?.scopeText?.value;
            payload.objectiveItems = objectiveText === undefined ? payload.objectiveItems : this.readNumberedItems(objectiveText);
            payload.scopeItems = scopeText === undefined ? payload.scopeItems : this.readNumberedItems(scopeText);
            payload.criteria = this.$refs?.criteriaText?.value ?? payload.criteria;
            payload.selectAllUnits = this.selectAllUnits;
            payload.campusId = this.selectedCampusIds[0] || '';
            if (this.selectedCampusIds.length > 1) payload.campusIds = [...this.selectedCampusIds];
            else delete payload.campusIds;
            payload.objectiveItems = payload.objectiveItems.map(item => item.trim()).filter(Boolean);
            payload.scopeItems = payload.scopeItems.map(item => item.trim()).filter(Boolean);
            payload.applicableProcesses = payload.applicableProcesses.map(item => item.trim()).filter(Boolean);
            payload.objectives = payload.objectiveItems.join('\n'); payload.scope = payload.scopeItems.join('\n');
            return payload;
        },
        async save(submit = false) {
            if (this.saving) return; this.error = ''; this.notice = '';
            if (this.uploading) return;
            if (this.legacySecretaryConflict) { this.error = 'Select one secretary for this audit plan before saving.'; this.step = 4; return; }
            if (submit && this.data.iqaRegistryVersion && (this.teamOptionsError || (this.draft.scheduleStart && this.draft.scheduleEnd && (this.teamOptionsLoading || this.teamOptionsResult?.key !== this.teamOptionsKey)))) {
                this.error = this.teamOptionsError || 'Check campus-dependent team eligibility before saving.'; return;
            }
            if (!this.draft.campusId || !this.draft.unitIds.length || !this.draft.reviewerIds.length) { this.error = 'Select a campus and at least one covered unit.'; this.step = 1; return; }
            this.validateDate('scheduleStart', this.$refs.startText); this.validateDate('scheduleEnd', this.$refs.endText);
            if (!this.$refs.startText.reportValidity() || !this.$refs.endText.reportValidity()) { this.step = 1; return; }
            if (submit && !this.attachment) { this.error = 'Attach a supporting copy of the Audit Plan before submission.'; this.step = 1; return; }
            if (submit && (!this.draft.scheduleStart || !this.draft.scheduleEnd || this.draft.scheduleEnd < this.draft.scheduleStart)) { this.error = 'Choose a valid audit schedule. End date must be on or after start date.'; this.step = 1; return; }
            if (submit && !this.draft.scheduleEntries.some(entry => entry.type === 'audit_session')) { this.error = 'Add at least one explicitly mapped audit session before submission.'; this.step = 4; return; }
            this.saving = true;
            try {
                const saved = await this.persistDraft();
                if (submit) await window.axios.post(`/api/v1/audit-plans/${this.selected}`, { action: 'submit', version: saved.version, remarks: this.draft.remarks || 'Submitted for external authorization.' });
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
        async publishPlan(row, form) {
            if (this.saving || !row.canPublish || !form.reportValidity()) return;
            this.saving = true; this.error = ''; this.notice = '';
            try {
                const { data } = await window.axios.post(`/api/v1/audit-plans/${encodeURIComponent(row.id)}/publish`, {
                    planVersion: row.plan.version,
                    snapshotHash: row.preparationSnapshotHash,
                    evidenceId: form.elements.namedItem('evidenceId').value,
                    remarks: form.elements.namedItem('remarks').value,
                    confirmed: form.elements.namedItem('confirmed').checked,
                });
                form.reset();
                await this.load();
                this.notice = data.message;
            } catch (error) {
                if (error.response?.status === 409) await this.load();
                this.error = errorMessage(error, 'Unable to publish the audit plan.');
            } finally {
                this.saving = false;
            }
        },
    }));
});
