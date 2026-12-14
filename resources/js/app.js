import { holidaysOn, holidayNames } from './calendar-holidays.js';
import { localCalendarDate, calendarDaysUntil, hearingCountdown } from './hearing-countdown.js';
import './dashboard';
import './resolution-records';
import './activity-drawer';
import './topbar';
import './official-book';
import { confirmAction } from './confirmation-dialog';

document.querySelectorAll('input[type="date"]').forEach((input) => {
    input.addEventListener('click', () => {
        if (typeof input.showPicker === 'function') {
            input.showPicker();
        }
    });
});

const hearingCalendarData = document.querySelector('#hearing-calendar-data');

if (hearingCalendarData) {
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[char]));
    const escapeHearingData = (value) => {
        if (Array.isArray(value)) return value.map(escapeHearingData);
        if (value !== null && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, escapeHearingData(item)]));
        return typeof value === 'boolean' || value === null ? value : escapeHtml(value);
    };
    const holidayRegistry = JSON.parse(document.querySelector('#hearing-holiday-data')?.textContent || '{}');
    const holidayDates = holidayRegistry.dates ?? {};
    const rawHearings = JSON.parse(hearingCalendarData.textContent);
    const hearingSearchText = new Map(rawHearings.map((hearing) => [String(hearing.id), [hearing.case_number, hearing.case_title, hearing.title, hearing.category, hearing.complainant, hearing.respondent, hearing.complainants, hearing.respondents].join(' ').toLowerCase()]));
    const hearings = rawHearings.map(escapeHearingData);
    const hearingsByCase = new Map();
    hearings.forEach((hearing) => {
        const caseHearings = hearingsByCase.get(String(hearing.case_id)) ?? [];
        caseHearings.push(hearing);
        hearingsByCase.set(String(hearing.case_id), caseHearings);
    });
    const grid = document.querySelector('#hearing-calendar-grid');
    const monthTitle = document.querySelector('#calendar-month-title');
    const selectedDateLabel = document.querySelector('#calendar-selected-date');
    const agenda = document.querySelector('#calendar-agenda');
    const monthSelect = document.querySelector('#calendar-month-select');
    const yearSelect = document.querySelector('#calendar-year-select');
    const sidebarList = document.querySelector('#hearing-sidebar-list');
    const historyList = document.querySelector('#hearing-history-list');
    const sidebarSearch = document.querySelector('#hearing-sidebar-search');
    const sidebarCount = document.querySelector('#calendar-sidebar-count');
    const historyCount = document.querySelector('#calendar-history-count');
    const hearingDetails = document.querySelector('#calendar-hearing-details');
    const calendarTimeZone = document.querySelector('.hearing-calendar-layout')?.dataset.timezone || 'Asia/Manila';
    const localToday = () => new Date(`${localCalendarDate(new Date(), calendarTimeZone)}T00:00:00`);
    let today = localToday();
    const query = new URLSearchParams(window.location.search);
    const initialYear = Number(query.get('calendar_year')) || today.getFullYear();
    const initialMonth = Number(query.get('calendar_month')) || today.getMonth() + 1;
    let visibleMonth = new Date(initialYear, initialMonth - 1, 1);
    let selectedDate = query.get('calendar_date')
        ? new Date(`${query.get('calendar_date')}T00:00:00`)
        : new Date(today.getFullYear(), today.getMonth(), today.getDate());
    const hearingFilters = [...document.querySelectorAll('[data-hearing-filter]')];
    let activeFilter = query.get('calendar_filter') || 'all';
    if (!hearingFilters.some(({ dataset }) => dataset.hearingFilter === activeFilter)) activeFilter = 'all';
    let selectedHearingId = query.get('hearing_id');

    const getPreviousHearings = (hearing) => (hearingsByCase.get(String(hearing.case_id)) ?? [])
        .filter((item) => String(item.id) !== String(hearing.id) && item.scheduled_at && hearing.scheduled_at && item.scheduled_at < hearing.scheduled_at)
        .sort((first, second) => (second.scheduled_at ?? '').localeCompare(first.scheduled_at ?? ''));
    const renderPreviousHearings = (hearing) => {
        const previousHearings = getPreviousHearings(hearing);
        if (!previousHearings.length) return '';

        return `<details class="mt-2 border-t border-slate-200/80 pt-2 text-left">
            <summary class="cursor-pointer text-[11px] font-semibold text-slate-600">Previous hearings (${previousHearings.length})</summary>
            <ul class="mt-2 space-y-1.5">
                ${previousHearings.map((previous) => `<li><button type="button" data-sidebar-hearing="${previous.id}" aria-label="Show ${previous.hearing_type ?? 'hearing'} details for ${previous.date ? formatCardDate(previous.date) : 'date unavailable'}" class="block w-full rounded-md px-2 py-1.5 text-left text-[11px] text-slate-700 hover:bg-white hover:text-[#800000]"><span class="font-semibold">${previous.hearing_type ?? 'Hearing'}</span> · ${previous.date ? formatCardDate(previous.date) : 'Date unavailable'} ${previous.time ? `· ${previous.time}` : ''}<span class="block text-slate-500">${previous.status_label}</span></button></li>`).join('')}
            </ul>
        </details>`;
    };

    if (sidebarSearch && query.get('calendar_search')) sidebarSearch.value = query.get('calendar_search');

    const calendarUrl = (url, hearing = null) => {
        const target = new URL(url, window.location.href);
        const context = {
            return_to_calendar: '1',
            calendar_year: visibleMonth.getFullYear(),
            calendar_month: visibleMonth.getMonth() + 1,
            calendar_date: hearing?.date ?? localDateKey(selectedDate),
            calendar_search: sidebarSearch?.value ?? '',
            calendar_filter: activeFilter,
        };
        Object.entries(context).forEach(([key, value]) => target.searchParams.set(key, String(value)));
        if (hearing?.id) target.searchParams.set('hearing_id', String(hearing.id));

        return target.toString();
    };

    const renderDetails = (hearing) => {
        if (!hearingDetails) return;
        if (!hearing) {
            hearingDetails.innerHTML = '<p class="rounded-lg border border-dashed border-slate-200 p-3 text-sm text-slate-500">Select a hearing to view its details.</p>';
            return;
        }
        hearingDetails.innerHTML = `<article class="space-y-3" aria-live="polite">
            <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">${hearing.hearing_type ?? 'Hearing'}</p><h3 class="mt-1 text-lg font-bold text-slate-900">${hearing.case_number ?? 'Case unavailable'}</h3></div>
            <dl class="grid gap-2 text-xs text-slate-700">
                <div><dt class="text-slate-500">Status</dt><dd class="font-semibold">${hearing.status_label}</dd></div>
                <div><dt class="text-slate-500">Complaint category</dt><dd>${hearing.category ?? 'General complaint'}</dd></div>
                <div><dt class="text-slate-500">Parties</dt><dd>${hearing.complainants || hearing.complainant || 'Complainant unavailable'} / ${hearing.respondents || hearing.respondent || 'Respondent unavailable'}</dd></div>
                <div><dt class="text-slate-500">Schedule</dt><dd>${hearing.date ?? ''} · ${hearing.time ?? ''}</dd></div>
                <div><dt class="text-slate-500">Current case stage</dt><dd>${hearing.case_status ?? 'Unavailable'}</dd></div>
                <div><dt class="text-slate-500">Remarks</dt><dd>${hearing.remarks ?? 'No remarks recorded.'}</dd></div>
            </dl>
            ${renderPreviousHearings(hearing)}
            <section class="rounded-lg border border-amber-200 bg-amber-50 p-2 text-xs text-amber-950"><h4 class="font-semibold">Workflow guidance</h4><p class="mt-1">${hearing.guidance}</p></section>
            ${hearing.case_closed ? '<span class="inline-flex rounded-full bg-slate-200 px-2 py-1 text-[11px] font-bold text-slate-700">CLOSED — READ ONLY</span>' : ''}${isHearingOverdue(hearing) ? '<span class="inline-flex rounded-full bg-amber-100 px-2 py-1 text-[11px] font-bold text-amber-800">HEARING DATE PASSED</span>' : ''}
            ${hearing.case_url ? `<a href="${calendarUrl(hearing.case_url, hearing)}" class="inline-flex min-h-9 items-center rounded-lg bg-[#800000] px-3 py-2 text-sm font-semibold text-white hover:bg-[#600000]">View case</a>` : ''}
        </article>`;
    };

    const localDateKey = (date) => {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    };

    const renderAgenda = () => {
        const dateKey = localDateKey(selectedDate);
        const dayHearings = hearings
            .filter((hearing) => hearing.date === dateKey)
            .sort((first, second) => (first.scheduled_at ?? '').localeCompare(second.scheduled_at ?? ''));

        selectedDateLabel.textContent = selectedDate.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
        const holidayInfo = document.querySelector('#calendar-selected-holidays');
        const selectedHolidays = holidaysOn(dateKey, holidayDates);
        if (holidayInfo) {
            holidayInfo.hidden = selectedHolidays.length === 0;
            holidayInfo.textContent = selectedHolidays.map((holiday) => `${holiday.name} (${holiday.area}; ${holiday.type})`).join(' | ');
            holidayInfo.title = selectedHolidays.map((holiday) => holidayRegistry.sources?.[holiday.source]?.title ?? '').filter(Boolean).join(' | ');
        }

        if (!dayHearings.length) {
            agenda.innerHTML = '<p class="rounded-lg border border-dashed border-slate-200 p-3 text-sm text-slate-500">No hearings scheduled for this date.</p>';
            return;
        }

        agenda.innerHTML = dayHearings.map((hearing) => {
            return `<article class="rounded-lg border p-3" style="border-color:${hearing.color}; color:${hearing.color}; background:${hearing.color}10">
                <p class="text-sm font-semibold text-slate-900">${hearing.time ?? 'Time not set'} · ${hearing.case_number ?? 'Case unavailable'}</p>
                <p class="mt-1 text-xs">${hearing.title} · Hearing: ${hearing.status_label} · Case: ${hearing.case_status}</p>
            </article>`;
        }).join('');
    };

    const caseHistoryStatus = (hearing) => {
        if (hearing.case_closed) return 'Closed';
        if (hearing.resolved) return 'Resolved';
        return hearing.unresolved && hearing.status === 'Completed' ? 'Unresolved' : null;
    };
    const hasCountdown = (hearing) => !caseHistoryStatus(hearing) && hearing.scheduled_at
        && !['Completed', 'Cancelled', 'Postponed', 'No-show'].includes(hearing.status);
    const isHearingOverdue = (hearing, current = new Date()) => hasCountdown(hearing) && calendarDaysUntil(hearing.date, current, calendarTimeZone) < 0;
    const hasProcedureDeadline = (hearing) => !caseHistoryStatus(hearing) && hearing.procedure_deadline_date;
    const daysUntilDate = (date, current = new Date()) => calendarDaysUntil(date, current, calendarTimeZone);
    const procedureDaysRemaining = (hearing, current = new Date()) => hasProcedureDeadline(hearing)
        ? daysUntilDate(hearing.procedure_deadline_date, current)
        : null;
    const isProcedurePeriodOverdue = (hearing, current = new Date()) => {
        const daysRemaining = procedureDaysRemaining(hearing, current);
        return daysRemaining !== null && daysRemaining < 0;
    };
    const matchesFilter = (hearing, current) => {
        if (activeFilter === 'resolved') return hearing.resolved;
        if (activeFilter === 'unresolved') return hearing.unresolved;
        if (activeFilter === 'overdue') return isProcedurePeriodOverdue(hearing, current);
        if (activeFilter === 'upcoming') return hasCountdown(hearing) && !isHearingOverdue(hearing, current);
        if (activeFilter === 'pending') return !['Cancelled', 'No-show'].includes(hearing.status);
        return true;
    };

    const hearingColors = {
        Scheduled: '#2563eb', Rescheduled: '#2563eb', 'Awaiting outcome': '#b45309',
        Resolved: '#15803d', Unresolved: '#b91c1c', Closed: '#374151',
        Postponed: '#b45309', Cancelled: '#64748b', 'No-show': '#b91c1c',
        'Under Mediation': '#b45309', 'For Pangkat Constitution': '#7c3aed',
        'Pending Conciliation': '#2563eb', 'Under Conciliation': '#b45309', 'For Documentation': '#0369a1',
    };
    const compareSchedule = (first, second, direction = 1) => {
        const undated = Number(!first.scheduled_at) - Number(!second.scheduled_at);
        return undated || direction * ((first.scheduled_at ?? '').localeCompare(second.scheduled_at ?? '')
            || Number(first.id) - Number(second.id));
    };
    const countdownLabel = (hearing, current) => hearingCountdown(hearing, current, calendarTimeZone).label;
    const renderHearingCard = (hearing, current, compact = false) => {
        if (compact) {
            const countdown = hearingCountdown(hearing, current, calendarTimeZone);
            const selected = String(hearing.id) === selectedHearingId;
            return `<button type="button" data-sidebar-hearing="${hearing.id}" aria-pressed="${selected}" class="scheduled-hearing-card w-full ${selected ? 'is-selected' : ''}" style="--hearing-color:${countdown.color}">
                <span class="block text-sm font-semibold leading-snug wrap-anywhere text-slate-900">${hearing.case_title || hearing.title || 'Case unavailable'}</span>
                <span class="mt-1 block text-xs wrap-anywhere text-slate-500">${hearing.category || 'Uncategorized'}</span>
                <span class="scheduled-hearing-status mt-2 block text-xs font-semibold">${countdown.label}</span>
            </button>`;
        }
        const historyStatus = caseHistoryStatus(hearing);
        const status = historyStatus ?? hearing.status_label;
        const color = hearingColors[status] ?? hearing.color;
        const title = hearing.case_title || hearing.title || hearing.category || 'Case unavailable';
        const schedule = hearing.date
            ? `Scheduled ${formatCardDate(hearing.date)} · ${hearing.time}`
            : 'Schedule date unavailable';
        const milestones = [
            ...(hearing.resolved ? [['Resolved', hearing.resolved_date]] : []),
            ...(hearing.unresolved ? [['Unresolved', hearing.unresolved_date]] : []),
            ...(hearing.case_closed ? [['Closed', hearing.closed_date]] : []),
        ];
        const countdown = !historyStatus ? countdownLabel(hearing, current) : '';
        const selected = String(hearing.id) === selectedHearingId;
        const previousHearings = getPreviousHearings(hearing);
        return `<article class="scheduled-hearing-card ${selected ? 'is-selected' : ''}" style="--hearing-color:${color}">
            <button type="button" data-sidebar-hearing="${hearing.id}" aria-pressed="${selected}" class="w-full text-left">
                <span class="block line-clamp-2 text-sm leading-tight font-bold wrap-anywhere text-slate-900" title="${title}">${title}</span>
                <span class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-0.5 text-[11px] leading-tight">
                    <span class="scheduled-hearing-status font-semibold">${status ?? 'Status unavailable'}</span>
                    <span class="text-slate-600">${schedule}</span>
                </span>
                ${countdown ? `<span class="mt-1 block text-[11px] leading-tight font-semibold ${isProcedurePeriodOverdue(hearing, current) ? 'text-red-800' : 'text-slate-700'}">${countdown}</span>` : ''}
                ${milestones.map(([label, date]) => `<span class="mt-1 block text-[11px] leading-tight text-slate-700"><strong>${label}</strong> · ${date ? formatCardDate(date) : 'Date not recorded'}</span>`).join('')}
            </button>
            ${renderPreviousHearings(hearing)}
        </article>`;
    };

    const formatCardDate = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });

    const renderSidebar = () => {
        const sidebarScrollTop = sidebarList?.scrollTop ?? 0;
        const search = (sidebarSearch?.value ?? '').trim().toLowerCase();
        const current = new Date();
        const matching = hearings.filter((hearing) => hearingSearchText.get(String(hearing.id)).includes(search));
        const activeByCase = new Map();
        matching.filter((hearing) => !caseHistoryStatus(hearing)).forEach((hearing) => {
            const caseHearings = activeByCase.get(String(hearing.case_id)) ?? [];
            caseHearings.push(hearing);
            activeByCase.set(String(hearing.case_id), caseHearings);
        });
        const active = [...activeByCase.values()].flatMap((caseHearings) => {
            const filterMatches = caseHearings.filter((hearing) => matchesFilter(hearing, current));
            if (!filterMatches.length) return [];

            const caseStatus = filterMatches[0].case_status;
            const currentProcedure = ['For Pangkat Constitution', 'Pending Conciliation', 'Under Conciliation', 'Unresolved'].includes(caseStatus)
                ? 'Conciliation'
                : 'Mediation';
            const stageMatches = filterMatches.filter((hearing) => hearing.hearing_type === currentProcedure);
            const candidates = stageMatches.length ? stageMatches : filterMatches;
            const actionable = candidates.filter((hearing) => !['Completed', 'Cancelled', 'No-show'].includes(hearing.status));
            const currentHearings = actionable.length ? actionable : candidates;
            const upcoming = currentHearings.filter((hearing) => hearing.scheduled_at && !isHearingOverdue(hearing, current)).sort(compareSchedule);

            return [upcoming[0] ?? [...currentHearings].sort((first, second) => compareSchedule(first, second, -1))[0]];
        }).filter(Boolean).sort(compareSchedule);
        const activeCaseIds = new Set(active.map((hearing) => String(hearing.case_id)));
        const historyByCase = new Map();
        matching.filter((hearing) => caseHistoryStatus(hearing) && (!['resolved', 'unresolved'].includes(activeFilter) || matchesFilter(hearing, current)))
            .sort((first, second) => compareSchedule(first, second, -1))
            .forEach((hearing) => {
                if (activeCaseIds.has(String(hearing.case_id))) return;
                if (!historyByCase.has(hearing.case_number)) historyByCase.set(hearing.case_number, hearing);
            });
        const history = [...historyByCase.values()];

        const renderCards = (list, count, records, emptyMessage) => {
            if (!list) return;
            if (count) count.textContent = `${records.length} shown`;
            const focusedId = list.contains(document.activeElement) ? document.activeElement.dataset.sidebarHearing : null;
            list.innerHTML = records.length ? records.map((hearing) => renderHearingCard(hearing, current, list === sidebarList)).join('')
                : `<p class="col-span-full rounded-lg border border-dashed border-slate-200 p-3 text-sm text-slate-500">${emptyMessage}</p>`;
            if (focusedId) list.querySelector(`[data-sidebar-hearing="${focusedId}"]`)?.focus({ preventScroll: true });
        };
        renderCards(sidebarList, sidebarCount, active, 'No hearings match this search or filter.');
        renderCards(historyList, historyCount, history, 'No case outcomes or closures match this view.');
        if (sidebarList) sidebarList.scrollTop = sidebarScrollTop;
    };

    const selectSidebarHearing = (event) => {
        const button = event.target.closest('[data-sidebar-hearing]');
        const hearing = hearings.find((item) => String(item.id) === button?.dataset.sidebarHearing);
        if (!hearing) return;
        selectedHearingId = String(hearing.id);
        document.querySelectorAll('[data-sidebar-hearing]').forEach((hearingButton) => {
            hearingButton.setAttribute('aria-pressed', String(hearingButton.dataset.sidebarHearing === selectedHearingId));
        });
        sidebarList?.querySelectorAll('.scheduled-hearing-card').forEach((card) => {
            const cardHasSelectedHearing = [card, ...card.querySelectorAll('[data-sidebar-hearing]')]
                .some((hearingButton) => hearingButton.dataset.sidebarHearing === selectedHearingId);
            card.classList.toggle('is-selected', cardHasSelectedHearing);
        });
        if (hearing.date) {
            const [yearValue, monthValue, dayValue] = hearing.date.split('-').map(Number);
            visibleMonth = new Date(yearValue, monthValue - 1, 1);
            selectedDate = new Date(yearValue, monthValue - 1, dayValue);
        }
        renderCalendar();
        renderDetails(hearing);
        document.querySelector(`[data-calendar-hearing-id="${hearing.id}"]`)?.scrollIntoView({ block: 'nearest' });
    };
    sidebarList?.addEventListener('click', selectSidebarHearing);
    historyList?.addEventListener('click', selectSidebarHearing);
    hearingDetails?.addEventListener('click', selectSidebarHearing);

    const renderCalendar = () => {
        const year = visibleMonth.getFullYear();
        const month = visibleMonth.getMonth();
        const firstDay = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const cells = [];

        monthTitle.textContent = visibleMonth.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
        const holidayCoverage = document.querySelector('#calendar-holiday-coverage');
        if (holidayCoverage) holidayCoverage.textContent = (holidayRegistry.years ?? []).includes(year)
            ? 'Verified holidays shown; additional proclamations may be added.'
            : `Verified holiday dates are not loaded for ${year}.`;
        if (monthSelect) monthSelect.value = String(month + 1);
        if (yearSelect && !Array.from(yearSelect.options).some((option) => option.value === String(year))) {
            yearSelect.innerHTML = '';
            for (let yearValue = Math.min(today.getFullYear() - 10, year); yearValue <= Math.max(today.getFullYear() + 10, year); yearValue += 1) {
                yearSelect.insertAdjacentHTML('beforeend', `<option value="${yearValue}">${yearValue}</option>`);
            }
        }
        if (yearSelect) yearSelect.value = String(year);

        for (let index = 0; index < firstDay; index += 1) {
            cells.push('<div class="calendar-day-cell border-b border-r border-slate-100 bg-slate-50/40"></div>');
        }

        for (let day = 1; day <= daysInMonth; day += 1) {
            const date = new Date(year, month, day);
            const dateKey = localDateKey(date);
            const dayHearings = hearings.filter((hearing) => hearing.date === dateKey);
            const names = holidayNames(dateKey, holidayDates);
            const holidayTitle = escapeHtml(names.join(' | '));
            const isToday = dateKey === localDateKey(today);
            const isSelected = dateKey === localDateKey(selectedDate);
            const selectedHearing = dayHearings.find((hearing) => String(hearing.id) === selectedHearingId);
            const visibleHearings = selectedHearing
                ? [selectedHearing, ...dayHearings.filter((hearing) => hearing !== selectedHearing)].slice(0, 2)
                : dayHearings.slice(0, 2);

            cells.push(`<div role="button" tabindex="0" data-calendar-date="${dateKey}" title="${holidayTitle}" class="calendar-day-cell ${names.length ? 'is-holiday' : ''} min-w-0 border-b border-r border-slate-100 p-1.5 text-left align-top hover:bg-[#800000]/5 ${isSelected ? 'is-selected-date' : ''} ${isToday ? 'is-today' : ''}">
                <div class="calendar-date-heading"><span class="calendar-date-number" title="${holidayTitle}">${day}</span>${names.length ? `<span class="calendar-holiday-marker" title="${holidayTitle}" aria-label="${holidayTitle}"><svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 14V2m0 0c3-2 6 2 10 0v7c-4 2-7-2-10 0" stroke-linejoin="round"/></svg><span class="calendar-holiday-name">${holidayTitle}</span></span>` : ''}</div>
                <span class="mt-1 block space-y-1">
                    ${visibleHearings.map((hearing) => {
                        const selectedClass = String(hearing.id) === selectedHearingId ? ' ring-2 ring-[#800000] ring-offset-1' : '';
                        const caseNumber = hearing.case_number || 'Case unavailable';
                        return `<a data-calendar-hearing-id="${hearing.id}" href="${calendarUrl(hearing.show_url, hearing)}" class="calendar-hearing-indicator block px-0.5 py-0.5 text-[10px] leading-tight font-semibold truncate${selectedClass}" style="--calendar-event-color:${hearing.color}" title="${caseNumber}">${caseNumber}</a>`;
                    }).join('')}
                    ${dayHearings.length > 2 ? `<span class="block px-1 text-[10px] font-semibold text-slate-500">+${dayHearings.length - 2} more</span>` : ''}
                </span>
            </div>`);
        }

        const remainder = (firstDay + daysInMonth) % 7;
        if (remainder) {
            for (let index = remainder; index < 7; index += 1) {
                cells.push('<div class="calendar-day-cell border-b border-r border-slate-100 bg-slate-50/40"></div>');
            }
        }

        grid.innerHTML = cells.join('');
        grid.querySelectorAll('[data-calendar-hearing-id]').forEach((link) => link.addEventListener('click', (event) => {
            event.preventDefault();
            const hearing = hearings.find((item) => String(item.id) === link.dataset.calendarHearingId);
            selectedHearingId = String(hearing.id);
            if (hearing?.date) {
                const [yearValue, monthValue, dayValue] = hearing.date.split('-').map(Number);
                visibleMonth = new Date(yearValue, monthValue - 1, 1);
                selectedDate = new Date(yearValue, monthValue - 1, dayValue);
            }
            renderCalendar();
            renderDetails(hearing);
        }));
        grid.querySelectorAll('[data-calendar-date]').forEach((button) => {
            button.addEventListener('keydown', (event) => {
                if (event.target === button && ['Enter', ' '].includes(event.key)) {
                    event.preventDefault();
                    button.click();
                }
            });
            button.addEventListener('click', (event) => {
                if (event.target.closest('a')) {
                    return;
                }

                const [yearValue, monthValue, dayValue] = button.dataset.calendarDate.split('-').map(Number);
                selectedDate = new Date(yearValue, monthValue - 1, dayValue);
                renderCalendar();
                renderAgenda();
            });
        });
        renderAgenda();
        renderSidebar();
    };

    document.querySelector('#calendar-prev')?.addEventListener('click', () => {
        visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() - 1, 1);
        selectedDate = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
        renderCalendar();
    });
    document.querySelector('#calendar-next')?.addEventListener('click', () => {
        visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 1);
        selectedDate = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
        renderCalendar();
    });
    document.querySelector('#calendar-today')?.addEventListener('click', () => {
        today = localToday();
        visibleMonth = new Date(today.getFullYear(), today.getMonth(), 1);
        selectedDate = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        renderCalendar();
    });

    monthSelect?.addEventListener('change', () => {
        visibleMonth = new Date(visibleMonth.getFullYear(), Number(monthSelect.value) - 1, 1);
        selectedDate = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
        renderCalendar();
    });
    yearSelect?.addEventListener('change', () => {
        visibleMonth = new Date(Number(yearSelect.value), visibleMonth.getMonth(), 1);
        selectedDate = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
        renderCalendar();
    });
    sidebarSearch?.addEventListener('input', renderSidebar);
    const updateHearingFilters = () => hearingFilters.forEach((button) => {
        const isActive = button.dataset.hearingFilter === activeFilter;
        button.classList.toggle('bg-[#800000]', isActive);
        button.classList.toggle('text-white', isActive);
        button.setAttribute('aria-pressed', String(isActive));
    });
    hearingFilters.forEach((button) => button.addEventListener('click', () => {
        activeFilter = button.dataset.hearingFilter;
        updateHearingFilters();
        renderSidebar();
        const selectedHearing = hearings.find((hearing) => String(hearing.id) === selectedHearingId);
        if (selectedHearing) {
            renderDetails(selectedHearing);
        }
    }));
    updateHearingFilters();

    renderCalendar();
    const refreshLocalDate = () => {
        const changed = localCalendarDate(new Date(), calendarTimeZone) !== localDateKey(today);
        today = localToday();
        if (changed) renderCalendar();
        else renderSidebar();
    };
    window.setInterval(() => { if (!document.hidden) refreshLocalDate(); }, 60_000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshLocalDate(); });
    window.addEventListener('pageshow', refreshLocalDate);
    const initialHearing = query.get('hearing_id') ? hearings.find((hearing) => String(hearing.id) === query.get('hearing_id')) : null;
    renderDetails(initialHearing);
}

const validationErrorSource = document.querySelector('#server-field-errors');
const serverValidationErrors = new Map();

if (validationErrorSource) {
    validationErrorSource.querySelectorAll('[data-field]').forEach((errorElement) => {
        const fieldName = errorElement.dataset.field;
        const messages = serverValidationErrors.get(fieldName) ?? [];

        const message = errorElement.textContent.trim();
        if (!messages.includes(message)) {
            messages.push(message);
        }
        serverValidationErrors.set(fieldName, messages);
    });
}

const caseTabs = Array.from(document.querySelectorAll('[data-case-tab]'));

const caseManagement = document.querySelector('[data-case-management]');

document.querySelectorAll('[data-label-palette]').forEach((palette) => {
    const colorInput = palette.querySelector('input[name="color"]');
    const nameInput = palette.closest('form').querySelector('input[name="name"]');
    const preview = palette.querySelector('[data-label-preview]');
    const updatePreview = () => {
        palette.querySelectorAll('[data-label-color]').forEach((swatch) => {
            swatch.setAttribute('aria-pressed', String(swatch.dataset.labelColor.toLowerCase() === colorInput.value.toLowerCase()));
        });
        preview.style.backgroundColor = `${colorInput.value}20`;
        palette.querySelector('[data-label-preview-dot]').style.backgroundColor = colorInput.value;
        palette.querySelector('[data-label-preview-name]').textContent = nameInput.value.trim() || 'Label name';
    };
    palette.querySelectorAll('[data-label-color]').forEach((swatch) => swatch.addEventListener('click', () => {
        colorInput.value = swatch.dataset.labelColor;
        updatePreview();
    }));
    colorInput.addEventListener('input', updatePreview);
    nameInput.addEventListener('input', updatePreview);
    updatePreview();
});

if (caseManagement) {
    const selectAll = caseManagement.querySelector('[data-select-all]');
    const checkboxes = Array.from(caseManagement.querySelectorAll('[data-case-checkbox]'));
    const toolbar = caseManagement.querySelector('#bulk-toolbar');
    const count = caseManagement.querySelector('[data-selected-count]');
    const labelDropdownSummary = caseManagement.querySelector('[data-label-dropdown-summary] span');
    const labelCheckboxes = Array.from(caseManagement.querySelectorAll('input[name="label_ids[]"]'));
    const syncLabelDropdown = () => {
        const selectedLabels = labelCheckboxes.filter((checkbox) => checkbox.checked).length;
        labelDropdownSummary.textContent = selectedLabels ? `${selectedLabels} label${selectedLabels === 1 ? '' : 's'} selected` : 'Select labels';
    };
    const syncSelection = () => {
        const selected = checkboxes.filter((checkbox) => checkbox.checked);
        checkboxes.forEach((checkbox) => checkbox.closest('tr').classList.toggle('case-row-selected', checkbox.checked));
        count.textContent = selected.length;
        toolbar.classList.toggle('hidden', selected.length === 0);
        selectAll.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
        selectAll.indeterminate = selected.length > 0 && selected.length < checkboxes.length;
        caseManagement.querySelectorAll('[data-selection-form]').forEach((form) => {
            form.querySelectorAll('input[data-selected-case]').forEach((input) => input.remove());
            selected.forEach((checkbox) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'case_ids[]';
                input.value = checkbox.value;
                input.dataset.selectedCase = 'true';
                form.append(input);
            });
        });
    };
    labelCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', syncLabelDropdown));
    checkboxes.forEach((checkbox) => checkbox.addEventListener('change', syncSelection));
    selectAll?.addEventListener('change', () => { checkboxes.forEach((checkbox) => { checkbox.checked = selectAll.checked; }); syncSelection(); });
    caseManagement.querySelector('[data-clear-selection]')?.addEventListener('click', () => { checkboxes.forEach((checkbox) => { checkbox.checked = false; }); syncSelection(); });
    window.addEventListener('pageshow', () => { checkboxes.forEach((checkbox) => { checkbox.checked = false; }); syncSelection(); });
    syncSelection();
}

if (caseTabs.length) {
    const activateCaseTab = (tabId, updateHash = true) => {
        caseTabs.forEach((tab) => {
            const isActive = tab.dataset.caseTab === tabId;

            tab.setAttribute('aria-selected', String(isActive));
            tab.classList.toggle('border-[#800000]', isActive);
            tab.classList.toggle('text-[#800000]', isActive);
            tab.classList.toggle('border-transparent', !isActive);
            tab.classList.toggle('text-slate-500', !isActive);
        });

        document.querySelectorAll('[data-case-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.casePanel !== tabId;
        });

        if (updateHash) {
            window.history.replaceState(null, '', `#tab-${tabId}`);
        }
    };

    caseTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            activateCaseTab(tab.dataset.caseTab);
        });
    });

    const requestedTab = window.location.hash.replace('#tab-', '');
    const initialTab = requestedTab || (new URLSearchParams(window.location.search).has('document') ? 'documents' : '');
    activateCaseTab(caseTabs.some((tab) => tab.dataset.caseTab === initialTab) ? initialTab : 'overview', false);

    window.addEventListener('hashchange', () => {
        const tabId = window.location.hash.replace('#tab-', '');

        if (caseTabs.some((tab) => tab.dataset.caseTab === tabId)) {
            activateCaseTab(tabId, false);
        }
    });
}

