window.organizationRegistry = function () {
    return {
        data: {campuses: [], colleges: [], units: []}, users: [], selectedUser: '', selectedScopes: [], message: '', busy: false,
        form: {level: 'campus', name: '', code: '', parentId: '', parentLevel: 'college', kind: ''},
        search: '', statusFilter: '', parentSearch: '', parentResults: [], parentLoading: false, parentOpen: false, parentIndex: 0, parentRequest: 0, selectedDetail: null,
        ref(value) { return value && typeof value === 'object' ? (value.$oid || value.oid || String(value)) : String(value || ''); },
        key(row) { return this.ref(row._id || row.id); },
        async api(path, method = 'GET', body) {
            const url = new URL('/api/v1/' + path, location.origin);
            const tab = new URLSearchParams(location.search).get('_tab');
            if (tab) url.searchParams.set('_tab', tab);
            const response = await fetch(url, {method, credentials: 'same-origin', headers: {
                'Accept': 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            }, ...(body ? {body: JSON.stringify(body)} : {})});
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'The request could not be completed.');
            return data;
        },
        async load() {
            try {
                const [data, users] = await Promise.all([this.api('organizations'), this.api('users?roleId=1&perPage=100')]);
                this.data = data; this.users = users.data;
                for (let page = 2; page <= (users.meta?.lastPage || 1); page++) {
                    const next = await this.api('users?roleId=1&perPage=100&page=' + page);
                    this.users.push(...next.data);
                }
            } catch (error) { this.message = error.message; }
        },
        parentLevel() { return this.form.level === 'college' || this.form.parentLevel === 'campus' ? 'campus' : 'college'; },
        resetParent() { this.form.parentId = ''; this.parentSearch = ''; this.parentResults = []; this.parentRequest++; },
        async searchParents() {
            const request = ++this.parentRequest;
            this.parentLoading = true; this.parentOpen = true;
            try {
                const result = await this.api('organizations/search?level=' + this.parentLevel() + '&search=' + encodeURIComponent(this.parentSearch));
                if (request === this.parentRequest) { this.parentResults = result.data; this.parentIndex = 0; }
            } catch (error) { if (request === this.parentRequest) { this.parentResults = []; this.message = error.message; } }
            finally { if (request === this.parentRequest) this.parentLoading = false; }
        },
        chooseParent(row) { if (!row) return; this.form.parentId = row.id; this.parentSearch = row.name; this.parentOpen = false; },
        rows() {
            return [['campus', this.data.campuses, 'campusName'], ['college', this.data.colleges, 'collegeName'], ['unit', this.data.units, 'departmentName']]
                .flatMap(([level, rows, field]) => rows.map(row => ({...row, level, label: row[field],
                    parentLabel: level === 'campus' ? this.data.university?.name : level === 'college'
                        ? this.data.campuses.find(parent => this.key(parent) === this.ref(row.campusId))?.campusName || row.campusName
                        : this.data.colleges.find(parent => this.key(parent) === this.ref(row.collegeId))?.collegeName || row.collegeName || this.data.campuses.find(parent => this.key(parent) === this.ref(row.campusId))?.campusName || row.campusName,
                })));
        },
        filteredRows() {
            const search = this.search.trim().toLocaleLowerCase();
            return this.rows().filter(row => (!search || `${row.label || ''} ${row.parentLabel || ''}`.toLocaleLowerCase().includes(search))
                && (!this.statusFilter || (this.statusFilter === 'active') === !!row.isActive));
        },
        async action(work) {
            this.busy = true; this.message = '';
            try { await work(); this.message = 'Saved.'; await this.load(); }
            catch (error) { this.message = error.message; }
            finally { this.busy = false; }
        },
        async create() {
            await this.action(async () => {
                if (this.form.level !== 'campus' && !this.form.parentId) throw new Error('Choose a registered parent organization.');
                const payload = {...this.form};
                if (!payload.parentId) delete payload.parentId;
                if (!payload.kind) delete payload.kind;
                await this.api('organizations', 'POST', payload);
                this.form.name = ''; this.form.code = ''; this.resetParent();
            });
        },
        async update(row, fields) {
            if (fields.isActive === false || fields.pilotEnabled === false) {
                try {
                    const {data} = await this.api('organizations/' + row.level + '/' + this.key(row) + '/impact');
                    const message = `${data.affectedAccounts} accounts and ${data.dependentOrganizations} active child organizations may be affected.`;
                    if (data.affectedAccounts || data.dependentOrganizations) { this.message = message + ' Resolve dependencies before disabling.'; return; }
                    if (!window.confirm(message + ' Continue?')) return;
                } catch (error) { this.message = error.message; return; }
            }
            await this.action(() => this.api('organizations/' + row.level + '/' + this.key(row), 'PATCH', fields));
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
