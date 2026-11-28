(() => {
    function storageKey() {
        const userId = document.body?.dataset?.userId || 'anon';
        const roleId = document.body?.dataset?.portalRole || 'role';
        const scope = document.body?.dataset?.cycleScope || 'default';
        return `complitrack.auditCycle.${scope}.${roleId}.${userId}`;
    }

    function readStoredCycle() {
        try { return localStorage.getItem(storageKey()) || sessionStorage.getItem(storageKey()) || ''; } catch { return ''; }
    }

    function writeStoredCycle(value) {
        try {
            if (value) {
                localStorage.setItem(storageKey(), value);
                sessionStorage.setItem(storageKey(), value);
            } else {
                localStorage.removeItem(storageKey());
                sessionStorage.removeItem(storageKey());
            }
        } catch {
            // Ignore storage failures in restricted contexts.
        }
    }

    function reloadFallbackDashboards() {
        const store = window.Alpine?.store('auditCycleContext');
        if (!store || !store.ready) return;
        store.dashboardLoading = true;
        store.empty = false;
        const selectors = [
            '[x-data="superAdminDashboard"]',
            '[x-data="atlWorkspace"]',
            '[x-data="auditorOverview"]',
            '[x-data="auditorOverview()"]',
            '[x-data="auditeeCycleDashboard"]',
        ];
        const tasks = [];
        document.querySelectorAll(selectors.join(',')).forEach(el => {
            const data = window.Alpine?.$data?.(el);
            if (data && typeof data.load === 'function') {
                tasks.push(Promise.resolve(data.load()));
            }
        });
        Promise.allSettled(tasks).finally(() => {
            store.dashboardLoading = false;
        });
    }

    function installFallbackAxiosInterceptors() {
        if (!window.axios || window.__complitrackCycleInterceptorInstalled) return;
        window.__complitrackCycleInterceptorInstalled = true;
        const dashboardUrls = ['/api/v1/system/dashboard', '/api/v1/admin/workspace', '/api/v1/auditor/metrics', '/api/v1/auditee/dashboard'];
        window.axios.interceptors.request.use(config => {
            const rawUrl = String(config.url || '');
            const matches = dashboardUrls.some(path => rawUrl.includes(path)) && !rawUrl.includes('/health');
            const selectedId = window.Alpine?.store('auditCycleContext')?.selectedAuditCycleId;
            if (matches && selectedId) {
                config.params = { ...(config.params || {}), auditCycleId: config.params?.auditCycleId || selectedId };
            }
            return config;
        });
        window.axios.interceptors.response.use(response => {
            const rawUrl = String(response.config?.url || '');
            if (dashboardUrls.some(path => rawUrl.includes(path)) && !rawUrl.includes('/health')) {
                const payload = response.data?.data ?? response.data;
                if (payload && typeof payload.auditRecordCount !== 'undefined') {
                    const store = window.Alpine?.store('auditCycleContext');
                    if (store) {
                        store.dashboardLoading = false;
                        store.empty = Number(payload.auditRecordCount || 0) === 0;
                    }
                }
            }
            return response;
        });
    }

    document.addEventListener('alpine:init', () => {
        if (window.__complitrackAuditCycleVite || !window.Alpine || window.Alpine.store('auditCycleContext')) return;

        installFallbackAxiosInterceptors();

        window.Alpine.store('auditCycleContext', {
            ready: false,
            loading: false,
            dashboardLoading: false,
            error: '',
            empty: false,
            availableAuditCycles: [],
            allowAll: false,
            defaultId: '',
            selectedAuditCycleId: '',
            get cycles() { return this.availableAuditCycles; },
            get selectedId() { return this.selectedAuditCycleId; },
            get selectedAuditCycle() {
                return this.availableAuditCycles.find(cycle => cycle.id === this.selectedAuditCycleId) || null;
            },
            get selected() { return this.selectedAuditCycle; },
            isValidId(id) {
                if (!id) return false;
                if (id === 'all') return this.allowAll;
                if (id === 'none') return !this.allowAll && this.availableAuditCycles.length === 0;
                return this.availableAuditCycles.some(cycle => cycle.id === id);
            },
            setSelectedAuditCycle(id) {
                if (!this.isValidId(id) || id === this.selectedAuditCycleId) return;
                this.selectedAuditCycleId = id;
                this.empty = false;
                writeStoredCycle(id);
                reloadFallbackDashboards();
            },
            select(id) { this.setSelectedAuditCycle(id); },
            async fetchAuditCycles() {
                if (this.loading) return;
                this.loading = true;
                this.error = '';
                try {
                    const url = window.tabUrl ? window.tabUrl('/api/v1/audit-cycles') : '/api/v1/audit-cycles';
                    const payload = window.axios
                        ? (await window.axios.get('/api/v1/audit-cycles')).data
                        : await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                            .then(response => { if (!response.ok) throw new Error('Request failed'); return response.json(); });
                    if (!Array.isArray(payload?.cycles)) throw new Error('Invalid cycle catalog');
                    this.availableAuditCycles = payload.cycles;
                    this.allowAll = Boolean(payload?.allowAll);
                    this.defaultId = String(payload?.defaultId || (this.allowAll ? 'all' : 'none'));
                    const stored = readStoredCycle();
                    this.selectedAuditCycleId = this.isValidId(stored) ? stored : this.defaultId;
                    writeStoredCycle(this.selectedAuditCycleId);
                    this.ready = true;
                    reloadFallbackDashboards();
                } catch {
                    this.error = 'Unable to load audit cycle information. Please try again.';
                    this.ready = false;
                } finally {
                    this.loading = false;
                }
            },
        });

        window.Alpine.data('auditeeCycleDashboard', () => ({
            loading: true,
            error: '',
            html: '',
            init() { this.load(); },
            destroy() { this.controller?.abort(); },
            async load() {
                const store = window.Alpine?.store('auditCycleContext');
                if (!store?.ready) return;
                const number = this.requestNumber = (this.requestNumber || 0) + 1;
                this.controller?.abort();
                this.controller = new AbortController();
                this.loading = true;
                this.error = '';
                try {
                    const response = await window.axios.get('/api/v1/auditee/dashboard', {
                        params: store.selectedAuditCycleId ? { auditCycleId: store.selectedAuditCycleId } : {},
                        signal: this.controller.signal,
                    });
                    if (number !== this.requestNumber) return;
                    this.html = response.data.html || '';
                    store.dashboardLoading = false;
                    store.empty = Number(response.data.auditRecordCount || 0) === 0;
                    this.$nextTick(() => window.renderIcons?.());
                } catch (error) {
                    if (number === this.requestNumber && error.code !== 'ERR_CANCELED') {
                        this.error = 'Unable to load audit cycle information. Please try again.';
                    }
                } finally {
                    if (number === this.requestNumber) this.loading = false;
                }
            },
        }));

        window.Alpine.store('auditCycleContext').fetchAuditCycles();
    });
})();
