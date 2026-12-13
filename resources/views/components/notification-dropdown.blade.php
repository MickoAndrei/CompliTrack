@props(['notificationsUrl' => '/auditee/notifications', 'compact' => false])
<div x-cloak x-show="open" class="header-notification-panel notification-action-center" role="dialog" aria-label="Notification Action Center" :aria-busy="loading">
    <header>
        <i data-lucide="activity" aria-hidden="true"></i><h2>Action Center</h2>
        <span class="notification-action-unread" x-text="`${badgeCount()} unread`" aria-live="polite"></span>
        <button type="button" @click="markAllRead()" :disabled="loading || markingRead || badgeCount() === 0">Read all</button>
        <button type="button" @click="requestClearNotifications()" :disabled="loading || markingRead || previewItems().length === 0">Clear all</button>
        <button type="button" @click="close()" aria-label="Close notifications">×</button>
    </header>
    <div class="notification-clear-confirm" x-show="clearConfirmOpen" x-cloak role="alertdialog" aria-label="Confirm clear notifications">
        <p>Clear notifications from this inbox? Related audit tasks and records will stay unchanged.</p>
        <div><button type="button" @click="clearConfirmOpen = false">Keep notifications</button><button type="button" class="is-danger" @click="clearNotifications()" :disabled="markingRead">Clear inbox</button></div>
    </div>
    <div class="notification-action-summary" aria-label="Notification summary">
        <span><strong x-text="actionRequiredCount">0</strong> Requires Action</span>
        <span><strong x-text="badgeCount()">0</strong> Unread Notifications</span>
    </div>
    <div class="notification-action-filters" role="group" aria-label="Filter notifications">
        <button type="button" @click="setNotificationFilter('all')" :aria-pressed="notificationFilter === 'all'" :class="{'is-active': notificationFilter === 'all'}">All</button>
        <button type="button" @click="setNotificationFilter('action')" :aria-pressed="notificationFilter === 'action'" :class="{'is-active': notificationFilter === 'action'}">Action Required</button>
        <button type="button" @click="setNotificationFilter('unread')" :aria-pressed="notificationFilter === 'unread'" :class="{'is-active': notificationFilter === 'unread'}">Unread</button>
    </div>
    <div x-show="initialNotificationLoading" role="status" class="header-notification-loading">
        <span class="sr-only">Loading notifications…</span>
        <template x-for="row in previewLimit()" :key="row"><div class="header-notification-skeleton" aria-hidden="true"><span></span><span></span><span></span></div></template>
    </div>
    <div x-show="!initialNotificationLoading" class="header-notification-content" :class="{ 'is-empty': !error && visibleNotifications().length === 0 }">
        <p x-page-notice x-show="error" role="alert" class="header-notification-error" x-text="error"></p>
        <div x-show="!error && visibleNotifications().length === 0" class="header-notification-empty">
            <i data-lucide="circle-check" aria-hidden="true"></i>
            <p x-text="notificationFilter === 'action' ? 'No open tasks require your action.' : (notificationFilter === 'unread' ? 'You have no unread notifications.' : 'You’re all caught up.')"></p>
        </div>
        <template x-for="item in visibleNotifications().slice((previewPage - 1) * previewLimit(), previewPage * previewLimit())" :key="item.kind + item.record._id">
            <button type="button" class="header-notification-item" @click="openNotification(item.record)" :disabled="openingNotificationId !== null" :title="item.record.message" :class="{'is-unread': !item.record.isRead, 'is-action-required': item.record.actionRequired}">
                <span class="header-notification-item-icon" aria-hidden="true"><i :data-lucide="item.record.category === 'Evidence' ? 'file-check-2' : (item.record.category === 'Audit' ? 'clipboard-check' : (item.record.category === 'Corrective action' ? 'shield-alert' : (item.record.category === 'Announcement' ? 'megaphone' : 'bell')))"></i></span>
                <span class="header-notification-item-copy">
                    <strong x-text="item.record.title"></strong>
                    <span x-text="item.record.message"></span>
                    <span class="notification-action-meta"><time :datetime="item.record.createdAt" x-text="formatActivityTime(item.record.createdAt)"></time><span x-show="item.record.actionRequired" x-text="openingNotificationId === item.record._id ? 'Opening…' : item.record.actionLabel"></span><span x-show="!item.record.actionRequired && !item.record.isRead">Unread</span></span>
                </span>
                <i class="notification-action-arrow" data-lucide="arrow-up-right" aria-hidden="true"></i>
            </button>
        </template>
    </div>
    <footer x-show="previewPages() > 1">
        <button type="button" @click="previewPage--" :disabled="loading || previewPage <= 1" aria-label="Previous notifications">Previous</button>
        <span x-text="`${previewPage} / ${previewPages()}`"></span>
        <button type="button" @click="previewPage++" :disabled="loading || previewPage >= previewPages()" aria-label="Next notifications">Next</button>
    </footer>
    <footer class="notification-action-footer"><a href="{{ $notificationsUrl }}">View all notifications</a></footer>
</div>
