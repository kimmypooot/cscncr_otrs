<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Award,
    CalendarDays,
    CircleCheck,
    ClipboardList,
    ClipboardPen,
    FileText,
    KeyRound,
    QrCode,
    ReceiptText,
    Search,
} from '@lucide/vue';
import DateTile from '@/components/DateTile.vue';
import Schedule from '@/components/public/Schedule.vue';
import SpecialEventLabel from '@/components/public/SpecialEventLabel.vue';
import SunRays from '@/components/SunRays.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { legacyAsset } from '@/lib/legacy';
import { OFFICE } from '@/lib/office';
import { featured } from '@/lib/schedule';
import {
    forgot as setPassword,
    index as myTrainings,
    register as participantRegister,
} from '@/routes/my-trainings';
import type { RegisterEntry } from '@/types/otrs';

/** The pictures, video and PDF are served by the legacy site, so an update there shows here. */
const props = defineProps<{ register: RegisterEntry[] }>();

const search = ref('');
const chosen = ref<RegisterEntry | null>(null);
const schedule = useTemplateRef('schedule');
const next = computed(() => featured(props.register));

const jump = () =>
    schedule.value?.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
    });

const closes = (entry: RegisterEntry) => {
    const days = entry.days_until_deadline;

    if (entry.late_registration) return 'Late registration accepted';
    if (days === null) return 'Open for registration';

    return days === 0
        ? 'Closes today'
        : days === 1
          ? 'Closes tomorrow'
          : `Closes in ${days} days`;
};

const STEPS = [
    [
        ClipboardPen,
        'Register',
        'Choose a schedule and fill in your details once.',
    ],
    [
        ReceiptText,
        'Pay',
        'Upload your receipt. Your account shows when it is confirmed.',
    ],
    [
        QrCode,
        'Attend',
        'Face to face: show your QR code at the venue. Online: scan the code shown in the session and check in.',
    ],
    [Award, 'Get your certificate', 'View or download it from your account.'],
] as const;

const LINKS = [
    [
        ReceiptText,
        'Upload your proof of payment',
        'Already paid for an offered training? Send your receipt here.',
        myTrainings().url,
    ],
    [
        CalendarDays,
        '2026 L&D Training Calendar',
        'See every training planned for the year.',
        'https://drive.google.com/drive/folders/1snos7HsIy5TU5okW_ZU9S09HRZ1F9TdH?usp=drive_link',
    ],
    [
        FileText,
        'Letter invites',
        'Download the invitation for your agency.',
        '/%5BOTRS%5D%20APPROVED-TEMPLATE_Invite-Letter_training.pdf',
    ],
    [
        ClipboardList,
        'Agency-Nominated Forms',
        'For participants nominated by their agency.',
        'https://docs.google.com/document/d/15MgfHCHgafHdfWouA1jJEZ0UpDz9V1qq/edit?usp=sharing&ouid=104951555359252420233&rtpof=true&sd=true',
    ],
] as const;

const guidelines = [
    {
        src: legacyAsset('assets/img/ncr_guidelines1_rd_daisy.jpg'),
        alt: 'CSC NCR Agency-Requested Trainings: the six steps for requesting a training',
    },
    {
        src: legacyAsset('assets/img/ncr_guidelines2.jpg'),
        alt: 'Trainings offered on request to government agencies, with their package rates',
    },
];
const enlarged = ref<(typeof guidelines)[number] | null>(null);

const mandate = [
    'Promote morale, efficiency, and integrity in the civil service.',
    'Enhance the skills and capabilities of government employees.',
    'Adopt measures to promote responsiveness in public service.',
];

const h2 = 'wide text-[1.375rem] font-bold sm:text-[1.625rem]';
const sun = 'bg-sun text-deep hover:bg-[#ffd04a]';
</script>

