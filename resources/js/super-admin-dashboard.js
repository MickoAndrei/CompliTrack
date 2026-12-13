import { databaseSwitchControl } from './database-switch-control.js';
import { portalDate } from './portal-date.js';
export function formatDashboardBytes(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) return 'Unknown';
    const bytes = Math.max(0, Number(value) || 0);
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const index = bytes ? Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), 4) : 0;
    return `${new Intl.NumberFormat(undefined, { maximumFractionDigits: index ? 2 : 0 }).format(bytes / (1024 ** index))} ${units[index]}`;
}

export function healthExplanation(status, components = []) {
    if (status === 'Degraded') {
        const affected = components.filter(service => ['Degraded', 'Unavailable'].includes(service.status)).map(service => service.name);
        return affected.length
            ? `Some services need attention: ${affected.join(', ')}. Check the details below and refresh after resolving the issue.`
            : 'Some services need attention. Check the details below and refresh after resolving the issue.';
    }
    if (status === 'Operational') return 'All monitored service checks passed.';
    return 'The overall status cannot be confirmed because one or more checks are missing, incomplete, or out of date. Review the services below and refresh.';
}

export function serviceExplanation(service, status) {
    if (status === 'Operational') return service.detail || 'This check passed.';
    if (status === 'Not monitored') return 'No supported health check is configured for this service.';
    if (status === 'Unknown') return 'The service status could not be confirmed. Refresh the health checks and review its configuration if this continues.';
    const guidance = {
        'Laravel web application': 'The application may be in maintenance mode. Check the application server.',
        'MongoDB': 'The database connection check failed. Check the database service and connection configuration.',
        'Node.js realtime service': 'The realtime service or its database connection did not pass the check. Check the service and its connection.',
        'Document storage': 'The storage location could not be accessed or written to. Check the storage path and permissions.',
        'ONLYOFFICE': 'The document editor health check failed. Check that the editor service is running and reachable.',
        'Mobile API': 'The mobile API health check failed. Check that the service is running and reachable.',
    };
    return guidance[service.name] || 'This service did not pass its check. Review its configuration and availability.';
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
        get inactiveAccounts() {
            const stats = this.data?.stats;
            return Number.isInteger(stats?.totalUsers) && Number.isInteger(stats?.activeUsers)
                && stats.activeUsers >= 0 && stats.activeUsers <= stats.totalUsers
                ? stats.totalUsers - stats.activeUsers : 'Unknown';
        },
        get healthExplanation() { return healthExplanation(this.overallStatus, this.healthFresh ? this.health?.components : []); },
        serviceExplanation(service) { return serviceExplanation(service, this.serviceStatus(service.status)); },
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
