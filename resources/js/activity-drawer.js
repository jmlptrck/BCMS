const drawer = document.querySelector('#activity-drawer');

if (drawer) {
    const trigger = document.querySelector('#activity-trigger');
    const filters = drawer.querySelector('[data-activity-filters]');
    const search = filters.elements.search;
    const close = drawer.querySelector('[data-activity-close]');
    const refresh = drawer.querySelector('[data-activity-refresh]');
    const more = drawer.querySelector('[data-activity-more]');
    const scroll = drawer.querySelector('[data-activity-scroll]');
    const list = drawer.querySelector('[data-activity-list]');
    const status = drawer.querySelector('[data-activity-status]');
    const groupTemplate = drawer.querySelector('[data-activity-group]');
    const itemTemplate = drawer.querySelector('[data-activity-item]');
    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const icons = {
        maroon: 'M8 7h8m-8 5h8m-8 5h5M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z',
        blue: 'M8 3v5m8-5v5M4 10h16M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z',
        orange: 'M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        purple: 'M4 12h13m-5-5 5 5-5 5m8-12v14',
        green: 'm8 12 3 3 5-6m5 3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        red: 'M12 8v5m0 3h.01m8.99-4a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        gray: 'M5 7h14M5 12h14M5 17h9',
    };

    let nextCursor = null;
    let request;
    let searchTimer;
    let pressedBackdrop = false;

    function showStatus(message) {
        status.hidden = !message;
        status.textContent = message;
    }

    function appendActivities(activities) {
        let group = list.lastElementChild;
        for (const activity of activities) {
            if (!group || group.dataset.date !== activity.date) {
                group = groupTemplate.content.firstElementChild.cloneNode(true);
                group.dataset.date = activity.date;
                group.querySelector('h3').textContent = activity.day;
                list.append(group);
            }

            const item = itemTemplate.content.firstElementChild.cloneNode(true);
            const icon = item.querySelector('.activity-event-icon');
            icon.dataset.tone = activity.tone;
            icon.querySelector('path').setAttribute('d', icons[activity.tone] ?? icons.gray);
            item.querySelector('[data-description]').textContent = activity.description;
            item.querySelector('[data-actor]').textContent = activity.actor;
            item.querySelector('[data-relative-time]').textContent = ' · ' + activity.relative_time;
            const time = item.querySelector('time');
            time.dateTime = activity.timestamp;
            time.textContent = activity.date_time;

            if (activity.case_url) {
                const link = item.querySelector('a');
                link.href = activity.case_url;
                link.textContent = activity.case_number;
                link.hidden = false;
            }

            group.querySelector('ul').append(item);
        }
    }

    async function loadActivities(append = false) {
        clearTimeout(searchTimer);
        request?.abort();
        request = new AbortController();
        const { signal } = request;
        const url = new URL(drawer.dataset.url, window.location.href);
        url.search = new URLSearchParams(new FormData(filters));
        if (timezone) url.searchParams.set('timezone', timezone);
        if (append && nextCursor) url.searchParams.set('cursor', nextCursor);

        if (!append) {
            nextCursor = null;
            list.replaceChildren();
            scroll.scrollTop = 0;
            more.hidden = true;
        }
        more.disabled = true;
        list.setAttribute('aria-busy', 'true');
        showStatus(append ? '' : 'Loading activities…');

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal, cache: 'no-store' });
            if (!response.ok) {
                if (response.status === 401 || response.status === 403) {
                    list.replaceChildren();
                    nextCursor = null;
                    showStatus('You no longer have access to the activity log.');
                    return;
                }
                throw new Error('Activity request failed');
            }
            const { activities, next_cursor } = await response.json();
            if (signal.aborted) return;

            appendActivities(activities);
            nextCursor = next_cursor;
            showStatus(list.childElementCount ? '' : 'No activities match these filters.');
        } catch {
            if (!signal.aborted) showStatus('Could not load activities. Try Refresh.');
        } finally {
            if (!signal.aborted) {
                list.removeAttribute('aria-busy');
                more.hidden = !nextCursor;
                more.disabled = false;
            }
        }
    }

    trigger.addEventListener('click', () => {
        drawer.showModal();
        trigger.setAttribute('aria-expanded', 'true');
        loadActivities();
    });
    close.addEventListener('click', () => drawer.close());
    drawer.addEventListener('pointerdown', (event) => {
        pressedBackdrop = event.target === drawer;
    });
    drawer.addEventListener('click', (event) => {
        if (pressedBackdrop && event.target === drawer) drawer.close();
        pressedBackdrop = false;
    });
    drawer.addEventListener('close', () => {
        if (drawer.open) return;
        request?.abort();
        clearTimeout(searchTimer);
        trigger.setAttribute('aria-expanded', 'false');
        trigger.focus({ preventScroll: true });
    });

    filters.addEventListener('submit', (event) => {
        event.preventDefault();
        loadActivities();
    });
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        request?.abort();
        more.disabled = true;
        searchTimer = setTimeout(() => loadActivities(), 250);
    });
    filters.elements.type.addEventListener('change', () => loadActivities());
    filters.elements.date.addEventListener('change', () => loadActivities());
    refresh.addEventListener('click', () => loadActivities());
    more.addEventListener('click', () => loadActivities(true));
}
