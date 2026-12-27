<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DateTile from '@/components/DateTile.vue';
import SunRays from '@/components/SunRays.vue';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as evaluationsIndex } from '@/routes/evaluations';
import { edit as eventPageEdit } from '@/routes/event-page';
import { index as outputsIndex } from '@/routes/outputs';
import { index as participantsIndex } from '@/routes/participants';
import { edit as programmeEdit } from '@/routes/programmes';
import type { TrainingHeading } from '@/types/otrs';

/** The top of everything about one training: what it is, then its pages as tabs. */
const props = defineProps<{
    heading: TrainingHeading;
    /** Which of the participants page's own tabs is open. */
    tab?: 'participants' | 'attendance' | 'offices';
}>();

const page = usePage();
const tabs = computed(() =>
    [
        {
            title: 'Details',
            href: programmeEdit(props.heading.id).url,
            page: 'programmes/Form',
        },
        {
            title: 'Event Page',
            href: eventPageEdit(props.heading.id).url,
            page: 'event-page/Edit',
        },
        {
            title: 'Participants',
            href: participantsIndex(props.heading.id).url,
            page: 'participants/Index',
            tab: 'participants',
        },
        {
            title: 'Attendance',
            href: participantsIndex(props.heading.id, {
                query: { tab: 'attendance' },
            }).url,
            page: 'participants/Index',
            tab: 'attendance',
        },
        {
            title: 'By Field Office',
            href: participantsIndex(props.heading.id, {
                query: { tab: 'offices' },
            }).url,
            page: 'participants/Index',
            tab: 'offices',
        },
        {
            title: 'Outputs',
            href: outputsIndex(props.heading.id).url,
            page: 'outputs/Index',
        },
        {
            title: 'Evaluations',
            href: evaluationsIndex(props.heading.id).url,
            page: 'evaluations/Index',
        },
        {
            title: 'Certificates',
            href: certificatesIndex(props.heading.id).url,
            page: 'certificates/Index',
        },
    ].filter(
        (tab) =>
            (tab.title !== 'Event Page' || props.heading.special) &&
            (page.props.auth?.isHrdAdmin ||
                (tab.title === 'Outputs'
                    ? props.heading.outputs
                    : ![
                          'Details',
                          'Event Page',
                          'By Field Office',
                          'Evaluations',
                      ].includes(tab.title))),
    ),
);

/** The scanner belongs to attendance. */
const isOpen = (tab: { page: string; tab?: string }) =>
    page.component.replace('scanners/Index', 'participants/Index') ===
        tab.page && tab.tab === props.tab;
</script>

<template>
    <header
        class="relative isolate overflow-hidden rounded-2xl bg-seal text-white"
    >
        <SunRays class="absolute -top-40 right-24 -z-10 w-96 text-white/6" />
        <div
            class="flex flex-wrap items-center gap-x-7 gap-y-4 px-5 pt-5 pb-5 sm:px-6"
        >
            <DateTile :start="heading.start" :end="heading.end" />
            <div class="mr-auto min-w-0">
                <h1 class="wide text-xl font-semibold wrap-anywhere">
                    {{ heading.name }}
                </h1>
                <p class="mt-1 text-white/90">
                    {{
                        [heading.mode, heading.location, heading.fee]
                            .filter(Boolean)
                            .join(', ')
                    }}
                </p>
            </div>
            <div v-if="$slots.default" class="flex flex-wrap gap-2">
                <slot />
            </div>
        </div>
        <nav
            aria-label="This training"
            class="flex [scrollbar-width:thin] gap-1 overflow-x-auto px-2 whitespace-nowrap sm:px-4"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.title"
                :href="tab.href"
                class="rounded-t-lg px-3 py-2.5 focus-visible:ring-3 focus-visible:ring-sun focus-visible:outline-none focus-visible:ring-inset sm:px-4"
                :class="
                    isOpen(tab)
                        ? 'bg-background font-semibold text-primary'
                        : 'text-white hover:bg-white/15'
                "
                :aria-current="isOpen(tab) ? 'page' : undefined"
                >{{ tab.title }}</Link
            >
        </nav>
    </header>
</template>
