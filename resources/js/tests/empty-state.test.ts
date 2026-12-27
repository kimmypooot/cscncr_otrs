import { expect, it } from 'vite-plus/test';
import EmptyState from '@/components/EmptyState.vue';
import { render } from './render';

it('says what is missing and what to do next', async () => {
    const html = await render(
        EmptyState,
        { title: 'No trainings yet', text: 'Add the first one.' },
        'Add training',
    );

    expect(html).toContain('No trainings yet');
    expect(html).toContain('Add the first one.');
    expect(html).toContain('Add training');
    expect(html).toContain('aria-hidden="true"');
});

it('leaves no gap when there is no explanation', async () => {
    const html = await render(EmptyState, { title: 'No emails match' });

    expect(html.match(/<p[ >]/g)).toHaveLength(1);
});

it('is green when everything is done', async () => {
    const props = { title: 'Nothing is waiting for you' };

    expect(await render(EmptyState, { ...props, kind: 'done' })).toContain(
        'text-ok',
    );
    expect(await render(EmptyState, props)).not.toContain('text-ok');
});
