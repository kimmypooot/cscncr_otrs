import { expect, it } from 'vite-plus/test';
import { Button } from '@/components/ui/button';
import { render } from './render';

it('shows that it is working, and cannot be pressed again', async () => {
    const html = await render(Button, { loading: true }, 'Save');

    expect(html).toMatch(/<button[^>]* disabled(?!:)/);
    expect(html).toContain('aria-busy="true"');
    expect(html).toContain('data-slot="button-spinner"');
    expect(html).toContain('Save');
});

it('is an ordinary button when nothing is being saved', async () => {
    const html = await render(Button, { loading: false }, 'Save');

    expect(html).not.toMatch(/<button[^>]* disabled(?!:)/);
    expect(html).not.toContain('aria-busy');
    expect(html).not.toContain('button-spinner');
    expect(html).toContain('Save');
});

it('can be off for another reason, without a spinner', async () => {
    const html = await render(Button, { disabled: true }, 'Save');

    expect(html).toMatch(/<button[^>]* disabled(?!:)/);
    expect(html).not.toContain('button-spinner');
});
