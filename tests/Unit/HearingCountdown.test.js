import test from 'node:test';
import assert from 'node:assert/strict';
import { localCalendarDate, calendarDaysUntil, hearingCountdown } from '../../resources/js/hearing-countdown.js';

const current = new Date('2026-12-13T03:00:00Z');
const scheduled = (date) => ({ date, status: 'Scheduled' });

for (const [date, days, label, color] of [
    ['2026-12-28', 15, '15 days left', '#166534'],
    ['2026-12-20', 7, '7 days left', '#92400e'],
    ['2026-12-17', 4, '4 days left', '#92400e'],
    ['2026-12-16', 3, '3 days left', '#9a3412'],
    ['2026-12-14', 1, '1 day left', '#9a3412'],
    ['2026-12-13', 0, 'Today', '#800000'],
    ['2026-12-12', -1, '1 day overdue', '#b91c1c'],
    ['2026-12-10', -3, '3 days overdue', '#b91c1c'],
]) {
    test(label, () => assert.deepEqual(hearingCountdown(scheduled(date), current, 'Asia/Manila'), { days, label, color }));
}

test('uses the configured timezone across midnight even when the device date differs', () => {
    const now = new Date('2026-12-13T16:01:00Z');
    assert.equal(localCalendarDate(now, 'Asia/Manila'), '2026-12-14');
    assert.equal(hearingCountdown(scheduled('2026-12-14'), now, 'Asia/Manila').label, 'Today');
    assert.equal(hearingCountdown(scheduled('2026-12-14'), now, 'UTC').label, '1 day left');
});

test('calendar days ignore daylight saving and elapsed hearing hours', () => {
    assert.equal(calendarDaysUntil('2026-03-09', new Date('2026-03-08T05:01:00Z'), 'America/New_York'), 1);
    assert.equal(hearingCountdown({ ...scheduled('2026-12-13'), scheduled_at: '2026-12-13T01:00:00' }, current).label, 'Today');
});

for (const status of ['Completed', 'Cancelled', 'Postponed', 'No-show']) {
    test(`${status} is never overdue`, () => {
        const result = hearingCountdown({ date: '2026-01-01', status }, current);
        assert.equal(result.days, null);
        assert.equal(result.label, status);
    });
}

test('resolved and closed cases are never overdue', () => {
    assert.equal(hearingCountdown({ ...scheduled('2026-01-01'), resolved: true }, current).label, 'Resolved');
    assert.equal(hearingCountdown({ ...scheduled('2026-01-01'), case_closed: true }, current).label, 'Closed');
});

test('rescheduling and local midnight recalculate from current inputs', () => {
    const hearing = scheduled('2026-12-14');
    assert.equal(hearingCountdown(hearing, current).label, '1 day left');
    hearing.date = '2026-12-20';
    assert.equal(hearingCountdown(hearing, current).label, '7 days left');
    assert.equal(hearingCountdown(hearing, new Date('2026-12-13T16:01:00Z')).label, '6 days left');
});

test('does not use statutory deadlines as hearing countdowns', () => {
    assert.equal(hearingCountdown({ ...scheduled('2026-12-20'), procedure_deadline_date: '2026-12-01' }, current).label, '7 days left');
});

test('missing and invalid hearing dates remain undated', () => {
    for (const date of [null, '', 'invalid', '2026-02-30']) {
        assert.equal(hearingCountdown(scheduled(date), current).label, 'Date not recorded');
    }
});
