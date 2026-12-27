import type { EffectScope, Ref } from 'vue';
import { effectScope } from 'vue';
import { afterEach, beforeEach, expect, it, vi } from 'vite-plus/test';
import { useWaiting } from '@/composables/useWaiting';

const listeners = vi.hoisted(
    () => new Map<string, Set<(event: unknown) => void>>(),
);

vi.mock('@inertiajs/vue3', () => ({
    router: {
        on: (name: string, listener: (event: unknown) => void) => {
            listeners.set(
                name,
                (listeners.get(name) ?? new Set()).add(listener),
            );

            return () => listeners.get(name)?.delete(listener);
        },
    },
}));

const visit = (name: 'start' | 'finish', changes = {}) =>
    listeners.get(name)?.forEach((listener) =>
        listener({
            detail: {
                visit: {
                    method: 'get',
                    url: new URL('http://localhost/email-log?q=a'),
                    only: [],
                    async: false,
                    prefetch: false,
                    ...changes,
                },
            },
        }),
    );

let scope: EffectScope;
let waiting: Readonly<Ref<boolean>>;

beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal('window', { location: { pathname: '/email-log' } });
    scope = effectScope();
    waiting = scope.run(useWaiting)!;
});

afterEach(() => {
    scope.stop();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

it('waits a moment, so a quick answer never flashes', () => {
    visit('start');
    vi.advanceTimersByTime(249);
    expect(waiting.value).toBe(false);
    vi.advanceTimersByTime(1);
    expect(waiting.value).toBe(true);
    visit('finish');
    expect(waiting.value).toBe(false);
});

it('never shows when the answer comes first', () => {
    visit('start');
    vi.advanceTimersByTime(100);
    visit('finish');
    vi.advanceTimersByTime(1000);
    expect(waiting.value).toBe(false);
});

it('stays until the last search finishes, and no longer', () => {
    visit('start');
    visit('start');
    vi.advanceTimersByTime(250);
    visit('finish');
    expect(waiting.value).toBe(true);
    visit('finish');
    expect(waiting.value).toBe(false);
});

it.each([
    ['opening one person', { only: ['person'] }],
    ['saving', { method: 'post' }],
    ['a refresh in the background', { async: true }],
    ['loading a page ahead', { prefetch: true }],
    ['going to another page', { url: new URL('http://localhost/help') }],
])('does not count %s', (_, changes) => {
    visit('start', changes);
    vi.advanceTimersByTime(1000);
    expect(waiting.value).toBe(false);
});

it('stops listening when the list is gone', () => {
    scope.stop();
    expect(listeners.get('start')?.size).toBe(0);
    expect(listeners.get('finish')?.size).toBe(0);
});
