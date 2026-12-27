import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { onScopeDispose, readonly, ref } from 'vue';

/** Below this a page feels instant, and a skeleton would only flash. */
const NOTICEABLE = 250;

/** True while this page's own list is loading: a filter, a search or another page of it. */
export function useWaiting(): Readonly<Ref<boolean>> {
    const waiting = ref(false);
    if (typeof window === 'undefined') return readonly(waiting);

    const path = window.location.pathname;
    let running = 0;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const counts = (visit: PendingVisit) =>
        visit.method === 'get' &&
        !visit.async &&
        !visit.prefetch &&
        !visit.only.length &&
        visit.url.pathname === path;

    const stopStart = router.on('start', ({ detail: { visit } }) => {
        if (!counts(visit)) return;
        running++;
        clearTimeout(timer);
        timer = setTimeout(() => (waiting.value = true), NOTICEABLE);
    });
    // Counted, because typing on cancels the visit before it.
    const stopFinish = router.on('finish', ({ detail: { visit } }) => {
        if (!counts(visit)) return;
        running = Math.max(0, running - 1);
        if (running) return;
        clearTimeout(timer);
        waiting.value = false;
    });

    onScopeDispose(() => {
        stopStart();
        stopFinish();
        clearTimeout(timer);
    });

    return readonly(waiting);
}
