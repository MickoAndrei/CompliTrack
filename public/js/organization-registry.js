window.organizationRegistry = function ({readOnly = false} = {}) {
    return {
        readOnly, data: {campuses: [], colleges: [], units: [], clusters: []}, users: [], selectedUser: '', selectedScopes: [], message: '', busy: false,
        loading: true, loadError: '', error: '', page: 1, perPage: 5, sortBy: 'label', sortDirection: 'asc', levelFilter: '', campusFilter: '', clusterFilter: '', editName: '', editDescription: '', editSource: '',
        membership: {clusterId:'', sourceReference:'', effectiveDate:'', expirationDate:'', justification:''}, membershipOriginal:'', membershipImpact:null, membershipReviewFor:'',
        form: {level: 'campus', name: '', code: '', campusType: '', parentId: '', parentLevel: 'college', kind: ''}, editCampusType: '',
        menuTarget: null, menuTrigger: null,
        search: '', statusFilter: '', parentSearch: '', parentResults: [], parentLoading: false, parentOpen: false, parentIndex: 0, parentRequest: 0, selectedDetail: null,
        ref(value) { return value && typeof value === 'object' ? (value.$oid || value.oid || String(value)) : String(value || ''); },
        key(row) { return this.ref(row._id || row.id); },
        init() {
            if (new URLSearchParams(location.search).get('level') === 'cluster') this.levelFilter = 'cluster';
            ['search', 'statusFilter', 'levelFilter', 'campusFilter', 'clusterFilter', 'perPage'].forEach(field => this.$watch(field, () => { this.page = 1; }));
            const toolbar = this.$el?.querySelector('.or-toolbar');
            if (toolbar && typeof ResizeObserver !== 'undefined') {
                this.toolbarObserver = new ResizeObserver(() => this.$el.style.setProperty('--or-toolbar-height', `${toolbar.getBoundingClientRect().height}px`));
                this.toolbarObserver.observe(toolbar);
            }
        },
        destroy() { this.toolbarObserver?.disconnect(); },
        levelName(level) { return ({cluster: 'IQA Cluster', campus: 'Campus', college: 'College / administrative office', unit: 'Department / Office unit'})[level] || level; },
        typeName(row) { const type = row.campusType || row.unitType || row.organizationType || ''; return ({main: 'Main Campus', major: 'Major Campus', satellite: 'Satellite Campus', administrative_office: 'Administrator Office', department_office: 'Department Office'})[type] || type.replaceAll('_', ' '); },
        statusLabel(row) { return !row.isActive ? 'Inactive' : this.data.governanceEnforced && row.level === 'college' && row.pilotEnabled === false ? 'Scope disabled' : 'Active'; },
        summary() { const rows = this.filteredRows(); return {total: rows.length, active: rows.filter(row => row.isActive).length, inactive: rows.filter(row => !row.isActive).length}; },
        pageCount() { return Math.max(1, Math.ceil(this.filteredRows().length / Number(this.perPage))); },
        pageRows() { const page = Math.min(this.page, this.pageCount()); return this.filteredRows().slice((page - 1) * Number(this.perPage), page * Number(this.perPage)); },
        sort(field) { this.sortDirection = this.sortBy === field && this.sortDirection === 'asc' ? 'desc' : 'asc'; this.sortBy = field; this.page = 1; },
        sortState(field) { return this.sortBy !== field ? 'none' : this.sortDirection === 'asc' ? 'ascending' : 'descending'; },
        resetFilters() { this.search = ''; this.statusFilter = ''; this.levelFilter = ''; this.campusFilter = ''; this.clusterFilter = ''; this.page = 1; },
        toggleMenu(row, trigger) {
            const menu = this.$refs.organizationMenu;
            if (this.menuTarget && this.menuTarget.level === row.level && this.key(this.menuTarget) === this.key(row)) { this.closeMenu(); return; }
            this.menuTarget = row; this.menuTrigger = trigger;
            this.$nextTick(() => {
                if (!this.menuTarget || this.menuTarget.level !== row.level || this.key(this.menuTarget) !== this.key(row)) return;
                if (!menu.matches(':popover-open')) menu.showPopover();
                const anchor = trigger.getBoundingClientRect();
                const bounds = menu.getBoundingClientRect();
                menu.style.left = `${Math.max(8, Math.min(anchor.right - bounds.width, window.innerWidth - bounds.width - 8))}px`;
                const below = anchor.bottom + 4;
                menu.style.top = `${Math.max(8, below + bounds.height <= window.innerHeight - 8 ? below : anchor.top - bounds.height - 4)}px`;
                menu.querySelector('button:not([disabled])')?.focus();
            });
        },
        closeMenu(restoreFocus = true) {
            const trigger = this.menuTrigger;
            this.menuTarget = null; this.menuTrigger = null;
            if (this.$refs.organizationMenu?.matches(':popover-open')) this.$refs.organizationMenu.hidePopover();
            if (restoreFocus && trigger?.isConnected) trigger.focus();
        },
        menuKey(event) {
            if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); this.closeMenu(); return; }
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            const items = [...this.$refs.organizationMenu.querySelectorAll('button')].filter(button => !button.disabled && button.getClientRects().length);
            if (!items.length) return;
            event.preventDefault();
            const current = items.indexOf(document.activeElement);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : (current + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
            items[next].focus();
        },
        menuAction(action) {
            const row = this.menuTarget;
            if (!row || this.busy) return;
            this.closeMenu(action !== 'details' && action !== 'edit');
            if (action === 'details') this.openDetails(row);
            else if (action === 'edit') this.openEdit(row);
            else if (action === 'status') this.update(row, {isActive: !row.isActive});
            else if (action === 'scope') this.update(row, {pilotEnabled: !row.pilotEnabled});
        },
        openCreate() {
            this.error = '';
            this.selectedDetail = null;
            const level = this.levelFilter || 'unit';
            this.form = {level, name: '', code: '', sourceReference: '', campusType: '', parentId: '', parentLevel: 'college',
                kind: level === 'college' ? 'administrative_office' : level === 'unit' ? 'academic_department' : ''};
            this.resetParent();
            this.resetMembership();
            this.$refs.organizationEditor.showModal();
        },
        openDetails(row) { this.selectedDetail = row; this.error = ''; this.$refs.organizationDetails.showModal(); },
        openEdit(row) { this.selectedDetail = row; this.editName = row.label; this.editCampusType = row.campusType || ''; this.error = ''; this.editDescription=row.description || ''; this.editSource=row.sourceReference || ''; this.resetMembership(row.iqaCluster?.recorded); this.$refs.organizationRename.showModal(); },
        async saveName() {
            const fields={name:this.editName};
            if (this.selectedDetail.level === 'campus' && this.editCampusType && this.editCampusType !== (this.selectedDetail.campusType || '')) fields.campusType = this.editCampusType;
            if (this.selectedDetail.level==='cluster') Object.assign(fields,{description:this.editDescription,...(this.data.governanceEnforced ? {sourceReference:this.editSource} : {})});
            if (this.membershipChanged && this.selectedDetail.level==='campus') {
                Object.assign(fields,this.data.governanceEnforced ? this.membership : {},{clusterId:this.membership.clusterId || null});
                if (this.membershipReviewFor===this.membershipSignature()) fields.membershipReviewToken=this.membershipImpact?.reviewToken;
            }
            await this.update(this.selectedDetail, fields, () => this.$refs.organizationRename.close());
        },
        membershipSignature() { return JSON.stringify(['clusterId','sourceReference','effectiveDate','expirationDate'].map(key=>(this.membership[key] || '').trim())); },
        get membershipChanged() { return this.membershipSignature()!==this.membershipOriginal; },
        get membershipNeedsConfirmation() { return this.data.governanceEnforced && this.membershipChanged && !!this.membershipImpact && this.membershipReviewFor===this.membershipSignature(); },
        resetMembership(saved=null) { this.membership={clusterId:saved?.clusterId || '',sourceReference:saved?.sourceReference || '',effectiveDate:saved?.effectiveDate || '',expirationDate:saved?.expirationDate || '',justification:''}; this.membershipOriginal=this.membershipSignature(); this.membershipImpact=null; this.membershipReviewFor=''; },
        changeMembership(id) {
            const saved=this.selectedDetail?.iqaCluster?.recorded;
            this.membership={clusterId:id || '',sourceReference:'',effectiveDate:'',expirationDate:'',justification:''};
            if ((id || '')===(saved?.clusterId || '')) Object.assign(this.membership,{sourceReference:saved?.sourceReference || '',effectiveDate:saved?.effectiveDate || '',expirationDate:saved?.expirationDate || ''});
            this.membershipImpact=null; this.membershipReviewFor='';
        },
        get clusterOptions() { return (this.data.clusters || []).filter(c=>c.isActive).map(c=>({id:this.key(c),name:c.name,detail:c.code})); },
        async api(path, method = 'GET', body) {
            const url = new URL('/api/v1/' + path, location.origin);
            const tab = new URLSearchParams(location.search).get('_tab');
            if (tab) url.searchParams.set('_tab', tab);
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 10000);
            try {
            const response = await fetch(url, {method, credentials: 'same-origin', signal: controller.signal, headers: {
                'Accept': 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            }, ...(body ? {body: JSON.stringify(body)} : {})});
            const data = await response.json();
            if (!response.ok) { const error=new Error(data.message || 'The request could not be completed.'); error.membershipImpact=data.membershipImpact; throw error; }
            return data;
            } finally { window.clearTimeout(timeout); }
        },
        async load({afterSave = false} = {}) {
            if (this.loadingRequest) return false;
            this.loadingRequest = true; this.loading = true; this.loadError = '';
            try {
                const [data, users] = await Promise.all([
                    this.api('organizations'),
                    this.readOnly ? Promise.resolve(null) : this.api('users?roleId=1&perPage=100'),
                ]);
                const accounts = [];
                if (users) {
                    accounts.push(...users.data);
                    for (let page = 2; page <= (users.meta?.lastPage || 1); page++) {
                        const next = await this.api('users?roleId=1&perPage=100&page=' + page);
                        accounts.push(...next.data);
                    }
                }
                this.data = data; this.users = accounts.filter(account => account.archiveResponsibility !== 'cluster_administrator');
                if (this.selectedUser && !this.users.some(account => this.key(account) === this.selectedUser)) {
                    this.selectedUser = '';
                    this.selectUser();
                }
                this.page = Math.min(this.page, this.pageCount());
                return true;
            } catch (error) { this.loadError = (afterSave ? 'The change was saved, but the registry could not be refreshed. ' : '') + (error.message || 'The registry could not be loaded.'); return false; }
            finally { this.loading = false; this.loadingRequest = false; }
        },
        parentLevel() { return this.form.level === 'college' ? 'campus' : this.form.parentLevel; },
        resetParent() { this.form.parentId = ''; this.parentSearch = ''; this.parentResults = []; this.parentRequest++; this.parentLoading = false; this.parentOpen = false; },
        syncParentPanel(open) {
            this.$nextTick(() => {
                const panel = this.$refs.parentResults;
                if (!panel) return;
                if (open && this.parentOpen && !this.parentLoading) {
                    if (!panel.matches(':popover-open')) panel.showPopover();
                    this.positionParentResults();
                } else if (panel.matches(':popover-open')) panel.hidePopover();
            });
        },
        positionParentResults() {
            const panel = this.$refs?.parentResults;
            const control = panel?.parentElement;
            if (!panel || !control || !this.parentOpen || !panel.matches(':popover-open')) return;
            const bounds = control.getBoundingClientRect();
            const below = window.innerHeight - bounds.bottom - 8;
            const above = bounds.top - 8;
            const desired = Math.min(panel.scrollHeight, 180, window.innerHeight * 0.35);
            const opensAbove = below < desired && above > below;
            const height = Math.max(44, Math.min(desired, opensAbove ? above : below));
            const width = Math.min(bounds.width, window.innerWidth - 16);
            panel.style.maxHeight = `${height}px`;
            panel.style.width = `${width}px`;
            panel.style.left = `${Math.max(8, Math.min(bounds.left, window.innerWidth - width - 8))}px`;
            panel.style.top = `${opensAbove ? Math.max(8, bounds.top - height - 6) : bounds.bottom + 6}px`;
        },
        async searchParents() {
            const request = ++this.parentRequest;
            this.parentLoading = true; this.parentOpen = true;
            try {
                const campusMode = this.parentLevel() === 'campus' ? '&campusMode=' + (this.form.level === 'college' ? 'college_parent' : 'satellite') : '';
                const result = await this.api('organizations/search?level=' + this.parentLevel() + campusMode + '&search=' + encodeURIComponent(this.parentSearch));
                if (request === this.parentRequest) { this.parentResults = result.data; this.parentIndex = 0; }
            } catch (error) { if (request === this.parentRequest) { this.parentResults = []; this.message = error.message; } }
            finally { if (request === this.parentRequest) this.parentLoading = false; }
        },
        chooseParent(row) { if (!row) return; this.form.parentId = row.id; this.parentSearch = row.name; this.parentOpen = false; },
        rows() {
            return [['cluster', this.data.clusters, 'name'], ['campus', this.data.campuses, 'campusName'], ['college', this.data.colleges, 'collegeName'], ['unit', this.data.units, 'departmentName']]
                .flatMap(([level, rows, field]) => (rows || []).map(row => ({...row, level, label: row[field],
                    code: row.code || row.campusKey || row.collegeCode || row.departmentCode || '',
                    campusKey: level === 'campus' ? this.key(row) : this.ref(row.campusId),
                    clusterKey: level === 'campus' ? row.iqaCluster?.recorded?.clusterId || '' : '',
                    clusterLabel: level !== 'campus' ? '\u2014' : row.iqaCluster?.recorded ? ((row.iqaCluster.recorded.clusterName || 'Unassigned') + (this.data.governanceEnforced ? ' (' + row.iqaCluster.recorded.verificationStatus + ')' : '')) : row.iqaCluster?.legacyLabel ? 'Unresolved legacy: '+row.iqaCluster.legacyLabel : 'Not recorded',
                    campusLabel: level === 'campus' || level === 'cluster' ? '\u2014' : row.unitType === 'system_office' ? 'System office / no campus' : this.data.campuses.find(parent => this.key(parent) === this.ref(row.campusId))?.campusName || row.campusName || 'Not recorded',
                    parentLabel: level === 'cluster' || row.unitType === 'system_office' ? this.data.university?.name : level === 'campus' ? this.data.university?.name : level === 'college'
                        ? this.data.campuses.find(parent => this.key(parent) === this.ref(row.campusId))?.campusName || row.campusName
                        : this.data.colleges.find(parent => this.key(parent) === this.ref(row.collegeId))?.collegeName || row.collegeName || this.data.campuses.find(parent => this.key(parent) === this.ref(row.campusId))?.campusName || row.campusName,
                })));
        },
        filteredRows() {
            const search = this.search.trim().toLocaleLowerCase();
            return this.rows().filter(row => (!search || `${row.code} ${row.label || ''} ${row.parentLabel || ''} ${row.campusLabel} ${row.clusterLabel}`.toLocaleLowerCase().includes(search))
                && (!this.levelFilter || row.level === this.levelFilter) && (!this.campusFilter || row.campusKey === this.campusFilter)
                && (!this.clusterFilter || (row.level === 'campus' && (this.clusterFilter === 'unresolved' ? !row.clusterKey : row.clusterKey === this.clusterFilter)))
                && (!this.statusFilter || (this.statusFilter === 'active') === !!row.isActive))
                .sort((a, b) => String(a[this.sortBy] || '').localeCompare(String(b[this.sortBy] || ''), undefined, {numeric: true}) * (this.sortDirection === 'asc' ? 1 : -1)
                    || (a.level + this.key(a)).localeCompare(b.level + this.key(b)));
        },
        async action(work, onSaved) {
            if (this.busy) return false;
            let focusMembershipReview = false;
            this.busy = true; this.message = ''; this.error = '';
            try {
                try { await work(); }
                catch (error) {
                    if (error.membershipImpact) {
                        this.membershipImpact=error.membershipImpact; this.membershipReviewFor=this.membershipSignature();
                        focusMembershipReview = true;
                    } else this.error = error.message || 'The change could not be saved.';
                    return false;
                }
                // The write succeeded. A later refresh must not invite another submission.
                try {
                    onSaved?.(); window.notify?.('Saved.', 'success');
                    await this.load({afterSave: true});
                } catch (error) { this.loadError = 'The change was saved, but the registry could not be refreshed. Please reload the page.'; }
                return true;
            } finally {
                this.busy = false;
                if (focusMembershipReview) this.$nextTick?.(()=>requestAnimationFrame(()=>this.$refs.membershipJustification?.focus()));
            }
        },
        async create() {
            await this.action(async () => {
                if (['college', 'unit'].includes(this.form.level) && !this.form.parentId) throw new Error('Choose a registered parent organization.');
                const payload = {...this.form};
                if (payload.level !== 'campus') delete payload.campusType;
                if (payload.level !== 'cluster' || !this.data.governanceEnforced) delete payload.sourceReference;
                if (this.membershipChanged && payload.level==='campus') Object.assign(payload,this.data.governanceEnforced ? this.membership : {},{clusterId:this.membership.clusterId || null});
                if (!payload.parentId) delete payload.parentId;
                if (!payload.kind) delete payload.kind;
                await this.api('organizations', 'POST', payload);
            }, () => {
                this.$refs.organizationEditor.close();
                this.form.name = ''; this.form.code = ''; this.resetParent(); this.resetMembership();
            });
        },
        async update(row, fields, onSaved) {
            if (fields.isActive === false || fields.pilotEnabled === false) {
                try {
                    const {data} = await this.api('organizations/' + row.level + '/' + this.key(row) + '/impact');
                    const message = `${data.affectedAccounts} accounts and ${data.dependentOrganizations} active child organizations may be affected.`;
                    if (data.affectedAccounts || data.dependentOrganizations) { this.message = message + ' Resolve dependencies before archiving.'; return false; }
                    if (!window.confirm(message + ' Continue?')) return false;
                } catch (error) { this.error = error.message; return false; }
            }
            return this.action(() => this.api('organizations/' + row.level + '/' + this.key(row), 'PATCH', fields), onSaved);
        },
        selectUser() {
            const user = this.users.find(user => this.key(user) === this.selectedUser);
            this.selectedScopes = (user?.administrativeScopes || []).map(scope => scope.level + ':' + scope.organizationId);
        },
        async saveScopes() {
            const administrativeScopes = this.selectedScopes.map(value => {
                const [level, organizationId] = value.split(':'); return {level, organizationId};
            });
            await this.action(async () => {
                await this.api('users/' + this.selectedUser + '/organizational-scopes', 'PATCH', {administrativeScopes});
            });
        },
    };
};
