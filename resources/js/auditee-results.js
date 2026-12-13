// Fetch the authorized results for the current URL without disturbing open controls.
const root = document.querySelector('#auditee-results-root');
const fragments = ['.results-summary', '[data-results-rows]', '.results-pagination'];
const rendered = new Map();
let active;
let retryUrl;

async function updateResults(url, { interactive = false, focus } = {}) {
    if (active && !interactive) return;
    active?.abort();
    const request = new AbortController();
    active = request;
    const card = root.querySelector('#auditee-results-card');
    if (interactive) {
        retryUrl = url;
        card.querySelector('[data-results-error]').hidden = true;
        card.setAttribute('aria-busy', 'true');
        card.querySelector('[data-results-status]').textContent = 'Loading results';
    }
    try {
        const response = await fetch(url, {
            credentials: 'same-origin', signal: request.signal, cache: 'no-store',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok || response.redirected) throw new Error('Results request failed');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updated = page.querySelector('#auditee-results-root');
        if (!updated?.querySelector('#auditee-results-card')) throw new Error('Results view missing');
        if (active !== request) return;

        if (interactive) {
            for (const selector of fragments) rendered.set(selector, updated.querySelector(selector).outerHTML);
            root.replaceChildren(...updated.childNodes);
            history.replaceState(history.state, '', url);
            if (focus) root.querySelector(focus)?.focus({ preventScroll: true });
        } else {
            for (const selector of fragments) {
                const fragment = updated.querySelector(selector);
                const html = fragment.outerHTML;
                if (rendered.get(selector) !== html) {
                    root.querySelector(selector).replaceWith(fragment);
                    rendered.set(selector, html);
                }
            }
        }
        window.renderIcons?.();
    } catch {
        if (interactive && active === request) card.querySelector('[data-results-error]').hidden = false;
    } finally {
        if (active === request) {
            active = null;
            card.setAttribute('aria-busy', 'false');
            card.querySelector('[data-results-status]').textContent = '';
        }
    }
}

root.addEventListener('submit', event => {
    const form = event.target.closest('.results-filters');
    if (!form) return;
    event.preventDefault();
    const data = new FormData(form);
    data.set('result', event.submitter?.value ?? form.querySelector('[name="result"]').value);
    if (!data.get('result')) data.delete('result');
    const url = new URL(form.action, window.location.href);
    url.search = new URLSearchParams(data).toString();
    const focus = event.submitter?.classList.contains('results-filter-pill')
        ? '.ct-filter-popover summary' : '.results-search input';
    updateResults(window.tabUrl?.(url.href) ?? url.href, { interactive: true, focus });
});

root.addEventListener('click', event => {
    const retry = event.target.closest('[data-results-retry]');
    if (retry && retryUrl) {
        updateResults(retryUrl, { interactive: true });
        return;
    }
    const link = event.target.closest('.results-pagination a[href], a[data-results-sort]');
    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const focus = link.dataset.resultsSort ? `[data-results-sort="${link.dataset.resultsSort}"]` : '.results-pagination select';
    updateResults(link.href, { interactive: true, focus });
});

function refreshWhenAvailable() {
    if (document.hidden || document.querySelector('dialog[open]') || root.querySelector('.ct-filter-popover[open]')) return;
    updateResults(window.location.href);
}

const timer = window.setInterval(refreshWhenAvailable, 10000);
window.addEventListener('pagehide', () => {
    active?.abort();
    window.clearInterval(timer);
}, { once: true });
window.addEventListener('focus', refreshWhenAvailable);
window.addEventListener('online', refreshWhenAvailable);
window.addEventListener('complitrack:notifications-changed', refreshWhenAvailable);
document.addEventListener('visibilitychange', refreshWhenAvailable);
