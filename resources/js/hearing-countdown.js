export function localCalendarDate(now = new Date(), timeZone = 'Asia/Manila') {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(now).map(({ type, value }) => [type, value]));
    return `${parts.year}-${parts.month}-${parts.day}`;
}

export function calendarDaysUntil(date, now = new Date(), timeZone = 'Asia/Manila') {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date ?? '')) return null;
    const timestamp = Date.parse(`${date}T00:00:00Z`);
    if (!Number.isFinite(timestamp) || new Date(timestamp).toISOString().slice(0, 10) !== date) return null;
    return Math.round((timestamp - Date.parse(`${localCalendarDate(now, timeZone)}T00:00:00Z`)) / 86_400_000);
}

export function hearingCountdown(hearing, now = new Date(), timeZone = 'Asia/Manila') {
    const ended = hearing.case_closed ? 'Closed' : hearing.resolved ? 'Resolved' : ['Completed', 'Cancelled', 'Postponed', 'No-show'].includes(hearing.status) ? (hearing.status_label || hearing.status) : null;
    if (ended) return { days: null, label: ended, color: '#475569' };
    const days = calendarDaysUntil(hearing.date, now, timeZone);
    if (days === null) return { days, label: 'Date not recorded', color: '#475569' };
    const count = Math.abs(days);
    const label = days === 0 ? 'Today' : `${count} ${count === 1 ? 'day' : 'days'} ${days < 0 ? 'overdue' : 'left'}`;
    const color = days < 0 ? '#b91c1c' : days === 0 ? '#800000' : days <= 3 ? '#9a3412' : days <= 7 ? '#92400e' : '#166534';
    return { days, label, color };
}
