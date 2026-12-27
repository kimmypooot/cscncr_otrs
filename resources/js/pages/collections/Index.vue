<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Download, Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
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
            <div class="flex flex-wrap gap-2 print:hidden">
                <Button variant="outline" as-child>
                    <a :href="exportMethod({ query: { ...filters } }).url">
                        <Download class="size-4" />
                        Export to Excel
                    </a>
                </Button>
                <Button @click="print">
                    <Printer class="size-4" />
                    Print
                </Button>
            </div>
        </PageHeader>

        <div class="flex flex-wrap gap-4 print:hidden">
            <div class="grid gap-1">
                <Label for="month">Month</Label>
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
                <Label for="year">Year</Label>
                <NativeSelect id="year" v-model="filters.year" @change="apply">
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
        </div>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div
                class="rounded-2xl border border-seal bg-seal p-6 text-white print:bg-transparent print:text-black"
            >
                <dt>Collected</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums">
                    {{ peso(totals.paidAmount) }}
                </dd>
                <dd class="text-white/90 print:text-black">
                    {{ totals.paid.toLocaleString() }} paid participants
                </dd>
            </div>
            <div class="rounded-2xl border bg-card p-6">
                <dt>Not yet collected</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums">
                    {{ peso(totals.pendingAmount) }}
                </dd>
                <dd class="text-muted-foreground">
                    {{ totals.pending.toLocaleString() }} pending participants
                </dd>
            </div>
        </dl>

        <Notice>
            <p>
                Amounts are the registration fee times the number of
                participants.
            </p>
            <ul class="list-inside list-disc">
                <li v-if="notes.promissory">
                    {{ notes.promissory.toLocaleString() }} participants on a
                    promissory note are in neither total.
                </li>
                <li v-if="notes.withoutFee">
                    {{ notes.withoutFee.toLocaleString() }} participants belong
                    to a training that is no longer listed under the same name
                    and dates, so its fee is unknown and they count as ₱0.00.
                </li>
                <li v-if="notes.discounted">
                    {{ notes.discounted.toLocaleString() }} participants with
                    the PRIME-HRM discount are counted at 80% of the fee,
                    {{ peso(notes.discountAmount) }} less in total. The old OTRS
                    report counts the full fee.
                </li>
            </ul>
        </Notice>

        <ListCard>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Training</TableHead>
                        <TableHead
                            class="text-right max-lg:hidden print:table-cell"
                            >Pending</TableHead
                        >
                        <TableHead
                            class="text-right max-lg:hidden print:table-cell"
                            >Not yet collected</TableHead
                        >
                        <TableHead
                            class="text-right max-lg:hidden print:table-cell"
                            >Paid</TableHead
                        >
                        <TableHead class="text-right">Collected</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody :columns="5">
                    <TableEmpty v-if="rows.length === 0" :colspan="5"
                        ><EmptyState
                            title="No registrations for trainings in this period"
                            text="Choose another month or year."
                    /></TableEmpty>
                    <TableRow
                        v-for="row in rows"
                        :key="row.training + row.dates"
                    >
                        <TableCell>
                            <b class="font-semibold">{{ row.training }}</b>
                            <span class="block text-sm text-muted-foreground"
                                >{{ row.dates
                                }}{{
                                    row.feeKnown ? '' : ' (fee unknown)'
                                }}</span
                            >
                        </TableCell>
                        <TableCell
                            class="text-right tabular-nums max-lg:hidden print:table-cell"
                            >{{ row.pending.toLocaleString() }}</TableCell
                        >
                        <TableCell
                            class="text-right tabular-nums max-lg:hidden print:table-cell"
                            >{{ peso(row.pendingAmount) }}</TableCell
                        >
                        <TableCell
                            class="text-right tabular-nums max-lg:hidden print:table-cell"
                            >{{ row.paid.toLocaleString() }}</TableCell
                        >
                        <TableCell
                            class="text-right font-semibold tabular-nums"
                            >{{ peso(row.paidAmount) }}</TableCell
                        >
                    </TableRow>
                </ListBody>
                <TableFooter v-if="rows.length > 0">
                    <TableRow>
                        <TableCell>Total</TableCell>
                        <TableCell
                            class="text-right tabular-nums max-lg:hidden print:table-cell"
                            >{{ totals.pending.toLocaleString() }}</TableCell
                        >
                        <TableCell
                            class="text-right tabular-nums max-lg:hidden print:table-cell"
                            >{{ peso(totals.pendingAmount) }}</TableCell
                        >
                        <TableCell
                            class="text-right tabular-nums max-lg:hidden print:table-cell"
                            >{{ totals.paid.toLocaleString() }}</TableCell
                        >
                        <TableCell class="text-right tabular-nums">{{
                            peso(totals.paidAmount)
                        }}</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </ListCard>
    </div>
</template>
