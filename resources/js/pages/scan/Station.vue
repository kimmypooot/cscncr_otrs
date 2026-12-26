<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CloudOff,
    Flashlight,
    RefreshCw,
    Search,
} from '@lucide/vue';
import Notice from '@/components/Notice.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statusVariant } from '@/lib/status';
import { Camera, cameraSupported } from '@/scanner/camera';
import { useStation, type StationProps } from '@/scanner/station';
import type { Person } from '@/scanner/types';

/** The attendance scanner: opened from a link on any phone, and used with or without internet. */
const props = defineProps<StationProps>();
const station = useStation(props);
const {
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
} = station;

const code = ref('');
const codeError = ref('');
const checking = ref(false);
async function unlock() {
    checking.value = true;
    codeError.value = (await station.unlock(code.value.trim())) ?? '';
    checking.value = false;
}

const video = ref<HTMLVideoElement | null>(null);
const cameraError = ref('');
const hasLight = ref(false);
const lightOn = ref(false);
let camera: Camera | null = null;

async function startCamera() {
    stopCamera();
    if (!video.value) return;
    if (!cameraSupported()) {
        cameraError.value =
            'This browser cannot open the camera. Please use Chrome or Safari, or find names below.';

        return;
    }
    const opening = (camera = new Camera(
        video.value,
        (text) => void station.onRead(text),
    ));
    try {
        await opening.start();
        cameraError.value = '';
        hasLight.value = opening.hasLight();
    } catch {
        opening.stop();
        if (camera === opening)
            cameraError.value =
                'The camera did not open. Please allow it for this site in the browser, then try again.';
    }
}
function stopCamera() {
    camera?.stop();
    camera = null;
    lightOn.value = false;
}
async function toggleLight() {
    lightOn.value = !lightOn.value;
    await camera?.light(lightOn.value).catch(() => (hasLight.value = false));
}
// Phones take the camera away from a page in the background.
const visibility = () => {
    if (phase.value !== 'ready') return;
    if (document.visibilityState === 'visible') void startCamera();
    else stopCamera();
};
document.addEventListener('visibilitychange', visibility);
watch(phase, async (now) => {
    await nextTick();
    if (now === 'ready') void startCamera();
    else stopCamera();
});
onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', visibility);
    stopCamera();
});

const search = ref('');
const found = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    if (!words.length) return [];

    return (list.value?.people ?? [])
        .filter((person) => {
            const text = `${person.name} ${person.agency ?? ''}`.toLowerCase();

            return words.every((word) => text.includes(word));
        })
        .slice(0, 20);
});
function pick(person: Person) {
    verdict.value = { kind: 'choose', people: [person], byName: true };
}
async function confirm(person: Person) {
    await station.mark(person);
    search.value = '';
}

const message = computed(() => {
    const now = verdict.value;
    switch (now?.kind) {
        case 'present':
            return {
                good: true,
                title: now.person.name,
                text: `Present ${now.time}`,
                person: now.person,
            };
        case 'already':
            return {
                good: true,
                title: now.person.name,
                text: `Already present, ${now.time}`,
                person: now.person,
            };
        case 'wrong-day':
            return {
                good: false,
                title: now.people[0].name,
                text: 'There is no training today, so attendance was not recorded.',
                person: null,
            };
        case 'not-listed':
            return {
                good: false,
                title: 'Not on this list',
                text: 'If they have just registered, press Update list. If not, please send them to the registration desk.',
                person: null,
            };
        case 'invalid':
            return {
                good: false,
                title: 'Not an attendance QR code',
                text: 'Ask for the QR code under My Account, or find their name below.',
                person: null,
            };
        case 'not-saved':
            return {
                good: false,
                title: 'Not saved',
                text: 'This phone has no room to save the scan. Please write the name down and tell HRD.',
                person: null,
            };
        default:
            return null;
    }
});
const recent = computed(() => scans.value.slice(-5).reverse());
</script>

