/* Apply the stored preference before styles and page content are painted. */
(() => {
    const key = 'complitrack.appearance';
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const valid = value => ['light', 'dark', 'system'].includes(value) ? value : 'system';
    let preference = 'system';
    const restore = () => {
        try { preference = valid(sessionStorage.getItem(key)); } catch { /* Keep the current page's preference. */ }
    };
    const apply = () => {
        document.documentElement.dataset.theme = preference === 'system' ? (media.matches ? 'dark' : 'light') : preference;
        document.documentElement.dataset.appearance = preference;
        document.querySelectorAll('button[data-appearance]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.appearance === preference));
        });
    };
    restore();
    apply();
    document.addEventListener('DOMContentLoaded', apply);
    document.addEventListener('click', event => {
        const button = event.target.closest?.('button[data-appearance]');
        if (!button) return;
        preference = valid(button.dataset.appearance);
        try { sessionStorage.setItem(key, preference); } catch { /* The current page can still change appearance. */ }
        apply();
    });
    media.addEventListener('change', () => { if (preference === 'system') apply(); });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        restore();
        apply();
    });
})();
