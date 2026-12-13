const tabs = ['overview', 'checklist', 'requests', 'interviews', 'review'];

export function workspaceHistoryViewport(root) {
    const readiness = root.querySelector('[data-submission-readiness]');
    const card = root.querySelector('.aw-history');
    const viewport = root.querySelector('.aw-history-scroll');
    const timeline = root.querySelector('.aw-timeline');
    if (!readiness || !card || !viewport || !timeline) return () => {};
    const resize = () => {
        if (!readiness.getClientRects().length) return;
        const nodes = [...timeline.querySelectorAll('.aw-event')];
        const fifth = nodes[Math.min(4, nodes.length - 1)];
        const style = window.getComputedStyle(card);
        const available = readiness.getBoundingClientRect().height
            - (viewport.getBoundingClientRect().top - card.getBoundingClientRect().top)
            - parseFloat(style.paddingBottom) - parseFloat(style.borderBottomWidth);
        const fiveNodes = fifth ? fifth.getBoundingClientRect().bottom - timeline.getBoundingClientRect().top + 6 : available;
        viewport.style.maxHeight = `${Math.max(48, Math.min(available, fiveNodes))}px`;
    };
    const observer = new ResizeObserver(resize);
    observer.observe(readiness);
    observer.observe(timeline);
    window.addEventListener('resize', resize);
    resize();
    return () => { observer.disconnect(); window.removeEventListener('resize', resize); };
}

