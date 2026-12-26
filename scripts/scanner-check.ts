/** The decisions a phone makes with no internet. Run: node scripts/scanner-check.ts */
import assert from 'node:assert/strict';
import {
    clock,
    codeFrom,
    dayOn,
    digest,
    read,
} from '../resources/js/scanner/resolve.ts';
import type { Person, Roster, Scan } from '../resources/js/scanner/types.ts';

const [maria, shared] = ['a'.repeat(20), 'b'.repeat(20)];
const person = async (id: number, code: string): Promise<Person> => ({
    id,
    name: `Person ${id}`,
    agency: null,
    status: 'Pending',
    codes: [await digest(code)],
    days: [null, null],
});
const roster: Roster = {
    training: { id: 1, name: 'Course', venue: null },
    days: [
        { day: 1, date: '2026-03-02', label: 'March 2' },
        { day: 2, date: '2026-03-03', label: 'March 3' },
    ],
    office: null,
    expires_at: '',
    now: '',
    people: [
        await person(1, maria),
        await person(2, shared),
        await person(3, shared),
    ],
};
const url = (code: string) =>
    `https://example.ph/otrs_v2/public/attendance/account/7/${code}`;
// 12:05 AM in Manila is still the day before in UTC.
const midnight = new Date('2026-03-02T16:05:00Z');
const scan = (state: Scan['state']): Scan => ({
    id: 'x',
    training: 1,
    practice: false,
    participant: 1,
    name: '',
    day: 2,
    time: '07:50 AM',
    at: '',
    state,
});
const kind = async (text: string, at = midnight, scans: Scan[] = []) =>
    (await read(text, roster, scans, at, false)).kind;

assert.equal(codeFrom(url(maria)), maria);
assert.equal(codeFrom(`https://example.ph/attendance/12/${maria}`), maria);
assert.equal(codeFrom(`https://example.ph/verify/${maria}`), null);
assert.equal(
    await digest('abc'),
    'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
);
assert.equal(clock(midnight), '12:05 AM');
assert.equal(clock(new Date('2026-03-03T00:05:00Z')), '08:05 AM');
assert.equal(dayOn(roster, midnight, false)?.day, 2);
assert.equal(dayOn(roster, new Date('2026-01-01'), false), null);
assert.equal(dayOn(roster, new Date('2026-01-01'), true)?.day, 1);

assert.equal(await kind(url(maria)), 'present');
assert.equal(await kind(url(shared)), 'choose');
assert.equal(await kind(url('c'.repeat(20))), 'not-listed');
assert.equal(await kind('https://example.ph'), 'invalid');
assert.equal(await kind(url(maria), new Date('2026-01-01')), 'wrong-day');
assert.equal(await kind(url(maria), midnight, [scan('waiting')]), 'already');
assert.equal(await kind(url(maria), midnight, [scan('refused')]), 'present');

console.log('Scanner decisions: all right.');
