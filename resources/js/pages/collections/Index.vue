<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Download, Printer, TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { exportMethod, index } from '@/routes/collections';

const props = defineProps<{
    rows: {
        training: string;
        dates: string;
        pending: number;
        pendingAmount: number;
        paid: number;
        paidAmount: number;
        feeKnown: boolean;
    }[];
    totals: {
        pending: number;
        pendingAmount: number;
        paid: number;
        paidAmount: number;
    };
    filters: { month: number | null; year: number | null };
    years: number[];
    notes: {
        promissory: number;
        discounted: number;
        discountAmount: number;
        withoutFee: number;
    };
}>();

const MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

// '' means "all", and is sent as such: the server only assumes the current
// year when ?year= is missing altogether.
const filters = reactive({
    month: props.filters.month === null ? '' : String(props.filters.month),
    year: props.filters.year === null ? '' : String(props.filters.year),
});

function apply() {
    router.get(
        index().url,
        { ...filters },
        { preserveState: true, preserveScroll: true },
    );
}

const peso = (amount: number) =>
    '₱' +
    amount.toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

const cards = computed(() => [
    { label: 'Total Pending', value: props.totals.pending.toLocaleString() },
    {
        label: 'Pending Amount',
        value: peso(props.totals.pendingAmount),
        blue: true,
    },
    { label: 'Total Paid', value: props.totals.paid.toLocaleString() },
    { label: 'Paid Amount', value: peso(props.totals.paidAmount) },
]);

const print = () => window.print();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Report of Collections" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Report of Collections"
            :text="`Trainings conducted in ${props.filters.month ? MONTHS[props.filters.month - 1] : 'all months'}, ${props.filters.year ?? 'all years'}`"
        >
            <div class="flex flex-wrap items-end gap-3 print:hidden">
                <div class="grid gap-1">
                    <Label for="month">Select Month</Label>
                    <NativeSelect
                        id="month"
                        v-model="filters.month"
                        @change="apply"
                    >
                        <option value="">All Months</option>
                        <option
                            v-for="(name, i) in MONTHS"
                            :key="name"
                            :value="String(i + 1)"
                        >
                            {{ name }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-1">
                    <Label for="year">Select Year</Label>
                    <NativeSelect
                        id="year"
                        v-model="filters.year"
                        @change="apply"
                    >
                        <option value="">All Years</option>
                        <option
                            v-for="year in years"
                            :key="year"
                            :value="String(year)"
                        >
                            {{ year }}
                        </option>
                    </NativeSelect>
                </div>
                <Button variant="outline" as-child>
                    <a :href="exportMethod({ query: { ...filters } }).url">
                        <Download class="size-4" />
                        Export to Excel
                    </a>
                </Button>
                <Button variant="outline" @click="print">
                    <Printer class="size-4" />
                    Print
                </Button>
            </div>
        </PageHeader>

        <!-- The four figures of the legacy report, in its order. -->
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                v-for="card in cards"
                :key="card.label"
                class="rounded-2xl border bg-card p-5"
            >
                <dt class="text-sm text-muted-foreground">{{ card.label }}</dt>
                <dd
                    class="mt-1 text-2xl font-bold tabular-nums"
                    :class="card.blue ? 'text-primary' : 'text-ok'"
                >
                    {{ card.value }}
                </dd>
            </div>
        </dl>

        <Alert v-if="notes.promissory || notes.withoutFee || notes.discounted">
            <TriangleAlert class="size-4" />
            <AlertDescription>
                <p>
                    Amounts are the registration fee times the number of
                    participants.
                </p>
                <ul class="list-inside list-disc">
                    <li v-if="notes.promissory">
                        {{ notes.promissory.toLocaleString() }} participants on
                        a promissory note are in neither total.
                    </li>
                    <li v-if="notes.withoutFee">
                        {{ notes.withoutFee.toLocaleString() }} participants
                        belong to a training that is no longer listed under the
                        same name and dates, so its fee is unknown and they
                        count as ₱0.00.
                    </li>
                    <li v-if="notes.discounted">
                        {{ notes.discounted.toLocaleString() }} participants
                        with the PRIME-HRM discount are counted at 80% of the
                        fee, {{ peso(notes.discountAmount) }} less in total. The
                        old OTRS report counts the full fee.
                    </li>
                </ul>
            </AlertDescription>
        </Alert>

        <Card class="overflow-hidden py-0">
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Training Name</TableHead>
                            <TableHead>Date of Conduct</TableHead>
                            <TableHead class="text-right">Pending</TableHead>
                            <TableHead class="text-right"
                                >Pending Amount</TableHead
                            >
                            <TableHead class="text-right">Paid</TableHead>
                            <TableHead class="text-right"
                                >Paid Amount</TableHead
                            >
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="rows.length === 0" :colspan="6">
                            No registrations for trainings in this period.
                        </TableEmpty>
                        <TableRow
                            v-for="row in rows"
                            :key="row.training + row.dates"
                        >
                            <TableCell class="font-medium whitespace-normal">
                                {{ row.training }}
                                <span
                                    v-if="!row.feeKnown"
                                    class="text-sm text-muted-foreground"
                                >
                                    (fee unknown)
                                </span>
                            </TableCell>
                            <TableCell class="text-muted-foreground">{{
                                row.dates
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                row.pending.toLocaleString()
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                peso(row.pendingAmount)
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                row.paid.toLocaleString()
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                peso(row.paidAmount)
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                    <TableFooter v-if="rows.length > 0">
                        <TableRow>
                            <TableCell colspan="2" class="text-right"
                                >Total</TableCell
                            >
                            <TableCell class="text-right tabular-nums">{{
                                totals.pending.toLocaleString()
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                peso(totals.pendingAmount)
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                totals.paid.toLocaleString()
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                peso(totals.paidAmount)
                            }}</TableCell>
                        </TableRow>
                    </TableFooter>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
