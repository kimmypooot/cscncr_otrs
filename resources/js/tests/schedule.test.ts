import { expect, it } from 'vite-plus/test';
import { isOn, monthWeeks, shiftDay, shiftMonth } from '@/lib/schedule';

it('lays out a month in full weeks from Sunday', () => {
    const january = monthWeeks('2027-01');

    expect(january[0]).toEqual([
        ...Array(5).fill(null),
        '2027-01-01',
        '2027-01-02',
    ]);
    expect(january.every((week) => week.length === 7)).toBe(true);
    expect(january.flat().filter(Boolean)).toHaveLength(31);
    expect(monthWeeks('2028-02').flat().filter(Boolean)).toHaveLength(29);
});

it('finds a training on each of its days and in each of its months', () => {
    const training = { start_date: '2026-12-30', end_date: '2027-01-02' };

    expect(isOn(training, '2026-12-29')).toBe(false);
    expect(isOn(training, '2026-12-31')).toBe(true);
    expect(isOn(training, '2027-01-02')).toBe(true);
    expect(isOn(training, '2027-01-03')).toBe(false);
    expect(isOn(training, '2026-12')).toBe(true);
    expect(isOn(training, '2027-01')).toBe(true);
});

it('handles a training with one date or none', () => {
    expect(
        isOn({ start_date: '2027-01-05', end_date: null }, '2027-01-05'),
    ).toBe(true);
    expect(isOn({ start_date: null, end_date: null }, '2027-01')).toBe(false);
});

it('steps over the end of a year', () => {
    expect(shiftMonth('2026-12', 1)).toBe('2027-01');
    expect(shiftDay('2027-01-01', -1)).toBe('2026-12-31');
});
