<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Download, Printer } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { index as collectionsIndex } from '@/routes/collections';
import { exportMethod, index } from '@/routes/reports';

const props = defineProps<{
    report: {
        title: string;
        trainings: number;
        participants: number;
        trained: number;
        revenue: {
            paid: number;
            paidAmount: number;
            pending: number;
            pendingAmount: number;
            promissory: number;
        };
        pillars: {
            pillar: string;
            trainings: number;
            completions: number;
            persons: number;
        }[];
        breakdown: {
            title: string;
            rows: { label: string; count: number }[];
        }[];
        offices: {
            columns: { code: string; label: string }[];
            rows: {
                training: string;
                dates: string;
                counts: Record<string, number>;
                total: number;
            }[];
            totals: Record<string, number>;
        };
    };
    filters: { period: string; year: number; number: number };
    years: number[];
}>();

const MONTHS =
    'January February March April May June July August September October November December'.split(
        ' ',
    );
const QUARTERS = [
    'January to March',
    'April to June',
    'July to September',
    'October to December',
];

const filters = reactive({
    period: props.filters.period,
    year: String(props.filters.year),
    number: String(props.filters.number),
});
const apply = () =>
    router.get(
        index().url,
        { ...filters },
        { preserveState: true, preserveScroll: true },
    );

/** Keeps to the same part of the year when switching between months and quarters. */
function changePeriod() {
    if (filters.period === 'quarter' && props.filters.period === 'month') {
        filters.number = String(Math.ceil(props.filters.number / 3));
    } else if (
        filters.period === 'month' &&
        props.filters.period === 'quarter'
    ) {
        filters.number = String(props.filters.number * 3 - 2);
    } else {
        filters.number = '1';
    }
    apply();
}

const n = (value: number) => value.toLocaleString('en-US');
const peso = (value: number) =>
    '₱' +
    value.toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
const share = (part: number) =>
    ((part / Math.max(1, props.report.participants)) * 100).toFixed(1) + '%';

const cards = computed(() => [
    ['Trainings', n(props.report.trainings)],
    ['Participants', n(props.report.participants)],
    ['People who completed a training', n(props.report.trained)],
    ['Paid', peso(props.report.revenue.paidAmount)],
]);