let validationMessageId = 0;

const normalizeFieldName = (name) => name
    .replace(/\[\]/g, '')
    .replace(/\[([^\]]+)\]/g, '.$1');

const validationAnchor = (field) => field.closest('[data-validation-group]') ?? field;

const relatedValidationFields = (anchor, field) => anchor === field
    ? [field]
    : Array.from(anchor.querySelectorAll('input[name], select[name], textarea[name]'))
        .filter((relatedField) => relatedField.type !== 'hidden' && !relatedField.disabled);

const clearFieldError = (field) => {
    const anchor = validationAnchor(field);
    const message = anchor.nextElementSibling;

    if (message?.classList.contains('field-validation-message')) {
        const messageId = message.id;

        message.remove();
        relatedValidationFields(anchor, field).forEach((relatedField) => {
            const descriptions = (relatedField.getAttribute('aria-describedby') ?? '')
                .split(/\s+/)
                .filter((description) => description && description !== messageId);

            relatedField.classList.remove('field-invalid');
            relatedField.removeAttribute('aria-invalid');

            if (descriptions.length) {
                relatedField.setAttribute('aria-describedby', descriptions.join(' '));
            } else {
                relatedField.removeAttribute('aria-describedby');
            }
        });
    }
};

const showFieldError = (field, messageText) => {
    const anchor = validationAnchor(field);
    let message = anchor.nextElementSibling;

    if (!message?.classList.contains('field-validation-message')) {
        if (message?.tagName === 'P' && message.classList.contains('text-red-700')) {
            message.classList.add('field-validation-message');
        } else {
            message = document.createElement('p');
            message.className = 'field-validation-message';
            anchor.insertAdjacentElement('afterend', message);
        }
    }

    if (!message.id) {
        validationMessageId += 1;
        message.id = `field-validation-message-${validationMessageId}`;
    }

    message.setAttribute('role', 'alert');
    message.textContent = messageText;

    relatedValidationFields(anchor, field).forEach((relatedField) => {
        const descriptions = new Set(
            (relatedField.getAttribute('aria-describedby') ?? '')
                .split(/\s+/)
                .filter(Boolean),
        );

        descriptions.add(message.id);
        relatedField.classList.add('field-invalid');
        relatedField.setAttribute('aria-invalid', 'true');
        relatedField.setAttribute('aria-describedby', Array.from(descriptions).join(' '));
    });
};

