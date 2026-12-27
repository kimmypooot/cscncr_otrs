<script setup lang="ts">
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { dashboard } from '@/routes';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as evaluationsIndex } from '@/routes/evaluations';
import { index as outputsIndex } from '@/routes/outputs';
import { create as participantCreate } from '@/routes/participants';
import { index as scannersIndex } from '@/routes/scanners';

/** Where a sidebar link leads when the work belongs to one training. */
const props = defineProps<{
    for:
        | 'attendance'
        | 'outputs'
        | 'evaluations'
        | 'certificates'
        | 'participants';
    trainings: {
        id: number;
        name: string;
        dates: string;
        details: string;
        today: boolean;
        note: string | null;
    }[];
}>();

const PAGES = {
    attendance: {
        title: 'Attendance scanner',
        text: 'Choose a face to face or hybrid training to set up a phone as its attendance scanner.',
        none: 'No face to face or hybrid training is going on or coming up',
        open: scannersIndex,
    },
    outputs: {
        title: 'Participant outputs',
        text: 'Choose a training to collect or check what its participants submitted.',
        none: 'No training is collecting outputs right now',
        open: outputsIndex,
    },
    evaluations: {
        title: 'SME Evaluations',
        text: 'Choose a training to set its Subject Matter Experts, print its daily QR codes, or read the evaluations.',
        none: 'No training from the last 90 days or coming up',
        open: evaluationsIndex,
    },
    certificates: {
        title: 'Issue certificates',
        text: 'Choose a training to issue or download the certificates of those who completed it.',
        none: 'No training from the last 90 days or coming up',
        open: certificatesIndex,
    },
    participants: {
        title: 'Add a participant',
        text: 'Choose the training to register them for.',
        none: 'No training from the last 90 days or coming up',
        open: participantCreate,
    },
};
const current = computed(() => PAGES[props.for]);

const search = ref('');
const found = computed(() =>
    props.trainings.filter((training) =>
        `${training.name} ${training.dates} ${training.details}`
            .toLowerCase()
            .includes(search.value.trim().toLowerCase()),
    ),
);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head :title="current.title" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader :title="current.title" :text="current.text" />

        <ListCard v-model:search="search" placeholder="Search trainings">
            <ul class="divide-y">
                <li v-for="training in found" :key="training.id">
                    <Link
                        :href="current.open(training.id)"
                        class="flex items-center gap-4 px-4 py-3.5 hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset sm:px-6"
                    >
                        <span class="min-w-0 flex-1">
                            <b class="font-medium">{{ training.name }}</b>
                            <span class="block text-sm text-muted-foreground"
                                >{{ training.dates
                                }}{{
                                    training.details
                                        ? `, ${training.details}`
                                        : ''
                                }}</span
                            >
                        </span>
                        <Badge v-if="training.today">Today</Badge>
                        <Badge v-if="training.note" variant="success">{{
                            training.note
                        }}</Badge>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
            <EmptyState
                v-if="!found.length"
                :kind="trainings.length ? 'search' : 'nothing'"
                :title="trainings.length ? 'No training matches' : current.none"
                ><Button
                    v-if="trainings.length"
                    variant="outline"
                    @click="search = ''"
                    >Clear search</Button
                ></EmptyState
            >
        </ListCard>
    </div>
</template>
