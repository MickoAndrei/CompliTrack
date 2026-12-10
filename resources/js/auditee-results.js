// Keep results filtering and pagination inside the existing, authorized card.
let pendingUrl;

async function updateResults(url, focusValue) {
    const root = document.querySelector('#auditee-results-root');
    const card = document.querySelector('#auditee-results-card');
    if (!root || !card || card.getAttribute('aria-busy') === 'true') return;
    card.querySelector('[data-results-error]').hidden = true;
    // Reserve the current card and table space while the next results are fetched.
    card.style.minHeight = `${card.getBoundingClientRect().height}px`;
    const tableWrapper = card.querySelector('.results-table-wrapper');
    tableWrapper.style.height = `${tableWrapper.getBoundingClientRect().height}px`;
    tableWrapper.style.setProperty('--results-head-height', `${card.querySelector('thead').getBoundingClientRect().height}px`);
    pendingUrl = url;
    card.setAttribute('aria-busy', 'true');
    card.querySelector('[data-results-status]').textContent = 'Loading results';
    card.querySelectorAll('button').forEach(button => { button.disabled = true; });
    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok || response.redirected) throw new Error('Results request failed');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updated = page.querySelector('#auditee-results-root');
        if (!updated || !updated.querySelector('#auditee-results-card')) throw new Error('Results view missing');
        root.replaceChildren(...updated.childNodes);
        window.renderIcons?.();
        if (focusValue !== undefined) {
            [...root.querySelectorAll('.results-filter-pill')]
                .find(button => button.value === focusValue)?.focus({ preventScroll: true });
        }
    } catch {
        // Keep the last successful results and let the user retry in place.
        root.querySelector('[data-results-error]').hidden = false;
    } finally {
        const currentCard = root.querySelector('#auditee-results-card');
        currentCard.setAttribute('aria-busy', 'false');
        currentCard.style.minHeight = '';
        currentCard.querySelector('[data-results-loading]').hidden = true;
        currentCard.querySelector('[data-results-rows]').hidden = false;
        currentCard.querySelector('.results-table-wrapper').style.height = '';
        currentCard.querySelector('[data-results-status]').textContent = '';
        currentCard.querySelectorAll('button').forEach(button => { button.disabled = false; });
    }
}

document.addEventListener('submit', event => {
    const form = event.target.closest('#auditee-results-card .results-filters');
    if (!form) return;
    event.preventDefault();
    const data = new FormData(form);
    if (event.submitter?.name) data.set(event.submitter.name, event.submitter.value);
    const url = new URL(form.action, window.location.href);
    url.search = new URLSearchParams(data).toString();
    updateResults(url.href, event.submitter?.classList.contains('results-filter-pill') ? event.submitter.value : undefined);
});

document.addEventListener('click', event => {
    const retry = event.target.closest('#auditee-results-card [data-results-retry]');
    if (retry && pendingUrl) {
        updateResults(pendingUrl);
        return;
    }
    const link = event.target.closest('#auditee-results-card .results-pagination a[href]');
    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    updateResults(link.href);
});

if (document.querySelector('#auditee-results-card')) {
    const refreshWhenAvailable = () => {
        if (document.hidden || document.querySelector('dialog[open]') ||
            document.activeElement?.matches('input, textarea, select')) return;
        updateResults(pendingUrl || window.location.href);
    };
    const timer = window.setInterval(() => {
        refreshWhenAvailable();
    }, 30000);
    window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
    window.addEventListener('focus', refreshWhenAvailable);
    window.addEventListener('online', refreshWhenAvailable);
    window.addEventListener('complitrack:notifications-changed', refreshWhenAvailable);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshWhenAvailable(); });
    document.addEventListener('focusout', event => {
        if (event.target.closest('#auditee-results-card .results-filters')) window.setTimeout(refreshWhenAvailable, 0);
    });
}