document.querySelectorAll('[data-resolution-form]').forEach((resolutionForm) => {
    const outcomeField = resolutionForm.querySelector('[name="successful_settlement"]');
    const caseField = resolutionForm.querySelector('[name="case_id"]');
    const eligibilityMessage = resolutionForm.querySelector('[data-resolution-eligibility-message]');

    if (!outcomeField) {
        return;
    }

    const updateResolutionFields = () => {
        const outcome = outcomeField.value === '1' ? 'settled' : 'unresolved';

        resolutionForm.dataset.outcome = outcome === 'settled' ? '1' : '0';

        resolutionForm.querySelectorAll('[data-resolution-outcome]').forEach((fieldGroup) => {
            const isVisible = fieldGroup.dataset.resolutionOutcome === outcome;

            fieldGroup.hidden = !isVisible;
            fieldGroup.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = !isVisible;
            });
        });

        if (!caseField || !eligibilityMessage) {
            return;
        }

        const selectedOption = caseField.selectedOptions[0];
        const eligible = outcome === 'settled'
            ? selectedOption?.dataset.canSettle === '1'
            : selectedOption?.dataset.canBeUnresolved === '1';

        if (selectedOption?.value && !eligible) {
            eligibilityMessage.textContent = outcome === 'settled'
                ? selectedOption.dataset.settlementMessage
                : selectedOption.dataset.unresolvedMessage;
            eligibilityMessage.classList.remove('text-slate-600');
            eligibilityMessage.classList.add('text-amber-900');

            return;
        }

        eligibilityMessage.textContent = outcome === 'settled'
            ? 'A settlement is available only when the current case status permits transition to Settled.'
            : 'A non-settlement outcome is available only after an eligible mediation or conciliation stage, or for a case already marked Unresolved.';
        eligibilityMessage.classList.remove('text-amber-900');
        eligibilityMessage.classList.add('text-slate-600');
    };

    outcomeField.addEventListener('change', updateResolutionFields);
    caseField?.addEventListener('change', updateResolutionFields);
    updateResolutionFields();
});

