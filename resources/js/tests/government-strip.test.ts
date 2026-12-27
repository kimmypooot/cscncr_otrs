import { expect, it } from 'vite-plus/test';
import GovernmentStrip from '@/components/public/GovernmentStrip.vue';
import { manilaTime } from '@/lib/office';
import { render } from './render';

it('shows Manila time whatever the time zone of the device', () => {
    const text = manilaTime(new Date('2026-12-26T16:30:00Z'));

    expect(text).toContain('December 27, 2026');
    expect(text).toContain('12:30');
});

it('names the Republic and the standard time without interrupting screen readers', async () => {
    const html = await render(GovernmentStrip);

    expect(html).toContain('Republic of the Philippines');
    expect(html).toContain('Philippine Standard Time');
    expect(html).not.toContain('aria-live');
});
