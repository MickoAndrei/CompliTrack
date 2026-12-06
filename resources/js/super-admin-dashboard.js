import { databaseSwitchControl } from './database-switch-control';
import { portalDate } from './portal-date';
export function formatDashboardBytes(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) return 'Unknown';
    const bytes = Math.max(0, Number(value) || 0);
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const index = bytes ? Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), 4) : 0;
    return `${new Intl.NumberFormat(undefined, { maximumFractionDigits: index ? 2 : 0 }).format(bytes / (1024 ** index))} ${units[index]}`;
}
document.addEventListener('alpine:init', () => {
    window.Alpine.data('databaseSwitchControl', databaseSwitchControl);
    window.Alpine.data('superAdminDashboard', () => ({
        loading: true, error: '', data: null, health: null, healthError: '', healthLoading: false, healthRefreshTimer: null, healthLoaded: false,
        get initialHealthLoading() { return this.healthLoading && !this.healthLoaded; },
        summaryRequest: null, healthRequest: null, disposed: false, clock: Date.now(),
        init() {
            this.load(); this.loadHealth();
            this.healthRefreshTimer = window.setInterval(() => { this.clock = Date.now(); if (!document.hidden) this.loadHealth(); }, 60000);
        },
        destroy() { this.disposed = true; window.clearInterval(this.healthRefreshTimer); this.summaryRequest?.abort(); this.healthRequest?.abort(); },
        async load() {
            if (this.summaryRequest || this.disposed) return;
            this.summaryRequest = new AbortController();
            this.loading = true; this.error = '';
            try { const data = (await window.axios.get('/api/v1/system/dashboard', {timeout: 15000, signal: this.summaryRequest.signal})).data.data; if (!this.disposed) this.data = data; }
            catch { if (!this.disposed) { this.error = 'Dashboard records could not be loaded. Retry to get current data.'; } }
            finally { this.summaryRequest = null; this.loading = false; if (!this.disposed) this.$nextTick(() => window.renderIcons?.()); }
        },
        async loadHealth() {
            if (this.healthLoading || this.disposed) return;
            this.healthRequest = new AbortController();
            this.healthLoading = true; this.healthError = '';
            try { const health = (await window.axios.get('/api/v1/system/dashboard/health', {timeout: 15000, signal: this.healthRequest.signal})).data.data; if (!this.disposed) { this.health = health; this.clock = Date.now(); } }
            catch { if (!this.disposed) this.healthError = 'Health checks could not be completed. Use Refresh system health to retry.'; }
            finally { this.healthRequest = null; this.healthLoading = false; this.healthLoaded = true; }
        },
        get healthFresh() { const checked = Date.parse(this.health?.checkedAt); return Number.isFinite(checked) && this.clock >= checked - 30000 && this.clock - checked <= 120000; },
        serviceStatus(value) { return this.healthFresh && ['Operational', 'Degraded', 'Unavailable', 'Unknown', 'Not monitored'].includes(value) ? value : 'Unknown'; },
        get overallStatus() { return this.serviceStatus(this.health?.overall); },
        get mongoStatus() { return this.serviceStatus(this.health?.components?.find(service => service.name === 'MongoDB')?.status); },
        get attention() {
            const items = this.healthFresh ? (this.health?.attention || []) : [{label: 'Health measurements unavailable or stale. Refresh system health.', href: '#system-health', severity: 'info'}];
            return items.map(item => {
                const separator = item.label.indexOf(': ');
                const title = separator < 0 ? item.label : item.label.slice(0, separator);
                const backup = title === 'Environment-specific backup and restoration testing';
                return {...item, title: backup ? 'Backup and restoration testing' : title,
                    detail: backup ? 'Environment-specific evidence' : '',
                    status: separator < 0 ? '' : item.label.slice(separator + 2),
                    action: item.href === '/super-admin/settings' ? 'Review settings' : 'View health'};
            }).sort((a, b) => Number(b.severity === 'warning') - Number(a.severity === 'warning'));
        },
        bytes: formatDashboardBytes,
        trendMax() { return Math.max(4, Math.ceil(Math.max(0, ...(this.data?.userGrowth || []).map(month => Number(month.count) || 0)) / 4) * 4); },
        trendX(index) { const count = this.data?.userGrowth?.length || 0; return count < 2 ? 300 : 12 + index * 576 / (count - 1); },
        trendY(value) { return 188 - Math.max(0, Number(value) || 0) / this.trendMax() * 176; },
        trendPoints() { return (this.data?.userGrowth || []).map((month, index) => `${this.trendX(index)},${this.trendY(month.count)}`).join(' '); },
        date(value) { return value ? portalDate(value, {precise:true}) : 'No recorded date'; },
    }));
});
