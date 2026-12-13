import { onDocumentReady } from './dom-ready.js';

export function assignedAuditFilters({ root, document, window, fetch, DOMParser }) {
    const form = root.querySelector('[data-my-audit-filters]');
    const results = root.querySelector('[data-my-audit-results]');
    const loading = root.querySelector('[data-my-audit-loading]');
    const error = root.querySelector('[data-my-audit-error]');
    const message = root.querySelector('[data-my-audit-error-text]');
    if (!form || !results) return;
    let pending, timer, retryUrl, disposed = false;
    const sync = url => {
        ['search', 'departmentId', 'status'].forEach(name => {
            const field = form.querySelector(`[name="${name}"]`);
            if (field) field.value = url.searchParams.get(name) || '';
        });
        for (const tab of results.querySelectorAll('.maa-pills a')) {
            if ((new URL(tab.href).searchParams.get('status') || '') === (url.searchParams.get('status') || '')) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        }
    };
    const load = async (value, history = true, animateTab = false) => {
        clearTimeout(timer);
        const url = new URL(value, window.location.href);
        pending?.abort();
        const request = new AbortController(); pending = request; retryUrl = url;
        sync(url);
        if (animateTab) {
            loading.hidden = true; results.querySelector('[data-my-audit-content]').hidden = false;
        } else {
            loading.hidden = false; results.querySelector('[data-my-audit-content]').hidden = true;
        }
        error.hidden = true; results.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal, credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) throw Error('Assignments unavailable');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.querySelector('[data-my-audit-results]');
            if (!next) throw Error('Assignments missing');
            if (disposed || request.signal.aborted || pending !== request) return;
            results.replaceChildren(...next.childNodes);
            sync(url);
            if (history && url.href !== window.location.href) window.history.pushState(window.history.state, '', url);
            window.renderIcons?.();
        } catch {
            if (disposed || request.signal.aborted || pending !== request) return;
            sync(new URL(window.location.href));
            message.textContent = 'Assigned audits could not be updated. Your previous results are still shown.';
            error.hidden = false;
        } finally {
            if (!disposed && pending === request) { loading.hidden = true; results.querySelector('[data-my-audit-content]').hidden = false; results.setAttribute('aria-busy', 'false'); }
        }
    };
    const submit = event => {
        event?.preventDefault();
        const url = new URL(form.getAttribute('action'), window.location.href);
        // Preserve the browser-tab session context without carrying unrelated query parameters.
        const tab = new URL(window.location.href).searchParams.get('_tab');
        if (tab) url.searchParams.set('_tab', tab);
        for (const name of ['search', 'departmentId', 'status']) {
            const field = form.querySelector(`[name="${name}"]`);
            const value = field?.value.trim(); if (value) url.searchParams.set(name, value);
        }
        return load(url);
    };
    const navigate = event => {
        const reset = event.target.closest('[data-my-audit-reset]');
        if (reset) {
            event.preventDefault();
            for (const name of ['search', 'departmentId', 'status']) {
                const field = form.querySelector(`[name="${name}"]`);
                if (field) field.value = '';
            }
            return submit();
        }
        const link = event.target.closest('a[href]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.origin !== window.location.origin || url.pathname !== '/audits') return;
        event.preventDefault(); return load(url, true, !!link.closest('.maa-pills'));
    };
    form.addEventListener('submit', submit);
    form.querySelector('[name="search"]')?.addEventListener('input', () => {
        pending?.abort(); pending = undefined;
        loading.hidden = false; results.querySelector('[data-my-audit-content]').hidden = true; results.setAttribute('aria-busy', 'false');
        clearTimeout(timer); timer = setTimeout(submit, 300);
    });
    for (const name of ['departmentId', 'status']) form.querySelector(`[name="${name}"]`)?.addEventListener('change', submit);
    root.addEventListener('click', navigate);
    root.querySelector('[data-my-audit-retry]').addEventListener('click', () => retryUrl && load(retryUrl));
    const pop = () => load(window.location.href, false);
    window.addEventListener('popstate', pop);
    const dispose = () => { disposed = true; pending?.abort(); clearTimeout(timer); window.removeEventListener('popstate', pop); };
    window.addEventListener('pagehide', dispose, { once: true });
    return { load, dispose };
}

if (typeof document !== 'undefined') onDocumentReady(() => {
    const root = document.querySelector('[data-my-audits]');
    if (root) {
        const component = assignedAuditFilters({ root, document, window, fetch: window.fetch.bind(window), DOMParser });
        const timer = window.setInterval(() => {
            if (!document.hidden && !document.querySelector('dialog[open]') &&
                !document.activeElement?.matches('input, textarea, select') &&
                root.querySelector('[data-my-audit-results]')?.getAttribute('aria-busy') !== 'true') component?.load(window.location.href, false);
        }, 30000);
        window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
    }
});
