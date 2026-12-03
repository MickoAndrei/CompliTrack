(() => {
    const preferenceKey = 'complitrack.sidebar.collapsed';
    const mobile = matchMedia('(max-width: 767px)');
    let collapsed = matchMedia('(min-width: 768px) and (max-width: 1023px)').matches;
    try {
        const saved = localStorage.getItem(preferenceKey);
        if (saved !== null) collapsed = saved === 'true';
    } catch (_) {}

    // Apply the saved width before the page paints, even while Alpine is loading.
    document.documentElement.dataset.sidebarCollapsed = String(collapsed);

    window.sidebarNavigation = () => ({
        sidebarCollapsed: collapsed,
        sidebarOpen: false,
        isMobile: mobile.matches,
        openGroup: null,
        get sidebarCompact() { return !this.isMobile && this.sidebarCollapsed; },
        get sidebarExpanded() { return this.isMobile ? this.sidebarOpen : !this.sidebarCollapsed; },
        init() {
            try { this.openGroup = localStorage.getItem('complitrack.sidebar.group'); } catch (_) {}
            const active = this.$el.querySelector('.sidebar-group .sidebar-sub-link.active');
            if (active) this.openGroup = active.closest('.sidebar-group').querySelector('.sidebar-group-toggle').getAttribute('aria-controls').replace('sidebar-group-', '');
            this.onViewportChange = () => {
                const focusWasInSidebar = this.$refs.sidebar.contains(document.activeElement);
                this.isMobile = mobile.matches;
                this.sidebarOpen = false;
                document.body.classList.remove('sidebar-drawer-lock');
                if (this.isMobile && focusWasInSidebar) this.$nextTick(() => this.$refs.sidebarMenu?.focus());
                else if (!this.isMobile && document.activeElement === this.$refs.sidebarMenu) this.$nextTick(() => (this.sidebarExpanded ? this.$refs.sidebarToggle : this.$refs.sidebarLogo)?.focus());
            };
            mobile.addEventListener('change', this.onViewportChange);
        },
        destroy() {
            mobile.removeEventListener('change', this.onViewportChange);
            document.body.classList.remove('sidebar-drawer-lock');
        },
        setSidebarExpanded(expanded) {
            if (this.sidebarExpanded === expanded) return;
            const sidebar = this.$refs.sidebar;
            const menu = this.$refs.sidebarMenu;
            if (this.isMobile) {
                this.sidebarOpen = expanded;
                document.body.classList.toggle('sidebar-drawer-lock', expanded);
                this.$nextTick(() => (expanded ? sidebar.querySelector('.sidebar-header-toggle') : menu)?.focus());
                return;
            }
            this.sidebarCollapsed = !expanded;
            collapsed = this.sidebarCollapsed;
            document.documentElement.dataset.sidebarCollapsed = String(this.sidebarCollapsed);
            try { localStorage.setItem(preferenceKey, String(this.sidebarCollapsed)); } catch (_) {}
            this.$nextTick(() => sidebar.querySelector(expanded ? '.sidebar-header-toggle' : '.sidebar-logo-open')?.focus());
        },
        dismissSidebar() {
            if (this.isMobile && this.sidebarOpen) this.setSidebarExpanded(false);
        },
        trapSidebarFocus(event) {
            if (!this.isMobile || !this.sidebarOpen || event.key !== 'Tab') return;
            const controls = [...this.$refs.sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex="0"]')]
                .filter(element => element.checkVisibility() && !element.closest('[inert]'));
            const first = controls[0], last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        },
        toggleGroup(group) {
            if (this.sidebarCompact) {
                this.setSidebarExpanded(true);
            }
            this.openGroup = this.openGroup === group ? null : group;
            try { localStorage.setItem('complitrack.sidebar.group', this.openGroup || ''); } catch (_) {}
        }
    });
})();
