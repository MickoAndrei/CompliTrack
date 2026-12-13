// Refresh the active page without replacing its existing content with placeholders.
const refreshable = new Set(['resourcePage', 'dashboardPage', 'auditorOverview',
    'atlWorkspace', 'correctiveActions', 'auditPlans', 'annualReport', 'superAdminDashboard', 'qmsArchives']);

export function installTelemetry(Alpine) {
    const register = Alpine.data.bind(Alpine);
    Alpine.data = (name, factory) => {
        if (!refreshable.has(name)) return register(name, factory);
        return register(name, (...args) => {
            const component = factory(...args);
            const load = component.load, init = component.init, destroy = component.destroy;
            component.telemetryLoaded = false;
            component.telemetryHasData = false;
            if (name !== 'qmsArchives') Object.defineProperty(component, 'initialLoading', { enumerable: true, configurable: true,
                get() { return this.loading && !this.telemetryLoaded; } });
            component.load = async function (...parameters) {
                try { return await load.apply(this, parameters); }
                finally { if (!this.loading) { this.telemetryLoaded = true; if (!this.error && !this.loadError) this.telemetryHasData = true; } }
            };
            component.init = function () {
                const result = init?.call(this);
                let pending = false;
                const update = async () => {
                    if (pending || document.hidden || this.loading || this.saving || this.uploading ||
                        this.userModalOpen || this.departmentModalOpen || this.broadcastModalOpen ||
                        document.querySelector('dialog[open]') ||
                        document.activeElement?.matches('input, textarea, select, [contenteditable="true"]')) return;
                    pending = true;
                    try { if (name === 'qmsArchives') await this.refreshLocation(); else await this.load(); }
                    catch { /* The next refresh can retry. */ } finally { pending = false; }
                };
                const timer = window.setInterval(update, 30000);
                const visible = () => { if (!document.hidden) update(); };
                document.addEventListener('visibilitychange', visible);
                this.stopTelemetry = () => { window.clearInterval(timer); document.removeEventListener('visibilitychange', visible); };
                return result;
            };
            component.destroy = function () { this.stopTelemetry?.(); return destroy?.call(this); };
            return component;
        });
    };
}

// Server-rendered dashboards expose only read-only regions for in-place updates.
export function startFragmentTelemetry() {
    const regions = document.querySelector('.auditee-dashboard')
        ? ['.auditor-summary-grid', '[aria-labelledby="next-actions-title"]',
            '[aria-labelledby="compliance-title"]', '[aria-labelledby="evidence-title"]']
        : document.querySelector('[data-evidence-page]')
            ? ['[data-evidence-summary]', '[data-evidence-count]', '[data-evidence-list]'] : [];
    if (!regions.length) return;
    let pending = false;
    const update = async () => {
        if (pending || document.hidden || document.querySelector('dialog[open]') ||
            document.activeElement?.matches('input, textarea, select, [contenteditable="true"]')) return;
        pending = true;
        try {
            const response = await fetch(location.href, { credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) return;
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (document.hidden || document.querySelector('dialog[open]') ||
                document.activeElement?.matches('input, textarea, select, [contenteditable="true"]')) return;
            for (const selector of regions) {
                const current = document.querySelector(selector), fresh = page.querySelector(selector);
                if (current && fresh && !current.contains(document.activeElement)) current.replaceChildren(...fresh.childNodes);
            }
            window.renderIcons?.();
        } catch { /* Keep the last rendered data until the next successful refresh. */ }
        finally { pending = false; }
    };
    const timer = window.setInterval(update, 30000);
    const visible = () => { if (!document.hidden) update(); };
    document.addEventListener('visibilitychange', visible);
    window.addEventListener('pagehide', () => { window.clearInterval(timer); document.removeEventListener('visibilitychange', visible); }, { once: true });
}
