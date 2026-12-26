import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { roster as rosterUrl, sync, unlock as unlockUrl } from '@/routes/scan';
import { signal } from './camera';
import { clock, dayOn, decide, markedAt, read } from './resolve';
import {
    deleteOldRosters,
    deleteRoster,
    deleteScans,
    loadRoster,
    loadScans,
    saveRoster,
    saveScans,
} from './store';
import type { Person, Roster, Scan, Verdict } from './types';

export interface StationProps {
    token: string;
    state: 'active' | 'off' | 'expired' | 'unknown';
    training: string | null;
    trainingId: number | null;
    label: string | null;
    practice: boolean;
    /** Where the service worker is, and the pages it may serve. */
    worker: string;
    workerScope: string;
}

const BATCH = 200;
/** Venue Wi-Fi without internet looks connected to a phone, so nothing announces the signal's return. */
const SEND_EVERY = 15_000;
/** Often enough to see the other doors, rarely enough for mobile data. */
const LIST_EVERY = 5 * 60_000;
const CLOCK_LIMIT = 5 * 60_000;

/** The server's refusal. Anything else is a missing signal, and is simply tried again. */
class Refused extends Error {
    constructor(
        readonly status: number,
        message: string,
    ) {
        super(message);
    }
}

export function useStation(props: StationProps) {
    const key = `otrs-scanner:${props.token}`;
    const phase = ref<'loading' | 'ended' | 'code' | 'list' | 'ready'>(
        'loading',
    );
    const list = shallowRef<Roster | null>(null);
    const scans = ref<Scan[]>([]);
    const verdict = shallowRef<Verdict | { kind: 'not-saved' } | null>(null);
    const now = ref(new Date());
    const online = ref(navigator.onLine);
    const updating = ref(false);
    const problem = ref('');
    const clockWrong = ref(false);
    /** The page itself is saved, so it opens with no signal. */
    const saved = ref(false);
    let sending = false;
    let reading = false;
    let listedAt = 0;

    const day = computed(
        () => list.value && dayOn(list.value, now.value, props.practice),
    );
    const timeOf = (person: Person) =>
        day.value ? markedAt(person, scans.value, day.value.day) : null;
    const here = computed(
        () => list.value?.people.filter((p) => timeOf(p) !== null).length ?? 0,
    );
    const waiting = computed(() =>
        scans.value.filter((scan) => scan.state === 'waiting'),
    );
    const refused = computed(() =>
        scans.value.filter((scan) => scan.state === 'refused'),
    );

    async function call<T>(url: string, body?: unknown): Promise<T> {
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Scan-Grant': localStorage.getItem(key) ?? '',
            },
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'omit',
            signal: AbortSignal.timeout(20_000),
        });
        if (response.ok) return (await response.json()) as T;

        const answer = (await response.json().catch(() => ({}))) as {
            message?: string;
        };
        throw new Refused(
            response.status,
            answer.message ?? 'OTRS could not answer.',
        );
    }

    /** What to do when OTRS could not be asked, or said no. */
    async function failed(error: unknown) {
        if (error instanceof Refused && error.status === 410) {
            localStorage.removeItem(key);
            await deleteRoster(props.token);
            list.value = null;
            phase.value = 'ended';
        } else if (error instanceof Refused && error.status === 401) {
            localStorage.removeItem(key);
            phase.value = 'code';
        } else {
            problem.value =
                error instanceof Refused && error.status < 500
                    ? error.message
                    : 'No answer from OTRS yet. Scans are safe on this phone.';
        }
    }

    async function send() {
        if (sending || !localStorage.getItem(key)) return;
        sending = true;
        try {
            while (waiting.value.length) {
                const batch = waiting.value.slice(0, BATCH);
                const { results } = await call<{
                    results: {
                        id: string;
                        status: 'recorded' | 'already' | 'refused';
                        message: string | null;
                    }[];
                }>(sync(props.token).url, {
                    scans: batch.map(({ id, participant, at }) => ({
                        id,
                        participant,
                        at,
                    })),
                });
                const answers = new Map(results.map((r) => [r.id, r]));
                const done = batch.flatMap((scan): Scan[] => {
                    const answer = answers.get(scan.id);

                    return answer
                        ? [
                              {
                                  ...scan,
                                  state:
                                      answer.status === 'refused'
                                          ? 'refused'
                                          : 'sent',
                                  message: answer.message,
                              },
                          ]
                        : [];
                });
                // An answer about none of them would repeat for ever.
                if (!done.length) break;
                await keep(done);
                problem.value = '';
            }
        } catch (error) {
            await failed(error);
        } finally {
            sending = false;
        }
    }

    async function keep(changed: Scan[]) {
        await saveScans(changed);
        const byId = new Map(changed.map((scan) => [scan.id, scan]));
        scans.value = scans.value.map((scan) => byId.get(scan.id) ?? scan);
    }

    async function forget(which: Scan[]) {
        await deleteScans(which);
        const gone = new Set(which.map((scan) => scan.id));
        scans.value = scans.value.filter((scan) => !gone.has(scan.id));
    }

    async function refresh() {
        if (updating.value || !localStorage.getItem(key)) return;
        updating.value = true;
        try {
            await send();
            // Sent before this list was made, so the list already has them.
            const covered = scans.value.filter((s) => s.state === 'sent');
            const fresh = await call<Roster>(rosterUrl(props.token).url);
            await saveRoster({ ...fresh, token: props.token });
            list.value = fresh;
            listedAt = Date.now();
            clockWrong.value =
                Math.abs(Date.now() - new Date(fresh.now).getTime()) >
                CLOCK_LIMIT;
            // OTRS never has practice scans, so this phone keeps them.
            if (!props.practice) await forget(covered);
            phase.value = 'ready';
            problem.value = '';
        } catch (error) {
            await failed(error);
        } finally {
            updating.value = false;
        }
    }

    async function unlock(code: string): Promise<string | null> {
        try {
            const { grant } = await call<{ grant: string }>(
                unlockUrl(props.token).url,
                { code },
            );
            localStorage.setItem(key, grant);
            phase.value = list.value ? 'ready' : 'list';
            void refresh();

            return null;
        } catch (error) {
            if (!(error instanceof Refused))
                return 'There is no internet. The code needs it once.';
            if (error.status === 410) await failed(error);

            return error.status === 429
                ? 'Too many tries. Please wait a minute.'
                : error.message;
        }
    }

    function show(next: typeof verdict.value) {
        verdict.value = next;
        if (next?.kind !== 'choose') signal(next?.kind === 'present');
    }

    async function onRead(text: string) {
        // A question on the screen is answered before the next person is scanned.
        if (reading || !list.value || verdict.value?.kind === 'choose') return;
        reading = true;
        try {
            const at = new Date();
            now.value = at;
            const next = await read(
                text,
                list.value,
                scans.value,
                at,
                props.practice,
            );
            if (next.kind === 'present') await mark(next.person, at);
            else show(next);
        } finally {
            reading = false;
        }
    }

    /** Said to be present only once it is safely on the phone. */
    async function mark(person: Person, at = new Date()) {
        if (!list.value) return;
        const next = decide(
            [person],
            list.value,
            scans.value,
            at,
            props.practice,
        );
        const today = dayOn(list.value, at, props.practice);
        if (next.kind !== 'present' || !today) return show(next);

        const scan: Scan = {
            id: crypto.randomUUID(),
            training: list.value.training.id,
            practice: props.practice,
            participant: person.id,
            name: person.name,
            day: today.day,
            time: clock(at),
            at: at.toISOString(),
            state: 'waiting',
        };
        try {
            await saveScans([scan]);
        } catch {
            return show({ kind: 'not-saved' });
        }
        scans.value = [...scans.value, scan];
        show(next);
        void send();
    }

    /** Lets this page open with no signal. The scanner still works without it, while it stays open. */
    async function savePage() {
        if (!('serviceWorker' in navigator)) return;
        try {
            navigator.serviceWorker.addEventListener('message', (event) => {
                saved.value = event.data === 'saved';
            });
            await navigator.serviceWorker.register(props.worker, {
                scope: props.workerScope,
            });
            const { active } = await navigator.serviceWorker.ready;
            const files = [
                ...performance.getEntriesByType('resource').map((e) => e.name),
                ...[
                    ...document.querySelectorAll<HTMLLinkElement>('link[href]'),
                ].map((link) => link.href),
                ...[
                    ...document.querySelectorAll<HTMLScriptElement>(
                        'script[src]',
                    ),
                ].map((script) => script.src),
            ].filter((url) => url.startsWith(`${location.origin}/`));
            active?.postMessage({
                page: location.origin + location.pathname,
                files: [...new Set(files)].filter((url) =>
                    url.includes('/build/'),
                ),
            });
            await navigator.storage?.persist?.();
        } catch {
            saved.value = false;
        }
    }

    const timer = setInterval(() => {
        now.value = new Date();
        if (!navigator.onLine || phase.value !== 'ready') return;
        if (Date.now() - listedAt > LIST_EVERY) void refresh();
        else void send();
    }, SEND_EVERY);
    const connected = () => {
        online.value = navigator.onLine;
        if (online.value) void refresh();
    };
    const back = () => {
        if (document.visibilityState !== 'visible') return;
        now.value = new Date();
        void send();
    };

    onMounted(async () => {
        window.addEventListener('online', connected);
        window.addEventListener('offline', connected);
        document.addEventListener('visibilitychange', back);
        try {
            await deleteOldRosters();
            if (props.trainingId !== null)
                scans.value = await loadScans(props.trainingId, props.practice);
            if (props.state !== 'active') {
                localStorage.removeItem(key);
                await deleteRoster(props.token);
                phase.value = 'ended';

                return;
            }
            list.value = (await loadRoster(props.token)) ?? null;
        } catch {
            problem.value =
                'This browser cannot save scans. Please turn off private browsing, or use another browser.';
            phase.value = 'list';

            return;
        }
        if (!localStorage.getItem(key)) phase.value = 'code';
        else {
            phase.value = list.value ? 'ready' : 'list';
            void refresh();
        }
        void savePage();
    });
    onBeforeUnmount(() => {
        clearInterval(timer);
        window.removeEventListener('online', connected);
        window.removeEventListener('offline', connected);
        document.removeEventListener('visibilitychange', back);
    });

    return {
        phase,
        list,
        scans,
        verdict,
        online,
        updating,
        problem,
        clockWrong,
        saved,
        day,
        here,
        waiting,
        refused,
        timeOf,
        unlock,
        refresh,
        onRead,
        mark,
        forget,
        /** Refused under an office's link, perhaps, and fine under HRD's. */
        retry: async () => {
            await keep(refused.value.map((s) => ({ ...s, state: 'waiting' })));
            await send();
        },
    };
}
