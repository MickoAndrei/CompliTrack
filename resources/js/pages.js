import { portalDate } from './portal-date';
import { enhancedUserManagement } from './user-management';
import { deferAfterPrimaryReady } from './page-work';
import { readNotifications } from './notification-data';
import { broadcastComposer } from './broadcast-composer';
const apiPath = (endpoint) => `/api/v1/${endpoint.replace(/^\/+/, '')}`;

function responseData(response) {
    return response.data?.data ?? response.data ?? [];
}

function responseMessage(error, fallback) {
    return error.response?.data?.message || fallback;
}

function notificationBadge() {
    return {
        unreadCount: 0,
        unreadCountLoading: false,
        badgeCount() { return this.unreadCount; },
        unreadTimer: null,
        previewPage: 1,
        previewHeight: window.innerHeight || 800,
        previewLimit() { return Math.max(1, Math.min(5, Math.floor((this.previewHeight - 260) / 68))); },
        previewItems() {
            return [...new Map((this.notifications || []).map(record => [record._id, record])).values()]
                .map(record => ({ kind: 'notification', record }));
        },
        previewPages() { return Math.max(1, Math.ceil(this.visibleNotifications().length / this.previewLimit())); },
        init() {
            this.notificationDisposed = false;
            this.scheduleUnreadRefresh();
            this.unreadRefresh = () => { if (!document.hidden) this.scheduleUnreadRefresh(); };
            this.unreadTimer = window.setInterval(this.unreadRefresh, 20000);
            window.addEventListener('focus', this.unreadRefresh);
            this.notificationsChanged = () => this.refreshUnreadCount();
            window.addEventListener('complitrack:notifications-changed', this.notificationsChanged);
            document.addEventListener('visibilitychange', this.unreadRefresh);
            this.resizePreview = () => { this.previewHeight = window.innerHeight; this.previewPage = 1; };
            window.addEventListener('resize', this.resizePreview);
            this.clearNotificationState = () => {
                this.cancelInitialNotification?.();
                this.notificationDisposed = true;
                this.unreadCount = 0; this.notifications = []; this.activities = [];
            };
            window.addEventListener('complitrack:clear-sensitive', this.clearNotificationState);
        },
        scheduleUnreadRefresh() {
            this.cancelInitialNotification?.();
            this.cancelInitialNotification = deferAfterPrimaryReady(() => {
                if (!document.hidden && !this.notificationDisposed) this.refreshUnreadCount();
            });
        },
        async refreshUnreadCount() {
            if (this.unreadCountLoading || this.notificationDisposed) return;
            this.unreadCountLoading = true;
            try {
                const { data } = await readNotifications({ unread: true, countOnly: 1 });
                if (!this.notificationDisposed) this.unreadCount = Number(data.meta?.total ?? data.data?.length ?? 0);
            } catch {
                // Retain the last known count until the next refresh succeeds.
            } finally {
                this.unreadCountLoading = false;
            }
        },
        stopUnreadCount() {
            this.notificationDisposed = true;
            this.cancelInitialNotification?.();
            window.clearInterval(this.unreadTimer);
            window.removeEventListener('focus', this.unreadRefresh);
            window.removeEventListener('complitrack:notifications-changed', this.notificationsChanged);
            document.removeEventListener('visibilitychange', this.unreadRefresh);
            window.removeEventListener('resize', this.resizePreview);
            window.removeEventListener('complitrack:clear-sensitive', this.clearNotificationState);
        },
        destroy() { this.stopUnreadCount(); },
    };
}

