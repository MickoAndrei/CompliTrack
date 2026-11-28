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
        selected: Math.max(0, Math.min(Math.max(0, count - 1), Number.parseInt(rawItem, 10) || 0)),
        panel: panel === 'evidence' ? 'evidence' : 'evaluation' };
}

export function auditWorkspace(count) {
    return {
        ...workspaceLocation(window.location.hash, count), count, search: '', dirty: new Set(), saving: false,
        savedResults: [], draftResults: [], requestDetail: '', questionAuditee: '', questionGroup: '', group: '', groupOpen: false, groupTab: 'checklist', groups: {}, auditees: [], itemGroups: [], groupOpener: null, itemOpener: null, question: '', reference: '', editing: -1, method: 'digital', evidenceTarget: -1, opener: null, root: null,
        init() {
            this.root = this.$el;
            this.groups = JSON.parse(this.root.dataset.groups || '{}');
            this.auditees = JSON.parse(this.root.dataset.auditees || '[]');
            this.itemGroups = JSON.parse(this.root.dataset.itemGroups || '[]');
            this.savedResults = JSON.parse(this.root.dataset.results || '[]');
            this.draftResults = JSON.parse(this.root.dataset.draftResults || this.root.dataset.results || '[]');
            const resume = this.root.dataset.resumeGroup;
            let savedContext = null;
            try { const key = this.contextKey(); savedContext = JSON.parse(sessionStorage.getItem(key) || 'null'); sessionStorage.removeItem(key); } catch { /* Storage may be unavailable. */ }
            if (!this.root.dataset.recovery) this.$nextTick(() => {
                const context = savedContext && Date.now() - savedContext.at < 120000 ? savedContext : null;
                if (resume && this.groups[resume]) {
                    const item = context?.group === resume ? context.selected : null;
                    this.openGroup(resume, item); this.panel = context?.group === resume ? context.panel : 'evaluation';
                } else if (context?.group && this.groups[context.group]) {
                    this.openGroup(context.group, context.selected); this.groupTab = context.groupTab; this.panel = context.panel;
                    this.requestDetail = context.requestDetail || '';
                } else if (context?.tab === 'requests') {
                    this.go('requests'); this.requestDetail = context.requestDetail || '';
                } else if (/^#checklist\/\d+/.test(window.location.hash) && this.groups[this.itemGroups[this.selected]]) {
                    const panel = this.panel; this.openGroup(this.itemGroups[this.selected],this.selected); this.panel = panel;
                }
            });
            this.stopHistoryViewport = workspaceHistoryViewport(this.root);
            this.method = this.root.dataset.oldMethod || 'digital';
            this.onHash = () => {
                const next = workspaceLocation(window.location.hash, count);
                const itemLink = /^#checklist\/\d+/.test(window.location.hash);
                if (!this.groupOpen) {
                    Object.assign(this, next);
                    if (itemLink && this.groups[this.itemGroups[next.selected]]) {
                        this.openGroup(this.itemGroups[next.selected], next.selected);
                        this.panel = next.panel;
                    }
                } else if (next.tab === 'checklist' && this.itemGroups[next.selected] === this.group) {
                    Object.assign(this, next);
                    if (itemLink) this.showItemDialog();
                }
            };
            this.onLeave = event => { if (this.dirty.size && !this.saving) { event.preventDefault(); event.returnValue = ''; } };
            window.addEventListener('hashchange', this.onHash);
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
                let initial = this.fingerprint(form);
                this.$nextTick(() => { if (!this.dirty.has(form)) initial = this.fingerprint(form); });
                const change = () => {
                    const next = new Set(this.dirty);
                    if (this.fingerprint(form) === initial) next.delete(form); else next.add(form);
                    this.dirty = next;
                };
                form.addEventListener('workspace:reset-baseline', () => {
                    initial = this.fingerprint(form);
                    const next = new Set(this.dirty); next.delete(form); this.dirty = next;
                });
                form.addEventListener('input', change);
                form.addEventListener('change', change);
                form.addEventListener('submit', event => {
                    if (this.saving) { event.preventDefault(); return; }
                    if (form.querySelector('[name="action"]')?.value === 'create_checklist') {
                        const code = form.querySelector('[name="documentCode"]');
                        if (this.isDuplicateChecklistCode(code?.value)) {
                            event.preventDefault();
                            this.root.querySelectorAll('dialog[open]').forEach(dialog => dialog.close());
                            this.groupOpen = false;
                            this.selected = -1;
                            const requests = this.root.querySelector('#evidence-requests');
                            const requestSlot = this.root.querySelector('[data-global-request-slot]');
                            if (requests && requestSlot) requestSlot.append(requests);
                            window.notify('A checklist for this document already exists.', 'error');
                            return;
                        }
                    }
                    const others = [...this.dirty].some(entry => entry !== form);
                    if ((others && !window.confirm('Other forms contain unsaved changes. Continue and discard those changes?')) ||
                        (form.dataset.confirm && !window.confirm(form.dataset.confirm))) { event.preventDefault(); return; }
                    this.rememberContext(form);
                    this.saving = true;
                });
            });
            const recovery = this.root.dataset.recovery;
            if (recovery) this.$nextTick(() => {
                if (recovery === 'create_checklist') {
                    this.tab = 'checklist';
                    history.replaceState(null, '', window.location.pathname + window.location.search);
                    return;
                }
                if (recovery === 'add') this.go('checklist');
                else this.go(recovery === 'interview' ? 'interviews' : ['request','request_review','request_publish'].includes(recovery) ? 'requests' : ['submit', 'accept', 'return'].includes(recovery) ? 'review' : 'checklist', Number(this.root.dataset.oldItem) || 0);
                if (['add','edit','evaluate','evidence'].includes(recovery)) { const g = this.root.dataset.resumeGroup || this.itemGroups[this.selected]; if (this.groups[g]) this.openGroup(g, recovery === 'add' ? null : this.selected); }
                if (recovery === 'request') { const option = [...this.root.querySelectorAll('#workspace-request-dialog [name=itemId] option')].find(o => o.value === this.root.dataset.oldRequestItem); if (option && this.groups[option.dataset.group]) { this.openGroup(option.dataset.group); this.groupTab = 'requests'; } }
                if (['request_review','request_publish'].includes(recovery)) { const context = savedContext; if (context?.group && this.groups[context.group]) { this.openGroup(context.group); this.groupTab = 'requests'; } this.openRequestDetail(this.root.dataset.oldRequestId || context?.requestDetail || ''); }
                const id = { add: 'question', edit: 'question', evidence: 'evidence', interview: 'interview', request: 'request' }[recovery];
                if (id) {
                    if (recovery === 'evidence') this.panel = 'evidence';
                    this.editing = recovery === 'edit' ? this.selected : -1; this.questionGroup = this.group; this.questionAuditee = this.root.dataset.oldAuditee || '';
                    this.question = this.root.dataset.oldQuestion || '';
                    this.reference = this.root.dataset.oldReference || '';
                    this.openModal(id);
                }
            });
        },
        requestRecipientAllowed(itemId, personId) {
            const option = [...this.root.querySelectorAll('#workspace-request-dialog [name=itemId] option')].find(o => o.value === itemId);
            if (!option || (this.groupOpen && option.dataset.group !== this.group)) return false;
            if (option.dataset.auditee) return option.dataset.auditee === personId;
            return option.dataset.group === 'legacy' || !!this.groups[option.dataset.group]?.auditees.some(p => p.id === personId);
        },
        isDuplicateChecklistCode(code) {
            const normalized = String(code || '').trim().toLowerCase();
            return normalized !== '' && Object.entries(this.groups).some(([id, group]) =>
                id !== 'legacy' && String(group.code || '').trim().toLowerCase() === normalized);
        },
        remarkPlaceholder(result) { return ({N:'Describe the unmet requirement, evidence reviewed, and discrepancies identified.', C:'Describe how the requirement was satisfied, the evidence reviewed, and what was verified.', O:'Describe the observed condition and potential areas for improvement.'})[result] || 'Select a compliance result and record factual audit remarks.'; },
        openGroup(id, item = null) {
            if (!this.groups[id]) return;
            this.group = id; this.groupTab = 'checklist'; this.search = ''; this.requestDetail = '';
            this.selected = item !== null && this.itemGroups[item] === id ? item : -1;
            this.panel = 'evaluation'; this.tab = 'checklist'; this.groupOpen = true;
            const requests = this.root.querySelector('#evidence-requests');
            if (requests) this.root.querySelector('[data-dpm-request-slot]').append(requests);
            const dialog = this.root.querySelector('#workspace-dpm-dialog');
            if (!dialog.open) { this.groupOpener = document.activeElement; dialog.showModal(); }
            if (this.selected >= 0) this.showItemDialog();
        },
        closeGroup() {
            const dialog = this.root.querySelector('#workspace-dpm-dialog');
            dialog.close(); this.groupOpen = false; this.selected = -1; this.panel = 'evaluation'; history.replaceState(null,'','#checklist');
            const requests = this.root.querySelector('#evidence-requests');
            if (requests) this.root.querySelector('[data-global-request-slot]').append(requests);
            this.requestDetail = ''; this.groupOpener?.focus();
        },
        groupTotal(id) { return this.itemGroups.filter(g => g === id).length; },
        groupCount(id, result) { return this.itemGroups.filter((g,i) => g === id && (this.draftResults[i] || 'pending') === result).length; },
        hasMatches() { return [...this.root.querySelectorAll('tr[data-search]')].some(row => row.dataset.search && row.querySelector('[data-result], .aw-badge') && this.matches(row.dataset.search) && this.itemGroups[Number(row.dataset.itemIndex)] === this.group); },
        openItem(index, panel = 'evaluation') {
            if (this.itemGroups[index] !== this.group) return;
            this.go('checklist', index, panel);
        },
        showItemDialog() {
            const dialog = this.root.querySelector('#workspace-item-dialog');
            if (dialog && !dialog.open) { this.itemOpener = document.activeElement; dialog.showModal(); }
        },
        openRequestDetail(id) {
            this.requestDetail = id;
            this.$nextTick(() => this.root.querySelector(`#evidence-request-${CSS.escape(id)}`)?.scrollIntoView({block:'nearest',behavior:'smooth'}));
        },
        closeItem() {
            const dialog = this.root.querySelector('#workspace-item-dialog');
            if (dialog?.open) dialog.close();
            this.selected = -1; this.panel = 'evaluation'; history.replaceState(null, '', '#checklist');
            if (this.itemOpener?.isConnected) this.itemOpener.focus();
        },
        chooseResult(index, value) {
            if (!['N','C','O'].includes(value) || this.itemGroups[index] !== this.group) return;
            this.draftResults[index] = value;
            this.openItem(index);
            this.$nextTick(() => { const form = this.root.querySelector(`#aw-evaluation-form-${index}`); form?.dispatchEvent(new Event('change',{bubbles:true})); });
        },
        canSaveItem() { const form = this.root?.querySelector(`#aw-evaluation-form-${this.selected}`); return !!form && !form.querySelector('fieldset')?.disabled && !this.saving; },
        saveItem() { if (this.canSaveItem()) this.root.querySelector(`#aw-evaluation-form-${this.selected}`).requestSubmit(); },
        contextKey() { return `complitrack:audit-workspace:${window.location.pathname}`; },
        rememberContext(form) {
            if (!this.groupOpen && this.tab !== 'requests') return;
            const data = new FormData(form);
            const action = data.get('action') || data.get('workspaceAction') || '';
            const selected = ['evaluate','evidence','edit'].includes(action) ? Number(data.get('item')) : null;
            try { sessionStorage.setItem(this.contextKey(), JSON.stringify({at:Date.now(), group:this.groupOpen ? this.group : '', tab:this.tab, groupTab:this.groupTab, selected, panel:this.panel, requestDetail:this.requestDetail})); } catch { /* Keep native form submission working. */ }
        },
        fingerprint(form) { return new URLSearchParams(new FormData(form)).toString(); },
        go(tab, item = this.selected, panel = this.panel) {
            this.tab = tab; this.selected = item; this.panel = panel;
            if (tab === 'checklist' && this.groupOpen) this.groupTab = 'checklist';
            if (tab === 'checklist' && this.itemGroups[item] && this.groups[this.itemGroups[item]] && !this.groupOpen && arguments.length > 1) this.openGroup(this.itemGroups[item], item);
            if (tab === 'checklist' && this.groupOpen && arguments.length > 1 && this.itemGroups[item] === this.group) this.showItemDialog();
            this.panel = panel;
            const hash = tab === 'checklist' && arguments.length === 1 ? '#checklist' : `#${tab}/${item}/${panel}`;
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
        openModal(name) {
            if (name === 'request') {
                const form = this.root.querySelector('#workspace-request-dialog form');
                const select = form?.querySelector('[name=itemId]');
                if (select && this.groupOpen) {
                    const current = select.selectedOptions[0];
                    if (current && current.dataset.group !== this.group && this.dirty.has(form)) {
                        if (!window.confirm('Discard the unsaved evidence request for the previous checklist?')) return;
                        form.reset(); const next = new Set(this.dirty); next.delete(form); this.dirty = next;
                    }
                    const wasDirty = this.dirty.has(form);
                    const recoveryItem = this.root.dataset.recovery === 'request' ? this.root.dataset.oldRequestItem : '';
                    const option = [...select.options].find(o => o.value === recoveryItem && o.dataset.group === this.group)
                        || (current?.dataset.group === this.group ? current : null)
                        || [...select.options].find(o => o.dataset.group === this.group);
                    if (!option) return;
                    select.value = option.value; select.dispatchEvent(new Event('change', { bubbles: true }));
                    if (!wasDirty) form.dispatchEvent(new Event('workspace:reset-baseline'));
                }
            }
            if (name === 'evidence') {
                const form = this.root.querySelector('#workspace-evidence-dialog form');
                if (this.evidenceTarget >= 0 && this.evidenceTarget !== this.selected) {
                    if (this.dirty.has(form) && !window.confirm('Discard the unsaved evidence review for the previous item?')) return;
                    form.reset(); this.method = 'digital';
                    const next = new Set(this.dirty); next.delete(form); this.dirty = next;
                }
                this.evidenceTarget = this.selected;
            }
            this.opener = document.activeElement;
            this.root.querySelector(`#workspace-${name}-dialog`)?.showModal();
        },
        closeModal(event) {
            const dialog = event.target.closest('dialog');
            dialog.close(); this.opener?.focus();
        },
        prepare(index = -1, question = '', reference = '') {
            const form = this.root.querySelector('#workspace-question-dialog form');
            const changedTarget = this.editing !== index || this.questionGroup !== this.group;
            if (this.dirty.has(form) && changedTarget && !window.confirm('Discard the unsaved checklist question for the previous item or document?')) return;
            if (!this.dirty.has(form) || changedTarget) {
                this.editing = index; this.questionGroup = this.group; this.question = question; this.reference = reference; this.questionAuditee = '';
                const next = new Set(this.dirty); next.delete(form); this.dirty = next;
            }
            this.openModal('question');
        },
        destroy() { this.stopHistoryViewport?.(); window.removeEventListener('hashchange', this.onHash); window.removeEventListener('beforeunload', this.onLeave); },
    };
}

if (typeof document !== 'undefined') document.addEventListener('alpine:init', () => window.Alpine.data('auditWorkspace', auditWorkspace));
