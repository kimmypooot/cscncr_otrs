<script setup lang="ts">
import { reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Download, Printer, TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
    totals: { pending: number; pendingAmount: number; paid: number; paidAmount: number };
    filters: { month: number | null; year: number | null };
    years: number[];
    notes: { promissory: number; discounted: number; withoutFee: number };
}>();

const MONTHS = [
    'January', 'February', 'March', 'April', 'May', 'June', 'July',
    'August', 'September', 'October', 'November', 'December',
];

// '' means "all", and is sent as such: the server only assumes the current
// year when ?year= is missing altogether.
const filters = reactive({
    month: props.filters.month === null ? '' : String(props.filters.month),
    year: props.filters.year === null ? '' : String(props.filters.year),
});

function apply() {
    router.get(index().url, { ...filters }, { preserveState: true, preserveScroll: true });
}

const peso = (amount: number) =>
    '₱' + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const print = () => window.print();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Report of Collections" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">Report of Collections</h1>
                <p class="text-sm text-muted-foreground">
                    Trainings conducted in
                    {{ props.filters.month ? MONTHS[props.filters.month - 1] : 'all months' }},
                    {{ props.filters.year ?? 'all years' }}
                </p>
            </div>
            <div class="flex flex-wrap items-end gap-3 print:hidden">
                <div class="grid gap-1">
                    <Label for="month">Month</Label>
                    <NativeSelect id="month" v-model="filters.month" @change="apply">
                        <option value="">All months</option>
                        <option v-for="(name, i) in MONTHS" :key="name" :value="String(i + 1)">
                            {{ name }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-1">
                    <Label for="year">Year</Label>
                    <NativeSelect id="year" v-model="filters.year" @change="apply">
                        <option value="">All years</option>
                        <option v-for="year in years" :key="year" :value="String(year)">
                            {{ year }}
                        </option>
                    </NativeSelect>
                </div>
                <Button variant="outline" as-child>
                    <a :href="exportMethod({ query: { ...filters } }).url">
                        <Download class="size-4" />
                        Export for Excel
                    </a>
                </Button>
                <Button variant="outline" @click="print">
                    <Printer class="size-4" />
                    Print
                </Button>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <Card>
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm font-medium text-muted-foreground">Paid</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold tabular-nums">{{ peso(totals.paidAmount) }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ totals.paid.toLocaleString() }} participants
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm font-medium text-muted-foreground">Pending</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold tabular-nums">{{ peso(totals.pendingAmount) }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ totals.pending.toLocaleString() }} participants
                    </p>
                </CardContent>
            </Card>
        </div>

        <Alert v-if="notes.promissory || notes.withoutFee || notes.discounted">
            <TriangleAlert class="size-4" />
            <AlertDescription>
                <p>Amounts are the programme fee times the number of participants.</p>
                <ul class="list-inside list-disc">
                    <li v-if="notes.promissory">
                        {{ notes.promissory.toLocaleString() }} participants on a promissory note
                        are in neither total.
                    </li>
                    <li v-if="notes.withoutFee">
                        {{ notes.withoutFee.toLocaleString() }} participants belong to a programme
                        that is no longer listed under the same name and dates, so its fee is
                        unknown and they count as ₱0.00.
                    </li>
                    <li v-if="notes.discounted">
                        {{ notes.discounted.toLocaleString() }} participants with the PRIME-HRM
                        discount are counted at the full fee.
                    </li>
                </ul>
            </AlertDescription>
        </Alert>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Training</TableHead>
                            <TableHead>Date of conduct</TableHead>
                            <TableHead class="text-right">Pending</TableHead>
                            <TableHead class="text-right">Pending amount</TableHead>
                            <TableHead class="text-right">Paid</TableHead>
                            <TableHead class="text-right">Paid amount</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="rows.length === 0" :colspan="6">
                            No registrations for trainings in this period.
                        </TableEmpty>
                        <TableRow v-for="row in rows" :key="row.training + row.dates">
                            <TableCell class="font-medium whitespace-normal">
                                {{ row.training }}
                                <span v-if="!row.feeKnown" class="text-xs text-muted-foreground">
                                    (fee unknown)
                                </span>
                            </TableCell>
                            <TableCell class="text-muted-foreground">{{ row.dates }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.pending.toLocaleString() }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ peso(row.pendingAmount) }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.paid.toLocaleString() }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ peso(row.paidAmount) }}</TableCell>
                        </TableRow>
                    </TableBody>
                    <TableFooter v-if="rows.length > 0">
                        <TableRow>
                            <TableCell colspan="2" class="text-right">Total</TableCell>
                            <TableCell class="text-right tabular-nums">{{ totals.pending.toLocaleString() }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ peso(totals.pendingAmount) }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ totals.paid.toLocaleString() }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ peso(totals.paidAmount) }}</TableCell>
                        </TableRow>
                    </TableFooter>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