<template>
    <Head title="Online Training Registration System" />

    <section
        class="public-hero relative isolate overflow-hidden pt-48 pb-32 text-white md:pt-44"
    >
        <SunRays
            class="absolute -top-40 -right-44 -z-10 w-[820px] text-white/7"
        />
        <div
            class="page-width grid grid-cols-1 items-center gap-12 lg:grid-cols-[1.15fr_1fr]"
        >
            <div>
                <h1 class="text-balance">
                    <span
                        class="mb-3 block text-lg font-medium tracking-wide text-white/85 sm:text-xl"
                        >Welcome to CSC NCR</span
                    >
                    <span
                        class="block text-[1.5rem] leading-[1.15] font-bold tracking-[0.01em] uppercase sm:text-[2.25rem] lg:text-[2.5rem]"
                        ><span class="block">Online Training</span>
                        <span class="block">Registration System</span></span
                    >
                </h1>
                <p class="mt-5 max-w-[46ch] text-base text-white/90">
                    Register for CSC NCR trainings, follow your payment, and
                    keep every certificate in one account.
                </p>
                <form
                    class="mt-8 flex max-w-lg items-center gap-2 rounded-xl bg-white p-2 text-[#14173a] focus-within:ring-4 focus-within:ring-sun"
                    @submit.prevent="jump"
                >
                    <Search
                        class="ml-2 size-5 shrink-0 text-[#555b80]"
                        aria-hidden="true"
                    />
                    <input
                        v-model="search"
                        class="min-w-0 flex-1 bg-transparent py-2 outline-none placeholder:text-[#555b80]"
                        placeholder="Search a training"
                        aria-label="Search a training"
                    />
                    <Button class="bg-seal text-white hover:bg-[#1218b8]"
                        >Search</Button
                    >
                </form>
                <p
                    v-if="!$page.props.auth.participant"
                    class="mt-5 text-white/90"
                >
                    New here?
                    <Link
                        :href="participantRegister()"
                        class="font-semibold text-white underline decoration-sun decoration-2 underline-offset-4"
                        >Create your account</Link
                    >
                </p>
            </div>

            <div
                v-if="next"
                class="ticket w-full max-w-2xl justify-self-end rounded-2xl bg-white text-[#14173a] lg:rotate-1"
                :class="next.special_event ? 'ring-3 ring-sun ring-inset' : ''"
                style="--cut: 68%"
            >
                <div class="grid grid-cols-[68%_32%]">
                    <div class="min-w-0 p-5 sm:p-6">
                        <SpecialEventLabel
                            v-if="next.special_event"
                            class="mb-3"
                        />
                        <p
                            class="font-semibold"
                            :class="
                                (next.days_until_deadline ?? 99) <= 7
                                    ? 'text-[#b4121b]'
                                    : ''
                            "
                        >
                            {{ closes(next) }}
                        </p>
                        <DateTile
                            :start="next.start_date"
                            :end="next.end_date"
                            class="mt-3"
                        />
                        <h2
                            class="wide mt-4 text-lg font-semibold wrap-anywhere"
                        >
                            {{ next.name }}
                        </h2>
                        <p class="mt-1 text-[#555b80]">
                            {{
                                [next.mode, next.fee_label]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p>
                        <Button
                            class="mt-5"
                            :class="sun"
                            @click="chosen = next"
                            >{{
                                next.special_event
                                    ? 'See this event'
                                    : 'See this training'
                            }}</Button
                        >
                    </div>
                    <div
                        class="flex flex-col items-center justify-center gap-2 border-l-2 border-dashed border-[#c3cae3] p-4 text-center"
                    >
                        <b class="narrow text-6xl font-bold text-seal">{{
                            next.slots
                        }}</b>
                        <span class="text-sm leading-tight">{{
                            next.slots === 1 ? 'slot left' : 'slots left'
                        }}</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- The legacy site's links end in #trainings. -->
    <div
        id="trainings"
        ref="schedule"
        class="relative page-width -mt-16 scroll-mt-4"
    >
        <Schedule
            v-model:search="search"
            v-model:chosen="chosen"
            :entries="register"
        />
    </div>

    <section id="user-guide" class="page-width py-20">
        <h2 :class="h2">From registration to certificate</h2>
        <p class="mt-3 text-muted-foreground">
            Four steps, all online except face to face trainings.
        </p>
        <ol class="mt-10 grid gap-x-6 gap-y-8 sm:grid-cols-2 lg:grid-cols-4">
            <li v-for="([icon, title, text], i) in STEPS" :key="title">
                <div
                    class="grid h-32 place-items-center rounded-xl bg-secondary"
                >
                    <component
                        :is="icon"
                        class="size-12 text-primary"
                        stroke-width="1.4"
                        aria-hidden="true"
                    />
                </div>
                <h3 class="mt-5 flex items-center gap-3 text-lg font-semibold">
                    <span
                        class="grid size-8 place-items-center rounded-full bg-primary text-base text-primary-foreground"
                        >{{ i + 1 }}</span
                    >{{ title }}
                </h3>
                <p class="mt-1.5 text-muted-foreground">{{ text }}</p>
            </li>
        </ol>
        <div class="mt-14 grid items-center gap-10 lg:grid-cols-2">
            <video
                controls
                playsinline
                preload="metadata"
                class="aspect-video w-full rounded-2xl bg-black"
                aria-label="Video tutorial: how to register in the OTRS"
            >
                <source
                    :src="legacyAsset('assets/videos/CSCNCR_OTRS_01212026.mp4')"
                    type="video/mp4"
                />
                Your browser does not support the video tag.
            </video>
            <div>
                <h3 class="wide text-xl font-semibold">
                    Watch the video tutorial
                </h3>
                <p class="mt-3 max-w-[60ch]">
                    A step-by-step walkthrough of the entire process, from
                    selecting a training course to generating your registration
                    slip.
                </p>
                <p class="mt-3 max-w-[60ch] text-muted-foreground">
                    Ensure you have a stable internet connection before starting
                    the registration to avoid data loss.
                </p>
            </div>
        </div>
    </section>

    <section class="page-width grid gap-12 pb-20 lg:grid-cols-[1fr_440px]">
        <div>
            <h2 :class="h2">Forms and guides</h2>
            <ul class="mt-5 divide-y border-y">
                <li v-for="[icon, title, text, href] in LINKS" :key="title">
                    <a
                        :href="href"
                        :target="
                            href === myTrainings().url ? undefined : '_blank'
                        "
                        rel="noopener noreferrer"
                        class="group flex items-center gap-4 py-4 outline-none focus-visible:ring-3 focus-visible:ring-ring"
                    >
                        <component
                            :is="icon"
                            class="size-6 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <b
                                class="group-hover:underline group-hover:underline-offset-4"
                                >{{ title }}</b
                            >
                            <span class="block text-muted-foreground">{{
                                text
                            }}</span>
                        </span>
                        <ArrowUpRight
                            class="size-5 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </a>
                </li>
            </ul>
        </div>
        <div
            v-if="!$page.props.auth.participant"
            class="self-center rounded-2xl bg-sun p-7 text-deep"
        >
            <KeyRound class="size-8" aria-hidden="true" />
            <h2 class="wide mt-4 text-xl font-semibold">
                Registered for a CSC NCR training before?
            </h2>
            <p class="mt-2">
                You don't need to create a new account. Set your password using
                the same email address.
            </p>
            <Button class="mt-5 bg-deep text-white hover:bg-seal" as-child>
                <Link :href="setPassword()">Set your password</Link>
            </Button>
        </div>
    </section>

    <section class="border-t bg-card py-16">
        <div class="page-width">
            <h2 :class="h2">Announcements and guidelines</h2>
            <p class="mt-2 text-muted-foreground">
                How an agency can request a training, and the package rates.
                Select a picture to enlarge it. If you cannot read the pictures,
                email
                <a
                    :href="`mailto:${OFFICE.email}`"
                    class="font-semibold text-primary underline underline-offset-4"
                    >{{ OFFICE.email }}</a
                >
                for the details in text.
            </p>
            <div class="mt-6 grid gap-6 md:grid-cols-2">
                <button
                    v-for="image in guidelines"
                    :key="image.src"
                    type="button"
                    class="lift overflow-hidden rounded-2xl border hover:border-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                    @click="enlarged = image"
                >
                    <img
                        :src="image.src"
                        :alt="image.alt"
                        width="940"
                        height="788"
                        loading="lazy"
                        class="h-auto w-full"
                    />
                </button>
            </div>
        </div>
        <Dialog
            :open="enlarged !== null"
            @update:open="(v) => !v && (enlarged = null)"
        >
            <DialogContent
                class="max-h-[92vh] overflow-auto p-3 pt-10 sm:max-w-5xl"
            >
                <DialogTitle class="sr-only">Agency announcement</DialogTitle>
                <DialogDescription class="sr-only">{{
                    enlarged?.alt
                }}</DialogDescription>
                <img
                    v-if="enlarged"
                    :src="enlarged.src"
                    :alt="enlarged.alt"
                    class="h-auto w-full"
                />
            </DialogContent>
        </Dialog>
    </section>

    <section id="about" class="page-width scroll-mt-4 py-16">
        <div class="grid items-center gap-10 lg:grid-cols-2">
            <div class="max-w-[68ch]">
                <h2 :class="h2">About CSC NCR</h2>
                <p class="mt-4">
                    The Civil Service Commission (CSC) is the central personnel
                    agency of the Philippine government. CSC NCR is committed to
                    delivering efficient and effective personnel administration
                    services to all government agencies within the National
                    Capital Region.
                </p>
                <p class="mt-4">
                    Through this Online Training Registration System (OTRS)
                    developed by Information Technology Group (ITG) of the Civil
                    Service Commission Regional Office VIII (CSC RO VIII), we
                    aim to streamline the registration process for our Learning
                    and Development interventions, ensuring that public servants
                    have easier access to professional growth opportunities.
                </p>
                <ul class="mt-5 grid gap-2.5">
                    <li
                        v-for="item in mandate"
                        :key="item"
                        class="flex gap-2.5"
                    >
                        <CircleCheck
                            class="mt-0.5 size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        {{ item }}
                    </li>
                </ul>
            </div>
            <img
                :src="legacyAsset('assets/img/cscncr_main_hrd.jpg')"
                alt="CSC NCR Human Resource Division"
                loading="lazy"
                class="h-auto w-full rounded-2xl"
            />
        </div>
    </section>
</template>
