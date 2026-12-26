<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DateMark from '@/components/DateMark.vue';
import SunRays from '@/components/SunRays.vue';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as outputsIndex } from '@/routes/outputs';
import { index as participantsIndex } from '@/routes/participants';
import { edit as programmeEdit } from '@/routes/programmes';
import type { TrainingHeading } from '@/types/otrs';

/** The top of everything about one training: what it is, then its pages as tabs. */
const props = defineProps<{ heading: TrainingHeading }>();

const page = usePage();
/** The scanner is opened from the participants. */
const current = computed(() =>
    page.component === 'scanners/Index' ? 'participants/Index' : page.component,
);
const tabs = computed(() =>
    [
        {
            title: 'Details',
            href: programmeEdit(props.heading.id).url,
            page: 'programmes/Form',
        },
        {
            title: 'Participants',
            href: participantsIndex(props.heading.id).url,
            page: 'participants/Index',
        },
        {
            title: 'Outputs',
            href: outputsIndex(props.heading.id).url,
            page: 'outputs/Index',
        },
        {
            title: 'Certificates',
            href: certificatesIndex(props.heading.id).url,
            page: 'certificates/Index',
        },
    ].filter(
        (tab) =>
            page.props.auth?.isHrdAdmin ||
            (tab.title === 'Outputs'
                ? props.heading.outputs
                : tab.title !== 'Details'),
    ),
);
</script>

<template>
    <header
        class="relative isolate overflow-hidden rounded-2xl bg-seal text-white"
    >
        <SunRays class="absolute -top-40 right-24 -z-10 w-96 text-white/6" />
        <div
            class="flex flex-wrap items-center gap-x-7 gap-y-4 px-5 pt-5 pb-5 sm:px-6"
        >
            <DateMark :start="heading.start" :end="heading.end" />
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
        <nav aria-label="This training" class="flex gap-1 px-2 sm:px-4">
            <Link
                v-for="tab in tabs"
                :key="tab.title"
                :href="tab.href"
                class="rounded-t-lg px-3 py-2.5 focus-visible:ring-3 focus-visible:ring-sun focus-visible:outline-none focus-visible:ring-inset sm:px-4"
                :class="
                    current === tab.page
                        ? 'bg-background font-semibold text-primary'
                        : 'text-white hover:bg-white/15'
                "
                :aria-current="current === tab.page ? 'page' : undefined"
                >{{ tab.title }}</Link
            >
        </nav>
    </header>
</template>
