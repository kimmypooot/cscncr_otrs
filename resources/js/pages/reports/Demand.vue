<script setup lang="ts">
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Download, Printer } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { exportMethod, index } from '@/routes/demand';

const props = defineProps<{
    report: {
        year: number;
        trainings: {
            training: string;
            runs: number;
            registered: number;
            cancelled: number;
            offered: number;
            /** Percent; null when no slots were recorded. */
            filled: number | null;
            waited: number;
            missed: number;
            high: boolean;
        }[];
        asked: {
            title: string;
            requests: number;
            people: number;
            agencies: string;
        }[];
        totals: {
            registered: number;
            waited: number;
            missed: number;
            requests: number;
        };
    };
    years: number[];
}>();

const n = (value: number) => value.toLocaleString('en-US');
const cards = computed(() => [
    ['Registrations', n(props.report.totals.registered)],
    ['Joined a waitlist', n(props.report.totals.waited)],
    ['Waited but did not get a slot', n(props.report.totals.missed)],
    ['Requests from agencies', n(props.report.totals.requests)],
]);

const show = (event: Event) =>
    router.get(index().url, {
        year: (event.target as HTMLSelectElement).value,
    });
const print = () => window.print();
const card = 'overflow-hidden rounded-2xl border bg-card';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Demand Report" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Demand Report"
            :text="`Which trainings people want, for those that start in ${report.year}`"
        >
            <div class="flex flex-wrap items-end gap-3 print:hidden">
                <div class="grid gap-1">
                    <Label for="year">Year</Label>
                    <NativeSelect
                        id="year"
                        :model-value="String(report.year)"
                        @change="show"
                    >
                        <option v-for="y in years" :key="y" :value="String(y)">
                            {{ y }}
                        </option>
                    </NativeSelect>
                </div>
                <Button variant="outline" as-child>
                    <a
                        :href="
                            exportMethod({ query: { year: report.year } }).url
                        "
                        ><Download aria-hidden="true" />Export to Excel</a
                    >
                </Button>
                <Button variant="outline" @click="print"
                    ><Printer aria-hidden="true" />Print</Button
                >
            </div>
        </PageHeader>

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div
                v-for="[label, value] in cards"
                :key="label"
                class="rounded-2xl border bg-card p-5"
            >
                <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums">
                    {{ value }}
                </dd>
            </div>
        </dl>

        <section :class="card">
            <h2 class="px-6 pt-5 text-base font-semibold">Trainings</h2>
            <p class="max-w-[90ch] px-6 pt-1 pb-3 text-muted-foreground">
                Those with the most people left waiting come first. High demand
                means somebody waited and did not get a slot, or at least 90% of
                the slots were filled. Slots offered are the registrations plus
                the slots still open.
            </p>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="pl-6">Training</TableHead>
                        <TableHead class="text-right">Runs</TableHead>
                        <TableHead class="text-right">Registered</TableHead>
                        <TableHead class="text-right">Cancelled</TableHead>
                        <TableHead class="text-right">Slots offered</TableHead>
                        <TableHead class="text-right">Filled</TableHead>
                        <TableHead class="text-right">Waited</TableHead>
                        <TableHead class="pr-6 text-right"
                            >Did not get a slot</TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody class="tabular-nums">
                    <TableEmpty v-if="!report.trainings.length" :colspan="8"
                        ><EmptyState
                            title="No trainings start in this year"
                            text="Choose another year."
                    /></TableEmpty>
                    <TableRow
                        v-for="row in report.trainings"
                        :key="row.training"
                    >
                        <TableCell class="min-w-64 pl-6 whitespace-normal">
                            <b class="font-medium">{{ row.training }}</b>
                            <Badge v-if="row.high" class="ml-2"
                                >High demand</Badge
                            >
                        </TableCell>
                        <TableCell class="text-right">{{
                            n(row.runs)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            n(row.registered)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            n(row.cancelled)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            n(row.offered)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            row.filled === null ? '–' : `${row.filled}%`
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            n(row.waited)
                        }}</TableCell>
                        <TableCell class="pr-6 text-right font-medium">{{
                            n(row.missed)
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>

        <section :class="card">
            <h2 class="px-6 pt-5 pb-3 text-base font-semibold">
                Trainings agencies asked for
            </h2>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="pl-6">Training</TableHead>
                        <TableHead class="text-right">Requests</TableHead>
                        <TableHead class="text-right">People</TableHead>
                        <TableHead class="pr-6">Agencies</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody class="tabular-nums">
                    <TableEmpty v-if="!report.asked.length" :colspan="4"
                        ><EmptyState
                            title="No agency asked for a training in this year"
                            text="Requests come from Request a training in a participant's account."
                    /></TableEmpty>
                    <TableRow v-for="row in report.asked" :key="row.title">
                        <TableCell class="min-w-64 pl-6 whitespace-normal">{{
                            row.title
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            n(row.requests)
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            row.people ? n(row.people) : '–'
                        }}</TableCell>
                        <TableCell class="min-w-64 pr-6 whitespace-normal">{{
                            row.agencies
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>
    </div>
</template>