const fieldLabel = (field) => {
    const label = field.labels?.[0]
        ?? field.closest('label')
        ?? field.parentElement?.querySelector('label');
    const text = label?.textContent?.trim().replace(/\s+/g, ' ');

    return text || field.name.replace(/[_\[\].]/g, ' ').trim() || 'This field';
};

const customRangeValidationMessage = (field) => {
    if (field.value.trim() === '') {
        return null;
    }

    const numericValue = Number(field.value);

    if (field.dataset.validationMin && numericValue < Number(field.dataset.validationMin)) {
        return `Enter a value of at least ${field.dataset.validationMin}.`;
    }

    if (field.dataset.validationMax && numericValue > Number(field.dataset.validationMax)) {
        return `Enter a value no higher than ${field.dataset.validationMax}.`;
    }

    return null;
};

const updateCustomRangeValidity = (field) => {
    if (field.dataset.validationMin || field.dataset.validationMax) {
        field.setCustomValidity(customRangeValidationMessage(field) ?? '');
    }
};

const clientValidationMessage = (field) => {
    const customRangeMessage = customRangeValidationMessage(field);

    if (customRangeMessage) {
        return customRangeMessage;
    }

    if (field.validity.valueMissing) {
        return `Please complete the ${fieldLabel(field)} field.`;
    }

    if (field.validity.typeMismatch && field.type === 'email') {
        return 'Enter a valid email address.';
    }

    if (field.validity.tooShort) {
        return `Enter at least ${field.minLength} characters.`;
    }

    if (field.validity.rangeUnderflow) {
        return `Enter a value no lower than ${field.min}.`;
    }

    if (field.validity.rangeOverflow) {
        return `Enter a value no higher than ${field.max}.`;
    }

    if (field.validity.patternMismatch) {
        return 'Use the required format.';
    }

    return field.validationMessage || `Check the ${fieldLabel(field)} field.`;
};

