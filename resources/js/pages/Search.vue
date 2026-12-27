<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { statusVariant } from '@/lib/status';
import { dashboard } from '@/routes';
import { index as rosterIndex, show } from '@/routes/participants';

defineProps<{
    q: string;
    tooShort: boolean;
    trainings: { id: number; name: string; dates: string }[];
    participants: {
        id: number;
        name: string;
        agency: string;
        email: string;
        training: string;
        dates: string;
        status: string;
    }[];
    limits: { trainings: number; participants: number };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});

const row =
    'block rounded-lg px-3 py-3 hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <Head title="Search" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Search"
            :text="
                tooShort
                    ? 'Type at least 2 letters in the box above.'
                    : `Results for “${q}”`
            "
        />

        <template v-if="!tooShort">
            <section class="rounded-2xl border bg-card p-6">
                <h2 class="text-base font-semibold">Participants</h2>
                <EmptyState
                    v-if="!participants.length"
                    kind="search"
                    title="No participant found"
                    text="Try fewer words, or part of a name."
                />
                <ul class="-mx-3 mt-2">
                    <li v-for="p in participants" :key="p.id">
                        <Link :href="show(p.id)" :class="row">
                            <span
                                class="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <b class="font-medium">{{ p.name }}</b>
                                <Badge :variant="statusVariant(p.status)">{{
                                    p.status
                                }}</Badge>
                            </span>
                            <span
                                class="block wrap-anywhere text-muted-foreground"
                                >{{ p.training }}, {{ p.dates }}</span
                            >
                            <span
                                class="block text-sm wrap-anywhere text-muted-foreground"
                                >{{
                                    [p.agency, p.email]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </Link>
                    </li>
                </ul>
                <p
                    v-if="participants.length === limits.participants"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    Showing the first {{ limits.participants }}. Add another
                    word to narrow it down.
                </p>
            </section>

            <section class="rounded-2xl border bg-card p-6">
                <h2 class="text-base font-semibold">Trainings</h2>
                <EmptyState
                    v-if="!trainings.length"
                    kind="search"
                    title="No training found"
                />
                <ul class="-mx-3 mt-2">
                    <li v-for="t in trainings" :key="t.id">
                        <Link :href="rosterIndex(t.id)" :class="row">
                            <b class="font-medium">{{ t.name }}</b>
                            <span class="block text-muted-foreground">{{
                                t.dates
                            }}</span>
                        </Link>
                    </li>
                </ul>
                <p
                    v-if="trainings.length === limits.trainings"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    Showing the newest {{ limits.trainings }}.
                </p>
            </section>
        </template>
    </div>
</template>
