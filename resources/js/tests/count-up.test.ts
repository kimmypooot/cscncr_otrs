import { expect, it } from 'vite-plus/test';
import CountUp from '@/components/CountUp.vue';
import { render } from './render';

it('reads out the final number once, whatever is on screen', async () => {
    const html = await render(CountUp, { value: 22866 });

    expect(html).toMatch(/<span class="sr-only">22,866<\/span>/);
    expect(html).toMatch(/<span aria-hidden="true"[^>]*>22,866<\/span>/);
});

it('can show money', async () => {
    const html = await render(CountUp, {
        value: 3200,
        format: (n: number) => `₱${n}`,
    });

    expect(html).toContain('₱3200');
});