const serverMessageForField = (fieldName) => {
    const normalizedName = normalizeFieldName(fieldName);
    const exactMessages = serverValidationErrors.get(normalizedName);

    if (exactMessages?.length) {
        return [...new Set(exactMessages)].join(' ');
    }

    for (const [errorName, messages] of serverValidationErrors) {
        if (errorName.startsWith(`${normalizedName}.`) || normalizedName.startsWith(`${errorName}.`)) {
            return [...new Set(messages)].join(' ');
        }
    }

    return null;
};

const validateField = (field) => {
    updateCustomRangeValidity(field);

    if (field.validity.valid) {
        clearFieldError(field);

        return true;
    }

    showFieldError(field, clientValidationMessage(field));

    return false;
};

document.querySelectorAll('form').forEach((form) => {
    if (['get', 'dialog'].includes(form.method)) {
        return;
    }

    const fields = Array.from(form.querySelectorAll('input[name], select[name], textarea[name]'))
        .filter((field) => !['hidden', 'submit', 'button', 'reset'].includes(field.type) && !field.disabled);
    const password = form.querySelector('input[name="password"]');
    const passwordConfirmation = form.querySelector('input[name="password_confirmation"]');

    const validatePasswordConfirmation = () => {
        if (password && passwordConfirmation) {
            const passwordsMismatch = passwordConfirmation.value !== ''
                && password.value !== passwordConfirmation.value;

            passwordConfirmation.setCustomValidity(passwordsMismatch ? 'Passwords do not match.' : '');

            if (passwordConfirmation.dataset.validationTouched === 'true') {
                validateField(passwordConfirmation);
            }
        }
    };

    fields.forEach((field) => {
        updateCustomRangeValidity(field);

        const serverMessage = serverMessageForField(field.name);

        if (serverMessage) {
            showFieldError(field, serverMessage);
        }

        field.addEventListener('blur', () => {
            field.dataset.validationTouched = 'true';
            validatePasswordConfirmation();
            validateField(field);
        });

        field.addEventListener('input', () => {
            field.dataset.validationTouched = 'true';
            validatePasswordConfirmation();
            validateField(field);
        });

        field.addEventListener('change', () => {
            field.dataset.validationTouched = 'true';
            validatePasswordConfirmation();
            validateField(field);
        });
    });

    let focusedInvalidField = false;

    form.addEventListener('invalid', (event) => {
        const field = event.target;

        event.preventDefault();
        showFieldError(field, clientValidationMessage(field));

        if (!focusedInvalidField) {
            focusedInvalidField = true;
            field.focus({ preventScroll: true });
            field.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }, true);

    let confirmationAccepted = false;

    form.addEventListener('submit', async (event) => {
        if (event.defaultPrevented || form.matches('[data-label-editor]')) {
            return;
        }
        if (form.dataset.submitting === 'true') {
            event.preventDefault();

            return;
        }

        if (form.dataset.confirm && !confirmationAccepted) {
            event.preventDefault();

            const { submitter } = event;
            const actionLabel = form.dataset.confirmLabel || submitter?.textContent.trim() || submitter?.value || 'Confirm';

            if (await confirmAction(form.dataset.confirm, actionLabel) && form.isConnected) {
                confirmationAccepted = true;
                try {
                    form.requestSubmit(submitter ?? undefined);
                } finally {
                    confirmationAccepted = false;
                }
            }

            return;
        }

        form.dataset.submitting = 'true';

        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
            if (button !== event.submitter || !button.name) {
                button.disabled = true;
            }
            button.setAttribute('aria-busy', 'true');
            button.classList.add('cursor-wait', 'opacity-70');

            const status = document.createElement('span');
            status.className = 'ml-2 text-xs';
            status.dataset.formSubmitStatus = '';
            status.setAttribute('aria-live', 'polite');
            status.textContent = 'Saving...';
            button.append(status);
        });
    });
});