document.addEventListener('alpine:init', () => {
    Alpine.data('notificationBadge', notificationBadge);
    Alpine.data('auditeeNotifications', () => ({
        ...notificationBadge(),
        open: false,
        loading: false,
        markingRead: false,
        error: null,
        notifications: [],
        refreshVersion: 0,
        actionRequiredCount: 0,
        notificationFilter: 'all',
        openingNotificationId: null,
        clearConfirmOpen: false,
        refreshTimer: null, notificationLoaded: false,
        get initialNotificationLoading() { return this.loading && !this.notificationLoaded; },
        async toggle() {
            this.open = !this.open;
            this.previewPage = 1;
            if (this.open) {
                this.stopRefreshing();
                await this.refresh();
                this.refreshTimer = window.setInterval(() => this.refresh(), 20000);
            } else {
                this.stopRefreshing();
            }
        },
        close() {
            this.open = false;
            this.stopRefreshing();
        },
        stopRefreshing() {
            if (this.refreshTimer) window.clearInterval(this.refreshTimer);
            this.refreshTimer = null;
            this.refreshVersion++;
        },
        async refresh() {
            const version = ++this.refreshVersion;
            this.loading = true;
            this.error = null;
            try {
                const { data } = await readNotifications({ perPage: 20, excludeCleared: true, includeSummary: 1,
                    ...(this.notificationFilter === 'action' ? { actionRequired: 1 } : {}), ...(this.notificationFilter === 'unread' ? { unread: 1 } : {}) });
                if (this.notificationDisposed || version !== this.refreshVersion) return;
                this.notifications = data.data || [];
                this.actionRequiredCount = Number(data.meta?.actionRequiredCount ?? 0);
                this.notificationLoaded = true;
                this.$nextTick(() => window.renderIcons?.());
            } catch (error) {
                if (version === this.refreshVersion) this.error = responseMessage(error, 'Unable to load notifications.');
            } finally {
                if (version === this.refreshVersion) this.loading = false;
            }
        },
        async markAllRead() {
            if (this.unreadCount === 0 || this.markingRead) return;
            this.markingRead = true;
            this.error = null;
            try {
                await axios.patch(apiPath('notifications/read-all'));
                this.notifications = this.notifications.map((notification) => ({ ...notification, isRead: true }));
                await this.refreshUnreadCount();
            } catch (error) {
                this.error = responseMessage(error, 'Unable to mark notifications as read.');
            } finally {
                this.markingRead = false;
            }
        },
        async markNotificationRead(notification) {
            if (notification.isRead) return;
            try {
                await axios.patch(apiPath(`notifications/${encodeURIComponent(notification._id)}/read`));
                notification.isRead = true;
                await this.refreshUnreadCount();
            } catch (error) {
                this.error = responseMessage(error, 'Unable to mark this notification as read.');
            }
        },
        setNotificationFilter(filter) {
            this.notificationFilter = filter;
            this.previewPage = 1;
            this.refresh();
        },
        visibleNotifications() {
            const rows = this.previewItems();
            if (this.notificationFilter === 'action') return rows.filter(item => item.record.actionRequired);
            if (this.notificationFilter === 'unread') return rows.filter(item => !item.record.isRead);
            return rows;
        },
        openNotification(notification, fallbackUrl) {
            if (!notification || this.openingNotificationId) return;
            const targetUrl = notification.destination;
            if (!targetUrl) { this.error = "This notification's related record is no longer available or you do not have permission to access it."; return; }
            this.openingNotificationId = notification._id;
            if (notification && !notification.isRead) {
                notification.isRead = true;
                this.unreadCount = Math.max(0, this.unreadCount - 1);
                window.dispatchEvent(new Event('complitrack:notifications-changed'));
            }
            this.close();
            window.location.assign(window.tabUrl?.(targetUrl) || targetUrl);
        },
        async clearNotifications() {
            if (this.loading || this.markingRead) return;
            this.markingRead = true;
            this.error = null;
            try {
                await axios.patch(apiPath('notifications/clear-all'));
                this.notifications = [];
                this.clearConfirmOpen = false;
                this.previewPage = 1;
                window.dispatchEvent(new Event('complitrack:notifications-cleared'));
                await this.refreshUnreadCount();
                window.dispatchEvent(new Event('complitrack:notifications-changed'));
            } catch (error) {
                this.error = responseMessage(error, 'Unable to clear notifications.');
            } finally {
                this.markingRead = false;
            }
        },
        requestClearNotifications() {
            if (this.loading || this.markingRead || this.previewItems().length === 0) return;
            this.clearConfirmOpen = true;
        },
        formatActivityTime(value) {
            const date = value ? new Date(value) : null;
            if (!date || Number.isNaN(date.getTime())) return 'Time unavailable';
            const seconds = Math.round((date.getTime() - Date.now()) / 1000);
            const absSeconds = Math.abs(seconds);
            const [amount, unit] = absSeconds < 60 ? [seconds, 'second']
                : absSeconds < 3600 ? [Math.round(seconds / 60), 'minute']
                    : absSeconds < 86400 ? [Math.round(seconds / 3600), 'hour']
                        : [Math.round(seconds / 86400), 'day'];
            return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(amount, unit);
        },
        destroy() {
            this.stopRefreshing();
            this.stopUnreadCount();
        },
    }));

    Alpine.data('profilePage', ({ avatarUrl }) => ({
        avatarUrl: avatarUrl || '',
        photoPreviewError: false,
        openPhotoPreview() {
            if (!this.avatarUrl || this.$refs.photoPreview.open) return;
            this.photoPreviewError = false;
            this.$refs.photoPreview.showModal();
        },
        closePhotoOnBackdrop(event) {
            const dialog = this.$refs.photoPreview;
            const bounds = dialog.getBoundingClientRect();
            if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right
                || event.clientY < bounds.top || event.clientY > bounds.bottom)) dialog.close();
        },
        uploading: false,
        error: null,
        message: null,
        popupTimeout: null,
        showPopup(type, text) {
            window.clearTimeout(this.popupTimeout);
            this.error = type === 'error' ? text : null;
            this.message = type === 'success' ? text : null;
            this.popupTimeout = window.setTimeout(() => {
                this.error = null;
                this.message = null;
            }, 3000);
        },
        async uploadAvatar(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            this.error = null;
            this.message = null;
            this.uploading = true;
            const form = new FormData();
            form.append('avatar', file);
            try {
                const { data } = await axios.post(apiPath('auth/avatar'), form);
                this.avatarUrl = data.avatarUrl;
                document.querySelectorAll('[data-user-avatar]').forEach((image) => {
                    image.src = this.avatarUrl;
                    image.classList.remove('hidden');
                });
                document.querySelectorAll('[data-user-avatar-fallback]').forEach((fallback) => fallback.classList.add('hidden'));
                this.showPopup('success', 'Profile photo updated.');
            } catch (error) {
                this.showPopup('error', responseMessage(error, 'Profile photo could not be uploaded. Choose a JPG, PNG, or WebP image up to 2 MB.'));
            } finally {
                this.uploading = false;
                event.target.value = '';
            }
        },
        destroy() {
            window.clearTimeout(this.popupTimeout);
        },
    }));

    Alpine.data('loginPage', () => ({
        email: '',
        password: '',
        remember: false,
        loading: false,
        error: null,
        greeting: 'Welcome',
        init() {
            try {
                if (window.localStorage.getItem('complitrack.login.visited')) {
                    this.greeting = 'Welcome Back!';
                }
                window.localStorage.setItem('complitrack.login.visited', 'true');
            } catch {
                // Keep the default greeting when browser storage is unavailable.
            }
        },
        async submit() {
            this.loading = true;
            this.error = null;
            try {
                await axios.get('/sanctum/csrf-cookie');
                const { data } = await axios.post(apiPath('auth/login'), {
                    email: this.email,
                    password: this.password,
                    remember: this.remember,
                });
                const roleId = Number(data.user?.roleId);
                const destinations = ['/super-admin/dashboard', '/admin/dashboard', '/auditor/dashboard', '/auditee/dashboard'];
                if (!Number.isInteger(roleId) || !destinations[roleId]) {
                    throw new Error('This account does not have a valid CompliTrack role.');
                }
                window.location.assign(window.tabUrl(destinations[roleId]));
            } catch (error) {
                this.error = responseMessage(error, 'Unable to sign in. Check your credentials and try again.');
            } finally {
                this.loading = false;
            }
        },
    }));

    Alpine.data('resourcePage', (config) => ({
        notificationTimer: null,
        notificationDeepLinkHandled: false,
        endpoint: config.endpoint,
        directoryPage: config.directoryPage || false,
        unreadOnly: false,
        notificationStatus: 'all', notificationUnreadCount: 0,
        get viewingSentBroadcasts() { return this.notificationStatus === 'sent'; },
        markingReadIds: [], markingAll: false,
        categoryFilter: '', actorFilter: '', outcomeFilter: '', summary: null,
        details: null, detailLoading: false, detailError: null, detailVersion: 0,
        requestVersion: 0, resourceDisposed: false,
        typeFilter: '',
        columns: config.columns,
        perPage: config.perPage || 10,
        detailBase: config.detailBase,
        allowStatusUpdates: config.allowStatusUpdates,
        allowArchiveActions: config.allowArchiveActions,
        allowNotificationActions: config.allowNotificationActions,
        allowUserCreate: config.allowUserCreate,
        allowUserActions: config.allowUserActions,
        actorRoleId: config.actorRoleId,
        allowDepartmentCreate: config.allowDepartmentCreate,
        allowDepartmentActions: config.allowDepartmentActions,
        allowBroadcast: config.allowBroadcast,
        showSentBroadcasts: config.showSentBroadcasts,
        rows: [],
        meta: { total: 0, lastPage: 1 },
        page: 1,
        search: '',
        departmentFilters: { campusName: '', status: '' },
        clearDepartmentFilters() {
            this.search = '';
            this.departmentFilters = { campusName: '', status: '' };
            this.sortBy = 'departmentName:asc';
            this.load(1);
        },
        sortBy: config.endpoint === 'users' ? 'fullName:asc' : config.endpoint === 'departments' ? 'departmentName:asc' : 'createdAt:desc',
        startDate: '', endDate: '', draftStartDate: '', draftEndDate: '', dateRangeError: null,
        exporting: false,
        exportError: null,
        loading: true,
        error: null,
        message: null,
        successPopupMessage: '',
        successPopupType: 'success',
        successPopupVisible: false,
        successPopupTimeout: null,
        logHighlightId: new URLSearchParams(window.location.search).get('highlight'),
        logHighlightTimeout: null,
        saving: false,
        userModalOpen: false,
        departmentModalOpen: false,
        broadcastModalOpen: false,
        resetConfirmOpen: false,
        resetTarget: null,
        resetSending: false,
        deactivateConfirmOpen: false,
        deactivateTarget: null,
        deactivateType: null,
        deactivateSending: false,
        reactivateConfirmOpen: false,
        reactivateTarget: null,
        reactivateType: null,
        reactivateSending: false,
        reactivateError: null,
        reactivateErrorOpen: false,
        departments: [],
        userForm: { _id: null, fullName: '', email: '', roleId: 2, departmentId: '', officeName: '' },
        departmentForm: { _id: null, departmentCode: '', departmentName: '', collegeName: '', campusName: '' },
        ...(config.allowBroadcast ? broadcastComposer() : {}),

        init() {
            this.refreshOnFocus = () => {
                if (!document.hidden && !this.loading) this.load(this.page, { refreshOptions: true });
            };
            this.notificationFeedChanged = () => { if (this.endpoint === 'notifications' && !document.hidden) this.load(this.page); };
            window.addEventListener('complitrack:notifications-changed', this.notificationFeedChanged);
            this.clearResourceState = () => {
                this.resourceDisposed = true;
                this.requestVersion++;
                this.detailVersion++;
                this.$refs?.recordDetails?.close();
                this.abortUserRequests?.();
                this.rows = []; this.summary = null; this.details = null;
                this.options = { departments: [], colleges: [], responsibilities: [] }; this.optionsLoadedAt = 0;
                this.loading = true;
            };
            window.addEventListener('complitrack:clear-sensitive', this.clearResourceState);
        },

        destroy() {
            this.resourceDisposed = true;
            this.requestVersion++;
            this.detailVersion++;
            this.detailController?.abort();
            window.removeEventListener('complitrack:notifications-changed', this.notificationFeedChanged);
            this.abortUserRequests?.();
            window.removeEventListener('complitrack:clear-sensitive', this.clearResourceState);
            window.clearInterval(this.notificationTimer);
            window.removeEventListener('focus', this.refreshOnFocus);
            document.removeEventListener('visibilitychange', this.refreshOnFocus);
            window.clearTimeout(this.successPopupTimeout);
            window.clearTimeout(this.logHighlightTimeout);
        },

        highlightLogRow() {
            if (this.endpoint !== 'logs' || !this.logHighlightId) return;
            const row = this.rows.find((item) => String(item._id) === String(this.logHighlightId));
            if (!row) return;
            const id = String(this.logHighlightId);
            this.$nextTick(() => {
                const target = [...document.querySelectorAll('[data-log-id]')].find((element) => element.dataset.logId === id);
                target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
            window.clearTimeout(this.logHighlightTimeout);
            this.logHighlightTimeout = window.setTimeout(() => {
                this.logHighlightId = null;
            }, 2000);
        },

        showSuccessPopup(message, type = 'success') {
            this.successPopupMessage = message;
            this.successPopupType = type;
            this.successPopupVisible = true;
            window.clearTimeout(this.successPopupTimeout);
            this.successPopupTimeout = window.setTimeout(() => {
                this.successPopupVisible = false;
            }, 3000);
        },

        auditLogParams() {
            return {
                ...(this.categoryFilter ? { category: this.categoryFilter } : {}),
                ...(this.actorFilter ? { actor: this.actorFilter } : {}),
                ...(this.outcomeFilter ? { outcome: this.outcomeFilter } : {}),
                ...(this.search ? { search: this.search } : {}),
                ...(this.startDate ? { startDate: this.startDate } : {}),
                ...(this.endDate ? { endDate: this.endDate } : {}),
                sortBy: this.sortBy.split(':')[0],
                sortDirection: this.sortBy.split(':')[1],
            };
        },

        applyDateRange() {
            if (this.draftStartDate && this.draftEndDate && this.draftStartDate > this.draftEndDate) {
                this.dateRangeError = 'The start date must be on or before the end date.';
                return;
            }
            this.dateRangeError = null;
            this.startDate = this.draftStartDate;
            this.endDate = this.draftEndDate;
            return this.load(1);
        },

        clearDateRange() {
            this.draftStartDate = ''; this.draftEndDate = '';
            return this.applyDateRange();
        },

        async exportAuditLogs() {
            if (this.endpoint !== 'logs' || this.exporting) return;
            this.exporting = true;
            this.exportError = null;
            try {
                const params = this.auditLogParams();
                const response = await axios.get(apiPath('logs/export'), { params, responseType: 'blob' });
                const url = URL.createObjectURL(response.data);
                try {
                    const anchor = document.createElement('a');
                    anchor.href = url;
                    anchor.download = `audit-logs-${new Date().toISOString().slice(0, 10)}.csv`;
                    document.body.appendChild(anchor);
                    try { anchor.click(); } finally { anchor.remove(); }
                } finally {
                    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
                }
                this.showSuccessPopup('Technical activity log export is ready.');
            } catch (error) {
                this.exportError = responseMessage(error, 'Unable to export audit logs. Please try again.');
            } finally {
                this.exporting = false;
            }
        },

        async load(page = this.page) {
            const version = ++this.requestVersion;
            if (this.resourceDisposed) return;
            this.loading = true;
            this.error = null;
            try {
                const params = {
                        page,
                        perPage: this.perPage,
                        ...(this.directoryPage ? { includeSummary: 1 } : {}),
                        ...(this.endpoint === 'notifications' ? {
                            status: this.unreadOnly ? 'unread' : this.notificationStatus,
                            type: this.viewingSentBroadcasts ? '' : this.typeFilter,
                            includeSummary: !this.viewingSentBroadcasts,
                        } : {}),
                        ...(this.search ? { search: this.search } : {}),
                        ...(this.endpoint === 'departments' ? Object.fromEntries(Object.entries(this.departmentFilters).filter(([, value]) => value !== '')) : {}),
                        ...(['users', 'departments'].includes(this.endpoint) ? { sortBy: this.sortBy.split(':')[0], sortDirection: this.sortBy.split(':')[1] } : {}),
                        ...(this.endpoint === 'logs' ? { ...this.auditLogParams(), includeSummary: true } : {}),
                };
                const { data } = this.endpoint === 'notifications'
                    ? await readNotifications(params)
                    : await axios.get(apiPath(this.endpoint), { params });
                if (version !== this.requestVersion || this.resourceDisposed) return;
                if (page > (data.meta?.lastPage || 1)) return this.load(data.meta.lastPage || 1);
                const rows = Array.isArray(data.data) ? data.data : [];
                this.rows = this.endpoint === 'notifications' ? [...new Map(rows.map(row => [row._id, row])).values()] : rows;
                this.meta = data.meta || { total: this.rows.length, lastPage: 1 };
                this.summary = data.summary || null;
                if (this.endpoint === 'notifications') this.notificationUnreadCount = Number(data.meta?.unreadCount ?? 0);
                this.page = this.meta.currentPage || page;
                if (this.endpoint === 'notifications' && !this.notificationDeepLinkHandled) {
                    const notificationId = new URLSearchParams(window.location.search).get('notificationId');
                    if (notificationId && !this.viewingSentBroadcasts) {
                        this.notificationDeepLinkHandled = true;
                        this.openRecordDetails({ _id: notificationId });
                    }
                }
            } catch (error) {
                if (version === this.requestVersion && !this.resourceDisposed) {
                    const fallback = this.endpoint === 'notifications'
                        ? 'Unable to load notifications. Please try again.'
                        : 'Unable to load these records. Please try again.';
                    this.error = responseMessage(error, fallback);
                }
            } finally {
                if (version === this.requestVersion && !this.resourceDisposed) {
                    this.loading = false;
                    this.$nextTick(() => {
                    window.renderIcons?.();
                    this.highlightLogRow();
                    });
                }
            }
        },

        formatValue(value) {
            if (value === null || value === undefined || value === '') return '—';
            if (typeof value === 'boolean') return value ? 'Active' : 'Inactive';
            if (typeof value === 'object') return Array.isArray(value) ? value.join(', ') : JSON.stringify(value);
            if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T/.test(value)) return portalDate(value, {precise:true});
            return String(value).replaceAll('_', ' ');
        },

        isRowActive(row) {
            return row?.isActive === true || row?.isActive === 1
                || ['1', 'true', 'yes', 'on'].includes(String(row?.isActive).toLowerCase());
        },

        statusClass(value) {
            const status = String(value || '').toLowerCase().replaceAll('_', ' ');
            if (['open', 'non compliant'].includes(status)) return 'bg-error/10 text-error';
            if (status === 'in progress') return 'bg-ustp-gold/40 text-ustp-dark';
            if (['closed', 'compliant'].includes(status)) return 'bg-success/10 text-success';
            return 'bg-slate-100 text-ustp-muted';
        },

        roleName(roleId) {
            return ['Super Admin', 'Admin', 'Auditor', 'Auditee'][Number(roleId)] || 'Unknown';
        },

        roleClass(roleId) {
            return ['bg-ustp-gold text-ustp-navy', 'bg-info/10 text-info', 'bg-ustp-purple/10 text-ustp-purple', 'bg-ustp-gray/10 text-ustp-gray'][Number(roleId)] || 'bg-slate-100 text-ustp-muted';
        },

        async startUserCreate() {
            this.error = null;
            this.userForm = { _id: null, fullName: '', email: '', roleId: 2, departmentId: '', officeName: '' };
            this.userModalOpen = true;
            try {
                const { data } = await axios.get(apiPath('departments'), { params: { perPage: 100 } });
                this.departments = data.data || [];
            } catch (error) {
                this.error = responseMessage(error, 'Unable to load departments for the new user.');
            }
        },

        async startUserEdit(row) {
            this.error = null;
            this.userForm = {
                _id: row._id,
                fullName: row.fullName,
                email: row.email,
                roleId: Number(row.roleId),
                departmentId: row.departmentId || '',
                officeName: row.officeName || '',
            };
            this.userModalOpen = true;
            try {
                const { data } = await axios.get(apiPath('departments'), { params: { perPage: 100 } });
                this.departments = data.data || [];
            } catch (error) {
                this.error = responseMessage(error, 'Unable to load departments for the user.');
            }
        },

        async saveUser() {
            this.saving = true;
            this.error = null;
            this.message = null;
            try {
                const { _id, ...payload } = this.userForm;
                payload.roleId = Number(payload.roleId);
                if (_id) {
                    await axios.patch(apiPath(`users/${encodeURIComponent(_id)}`), payload);
                } else {
                    const response = await axios.post(apiPath('users'), payload);
                    this.message = response.data.message || 'User created. An account setup email has been sent.';
                }
                this.userModalOpen = false;
                if (_id) {
                    this.showSuccessPopup('User details updated.');
                }
                await this.load(1);
            } catch (error) {
                this.error = responseMessage(error, 'Unable to create this user.');
            } finally {
                this.saving = false;
            }
        },

        async deactivateUser(row) {
            this.error = null;
            this.message = null;
            this.deactivateTarget = row;
            this.deactivateType = 'user';
            this.deactivateConfirmOpen = true;
            this.$nextTick(() => window.renderIcons?.());
        },

        reactivateUser(row) {
            this.error = null;
            this.message = null;
            this.reactivateError = null;
            this.reactivateErrorOpen = false;
            this.reactivateTarget = row;
            this.reactivateType = 'user';
            this.reactivateConfirmOpen = true;
            this.$nextTick(() => window.renderIcons?.());
        },

        reactivateDepartment(row) {
            this.error = null;
            this.message = null;
            this.reactivateError = null;
            this.reactivateErrorOpen = false;
            this.reactivateTarget = row;
            this.reactivateType = 'department';
            this.reactivateConfirmOpen = true;
            this.$nextTick(() => window.renderIcons?.());
        },

        async confirmReactivate() {
            if (!this.reactivateTarget) return;
            this.reactivateSending = true;
            this.error = null;
            this.reactivateError = null;
            try {
                const resource = this.reactivateType === 'department' ? 'departments' : 'users';
                await axios.post(apiPath(`${resource}/${encodeURIComponent(this.reactivateTarget._id)}/reactivate`));
                const successMessage = `${this.reactivateType === 'department' ? 'Department' : 'User'} reactivated.`;
                this.reactivateTarget.isActive = true;
                this.closeReactivateModals();
                this.showSuccessPopup(successMessage);
            } catch (error) {
                this.reactivateError = responseMessage(error, `Unable to reactivate this ${this.reactivateType || 'user'}.`);
                this.reactivateConfirmOpen = false;
                this.reactivateErrorOpen = true;
            } finally {
                this.reactivateSending = false;
            }
        },

        closeReactivateModals() {
            this.reactivateConfirmOpen = false;
            this.reactivateErrorOpen = false;
            this.reactivateTarget = null;
            this.reactivateType = null;
            this.reactivateSending = false;
            this.reactivateError = null;
        },

        async sendReset(row) {
            this.error = null;
            this.message = null;
            this.resetTarget = row;
            this.resetConfirmOpen = true;
            this.$nextTick(() => window.renderIcons?.());
        },

        async confirmReset() {
            if (!this.resetTarget) return;
            this.resetSending = true;
            this.error = null;
            try {
                await axios.post(apiPath(`users/${encodeURIComponent(this.resetTarget._id)}/reset-password`));
                const successMessage = `A password reset link was sent to ${this.resetTarget.email}.`;
                this.closeResetModals();
                this.showSuccessPopup(successMessage);
            } catch (error) {
                this.error = responseMessage(error, 'Unable to send a password reset link.');
                this.resetConfirmOpen = false;
            } finally {
                this.resetSending = false;
            }
        },

        closeResetModals() {
            this.resetConfirmOpen = false;
            this.resetTarget = null;
            this.resetSending = false;
        },

        async confirmDeactivate() {
            if (!this.deactivateTarget) return;
            this.deactivateSending = true;
            this.error = null;
            try {
                const wasUser = this.deactivateType === 'user';
                if (this.deactivateType === 'user') {
                    await axios.delete(apiPath(`users/${encodeURIComponent(this.deactivateTarget._id)}`));
                    this.deactivateTarget.isActive = false;
                } else {
                    await axios.delete(apiPath(`departments/${encodeURIComponent(this.deactivateTarget._id)}`));
                    this.deactivateTarget.isActive = false;
                }
                this.closeDeactivateModals();
                this.showSuccessPopup(wasUser ? 'User deactivated.' : 'Department deactivated.');
            } catch (error) {
                this.error = responseMessage(error, this.deactivateType === 'user' ? 'Unable to deactivate this user.' : 'Unable to deactivate this department.');
                this.deactivateConfirmOpen = false;
            } finally {
                this.deactivateSending = false;
            }
        },

        closeDeactivateModals() {
            this.deactivateConfirmOpen = false;
            this.deactivateTarget = null;
            this.deactivateType = null;
            this.deactivateSending = false;
        },

        startDepartmentCreate() {
            this.error = null;
            const campusName = Object.keys(config.departmentColleges || {})[0] || '';
            const collegeName = Object.keys(config.departmentColleges?.[campusName] || {})[0] || '';
            this.departmentForm = { _id: null, departmentCode: '', departmentName: '', collegeName, campusName };
            this.departmentModalOpen = true;
        },

        departmentCollegeOptions() {
            return Object.entries(config.departmentColleges?.[this.departmentForm.campusName] || {})
                .map(([value, label]) => ({ value, label }));
        },

        changeDepartmentCampus() {
            this.departmentForm.collegeName = '';
        },

        startDepartmentEdit(row) {
            this.error = null;
            this.departmentForm = {
                _id: row._id,
                departmentCode: row.departmentCode,
                departmentName: row.departmentName,
                collegeName: row.collegeName || '',
                campusName: row.campusName,
            };
            this.departmentModalOpen = true;
        },

        async saveDepartment() {
            this.saving = true;
            this.error = null;
            try {
                const { _id, departmentCode, ...payload } = this.departmentForm;
                if (_id) {
                    await axios.patch(apiPath(`departments/${encodeURIComponent(_id)}`), payload);
                } else {
                    await axios.post(apiPath('departments'), { departmentCode, ...payload });
                }
                this.departmentModalOpen = false;
                this.showSuccessPopup(_id ? 'Department updated.' : 'Department created.');
                await this.load(1);
            } catch (error) {
                this.error = responseMessage(error, 'Unable to create this department.');
            } finally {
                this.saving = false;
            }
        },

        async deactivateDepartment(row) {
            this.error = null;
            this.message = null;
            this.deactivateTarget = row;
            this.deactivateType = 'department';
            this.deactivateConfirmOpen = true;
            this.$nextTick(() => window.renderIcons?.());
        },

        statusOptions(row) {
            const labels = { open: 'Open', in_progress: 'In Progress', closed: 'Closed', awaiting_verification: 'Awaiting Verification', returned_for_revision: 'Returned for Revision' };
            return [
                { value: row.correctiveStatus, label: row.statusLabel || labels[row.correctiveStatus] || row.correctiveStatus, disabled: true },
                ...(row.allowedTransitions || []).map(next => ({value:next,label:labels[next],disabled:false})),
            ];
        },

        async updateStatus(row, select) {
            const correctiveStatus = select.value;
            let remarks;
            if (row.correctiveStatus === 'closed' && correctiveStatus === 'open') {
                remarks = window.prompt('Add a remark explaining why this action is being reopened:');
                if (!remarks?.trim()) {
                    select.value = row.correctiveStatus;
                    return;
                }
            }
            this.error = null;
            try {
                await axios.patch(apiPath(`compliance-checks/${encodeURIComponent(row._id)}/status`), { correctiveStatus, remarks });
                this.message = 'Corrective action status updated.';
                await this.load(this.page);
            } catch (error) {
                select.value = row.correctiveStatus;
                this.error = responseMessage(error, 'Unable to update this corrective action.');
            }
        },

        async verifyArchive(row) {
            this.error = null;
            try {
                await axios.get(apiPath(`documents/${encodeURIComponent(row._id)}/verify-checksum`));
                this.showSuccessPopup(`Archive verification succeeded: ${row.originalName} passed its integrity check.`);
            } catch (error) {
                this.showSuccessPopup(`Archive verification failed: ${responseMessage(error, 'The archive could not be verified.')}`, 'error');
            }
        },

        async downloadArchive(row) {
            this.error = null;
            try {
                const { data } = await axios.get(apiPath(`documents/${encodeURIComponent(row._id)}/download`), { responseType: 'blob' });
                const url = URL.createObjectURL(data);
                const anchor = document.createElement('a');
                anchor.href = url;
                anchor.download = row.originalName || row.fileCode;
                anchor.click();
                URL.revokeObjectURL(url);
                this.showSuccessPopup(`Download started: ${row.originalName || row.fileCode}.`);
            } catch (error) {
                this.showSuccessPopup(`Download failed: ${responseMessage(error, 'The archive could not be downloaded.')}`, 'error');
            }
        },

        setNotificationStatus(status) {
            if (this.viewingSentBroadcasts !== (status === 'sent')) this.rows = [];
            this.notificationStatus = status;
            return this.load(1);
        },

        async markRead(row) {
            if (this.endpoint !== 'notifications' || row.isRead || row.isSent || this.markingReadIds.includes(row._id)) return;
            this.markingReadIds.push(row._id);
            this.error = null;
            try {
                await axios.patch(apiPath(`notifications/${encodeURIComponent(row._id)}/read`));
                row.isRead = true;
                if (this.details?._id === row._id) this.details.isRead = true;
                this.notificationUnreadCount = Math.max(0, this.notificationUnreadCount - 1);
                if (this.notificationStatus !== 'all') this.rows = this.rows.filter(item => item._id !== row._id);
                window.dispatchEvent(new Event('complitrack:notifications-changed'));
            } catch (error) {
                this.error = responseMessage(error, 'Unable to mark this notification as read.');
            } finally {
                this.markingReadIds = this.markingReadIds.filter(id => id !== row._id);
            }
        },

        async markAllNotificationsRead() {
            if (this.endpoint !== 'notifications' || this.viewingSentBroadcasts || this.markingAll || !this.notificationUnreadCount) return;
            this.markingAll = true;
            this.error = null;
            try {
                await axios.patch(apiPath('notifications/read-all'));
                this.rows.forEach(row => { row.isRead = true; });
                if (this.details) this.details.isRead = true;
                this.notificationUnreadCount = 0;
                this.message = 'All notifications marked as read.';
                window.dispatchEvent(new Event('complitrack:notifications-changed'));
                if (!this.notificationFeedChanged) await this.load(this.page);
            } catch (error) {
                this.error = responseMessage(error, 'Unable to mark all notifications as read.');
            } finally { this.markingAll = false; }
        },

        async openRecordDetails(row) {
            if (!['logs', 'notifications'].includes(this.endpoint)) return;
            this.detailController?.abort();
            this.detailController = new AbortController();
            const version = ++this.detailVersion;
            this.details = null; this.detailError = null; this.detailLoading = true;
            if (!this.$refs.recordDetails.open) this.$refs.recordDetails.showModal();
            try {
                if (row.isSent) {
                    this.details = row;
                    return;
                }
                const { data } = await axios.get(apiPath(`${this.endpoint}/${encodeURIComponent(row._id)}`), { signal: this.detailController.signal });
                if (version === this.detailVersion && !this.resourceDisposed) this.details = data.data;
            } catch (error) {
                if (version === this.detailVersion && !this.resourceDisposed) this.detailError = responseMessage(error, 'This record is unavailable or you no longer have access.');
            } finally {
                if (version === this.detailVersion && !this.resourceDisposed) {
                    this.detailLoading = false;
                    this.$nextTick(() => window.renderIcons?.());
                }
            }
        },

        closeRecordDetails() {
            this.detailVersion++;
            this.detailController?.abort();
            this.details = null; this.detailLoading = false; this.detailError = null;
        },
        ...enhancedUserManagement(config),
    }));

    Alpine.data('dashboardPage', ({ roleId, heading, subheading }) => ({
        roleId,
        title: '',
        subtitle: '',
        loading: true,
        error: null,
        stats: {},
        reportData: null,
        departmentComplianceView: 'all',
        recentChecks: [],
        cards: [],
        actions: [],
        checksUrl: '',

        userTrendMax(months) {
            const max = Math.max(0, ...(Array.isArray(months) ? months.map(month => Number(month.count) || 0) : []));
            return Math.max(1, Math.ceil(max / 4) * 4);
        },

        userTrendTicks(months) {
            const max = this.userTrendMax(months);
            return [0, 1, 2, 3, 4].map(step => max * step / 4);
        },

        trendX(index, length) {
            return length < 2 ? 210 : 20 + index * (380 / (length - 1));
        },

        trendLinePoints(months) {
            const items = Array.isArray(months) ? months : [];
            return items.map((month, index) => {
                const x = this.trendX(index, items.length);
                const count = Math.max(0, Number(month.count) || 0);
                const y = 160 - (count / this.userTrendMax(items)) * 135;
                return `${x},${y}`;
            }).join(' ');
        },

        trendY(count, months) {
            return 160 - (Math.max(0, Number(count) || 0) / this.userTrendMax(months)) * 135;
        },

        departmentComplianceItems() {
            const items = [...(this.reportData?.deptCompliance || [])];
            if (this.departmentComplianceView === 'most') {
                return items.sort((a, b) => Number(b.compliancePercentage) - Number(a.compliancePercentage));
            }
            if (this.departmentComplianceView === 'least') {
                return items.sort((a, b) => Number(a.compliancePercentage) - Number(b.compliancePercentage));
            }
            return items;
        },

        async load() {
            this.loading = true;
            this.error = null;
            const roleConfig = {
                0: {
                    title: 'System Overview',
                    subtitle: 'System-wide compliance, departments, and storage activity.',
                    checksUrl: '/super-admin/logs',
                    cards: [
                        ['totalUsers', 'Total Users', 'users'],
                        ['totalDepts', 'Departments', 'building-2'],
                        ['storageUsedGb', 'MongoDB Used (GB)', 'hard-drive'],
                        ['activeAudits', 'Active Audits', 'clipboard-check'],
                    ],
                    actions: [
                        ['Manage Users', '/super-admin/users', 'users'],
                        ['Organization Registry', '/super-admin/organizations', 'building-2'],
                        ['Audit Logs', '/super-admin/logs', 'scroll-text'],
                        ['System Settings', '/super-admin/settings', 'settings-2'],
                    ],
                },
                1: {
                    title: 'Admin Dashboard',
                    subtitle: 'CET departments, audit activity, and corrective actions.',
                    checksUrl: '/admin/reports',
                    cards: [
                        ['totalAuditors', 'Total Auditors', 'user-check'],
                        ['totalAuditees', 'Total Auditees', 'users'],
                        ['complianceRate', 'Compliance Rate (%)', 'chart-no-axes-combined'],
                        ['openCars', 'Open CARs', 'circle-alert'],
                    ],
                    actions: [
                        ['Manage Users', '/admin/users', 'users'],
                        ['Organization Registry', '/admin/organizations', 'building-2'],
                        ['Archives', '/admin/documents', 'archive'],
                        ['Reports', '/admin/reports', 'chart-no-axes-combined'],
                    ],
                },
                2: {
                    title: 'Auditor Dashboard',
                    subtitle: 'Your assigned audits, corrective actions, and evidence.',
                    checksUrl: '/audits',
                    cards: [
                        ['totalChecks', 'Total Checks', 'clipboard-check'],
                        ['compliantChecks', 'Compliant', 'circle-check'],
                        ['openCars', 'Open CARs', 'circle-alert'],
                        ['closedCars', 'Closed CARs', 'archive-check'],
                        ['nonconformities', 'Nonconformities', 'triangle-alert'],
                        ['pendingChecks', 'Pending Checks', 'clock-3'],
                    ],
                    actions: [
                        ['Historical Compliance Records', '/auditor/historical-records', 'history'],
                        ['My Assigned Audits', '/audits', 'clipboard-list'],
                        ['Corrective Actions', '/auditor/corrective-actions', 'file-warning'],
                        ['Archive Review', '/auditor/documents', 'archive'],
                    ],
                },
                3: {
                    title: 'My Dashboard',
                    subtitle: 'Your compliance findings, evidence, and recent updates.',
                    checksUrl: '/auditee/my-findings',
                    cards: [
                        ['totalChecks', 'My Checks', 'clipboard-check'],
                        ['openCars', 'Open Issues', 'circle-alert'],
                        ['inProgressCars', 'In Progress', 'clock-3'],
                        ['closedCars', 'Closed', 'circle-check'],
                    ],
                    actions: [
                        ['My Findings', '/auditee/my-findings', 'clipboard-list'],
                        ['Upload files', '/auditee/documents', 'upload-cloud'],
                        ['My Archives', '/auditee/documents', 'archive'],
                        ['Notifications', '/auditee/notifications', 'bell'],
                    ],
                },
            };
            const config = roleConfig[this.roleId];
            this.title = heading || config.title;
            this.subtitle = subheading || config.subtitle;
            this.checksUrl = config.checksUrl;
            this.cards = config.cards.map(([key, label, icon]) => ({ key, label, icon }));
            this.actions = config.actions.map(([label, href, icon]) => ({ label, href, icon }));

            try {
                const checksRequest = axios.get(apiPath('compliance-checks'), {
                    params: this.roleId === 0 ? { result: 'non_compliant', perPage: 5 } : { perPage: 5 },
                });
                if (this.roleId <= 1) {
                    const { data } = await axios.get(apiPath('reports'));
                    this.stats = data.data || {};
                    this.reportData = data.data || null;
                    const checks = await checksRequest;
                    this.recentChecks = responseData(checks);
                } else {
                    const checkFilters = [
                        {},
                        { result: 'compliant' },
                        { correctiveStatus: 'open' },
                        { correctiveStatus: 'in_progress' },
                        { correctiveStatus: 'closed' },
                        { overdue: true },
                    ];
                    const [checksResponse, ...counts] = await Promise.all([
                        checksRequest,
                        ...checkFilters.map((params) => axios.get(apiPath('compliance-checks'), { params: { ...params, perPage: 1 } })),
                    ]);
                    const keys = ['totalChecks', 'compliantChecks', 'openCars', 'inProgressCars', 'closedCars', 'openOverSevenDays'];
                    this.stats = Object.fromEntries(keys.map((key, index) => [key, counts[index].data.meta?.total || 0]));
                    this.stats.complianceRate = this.stats.totalChecks === 0
                        ? 0
                        : Math.round((this.stats.compliantChecks / this.stats.totalChecks) * 1000) / 10;
                    this.recentChecks = responseData(checksResponse);
                    if (this.roleId === 2) {
                        const metrics = await axios.get(apiPath('auditor/metrics'));
                        Object.assign(this.stats, metrics.data.data);
                    }
                }
            } catch (error) {
                this.error = responseMessage(error, 'Unable to load dashboard data. Please try again.');
            } finally {
                this.loading = false;
                this.$nextTick(() => window.renderIcons?.());
            }
        },
    }));

    Alpine.data('forgotPasswordPage', () => ({
        email: '',
        loading: false,
        submitted: false,
        error: null,
        watch: null,
        watchTimer: null,
        checkingReset: false,
        resetStatus: 'pending',
        destroy() { window.clearInterval(this.watchTimer); },
        async checkReset() {
            if (!this.watch || this.checkingReset) return;
            this.checkingReset = true;
            try {
                const { data } = await axios.post(apiPath('auth/password-reset-status'), { watch: this.watch });
                this.resetStatus = data.status;
                if (data.status === 'completed') {
                    window.clearInterval(this.watchTimer);
                    window.location.assign(window.tabUrl('/login?reset=success'));
                } else if (data.status === 'expired') window.clearInterval(this.watchTimer);
            } catch { /* Keep the inbox view usable during a temporary connection failure. */ }
            finally { this.checkingReset = false; }
        },
        async submit() {
            if (this.loading) return;
            this.loading = true;
            this.error = null;
            try {
                await axios.get('/sanctum/csrf-cookie');
                const { data } = await axios.post(apiPath('auth/forgot-password'), { email: this.email });
                this.submitted = true;
                window.notify?.(data.message, 'info');
                this.watch = data.watch;
                this.resetStatus = 'pending';
                window.clearInterval(this.watchTimer);
                this.watchTimer = window.setInterval(() => this.checkReset(), 5000);
            } catch (error) {
                this.error = responseMessage(error, 'We could not submit your request. Please try again.');
            } finally {
                this.loading = false;
            }
        },
    }));

    Alpine.data('checkCreatePage', () => ({
        departments: [],
        auditees: [],
        departmentId: '',
        auditeeId: '',
        referenceStandard: 'ARTA-3days',
        result: 'compliant',
        remarks: '',
        loading: true,
        saving: false,
        error: null,
        async init() {
            try {
                const [departments, auditees] = await Promise.all([
                    axios.get(apiPath('directory/departments'), { params: { perPage: 100 } }),
                    axios.get(apiPath('directory/auditees'), { params: { perPage: 100 } }),
                ]);
                this.departments = responseData(departments);
                this.auditees = responseData(auditees);
            } catch (error) {
                this.error = responseMessage(error, 'Unable to load departments or auditees.');
            } finally {
                this.loading = false;
            }
        },
        async submit() {
            this.saving = true;
            this.error = null;
            try {
                const { data } = await axios.post(apiPath('compliance-checks'), {
                    departmentId: this.departmentId,
                    auditeeId: this.auditeeId,
                    referenceStandard: this.referenceStandard,
                    result: this.result,
                    remarks: this.remarks,
                });
                window.location.assign(window.tabUrl(`/auditor/checks/${data.data._id}`));
            } catch (error) {
                this.error = responseMessage(error, 'Could not create the compliance check.');
            } finally {
                this.saving = false;
            }
        },
    }));

    Alpine.data('checkDetailsPage', ({ id }) => ({
        id,
        check: null,
        loading: true,
        error: null,
        fields: [
            ['departmentName', 'Department'],
            ['auditeeName', 'Auditee'],
            ['auditorName', 'Auditor'],
            ['referenceStandard', 'Reference standard'],
            ['result', 'Result'],
            ['correctiveStatus', 'Corrective status'],
            ['createdAt', 'Created'],
        ].map(([key, label]) => ({ key, label })),
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const { data } = await axios.get(apiPath(`compliance-checks/${encodeURIComponent(this.id)}`));
                this.check = data.data;
            } catch (error) {
                this.error = responseMessage(error, 'Unable to load this compliance check.');
            } finally {
                this.loading = false;
            }
        },
    }));


});
