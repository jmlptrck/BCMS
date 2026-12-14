let pendingNavigation;

async function navigateBook(url) {
    const current = document.querySelector('[data-official-book]');
    if (!current) return;
    pendingNavigation?.abort();
    const controller = new AbortController();
    pendingNavigation = controller;
    const position = { x: window.scrollX, y: window.scrollY };
    const containers = [...current.querySelectorAll('.overflow-auto')].map((element) => ({ top: element.scrollTop, left: element.scrollLeft }));
    current.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: controller.signal });
        if (!response.ok || response.redirected) {
            window.location.assign(response.redirected ? response.url : url);
            return;
        }
        const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
        const replacement = parsed.querySelector('[data-official-book]');
        if (!replacement) throw new Error('The register could not be loaded.');
        current.replaceWith(replacement);
        history.pushState(null, '', url);
        replacement.querySelectorAll('.overflow-auto').forEach((element, index) => {
            element.scrollTop = containers[index]?.top ?? 0;
            element.scrollLeft = containers[index]?.left ?? 0;
        });
        window.scrollTo(position.x, position.y);
    } catch (error) {
        if (error.name !== 'AbortError') {
            let message = current.querySelector('[data-book-error]');
            if (!message) {
                message = document.createElement('p');
                message.dataset.bookError = '';
                message.className = 'rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700';
                message.setAttribute('role', 'alert');
                current.prepend(message);
            }
            message.textContent = 'The register could not be loaded. Please try again.';
        }
    } finally {
        current.removeAttribute('aria-busy');
    }
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-official-book] [data-book-navigation] a, [data-official-book] a[data-book-navigation]');
    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    navigateBook(link.href);
});

document.addEventListener('submit', (event) => {
    const form = event.target.closest('[data-official-book] form[data-book-navigation]');
    if (!form) return;
    event.preventDefault();
    const url = new URL(form.action);
    url.search = new URLSearchParams(new FormData(form)).toString();
    navigateBook(url.href);
});

window.addEventListener('popstate', () => {
    if (document.querySelector('[data-official-book]')) window.location.reload();
});