const firstServerInvalidField = Array.from(document.querySelectorAll('form input[name], form select[name], form textarea[name]'))
    .find((field) => !['hidden', 'submit', 'button', 'reset'].includes(field.type)
        && !field.disabled
        && serverMessageForField(field.name));

if (firstServerInvalidField) {
    const invalidPanel = firstServerInvalidField.closest('[data-case-panel]');

    if (invalidPanel) {
        const tabId = invalidPanel.dataset.casePanel;

        document.querySelectorAll('[data-case-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.casePanel !== tabId;
        });
        document.querySelectorAll('[data-case-tab]').forEach((tab) => {
            const isActive = tab.dataset.caseTab === tabId;

            tab.setAttribute('aria-selected', String(isActive));
            tab.classList.toggle('border-[#800000]', isActive);
            tab.classList.toggle('text-[#800000]', isActive);
            tab.classList.toggle('border-transparent', !isActive);
            tab.classList.toggle('text-slate-500', !isActive);
        });
    }

    firstServerInvalidField.focus({ preventScroll: true });
    firstServerInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
        delete form.dataset.submitting;
    });

    document.querySelectorAll('[data-form-submit-status]').forEach((status) => {
        const button = status.closest('button, input');

        status.remove();
        button?.removeAttribute('aria-busy');
        button?.classList.remove('cursor-wait', 'opacity-70');

        if (button) {
            button.disabled = false;
        }
    });
});


