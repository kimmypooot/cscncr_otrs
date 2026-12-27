import { expect, it } from 'vite-plus/test';
import DateTile from '@/components/public/DateTile.vue';
import { render } from './render';

const text = async (start: string | null, end: string | null) =>
    (await render(DateTile, { start, end }))
        .replace(/<[^>]*>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

it('shows the month, day and year of one date', async () => {
    expect(await text('2026-12-27', '2026-12-27')).toBe(
        'December 27, 2026 December 27 2026',
    );
    expect(await text('2026-12-27', null)).toContain('December 27 2026');
});

it('shows a range in one month', async () => {
    expect(await text('2027-01-12', '2027-01-14')).toContain(
        'January 12–14 2027',
    );
});

it('puts each day under its own month when a training crosses months', async () => {
    expect(await text('2026-12-30', '2027-01-02')).toBe(
        'December 30, 2026 to January 2, 2027 Dec Jan 30 2 2026–2027',
    );
});

it('says when there is no date yet', async () => {
    expect(await text(null, null)).toBe('Date to be announced');
});
