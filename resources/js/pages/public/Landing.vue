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
import { heroBackground } from '@/lib/seal';
import {
    forgot as setPassword,
    register as participantRegister,
} from '@/routes/my-trainings';
import { lines, paragraphs } from '@/lib/text';
import type { LandingContent } from '@/types/landing';
import { show } from '@/routes/trainings';
import type { RegisterEntry } from '@/types/otrs';

const props = defineProps<{
    register: RegisterEntry[];
    content: LandingContent;
}>();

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

/** The words come from HRD's Landing Page page; the icons stay in this order. */
const STEP_ICONS = [ClipboardPen, ReceiptText, QrCode, Award];
const LINK_ICONS = {
    receipt: ReceiptText,
    calendar: CalendarDays,
    file: FileText,
    form: ClipboardList,
};

/** Another site, or a file: beside this page, not instead of it. */
const opensNew = (url: string) => !url.startsWith('/') || /\.pdf$/i.test(url);
const enlarged = ref<LandingContent['announcements']['photos'][number] | null>(
    null,
);
const points = computed(() => lines(props.content.about.points));

const h2 = 'wide text-[1.375rem] font-bold sm:text-[1.625rem]';
const sun = 'bg-sun text-deep hover:bg-[#ffd04a]';
</script>

<template>
    <Head title="Online Training Registration System" />

    <section
        class="relative bg-deep bg-cover bg-center pt-48 pb-32 text-white md:pt-44"
        :style="heroBackground(content.hero.photo)"
    >
        <div
            class="page-width grid grid-cols-1 items-center gap-12 lg:grid-cols-[1.15fr_1fr]"
        >
            <div>
                <h1 class="text-balance">
                    <span
                        class="mb-3 block text-lg font-medium tracking-wide text-white/85 sm:text-xl"
                        >{{ content.hero.welcome }}</span
                    >
                    <span
                        class="block text-[1.5rem] leading-[1.15] font-bold tracking-[0.01em] uppercase sm:text-[2.25rem] lg:text-[2.5rem]"
                        >{{ content.hero.title }}</span
                    >
                </h1>
                <p class="mt-5 max-w-[46ch] text-base text-white/90">
                    {{ content.hero.text }}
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
                    <Button class="bg-seal text-white hover:bg-[#3a45b5]"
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
                            v-if="next.special_event"
                            class="mt-5"
                            :class="sun"
                            as-child
                            ><Link :href="show(next.id)"
                                >See this event</Link
                            ></Button
                        >
                        <Button
                            v-else
                            class="mt-5"
                            :class="sun"
                            @click="chosen = next"
                            >See this training</Button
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
        <h2 :class="h2">{{ content.steps.heading }}</h2>
        <p class="mt-3 text-muted-foreground">
            {{ content.steps.text }}
        </p>
        <ol class="mt-10 grid gap-x-6 gap-y-8 sm:grid-cols-2 lg:grid-cols-4">
            <li v-for="(step, i) in content.steps.items" :key="i">
                <div
                    class="grid h-32 place-items-center rounded-xl bg-secondary"
                >
                    <component
                        :is="STEP_ICONS[i]"
                        class="size-12 text-primary"
                        stroke-width="1.4"
                        aria-hidden="true"
                    />
                </div>
                <h3 class="mt-5 flex items-center gap-3 text-lg font-semibold">
                    <span
                        class="grid size-8 place-items-center rounded-full bg-primary text-base text-primary-foreground"
                        >{{ i + 1 }}</span
                    >{{ step.title }}
                </h3>
                <p class="mt-1.5 text-muted-foreground">{{ step.text }}</p>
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
                    {{ content.steps.video_heading }}
                </h3>
                <p
                    v-for="(paragraph, i) in paragraphs(
                        content.steps.video_text,
                    )"
                    :key="i"
                    class="mt-3 max-w-[60ch]"
                    :class="i > 0 ? 'text-muted-foreground' : ''"
                >
                    {{ paragraph }}
                </p>
            </div>
        </div>
    </section>

    <section class="page-width grid gap-12 pb-20 lg:grid-cols-[1fr_440px]">
        <div>
            <h2 :class="h2">{{ content.links.heading }}</h2>
            <ul class="mt-5 divide-y border-y">
                <li v-for="(link, i) in content.links.items" :key="i">
                    <a
                        :href="link.url"
                        :target="opensNew(link.url) ? '_blank' : undefined"
                        rel="noopener noreferrer"
                        class="group flex items-center gap-4 py-4 outline-none focus-visible:ring-3 focus-visible:ring-ring"
                    >
                        <component
                            :is="LINK_ICONS[link.icon]"
                            class="size-6 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <b
                                class="group-hover:underline group-hover:underline-offset-4"
                                >{{ link.title }}</b
                            >
                            <span class="block text-muted-foreground">{{
                                link.text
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

    <section
        v-if="content.announcements.photos.length"
        class="border-t bg-card py-16"
    >
        <div class="page-width">
            <h2 :class="h2">{{ content.announcements.heading }}</h2>
            <p class="mt-2 text-muted-foreground">
                {{ content.announcements.text }}
                Select a picture to enlarge it. If you cannot read the pictures,
                email
                <a
                    :href="`mailto:${OFFICE.email}`"
                    class="font-semibold text-primary underline underline-offset-4"
                    >{{ OFFICE.email }}</a
                >
                for the details in text.
            </p>
            <div class="mt-6 grid items-start gap-6 md:grid-cols-2">
                <button
                    v-for="image in content.announcements.photos"
                    :key="image.src"
                    type="button"
                    class="lift overflow-hidden rounded-2xl border hover:border-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                    @click="enlarged = image"
                >
                    <img
                        :src="image.src"
                        :alt="image.alt"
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
                <h2 :class="h2">{{ content.about.heading }}</h2>
                <p
                    v-for="(paragraph, i) in paragraphs(content.about.text)"
                    :key="i"
                    class="mt-4"
                >
                    {{ paragraph }}
                </p>
                <ul v-if="points.length" class="mt-5 grid gap-2.5">
                    <li v-for="item in points" :key="item" class="flex gap-2.5">
                        <CircleCheck
                            class="mt-0.5 size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        {{ item }}
                    </li>
                </ul>
            </div>
            <img
                :src="content.about.photo"
                :alt="content.about.alt"
                loading="lazy"
                class="h-auto w-full rounded-2xl"
            />
        </div>
    </section>
</template>
