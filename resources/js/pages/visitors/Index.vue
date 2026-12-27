<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import TrendChart from '@/components/TrendChart.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';

const props = defineProps<{
    figures: { today: number; total: number } | null;
    month: number;
    months: { label: string; count: number }[];
    days: { label: string; count: number }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});

const cards = [
    { label: 'Today', value: props.figures?.today ?? 0 },
    { label: 'This month', value: props.month },
    { label: 'All time', value: props.figures?.total ?? 0 },
];
</script>

<template>
    <Head title="Visitors" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Visitors"
            text="People who visited the public site. Each browser is counted once a day, and staff who are signed in are not counted."
        />

        <dl class="grid gap-4 sm:grid-cols-3">
            <div
                v-for="card in cards"
                :key="card.label"
                class="flex flex-col-reverse rounded-2xl border bg-card p-6"
            >
                <dt class="text-muted-foreground">{{ card.label }}</dt>
                <dd class="text-3xl font-bold tabular-nums">
                    {{ card.value.toLocaleString('en-PH') }}
                </dd>
            </div>
        </dl>

        <section class="rounded-2xl border bg-card p-6">
            <h2 class="text-base font-semibold">Last 12 months</h2>
            <TrendChart
                class="mt-4"
                :points="months"
                caption="Visitors per month"
            />
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card">
            <h2 class="px-6 py-5 text-base font-semibold">Last 30 days</h2>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="pl-6">Day</TableHead>
                        <TableHead class="pr-6 text-right">Visitors</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody class="tabular-nums">
                    <TableRow v-for="day in days" :key="day.label">
                        <TableCell class="pl-6">{{ day.label }}</TableCell>
                        <TableCell class="pr-6 text-right">{{
                            day.count.toLocaleString('en-PH')
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>
    </div>
</template>
