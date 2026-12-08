import { portalDate } from './portal-date.js';
const endpoint = '/api/v1/users';
const message = (error, fallback) => error.response?.data?.message || fallback;
const creationRequestId = () => {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
    const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

// Extends the existing resourcePage component; all account writes use the existing Users API.
export function enhancedUserManagement(config) {
    if (!config.enhancedUsers) return {};
    return {
        userForm: { _id: null, fullName: '', email: '', roleId: 3, departmentId: '', isActive: true, assignedDepartmentIds: [], archiveResponsibility: '', archiveUnitIds: [], archiveCollegeIds: [], archiveCluster: '', administrativeScopes: [], designationReference: '', issuingAuthority: '', designationEffectiveDate: '', designationExpirationDate: '' },
        summary: null, options: { departments: [], colleges: [], responsibilities: [] },
        orgCampusFilter: '', orgCollegeFilter: '', orgFiltersInitialized: false, auditUnitSelection: '', reviewingUser: false,
        optionsLoadedAt: 0,
        userOptionsLoading: false,
        userRequestController: null,
        filters: { roleId: '', departmentId: '', responsibility: '', status: '' },
        requestNumber: 0, detailRequest: 0, details: null, detailLoading: false, detailError: '',
        emailCheckText: '', emailCheckVersion: 0, emailCheckTimer: null,
        scopeSearch: '', scopeOpen: false, scopeIndex: 0, scopesChanged: false,
        formError: '', fieldErrors: {}, originalUser: null, menuTarget: null, menuTrigger: null, actionTarget: null, action: '', actionError: '',
        creationRequestKey: null, creationRequestPayload: null, creationOutcomeUnknown: false,
        scopeResults() {
            const term = this.scopeSearch.trim().toLocaleLowerCase();
            return this.options.departments.filter(unit => unit.active && (!this.options.governanceEnforced || unit.verified) && unit.auditEligible && !this.userForm.administrativeScopes.some(scope => scope.level === 'unit' && scope.organizationId === unit._id) && (!term || `${unit.name} ${unit.code || ''}`.toLocaleLowerCase().includes(term))).slice(0, 20);
        },
        addScope(unit) {
            if (!unit || this.userForm.administrativeScopes.some(scope => scope.level === 'unit' && scope.organizationId === unit._id)) return;
            this.userForm.administrativeScopes.push({level: 'unit', organizationId: unit._id});
            this.scopesChanged = true;
            this.scopeSearch = '';
            this.scopeIndex = 0;
            this.$refs.scopeSearch?.focus({preventScroll: true});
            this.scopeOpen = false;
        },
        removeScope(index) { this.userForm.administrativeScopes.splice(index, 1); this.scopesChanged = true; },
        scopeLabel(scope) { return this.options.departments.find(unit => scope.level === 'unit' && unit._id === scope.organizationId)?.name || `${scope.level}: ${scope.organizationId}`; },
        collegeResponsibility() { return ['college_dean', 'college_secretary', 'cluster_administrator'].includes(this.userForm.archiveResponsibility); },
        clusterPosition() { return this.userForm.archiveResponsibility === 'cluster_administrator'; },
        selectedCluster() { return this.options.clusters?.find(cluster => cluster.id === this.userForm.archiveCluster); },
        changeCluster() {
            this.userForm.archiveUnitIds = []; this.userForm.archiveCollegeIds = [];
            if (!this.originalUser?.isAuditTeamLeader && Number(this.userForm.roleId) !== 2) this.userForm.departmentId = '';
        },
        responsibilityName(value) { return ({ department_head: 'Department Head', college_dean: 'College Dean', college_secretary: 'College Secretary', cluster_administrator: 'Cluster Administrator', faculty_staff: 'Faculty / Staff' })[value] || 'Not assigned'; },
        unitCampusId(unit) {
            return unit.campusId || this.options.colleges.find(college => college._id === unit.collegeId)?.campusId || '';
        },
        filteredUnits(units) { return units.filter(unit => (!this.orgCampusFilter || this.unitCampusId(unit) === this.orgCampusFilter) && (!this.orgCollegeFilter || unit.collegeId === this.orgCollegeFilter)); },
        resetOrganizationFilters() { this.orgCampusFilter = ''; this.orgCollegeFilter = ''; },
        headUnits() { return this.options.departments.filter(unit => unit.authorizedCet || this.originalUser?.archiveUnitIds?.includes(unit._id)); },
        assignmentNames(row) { return row.clusterName || [...(row.organizationalColleges || []), ...(row.organizationalUnits || [])].join(', ') || row.departmentName || 'Not assigned'; },
        availableUnits() {
            const head = Number(this.userForm.roleId) !== 2 && ['department_head'].includes(this.userForm.archiveResponsibility);
            return this.options.departments.filter(unit => (head ? unit.authorizedCet : unit.active && (!this.options.governanceEnforced || unit.verified) && unit.unitType !== 'legacy_unclassified')
                || unit._id === this.originalUser?.departmentId);
        },
        async load(page = this.page, { refreshOptions = false } = {}) {
            this.userRequestController?.abort();
            const controller = new AbortController();
            this.userRequestController = controller;
            const number = ++this.requestNumber;
            this.loading = true; this.error = null;
            try {
                // Page-local options only: refresh on mutations, focus and editor open, or after one minute.
                const includeOptions = refreshOptions || Date.now() - this.optionsLoadedAt >= 60000;
                const params = { page, perPage: this.perPage, management: 1, search: this.search, includeOptions: includeOptions ? 1 : 0 };
                Object.entries(this.filters).forEach(([key, value]) => { if (value !== '') params[key] = value; });
                const { data } = await axios.get(endpoint, { params, signal: controller.signal });
                if (number !== this.requestNumber) return;
                this.rows = data.data; this.meta = data.meta; this.page = data.meta.currentPage;
                this.summary = data.summary;
                if (data.options) { this.options = data.options; this.optionsLoadedAt = Date.now(); }
                if (this.page > this.meta.lastPage) return this.load(this.meta.lastPage);
                return true;
            } catch (error) {
                if (number === this.requestNumber && !controller.signal.aborted) this.error = message(error, 'Users could not be loaded. Please retry.');
                return false;
            } finally {
                if (number === this.requestNumber) { this.loading = false; this.$nextTick(() => window.renderIcons?.()); }
            }
        },
        abortUserRequests() {
            this.requestNumber++;
            this.userRequestController?.abort();
        },
        clearUserFilters() { this.search = ''; this.filters = { roleId: '', departmentId: '', responsibility: '', status: '' }; this.load(1); },
        async refreshUserOptions() {
            this.userOptionsLoading = true;
            try {
                const { data } = await axios.get(`${endpoint}/options`);
                this.options = data.options; this.optionsLoadedAt = Date.now();
                if (!this.orgFiltersInitialized && this.originalUser?.departmentId) {
                    const home = this.options.departments.find(unit => unit._id === this.originalUser.departmentId);
                    if (home) { this.orgCampusFilter = this.unitCampusId(home); this.orgCollegeFilter = home.collegeId || ''; }
                    this.orgFiltersInitialized = true;
                }
            } catch (error) {
                this.formError = message(error, 'Organization options could not be refreshed. Please retry.');
            } finally {
                this.userOptionsLoading = false;
            }
        },
        emailChanged() {
            clearTimeout(this.emailCheckTimer);
            this.emailCheckVersion++;
            this.emailCheckText = '';
        },
        checkEmail() {
            clearTimeout(this.emailCheckTimer);
            const version = ++this.emailCheckVersion;
            this.emailCheckText = '';
            if (this.userForm._id) return;
            const email = this.userForm.email.trim();
            if (!email) return;
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.emailCheckText = 'Invalid email format';
                return;
            }
            this.emailCheckText = 'Checking email...';
            this.emailCheckTimer = setTimeout(async () => {
                try {
                    await axios.post(`${endpoint}/check-email`, { email }, { timeout: 10000 });
                    if (version === this.emailCheckVersion) this.emailCheckText = 'Email is available for registration.';
                } catch (error) {
                    if (version !== this.emailCheckVersion) return;
                    this.emailCheckText = error.response?.data?.code === 'EMAIL_ALREADY_REGISTERED' ? 'Email already registered' :
                        error.response?.data?.code === 'EMAIL_INVALID_FORMAT' ? 'Invalid email format' : 'Unable to verify email. Please try again.';
                }
            }, 500);
        },
        startUserCreate() { this.openUserEditor(); },
        startUserEdit(row) { this.openUserEditor(row); },
        openUserEditor(row = null) {
            this.refreshUserOptions();
            this.closeUserMenu(); this.originalUser = row ? structuredClone(Alpine.raw(row)) : null;
            this.formError = ''; this.fieldErrors = {}; this.reviewingUser = false; this.resetOrganizationFilters(); this.orgFiltersInitialized = false; this.auditUnitSelection = ''; this.scopesChanged = false; this.scopeSearch = ''; this.scopeOpen = false; this.scopeIndex = 0;
            this.creationRequestKey = null; this.creationRequestPayload = null; this.creationOutcomeUnknown = false;
            clearTimeout(this.emailCheckTimer); this.emailCheckVersion++; this.emailCheckText = '';
            this.userForm = { _id: row?._id || null, fullName: row?.fullName || '', email: row?.email || '', roleId: Number(row?.roleId ?? 3),
                departmentId: row?.departmentId || '', isActive: row?.isActive ?? true,
                assignedDepartmentIds: [...(row?.assignedDepartmentIds || [])], archiveResponsibility: row?.archiveResponsibility || '',
                archiveUnitIds: [...(row?.archiveUnitIds || [])], archiveCollegeIds: [...(row?.archiveCollegeIds || [])], archiveCluster: row?.archiveCluster || '',
                administrativeScopes: structuredClone(this.originalUser?.administrativeScopes || []), designationReference: row?.designationReference || '', issuingAuthority: row?.issuingAuthority || '', designationEffectiveDate: row?.designationEffectiveDate || '', designationExpirationDate: row?.designationExpirationDate || '' };
            this.$refs.userEditor.showModal();
        },
        changeResponsibility() {
            this.userForm.archiveUnitIds = []; this.userForm.archiveCollegeIds = []; this.userForm.archiveCluster = '';
            if (!this.originalUser?.isAuditTeamLeader && Number(this.userForm.roleId) !== 2 && (!this.originalUser || this.collegeResponsibility())) this.userForm.departmentId = '';
        },
        changePrimaryRole() {
            if (this.userForm.roleId !== 2) this.userForm.assignedDepartmentIds = [];
        },
        keepUserFieldVisible(event) {
            const target = event.target;
            if (!target.matches('input, select, textarea')) return;
            window.setTimeout(() => {
                if (document.activeElement === target && this.$refs.userEditor?.open) {
                    target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                }
            }, 350);
        },
        reviewUser() {
            if (this.creationOutcomeUnknown) return this.saveUser();
            if (this.clusterPosition() && (this.userOptionsLoading || !this.selectedCluster())) return;
            this.formError = '';
            this.reviewingUser = true;
            this.$nextTick(() => this.$refs.userReview?.focus());
        },
        async saveUser() {
            if (this.saving) return;
            this.saving = true; this.formError = ''; this.fieldErrors = {};
            try {
                let response, userId;
                try {
                const { _id, ...payload } = structuredClone(Alpine.raw(this.userForm));
                userId = _id;
                delete payload.isActive; delete payload.designationReference; delete payload.issuingAuthority; delete payload.assignedDepartmentIds;
                payload.departmentId ||= null; payload.archiveResponsibility ||= null; payload.archiveCluster ||= null;
                payload.designationEffectiveDate ||= null; payload.designationExpirationDate ||= null;
                if (Number(payload.roleId) !== 1 || this.clusterPosition() || (this.originalUser && !this.scopesChanged)) delete payload.administrativeScopes;
                if (['department_head'].includes(payload.archiveResponsibility) && !payload.departmentId) payload.departmentId = payload.archiveUnitIds[0] || null;
                if (this.originalUser) {
                    // Send only changed values so existing credentials and legacy relationships keep their BSON representation.
                    for (const key of Object.keys(payload)) {
                        const original = this.originalUser[key] ?? (Array.isArray(payload[key]) ? [] : ['archiveResponsibility', 'departmentId', 'archiveCluster', 'designationEffectiveDate', 'designationExpirationDate'].includes(key) ? null : '');
                        if (JSON.stringify(payload[key]) === JSON.stringify(original)) delete payload[key];
                    }
                }
                if (_id) response = await axios.patch(`${endpoint}/${encodeURIComponent(_id)}`, payload);
                else {
                    this.creationRequestKey ||= creationRequestId();
                    if (!this.creationOutcomeUnknown) this.creationRequestPayload = payload;
                    response = await axios.post(endpoint, this.creationRequestPayload, { headers: { 'Idempotency-Key': this.creationRequestKey } });
                }
                } catch (error) {
                    const definiteFailure = ['INVITATION_DELIVERY_FAILED', 'USER_CREATION_FAILED'].includes(error.response?.data?.code);
                    this.creationOutcomeUnknown = !userId && (this.creationOutcomeUnknown || !error.response || (error.response.status >= 500 && !definiteFailure));
                    this.reviewingUser = false;
                    this.formError = this.creationOutcomeUnknown ? 'Account creation could not be confirmed. Choose Check creation result to retry the same request before starting another account.' : message(error, 'The user could not be saved.');
                    this.fieldErrors = error.response?.data?.errors || {};
                    this.$nextTick(() => this.$refs.userEditor.querySelector('[role="alert"]')?.focus());
                    return;
                }
                this.creationOutcomeUnknown = false;
                this.$refs.userEditor.close();
                this.showSuccessPopup(userId ? 'User updated.' : response.data.message, 'success');
                try { if (await this.load(userId ? this.page : 1, { refreshOptions: true }) === false) this.error = 'The user was saved, but the list could not be refreshed. Please reload the page.'; }
                catch (error) { this.error = 'The user was saved, but the list could not be refreshed. Please reload the page.'; }
            } finally { this.saving = false; }
        },
        toggleUserMenu(row, trigger) {
            if (this.menuTarget?._id === row._id && this.$refs.userMenu.matches(':popover-open')) { this.closeUserMenu(); return; }
            this.$refs.userMenu.hidePopover(); this.menuTarget = row; this.menuTrigger = trigger;
            const rect = trigger.getBoundingClientRect();
            this.$refs.userMenu.style.left = `${Math.max(8, Math.min(rect.right - 210, innerWidth - 218))}px`;
            this.$refs.userMenu.style.top = `${Math.max(8, Math.min(rect.bottom + 4, innerHeight - 210))}px`;
            this.$refs.userMenu.showPopover();
            this.$nextTick(() => this.$refs.userMenu.querySelector('button')?.focus());
        },
        closeUserMenu() { this.$refs.userMenu?.hidePopover(); this.menuTarget = null; this.menuTrigger?.focus(); },
        menuKey(event) {
            const items = [...this.$refs.userMenu.querySelectorAll('button')].filter(button => !button.disabled && button.getClientRects().length);
            if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                event.preventDefault(); const current = items.indexOf(document.activeElement);
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : (current + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items[next]?.focus();
            }
        },
        designationForm:null, designationSaving:false, designationError:'', designationNotice:'',
        designationUnitOptions() { return (this.options.departments || []).filter(u=>u.active && u.verified).map(u=>({id:u._id,name:u.name,detail:u.code})); },
        designationClusterOptions() { return this.options.clusters || []; },
        designationIssuerOptions() {
            return [...(this.options.university?.key ? [{id:'university:'+this.options.university.key,name:this.options.university.name}] : []),
                ...(this.options.campuses || []).map(c=>({id:'campus:'+c._id,name:c.name})),
                ...(this.options.colleges || []).map(c=>({id:'college:'+c._id,name:c.name})),
                ...(this.options.departments || []).filter(u=>u.active && ['office','college_office','system_office'].includes(u.unitType)).map(u=>({id:'unit:'+u._id,name:u.name}))];
        },
        openDesignation() { this.designationForm={clusterId:'',unitIds:[],crossClusterIds:[],crossClusterReference:'',issuer:'',referenceNumber:'',title:'',documentId:'',revisionId:'',effectiveDate:'',expirationDate:''};this.designationError='';this.designationNotice=''; },
        async recordDesignation() {
            if(this.designationSaving || !this.details || !this.designationForm) return;
            this.designationSaving=true;this.designationError='';this.designationNotice='';
            const personId=this.details._id || this.details.id, form=JSON.parse(JSON.stringify(this.designationForm)), [issuerLevel,issuerId]=form.issuer.split(':');
            const payload={...form,personId,responsibility:Number(this.details.roleId)===1?'atl':'auditor',issuerLevel,issuerId,
                authorizedScopes:form.unitIds.map(id=>({level:'unit',organizationId:id})),expirationDate:form.expirationDate || null};
            delete payload.unitIds;delete payload.issuer;
            try {
                try { await axios.post('/api/v1/designation-references',payload); }
                catch(error) { this.designationError=message(error,'Designation metadata could not be recorded.');return; }
                this.designationForm=null;this.designationNotice='Designation metadata recorded as unverified. No authority or assignment was granted.';
                this.showSuccessPopup(this.designationNotice);
                try { const {data}=await axios.get(`${endpoint}/${encodeURIComponent(personId)}`); if(this.details && (this.details._id || this.details.id)===personId) this.details=data.data; }
                catch(error) { this.designationNotice='Designation metadata was recorded, but account details could not be refreshed. Reopen the details to review it.'; }
            } finally { this.designationSaving=false; }
        },
        async viewUser(row) {
            this.closeUserMenu(); const number = ++this.detailRequest;
            this.details = null; this.detailError = ''; this.detailLoading = true; this.designationForm=null;this.designationError='';this.designationNotice='';
            this.$refs.userDetails.showModal();
            try { const { data } = await axios.get(`${endpoint}/${encodeURIComponent(row._id)}`); if (number === this.detailRequest) this.details = data.data; }
            catch (error) { if (number === this.detailRequest) this.detailError = message(error, 'User details could not be loaded.'); }
            finally { if (number === this.detailRequest) this.detailLoading = false; }
        },
        requestUserAction(action, row) {
            this.closeUserMenu(); this.action = action; this.actionTarget = row; this.actionError = '';
            this.$refs.userAction.showModal();
        },
        async confirmUserAction() {
            if (this.saving || !this.actionTarget) return;
            this.saving = true; this.actionError = '';
            try {
                const url = `${endpoint}/${encodeURIComponent(this.actionTarget._id)}`;
                let result;
                if (this.action === 'deactivate') result = await axios.delete(url);
                else result = await axios.post(`${url}/${this.action === 'reset' ? 'reset-password' : 'reactivate'}`);
                this.$refs.userAction.close(); this.showSuccessPopup(this.action === 'reset' ? (result.data?.message || 'Account link sent.') : 'Account status updated.');
                await this.load(this.page, { refreshOptions: true });
            } catch (error) { this.actionError = message(error, 'This action could not be completed.'); }
            finally { this.saving = false; }
        },
        userDate(value) { return portalDate(value, {precise:true}); },
    };
}
