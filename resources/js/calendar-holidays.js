export function holidaysOn(date, dates = {}) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return [];
    const entries = dates[date];
    return Array.isArray(entries) ? entries.filter((entry) => typeof entry?.name === 'string' && entry.name.trim()) : [];
}

export function holidayNames(date, dates = {}) {
    return [...new Set(holidaysOn(date, dates).map((holiday) => holiday.name))];
}