const caseChoice = document.querySelector('#case-id');
const generatedTitle = document.querySelector('#hearing-title');
if (caseChoice && generatedTitle) {
    const updateTitle = () => { generatedTitle.value = caseChoice.selectedOptions[0]?.dataset.category ?? ''; };
    caseChoice.addEventListener('change', updateTitle);
    updateTitle();
}


document.querySelectorAll('[data-document-workspace]').forEach((workspace) => {
    const preview = workspace.querySelector('[data-draft-dialog]');
    const frame = preview.querySelector('[data-draft-frame]');
    const instances = preview.querySelector('[data-draft-instance]');
    const language = preview.querySelector('[data-draft-language]');
    const update = () => {
        const url = new URL(instances.value, window.location.origin);
        url.searchParams.set('document_language', language.value);
        frame.src = url.href;
    };
    workspace.querySelectorAll('[data-document-dialog]').forEach((button) => {
        button.addEventListener('click', () => document.getElementById(button.dataset.documentDialog).showModal());
    });
    workspace.querySelectorAll('[data-document-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog').close());
    });
    const choices = new Map();
    workspace.querySelectorAll('[data-draft-preview]').forEach((button) => {
        button.addEventListener('click', () => {
            language.hidden = button.dataset.draftFixedLanguage === '1';
            instances.replaceChildren(...JSON.parse(button.dataset.draftUrls).map((item) => new Option(item.label, item.url)));
            instances.value = choices.get(button.dataset.draftTitle) ?? instances.options[instances.options.length - 1].value;
            preview.dataset.selectedTitle = button.dataset.draftTitle;
            preview.querySelector('[data-draft-heading]').textContent = button.dataset.draftTitle;
            update();
            preview.showModal();
        });
    });
    workspace.querySelectorAll('[data-packet-print]').forEach((button) => {
        button.addEventListener('click', () => {
            language.hidden = button.dataset.draftFixedLanguage === '1';
            preview.querySelector('[data-draft-heading]').textContent = 'Saved packet document';
            instances.replaceChildren(new Option('Saved packet information', button.dataset.packetPrint));
            frame.addEventListener('load', () => frame.contentWindow?.print(), { once: true });
            update();
            preview.showModal();
        });
    });
    instances.addEventListener('change', () => { choices.set(preview.dataset.selectedTitle, instances.value); update(); });
    language.addEventListener('change', update);
    preview.querySelector('[data-draft-print]').addEventListener('click', () => frame.contentWindow?.print());
    const requested = new URLSearchParams(window.location.search).get('document');
    if (requested) { document.getElementById(`prepare-${requested}`)?.showModal(); }
});


