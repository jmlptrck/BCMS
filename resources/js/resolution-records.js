const scrollKey = 'bcms-resolution-records-scroll';
function saveResolutionPosition() {
    try {
        sessionStorage.setItem(scrollKey, JSON.stringify({ url: window.location.href, y: window.scrollY }));
    } catch {
        // Navigation remains available when browser storage is unavailable.
    }
}

document.addEventListener('click', (event) => {
    const row = event.target.closest('[data-resolution-case]');
    if (!row || event.defaultPrevented) return;
    const control = event.target.closest('a, button, input, select, textarea, summary, [role="button"]');
    if (control) {
        if (control.matches('a') && control.href === row.dataset.caseUrl) saveResolutionPosition();
        return;
    }
    saveResolutionPosition();
    window.location.assign(row.dataset.caseUrl);
});
document.addEventListener('keydown', (event) => {
    const row = event.target.closest('[data-resolution-case]');
    if (!row || event.target !== row || !['Enter', ' '].includes(event.key)) return;
    event.preventDefault();
    saveResolutionPosition();
    window.location.assign(row.dataset.caseUrl);
});
window.addEventListener('pageshow', () => {
    if (!document.querySelector('[data-resolution-records]')) return;
    try {
        const stored = JSON.parse(sessionStorage.getItem(scrollKey) || 'null');
        if (stored?.url !== window.location.href) return;
        requestAnimationFrame(() => window.scrollTo({ top: stored.y, behavior: 'instant' }));
        sessionStorage.removeItem(scrollKey);
    } catch {
        // An unavailable or stale saved position must not prevent viewing records.
    }
});
