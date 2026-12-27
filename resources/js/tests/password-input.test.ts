import { expect, it } from 'vite-plus/test';
import type { Component, Ref } from 'vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { render } from './render';

it.each([
    [false, 'Show password'],
    [true, 'Hide password'],
])('has one eye, password shown: %s', async (shown, label) => {
    const original = PasswordInput as unknown as {
        setup: (...args: unknown[]) => { showPassword: Ref<boolean> };
    };
    const html = await render({
        ...original,
        setup: (props: unknown, context: unknown) => {
            const state = original.setup(props, context);
            state.showPassword.value = shown;

            return state;
        },
        directives: { focus: {} },
    } as unknown as Component);

    expect(html).toContain(label);
    expect(html.match(/<svg/g)).toHaveLength(1);
});