<template>
    <Head title="Attendance scanner" />

    <div class="mx-auto flex min-h-dvh w-full max-w-lg flex-col gap-4 p-4">
        <header class="flex items-center gap-3">
            <div class="min-w-0">
                <h1 class="text-lg font-semibold wrap-anywhere">
                    {{ training ?? 'Attendance scanner' }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        [
                            day ? `Day ${day.day}, ${day.label}` : null,
                            label,
                            list?.office,
                        ]
                            .filter(Boolean)
                            .join(' · ') || 'Attendance scanner'
                    }}
                </p>
            </div>
        </header>

        <Notice v-if="practice" tone="warning">
            <b>Practice.</b> Nothing scanned here is recorded in OTRS.
        </Notice>

        <p v-if="phase === 'loading'" role="status">Opening the scanner…</p>

        <section
            v-else-if="phase === 'ended'"
            class="grid gap-3 rounded-2xl border bg-card p-5"
        >
            <h2 class="text-xl font-semibold">This link no longer works</h2>
            <p>
                It was turned off, it expired, or it was copied incompletely.
                Please ask the person who set it up for a new one.
            </p>
            <Notice v-if="waiting.length" tone="warning">
                {{ waiting.length }}
                {{ waiting.length === 1 ? 'scan is' : 'scans are' }} still on
                this phone. Open a new link for this training here to send
                {{ waiting.length === 1 ? 'it' : 'them' }}. Please do not clear
                this browser's data.
            </Notice>
        </section>

        <form
            v-else-if="phase === 'code'"
            class="grid gap-3 rounded-2xl border bg-card p-5"
            @submit.prevent="unlock"
        >
            <Label for="code" class="text-xl font-semibold"
                >Type the 6-digit code</Label
            >
            <p id="code-help">
                You were given it together with this link. It is needed once,
                and it needs internet.
            </p>
            <Input
                id="code"
                v-model="code"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                required
                class="h-14 text-center text-2xl tracking-[0.4em]"
                aria-describedby="code-help code-error"
                :aria-invalid="!!codeError"
            />
            <p
                id="code-error"
                class="text-sm text-destructive empty:hidden"
                role="alert"
            >
                {{ codeError }}
            </p>
            <Button size="lg" :disabled="checking || code.trim().length !== 6"
                >Open scanner</Button
            >
        </form>

        <section
            v-else-if="phase === 'list'"
            class="grid gap-3 rounded-2xl border bg-card p-5"
        >
            <h2 class="text-xl font-semibold">Saving the list</h2>
            <p role="status">
                {{
                    updating
                        ? 'The participant list is being saved on this phone…'
                        : problem ||
                          'The list has not been saved on this phone yet. It needs internet once.'
                }}
            </p>
            <Button :disabled="updating" @click="station.refresh"
                >Try again</Button
            >
        </section>

        <template v-else>
            <Notice v-if="clockWrong" tone="warning">
                This phone's clock is wrong, so arrival times will be wrong too.
                Please turn on automatic date and time in its settings.
            </Notice>
            <Notice v-if="!day" tone="warning">
                There is no training today. Training days:
                {{ list?.days.map((d) => d.label).join(', ') }}.
            </Notice>

            <div
                class="relative aspect-square overflow-hidden rounded-2xl bg-deep text-white"
            >
                <video
                    ref="video"
                    class="size-full object-cover"
                    muted
                    playsinline
                    aria-label="Camera view"
                />
                <div
                    v-if="!cameraError"
                    class="pointer-events-none absolute inset-[18%] rounded-2xl border-4 border-white/80"
                />
                <div
                    v-else
                    class="absolute inset-0 grid place-content-center gap-4 p-6 text-center"
                >
                    <p role="alert">{{ cameraError }}</p>
                    <Button
                        class="bg-white text-primary hover:bg-white/90"
                        @click="startCamera"
                        >Try again</Button
                    >
                </div>
                <Button
                    v-if="hasLight"
                    size="icon"
                    class="absolute right-3 bottom-3 size-11 bg-white text-primary hover:bg-white/90"
                    :aria-pressed="lightOn"
                    aria-label="Light"
                    @click="toggleLight"
                    ><Flashlight aria-hidden="true"
                /></Button>
            </div>

            <div aria-live="assertive">
                <div
                    v-if="message"
                    class="flex items-start gap-3 rounded-2xl p-4"
                    :class="
                        message.good
                            ? 'bg-success text-success-foreground'
                            : 'border-2 border-destructive bg-card'
                    "
                >
                    <component
                        :is="message.good ? CircleCheck : CircleAlert"
                        class="mt-0.5 size-7 shrink-0"
                        :class="message.good ? '' : 'text-destructive'"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <p class="text-lg font-semibold wrap-anywhere">
                            {{ message.title }}
                        </p>
                        <p>{{ message.text }}</p>
                        <template v-if="message.person">
                            <p class="text-sm">{{ message.person.agency }}</p>
                            <Badge
                                class="mt-2"
                                :variant="statusVariant(message.person.status)"
                                >Payment: {{ message.person.status }}</Badge
                            >
                        </template>
                    </div>
                </div>
                <div
                    v-else-if="verdict?.kind === 'choose'"
                    class="grid gap-3 rounded-2xl border-2 border-primary bg-card p-4"
                >
                    <p class="font-semibold">
                        {{
                            verdict.byName
                                ? 'Mark this person present without a QR code?'
                                : 'This QR code is shared. Who is here?'
                        }}
                    </p>
                    <Button
                        v-for="person in verdict.people"
                        :key="person.id"
                        class="h-auto min-h-12 justify-start text-left whitespace-normal"
                        :disabled="timeOf(person) !== null"
                        @click="confirm(person)"
                        ><span
                            >{{ person.name
                            }}<span class="block text-sm font-normal">{{
                                timeOf(person)
                                    ? `Already present, ${timeOf(person)}`
                                    : person.agency
                            }}</span></span
                        ></Button
                    >
                    <Button variant="outline" @click="verdict = null"
                        >Cancel</Button
                    >
                </div>
                <p v-else class="text-center text-muted-foreground">
                    Point the camera at a participant's QR code.
                </p>
            </div>

            <dl class="grid grid-cols-3 gap-2 text-center">
                <div
                    v-for="[name, value] in [
                        ['Here', here],
                        ['Not yet', (list?.people.length ?? 0) - here],
                        ['Waiting to send', waiting.length],
                    ]"
                    :key="name"
                    class="flex flex-col-reverse justify-end rounded-xl border bg-card p-3"
                >
                    <dt class="text-sm text-muted-foreground">{{ name }}</dt>
                    <dd class="text-2xl font-semibold tabular-nums">
                        {{ value }}
                    </dd>
                </div>
            </dl>

            <div class="flex flex-wrap items-center gap-3">
                <p class="mr-auto flex min-w-0 items-center gap-2 text-sm">
                    <CloudOff
                        v-if="!online"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{
                        !online
                            ? 'No internet. Scans are saved on this phone.'
                            : problem ||
                              (saved
                                  ? 'Ready to use without internet.'
                                  : 'Keep this page open if you will lose internet.')
                    }}
                </p>
                <Button
                    variant="outline"
                    :disabled="updating || !online"
                    @click="station.refresh"
                    ><RefreshCw aria-hidden="true" />{{
                        updating ? 'Updating…' : 'Update list'
                    }}</Button
                >
            </div>

            <section class="grid gap-2">
                <Label for="find">No QR code? Find the name</Label>
                <div class="relative">
                    <Search
                        class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="find"
                        v-model="search"
                        type="search"
                        autocomplete="off"
                        class="pl-9"
                        placeholder="Name or agency"
                    />
                </div>
                <ul
                    v-if="found.length"
                    class="divide-y overflow-hidden rounded-xl border bg-card"
                >
                    <li v-for="person in found" :key="person.id">
                        <button
                            type="button"
                            class="flex min-h-12 w-full items-center justify-between gap-3 px-4 py-2 text-left hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset disabled:hover:bg-transparent"
                            :disabled="!day || timeOf(person) !== null"
                            @click="pick(person)"
                        >
                            <span class="min-w-0"
                                >{{ person.name
                                }}<span
                                    class="block text-sm text-muted-foreground"
                                    >{{ person.agency }}</span
                                ></span
                            >
                            <span class="shrink-0 text-sm">{{
                                timeOf(person) ?? 'Not yet'
                            }}</span>
                        </button>
                    </li>
                </ul>
                <p v-else-if="search.trim()" class="text-sm">
                    No one by that name on this list. People who register today
                    appear after you press Update list.
                </p>
            </section>

            <section
                v-if="refused.length"
                class="grid gap-3 rounded-2xl border-2 border-destructive bg-card p-4"
            >
                <h2 class="font-semibold">Not accepted by OTRS</h2>
                <ul class="grid gap-1 text-sm">
                    <li v-for="scan in refused" :key="scan.id">
                        <b>{{ scan.name }}</b>, {{ scan.time }}:
                        {{ scan.message }}
                    </li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        :disabled="!online"
                        @click="station.retry"
                        >Send again</Button
                    >
                    <Button variant="ghost" @click="station.forget(refused)"
                        >Remove from this phone</Button
                    >
                </div>
            </section>

            <section v-if="recent.length" class="grid gap-2">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Last scanned on this phone</h2>
                    <Button
                        v-if="practice"
                        size="sm"
                        variant="outline"
                        @click="station.forget(scans)"
                        >Start over</Button
                    >
                </div>
                <ul class="divide-y rounded-xl border bg-card">
                    <li
                        v-for="scan in recent"
                        :key="scan.id"
                        class="flex justify-between gap-3 px-4 py-2 text-sm"
                    >
                        <span class="min-w-0">{{ scan.name }}</span>
                        <span class="shrink-0 text-muted-foreground"
                            >{{ scan.time
                            }}{{
                                scan.state === 'waiting'
                                    ? ', waiting to send'
                                    : scan.state === 'refused'
                                      ? ', not accepted'
                                      : ''
                            }}</span
                        >
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
