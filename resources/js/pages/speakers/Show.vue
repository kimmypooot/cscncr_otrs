<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import RatingSummary from '@/components/RatingSummary.vue';
import { rating, type RatingSummary as Summary } from '@/lib/ratings';
import { dashboard } from '@/routes';
import { index as evaluationsIndex } from '@/routes/evaluations';
import { index } from '@/routes/speakers';
import { formatCount } from '@/lib/utils';

defineProps<{
    speaker: { name: string; title: string | null; active: boolean };
    statements: Record<string, string>;
    overall: Summary;
    trainings: (Summary & {
        id: number;
        name: string;
        dates: string | null;
    })[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head :title="speaker.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            :title="speaker.name"
            :text="speaker.title ?? undefined"
            :back="{ title: 'Subject Matter Experts', href: index().url }"
        />

        <p v-if="!overall.count" class="rounded-2xl border bg-card p-6">
            Nobody has evaluated this Subject Matter Expert yet.
        </p>
        <template v-else>
            <p>
                <b class="text-3xl font-bold tabular-nums">{{
                    rating(overall.average)
                }}</b>
                out of 5, from {{ formatCount(overall.count) }}
                {{ overall.count === 1 ? 'answer' : 'answers' }} in
                {{ trainings.length }}
                {{ trainings.length === 1 ? 'training' : 'trainings' }}
            </p>
            <section
                v-for="training in trainings"
                :key="training.id"
                class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">
                            <Link
                                v-if="training.dates"
                                :href="evaluationsIndex(training.id)"
                                class="text-primary underline-offset-4 hover:underline"
                                >{{ training.name }}</Link
                            >
                            <template v-else>{{ training.name }}</template>
                        </h2>
                        <p class="text-muted-foreground">
                            {{ training.dates }}
                        </p>
                    </div>
                    <p class="text-right">
                        <b class="text-2xl font-bold tabular-nums">{{
                            rating(training.average)
                        }}</b
                        ><span class="block text-sm text-muted-foreground"
                            >{{ formatCount(training.count) }}
                            {{
                                training.count === 1 ? 'answer' : 'answers'
                            }}</span
                        >
                    </p>
                </div>
                <RatingSummary :statements="statements" :summary="training" />
            </section>
        </template>
    </div>
</template>
