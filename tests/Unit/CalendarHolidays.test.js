import test from 'node:test';
import assert from 'node:assert/strict';
import { holidaysOn, holidayNames } from '../../resources/js/calendar-holidays.js';

const dates = {
    '2026-07-01': [{ name: 'Province holiday', area: 'Davao del Sur' }, { name: 'City holiday', area: 'Digos City' }],
    '2027-07-01': [{ name: 'Next year holiday', area: 'Davao del Sur' }],
};

test('preserves multiple holidays on the selected date', () => {
    assert.equal(holidaysOn('2026-07-01', dates).length, 2);
    assert.deepEqual(holidayNames('2026-07-01', dates), ['Province holiday', 'City holiday']);
});
test('uses exact year-specific dates across month and year changes', () => {
    assert.deepEqual(holidayNames('2027-07-01', dates), ['Next year holiday']);
    assert.deepEqual(holidayNames('2026-08-01', dates), []);
    assert.deepEqual(holidayNames('2028-07-01', dates), []);
});
test('missing data does not invent dates or duplicate indicators', () => {
    assert.deepEqual(holidaysOn('invalid', dates), []);
    assert.deepEqual(holidayNames('2026-01-01'), []);
    assert.deepEqual(holidayNames('2026-07-01', { '2026-07-01': [{ name: 'Holiday' }, { name: 'Holiday' }] }), ['Holiday']);
});