document.querySelectorAll('[data-admin-case-management]').forEach((management) => {
    management.querySelectorAll('[data-admin-delete]').forEach((button) => button.addEventListener('click', () => document.getElementById(button.dataset.adminDelete)?.showModal()));
    management.querySelectorAll('[data-admin-cancel]').forEach((button) => button.addEventListener('click', () => button.closest('dialog').close()));
    if (management.dataset.reopenDelete) document.getElementById(`delete-case-${management.dataset.reopenDelete}`)?.showModal();
    const scrollKey = `admin-record-scroll:${window.location.pathname}`;
    management.querySelectorAll('[data-admin-record-form]').forEach((form) => form.addEventListener('submit', (event) => {
        queueMicrotask(() => {
            if (event.defaultPrevented || !form.checkValidity()) return;
            form.querySelectorAll('button[type="submit"], button:not([type])').forEach((button) => { button.disabled = true; });
            sessionStorage.setItem(scrollKey, JSON.stringify({ query: window.location.search, top: window.scrollY }));
        });
    }));
    window.addEventListener('pageshow', () => {
        const saved = sessionStorage.getItem(scrollKey);
        sessionStorage.removeItem(scrollKey);
        if (!saved) return;
        try {
            const position = JSON.parse(saved);
            if (position.query === window.location.search) requestAnimationFrame(() => window.scrollTo({ top: position.top, behavior: 'auto' }));
        } catch { /* Ignore expired or malformed local navigation state. */ }
    });
});
