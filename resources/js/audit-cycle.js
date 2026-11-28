window.__complitrackAuditCycleVite = true;

function storageKey() {
    const userId = document.body?.dataset?.userId || 'anon';
    const roleId = document.body?.dataset?.portalRole || 'role';
    const scope = document.body?.dataset?.cycleScope || 'default';
    return `complitrack.auditCycle.${scope}.${roleId}.${userId}`;
}

function readStoredCycle() {
    try {
        return localStorage.getItem(storageKey()) || sessionStorage.getItem(storageKey()) || '';
    } catch {
        return '';
    }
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
        // Storage may be unavailable in restricted contexts.
    }
}

function createAuditCycleContext() {
    return {
        ready: false,
        loading: false,
        dashboardLoading: false,
        error: '',
        empty: false,
        availableAuditCycles: [],
        allowAll: false,
        defaultId: '',
        selectedAuditCycleId: '',
        get cycles() {
            return this.availableAuditCycles;
        },
        set cycles(list) {
            this.availableAuditCycles = Array.isArray(list) ? list : [];
        },
        get selectedId() {
            return this.selectedAuditCycleId;
        },
        set selectedId(value) {
            this.selectedAuditCycleId = value;
        },
        get selectedAuditCycle() {
            return this.availableAuditCycles.find(cycle => cycle.id === this.selectedAuditCycleId) || null;
        },
        get selected() {
            return this.selectedAuditCycle;
        },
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
        },
        select(id) {
            this.setSelectedAuditCycle(id);
        },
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
            } catch {
                this.error = 'Unable to load audit cycle information. Please try again.';
                this.ready = false;
            } finally {
                this.loading = false;
            }
        },
    };
}

function ensureStore() {
    const alpine = window.Alpine;
    if (!alpine) return null;
    let store = alpine.store('auditCycleContext');
    if (!store) {
        alpine.store('auditCycleContext', createAuditCycleContext());
        store = alpine.store('auditCycleContext');
    }
    return store;
}

document.addEventListener('alpine:init', () => {
    const store = ensureStore();
    if (document.querySelector('.audit-cycle-selector') && store && !store.ready && !store.loading) {
        store.fetchAuditCycles();
    }
    window.Alpine.data('auditeeCycleDashboard', () => ({
        loading: true,
        error: '',
        html: '',
        init() {
            watchAuditCycle(this, () => this.load());
        },
        destroy() {
            this.controller?.abort();
        },
        async load() {
            const number = this.requestNumber = (this.requestNumber || 0) + 1;
            this.controller?.abort();
            this.controller = new AbortController();
            this.loading = true;
            this.error = '';
            try {
                const response = await window.axios.get('/api/v1/auditee/dashboard', {
                    params: cycleParams(),
                    signal: this.controller.signal,
                });
                if (number !== this.requestNumber) return;
                this.html = response.data.html || '';
                cycleLoaded(response.data.auditRecordCount);
                this.$nextTick(() => window.renderIcons?.());
            } catch (error) {
                if (number === this.requestNumber && error.code !== 'ERR_CANCELED') {
                    this.error = 'Unable to load audit cycle information. Please try again.';
                }
            } finally {
                if (number === this.requestNumber) {
                    this.loading = false;
                }
            }
        },
    }));
});

export function cycleParams() {
    const id = window.Alpine?.store('auditCycleContext')?.selectedAuditCycleId;
    return id ? { auditCycleId: id } : {};
}

export function cycleLoaded(recordCount) {
    const store = window.Alpine?.store('auditCycleContext');
    if (!store) return;
    store.dashboardLoading = false;
    store.empty = (Number(recordCount) || 0) === 0;
}

export function watchAuditCycle(component, load) {
    const store = ensureStore();
    if (!store) {
        Promise.resolve(load());
        return;
    }
    if (!store.ready && !store.loading && !store.error) {
        store.fetchAuditCycles();
    }
    const run = () => {
        store.dashboardLoading = true;
        store.empty = false;
        Promise.resolve(load()).finally(() => {
            store.dashboardLoading = false;
        });
    };
    if (store.ready && !store.error) {
        run();
    }
    component.$watch('$store.auditCycleContext.ready && $store.auditCycleContext.selectedAuditCycleId', id => {
        if (id && !store.error) run();
    });
}

export const fetchDashboardData = watchAuditCycle;