export function workspaceLocation(hash, count) {
    const [section, rawItem, panel] = hash.replace(/^#/, '').split('/');
    return { tab: section === 'evidence-requests' ? 'requests' : tabs.includes(section) ? section : 'checklist',
        requestId: section === 'evidence-requests' && /^[a-f0-9-]{36}$/i.test(rawItem || '') ? rawItem : null,
        selected: Math.max(0, Math.min(Math.max(0, count - 1), Number.parseInt(rawItem, 10) || 0)),
        panel: panel === 'evidence' ? 'evidence' : 'evaluation' };
}

export function auditWorkspace(count) {
    return {
        ...workspaceLocation(window.location.hash, count), count, search: '', dirty: new Set(), saving: false,
        question: '', criteria: '', expectedEvidence: '', referenceRevisionIds: [], editing: -1, method: 'digital', evidenceTarget: -1, opener: null, root: null,
        auditId: '', itemIds: [], evidenceCounts: {}, evidenceFiles: [], evidenceResponses: [], evidenceItem: null, evidencePendingCount: 0, evidenceUnavailableCount: 0,
        evidenceReadiness: {}, evidenceRequest: null,
        evidenceLoading: false, evidenceLoaded: false, evidenceError: '', evidenceActionMessages: {}, reviewingAttachment: null, version: 0,
        init() {
            this.root = this.$el;
            this.auditId = this.root.dataset.auditId;
            this.itemIds = JSON.parse(this.root.dataset.itemIds || '[]');
            this.evidenceCounts = JSON.parse(this.root.dataset.evidenceCounts || '{}');
            this.evidenceReadiness = JSON.parse(this.root.dataset.evidenceReadiness || '{}');
            this.version = Number(this.root.dataset.version || 0);
            this.stopHistoryViewport = workspaceHistoryViewport(this.root);
            this.method = this.root.dataset.oldMethod || 'digital';
            this.onLeave = event => { if (this.dirty.size && !this.saving) { event.preventDefault(); event.returnValue = ''; } };
            this.onHash = () => {
                Object.assign(this, workspaceLocation(window.location.hash, count));
                if (this.requestId) this.$nextTick(() => {
                    const target = document.getElementById(`evidence-request-${this.requestId}`);
                    target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    target?.setAttribute('tabindex', '-1'); target?.focus({ preventScroll: true });
                });
            };
            window.addEventListener('hashchange', this.onHash);
            if (this.requestId) this.$nextTick(() => {
                const target = document.getElementById(`evidence-request-${this.requestId}`);
                target?.scrollIntoView({ block: 'center' });
                target?.setAttribute('tabindex', '-1'); target?.focus({ preventScroll: true });
            });
            window.addEventListener('beforeunload', this.onLeave);
            this.root.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('keydown', event => {
                if (event.key !== 'Tab') return;
                const controls = [...dialog.querySelectorAll('button, a[href], input, select, textarea, [tabindex]')]
                    .filter(control => !control.disabled && control.tabIndex >= 0 && control.getClientRects().length);
                const first = controls[0], last = controls.at(-1);
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
            }));
            this.root.querySelectorAll('form').forEach(form => {
                const initial = this.fingerprint(form);
                const change = () => {
                    const next = new Set(this.dirty);
                    if (this.fingerprint(form) === initial) next.delete(form); else next.add(form);
                    this.dirty = next;
                };
                form.addEventListener('input', change);
                form.addEventListener('change', change);
                form.addEventListener('submit', event => {
                    if (this.saving) { event.preventDefault(); return; }
                    const others = [...this.dirty].some(entry => entry !== form);
                    if ((others && !window.confirm('Other forms contain unsaved changes. Continue and discard those changes?')) ||
                        (form.dataset.confirm && !window.confirm(form.dataset.confirm))) { event.preventDefault(); return; }
                    this.saving = true;
                });
            });
            const recovery = this.root.dataset.recovery;
            if (recovery) this.$nextTick(() => {
                this.go(recovery === 'interview' ? 'interviews' : recovery === 'request' ? 'requests' : ['submit', 'accept', 'return'].includes(recovery) ? 'review' : 'checklist', Number(this.root.dataset.oldItem) || 0);
                const id = { add: 'question', edit: 'question', evidence: 'evidence', interview: 'interview', request: 'request' }[recovery];
                if (id) {
                    this.editing = recovery === 'edit' ? this.selected : -1;
                    this.question = this.root.dataset.oldQuestion || '';
                    this.criteria = this.root.dataset.oldCriteria || '';
                    this.expectedEvidence = this.root.dataset.oldExpectedEvidence || '';
                    try { this.referenceRevisionIds = JSON.parse(this.root.dataset.oldReferenceRevisions || '[]'); }
                    catch { this.referenceRevisionIds = []; }
                    this.openModal(id);
                }
            });
        },
        fingerprint(form) { return new URLSearchParams(new FormData(form)).toString(); },
        go(tab, item = this.selected, panel = this.panel) {
            this.tab = tab; this.selected = item; this.panel = panel;
            const hash = `#${tab}/${item}/${panel}`;
            if (window.location.hash !== hash) window.location.hash = hash;
        },
        tabKey(event) {
            const buttons = [...event.currentTarget.querySelectorAll('[role=tab]')];
            let index = buttons.indexOf(event.target);
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            index = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
            buttons[index].click(); buttons[index].focus();
        },
        matches(text) { return text.toLocaleLowerCase().includes(this.search.trim().toLocaleLowerCase()); },
        reviewCount(index) { return Number(this.evidenceCounts[index] || 0); },
        hasEvidenceReview(index) { return Boolean(this.evidenceReadiness[index]); },
        formatBytes(value) {
            const bytes = Number(value || 0);
            if (!bytes) return 'Size not recorded';
            if (bytes < 1024) return `${bytes} bytes`;
            const units = ['KB', 'MB', 'GB'];
            let size = bytes / 1024, unit = 0;
            while (size >= 1024 && unit < units.length - 1) { size /= 1024; unit++; }
            return `${size.toFixed(size >= 10 ? 0 : 1)} ${units[unit]}`;
        },
        formatDate(value) {
            if (!value) return 'Date not recorded';
            const date = new Date(value);
            return Number.isNaN(date.getTime()) ? 'Date not recorded' : new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
        },
        async loadEvidence() {
            this.evidenceRequest?.abort();
            this.evidenceLoaded = false;
            this.evidenceError = '';
            this.evidenceFiles = [];
            this.evidenceResponses = [];
            const itemId = this.itemIds[this.evidenceTarget];
            if (!itemId) {
                this.evidenceLoading = false;
                this.evidenceError = 'Checklist item is unavailable. Reload the audit and retry.';
                return;
            }

            const request = new AbortController();
            this.evidenceRequest = request;
            this.evidenceLoading = true;
            try {
                const response = await fetch(`/audits/${encodeURIComponent(this.auditId)}/items/${encodeURIComponent(itemId)}/auditee-evidence`, {
                    credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: request.signal,
                });
                const payload = await response.json();
                if (request.signal.aborted) return;
                if (!response.ok) throw new Error(payload.message || 'Evidence could not be loaded. Please retry.');
                this.evidenceFiles = payload.data.files || [];
                this.evidenceResponses = payload.data.responses || [];
                this.evidenceItem = payload.data.item || null;
                this.evidencePendingCount = Number(payload.data.pendingReviewCount || 0);
                this.evidenceUnavailableCount = Number(payload.data.unavailableCount || 0);
                this.version = Number(payload.data.version || this.version);
                this.evidenceLoaded = true;
            } catch (error) {
                if (!request.signal.aborted) {
                    this.evidenceError = error.message || 'Evidence could not be loaded. Please retry.';
                }
            } finally {
                if (this.evidenceRequest === request) {
                    this.evidenceRequest = null;
                    this.evidenceLoading = false;
                }
            }
        },
        goToEvidenceRequests(event) {
            this.closeModal(event);
            this.go('requests', this.evidenceTarget);
            this.$nextTick(() => this.root.querySelector('#aw-tab-requests')?.focus());
        },
        openEvidenceRequest() {
            const form = this.root.querySelector('#workspace-request-dialog form');
            const itemId = this.itemIds[this.selected];
            if (form && itemId && !this.dirty.has(form)) form.elements.namedItem('itemId').value = itemId;
            this.openModal('request');
        },
        async markEvidenceReviewed(file) {
            if (!file?.available || file.reviewed || this.reviewingAttachment) return;
            const target = this.evidenceTarget;
            const itemId = this.itemIds[target];
            this.reviewingAttachment = file.id;
            this.evidenceActionMessages = { ...this.evidenceActionMessages, [file.id]: '' };
            try {
                const response = await fetch(`/audits/${encodeURIComponent(this.auditId)}/items/${encodeURIComponent(itemId)}/auditee-evidence/review`, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.root.dataset.csrfToken },
                    body: JSON.stringify({ version: this.version, attachmentId: file.id, requestId: file.requestId }),
                });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'This file could not be marked reviewed. Retry after refreshing.');
                file.reviewed = true;
                file.status = 'Reviewed';
                this.version = Number(payload.version || this.version);
                this.root.querySelectorAll('input[name="version"]').forEach(input => { input.value = this.version; });
                this.evidenceCounts[target] = this.reviewCount(target) + 1;
                if (target === this.evidenceTarget && this.evidenceFiles.includes(file)) {
                    this.evidencePendingCount = Math.max(0, this.evidencePendingCount - 1);
                    if (this.evidencePendingCount === 0 && this.evidenceUnavailableCount === 0) {
                        this.evidenceReadiness[target] = true;
                    }
                }
                this.evidenceActionMessages = { ...this.evidenceActionMessages, [file.id]: payload.message || 'Attachment marked reviewed.' };
            } catch (error) {
                this.evidenceActionMessages = { ...this.evidenceActionMessages, [file.id]: error.message || 'This file could not be marked reviewed.' };
            } finally {
                this.reviewingAttachment = null;
            }
        },
        openModal(name) {
            if (name === 'evidence') {
                if (this.evidenceTarget !== this.selected) this.evidenceItem = null;
                this.evidenceTarget = this.selected;
            }
            this.opener = document.activeElement;
            this.root.querySelector(`#workspace-${name}-dialog`)?.showModal();
            if (name === 'evidence') this.loadEvidence();
        },
        closeModal(event) {
            const dialog = event.target.closest('dialog');
            if (this.dirty.has(dialog.querySelector('form')) && !window.confirm('Close this form? Your entries will be kept until you leave this page.')) return;
            if (dialog.id === 'workspace-evidence-dialog') this.evidenceRequest?.abort();
            dialog.close(); this.opener?.focus();
        },
        prepare(index = -1, question = '', criteria = '', expectedEvidence = '', referenceRevisionIds = []) {
            const form = this.root.querySelector('#workspace-question-dialog form');
            if (this.dirty.has(form) && this.editing !== index && !window.confirm('Discard the unsaved checklist question?')) return;
            if (!this.dirty.has(form) || this.editing !== index) {
                this.editing = index; this.question = question; this.criteria = criteria;
                this.expectedEvidence = expectedEvidence; this.referenceRevisionIds = [...referenceRevisionIds];
                const next = new Set(this.dirty); next.delete(form); this.dirty = next;
            }
            this.openModal('question');
        },
        destroy() {
            this.evidenceRequest?.abort();
            this.stopHistoryViewport?.();
            window.removeEventListener('hashchange', this.onHash);
            window.removeEventListener('beforeunload', this.onLeave);
        },
    };
}

if (typeof document !== 'undefined') document.addEventListener('alpine:init', () => window.Alpine.data('auditWorkspace', auditWorkspace));