const print = () => window.print();
const card = 'overflow-hidden rounded-2xl border bg-card';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Reports" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Reports"
            :text="`Trainings that started in ${report.title}`"
        >
            <div class="flex flex-wrap items-end gap-3 print:hidden">
                <div class="grid gap-1">
                    <Label for="period">Report for a</Label>
                    <NativeSelect
                        id="period"
                        v-model="filters.period"
                        @change="changePeriod"
                    >
                        <option value="month">Month</option>
                        <option value="quarter">Quarter</option>
                        <option value="year">Year</option>
                    </NativeSelect>
                </div>
                <div v-if="filters.period !== 'year'" class="grid gap-1">
                    <Label for="number">{{
                        filters.period === 'month' ? 'Month' : 'Quarter'
                    }}</Label>
                    <NativeSelect
                        id="number"
                        v-model="filters.number"
                        @change="apply"
                    >
                        <option
                            v-for="(name, i) in filters.period === 'month'
                                ? MONTHS
                                : QUARTERS"
                            :key="name"
                            :value="String(i + 1)"
                        >
                            {{ name }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-1">
                    <Label for="year">Year</Label>
                    <NativeSelect
                        id="year"
                        v-model="filters.year"
                        @change="apply"
                    >
                        <option v-for="y in years" :key="y" :value="String(y)">
                            {{ y }}
                        </option>
                    </NativeSelect>
                </div>
                <Button variant="outline" as-child>
                    <a :href="exportMethod({ query: { ...filters } }).url"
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

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <section :class="card">
                <h2 class="px-6 pt-5 text-base font-semibold">Revenue</h2>
                <p class="px-6 pt-1 pb-3 text-muted-foreground">
                    Worked out from the registration fee and the number of
                    participants, as in
                    <Link
                        :href="collectionsIndex()"
                        class="text-primary hover:underline"
                        >Collections</Link
                    >, so cancelled trainings are included. The amount each
                    person paid is not recorded.
                </p>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="pl-6">Status</TableHead>
                            <TableHead class="text-right"
                                >Participants</TableHead
                            >
                            <TableHead class="pr-6 text-right"
                                >Amount</TableHead
                            >
                        </TableRow>
                    </TableHeader>
                    <TableBody class="tabular-nums">
                        <TableRow>
                            <TableCell class="pl-6">Paid</TableCell>
                            <TableCell class="text-right">{{
                                n(report.revenue.paid)
                            }}</TableCell>
                            <TableCell class="pr-6 text-right">{{
                                peso(report.revenue.paidAmount)
                            }}</TableCell>
                        </TableRow>
                        <TableRow>
                            <TableCell class="pl-6">Pending</TableCell>
                            <TableCell class="text-right">{{
                                n(report.revenue.pending)
                            }}</TableCell>
                            <TableCell class="pr-6 text-right">{{
                                peso(report.revenue.pendingAmount)
                            }}</TableCell>
                        </TableRow>
                        <TableRow>
                            <TableCell class="pl-6">Promissory Note</TableCell>
                            <TableCell class="text-right">{{
                                n(report.revenue.promissory)
                            }}</TableCell>
                            <TableCell
                                class="pr-6 text-right text-muted-foreground"
                                >In neither amount</TableCell
                            >
                        </TableRow>
                    </TableBody>
                </Table>
            </section>

            <section :class="card">
                <h2 class="px-6 pt-5 text-base font-semibold">
                    People trained per pillar
                </h2>
                <p class="px-6 pt-1 pb-3 text-muted-foreground">
                    Counts those marked Completed. Under People, a person counts
                    once by email address, however many trainings they finished.
                </p>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="pl-6">Pillar</TableHead>
                            <TableHead class="text-right">Trainings</TableHead>
                            <TableHead class="text-right"
                                >Completions</TableHead
                            >
                            <TableHead class="pr-6 text-right"
                                >People</TableHead
                            >
                        </TableRow>
                    </TableHeader>
                    <TableBody class="tabular-nums">
                        <TableRow
                            v-for="row in report.pillars"
                            :key="row.pillar"
                        >
                            <TableCell class="pl-6 whitespace-normal">{{
                                row.pillar
                            }}</TableCell>
                            <TableCell class="text-right">{{
                                n(row.trainings)
                            }}</TableCell>
                            <TableCell class="text-right">{{
                                n(row.completions)
                            }}</TableCell>
                            <TableCell class="pr-6 text-right">{{
                                n(row.persons)
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                    <TableFooter>
                        <TableRow>
                            <TableCell
                                colspan="3"
                                class="pl-6 whitespace-normal"
                                >All pillars, each person once</TableCell
                            >
                            <TableCell class="pr-6 text-right tabular-nums">{{
                                n(report.trained)
                            }}</TableCell>
                        </TableRow>
                    </TableFooter>
                </Table>
            </section>
        </div>

        <section>
            <h2 class="text-base font-semibold">Who the participants are</h2>
            <p class="mt-1 text-muted-foreground">
                Each registration counts once. Cancelled and Not Qualified are
                left out.
            </p>
            <p v-if="!report.participants" class="mt-3">
                Nobody registered for a training in this period.
            </p>
            <div v-else class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <div
                    v-for="table in report.breakdown"
                    :key="table.title"
                    class="rounded-2xl border bg-card p-5"
                >
                    <h3 class="font-semibold">{{ table.title }}</h3>
                    <dl class="mt-3 space-y-2">
                        <div
                            v-for="row in table.rows"
                            :key="row.label"
                            class="flex items-baseline justify-between gap-4"
                        >
                            <dt class="wrap-anywhere">{{ row.label }}</dt>
                            <dd class="shrink-0 tabular-nums">
                                <b class="font-medium">{{ n(row.count) }}</b>
                                <span
                                    class="ml-2 inline-block w-14 text-right text-muted-foreground"
                                    >{{ share(row.count) }}</span
                                >
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>
        </section>

        <section :class="card">
            <h2 class="px-6 pt-5 pb-3 text-base font-semibold">
                Participants per training, by field office
            </h2>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="pl-6">Training</TableHead>
                        <TableHead
                            v-for="office in report.offices.columns"
                            :key="office.code"
                            class="text-right"
                            ><abbr :title="office.label" class="no-underline">{{
                                office.code
                            }}</abbr></TableHead
                        >
                        <TableHead class="pr-6 text-right">Total</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody
                    :columns="report.offices.columns.length + 2"
                    class="tabular-nums"
                >
                    <TableEmpty
                        v-if="!report.offices.rows.length"
                        :colspan="report.offices.columns.length + 2"
                        ><EmptyState
                            title="Nobody registered for a training in this period"
                            text="Choose another period."
                    /></TableEmpty>
                    <TableRow
                        v-for="row in report.offices.rows"
                        :key="row.training + row.dates"
                    >
                        <TableCell class="min-w-64 pl-6 whitespace-normal">
                            <b class="font-medium">{{ row.training }}</b>
                            <span class="block text-muted-foreground">{{
                                row.dates
                            }}</span>
                        </TableCell>
                        <TableCell
                            v-for="office in report.offices.columns"
                            :key="office.code"
                            class="text-right"
                            >{{
                                row.counts[office.code]
                                    ? n(row.counts[office.code])
                                    : '–'
                            }}</TableCell
                        >
                        <TableCell class="pr-6 text-right font-medium">{{
                            n(row.total)
                        }}</TableCell>
                    </TableRow>
                </ListBody>
                <TableFooter v-if="report.offices.rows.length">
                    <TableRow class="tabular-nums">
                        <TableCell class="pl-6">Total</TableCell>
                        <TableCell
                            v-for="office in report.offices.columns"
                            :key="office.code"
                            class="text-right"
                            >{{
                                n(report.offices.totals[office.code])
                            }}</TableCell
                        >
                        <TableCell class="pr-6 text-right">{{
                            n(report.participants)
                        }}</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </section>
    </div>
</template>
