<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    Download,
    Printer,
    QrCode,
    ScanLine,
    Search,
    ShieldCheck,
    UserPlus,
} from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import Notice from '@/components/Notice.vue';
import ParticipantBulkActions from '@/components/ParticipantBulkActions.vue';
import GroupPayment from '@/components/roster/GroupPayment.vue';
import UpdateStatus from '@/components/roster/UpdateStatus.vue';
import SendParticipantEmail from '@/components/SendParticipantEmail.vue';
import TrainingHeader from '@/components/TrainingHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { statusVariant } from '@/lib/status';
import { dashboard } from '@/routes';
import { index as certificatesIndex } from '@/routes/certificates';
import {
    attendance as attendanceStore,
    camera as cameraStore,
    checkInCode,
    create as participantCreate,
    exportMethod,
    index as participantsIndex,
    show as participantShow,
    trainingStatus,
    verifyDocument,
} from '@/routes/participants';
import { index as scannersIndex } from '@/routes/scanners';
import type { PersonPayment, StaffEmail, TrainingHeading } from '@/types/otrs';
import { formatCount } from '@/lib/utils';

interface Mark {
    status: string | null;
    time: string | null;
}

interface ParticipantRow {
    id: number;
    name: string;
    email: string;
    agency: string | null;
    position: string | null;
    office: string;
    status: string;
    orno: string | null;
    ordate: string | null;
    proof: string | null;
    statusTraining: string | null;
    completed: boolean;
    primeHrm: boolean;
    isExclusive: boolean;
    withdrawing: boolean;
    certificates: { id: number; label: string; number: string | null }[];
    document: { url: string; verified: boolean } | null;
    attendance: Mark[];
    /** The training days this person had the camera on. */
    cameraDays: number[];
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    heading: TrainingHeading;
    tab: 'participants' | 'attendance' | 'offices';
    person: PersonPayment | null;
    training: {
        id: number;
        name: string;
        dateRange: string;
        slots: number | null;
    };
    summary: {
        holding: number;
        checkedIn: number | null;
        unchecked: number;
        food: number;
        toVerify: number | null;
        certificates: number;
    };
    /** `state` is -1 for a day past, 0 for today, 1 for a day to come. */
    days: { day: number; label: string; state: number }[];
    attendanceStatuses: string[];
    /** Online or hybrid, so staff note who had the camera on. */
    checksCamera: boolean;
    participants: Paginated<ParticipantRow>;
    filters: {
        q: string;
        status: string;
        unchecked: boolean;
        sort: string;
        direction: 'asc' | 'desc';
    };
    counts: Record<string, number>;
    officers: string[];
    emails: StaffEmail[];
    canTransfer: boolean;
    /** Held in person, so attendance can be scanned. */
    canScan: boolean;
    /** Online or hybrid, and held today: HRD can show the code people check in with. */
    canCheckIn: boolean;
    trainingStatuses: string[];
    transferTargets: { id: number; label: string; slots: number | null }[];
    officeLabel: string;
    revenue: {
        assessed: number;
        discount: number;
        collected: number;
        promissory: number;
        promissoryCount: number;
        fee: number;
        net: number;
        discounted: { id: number; name: string; orno: string | null }[];
    } | null;
    offices: {
        code: string;
        label: string;
        holding: number;
        paid: number;
        promissory: number;
        checking: number;
        pending: number;
        closed: number;
    }[];
    // Fetched only when somebody asks for them.
    restrictions?: { id: number; name: string; food: string }[];
    history?: { at: string; by: string; what: string; detail: string | null }[];
    sheet?: {
        id: number;
        name: string;
        agency: string | null;
        office: string;
        attendance: Mark[];
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const peso = (value: number) =>
    '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2 });

// ---------------------------------------------------------------- the top

const figures = computed(() =>
    [
        props.summary.checkedIn !== null && {
            label: 'Checked in today',
            value: props.summary.checkedIn,
        },
        props.summary.toVerify !== null && {
            label: 'Documents to verify',
            value: props.summary.toVerify,
            work: true,
        },
        props.counts['For Verification'] > 0 && {
            label: 'Proofs to check',
            value: props.counts['For Verification'],
            work: true,
        },
        { label: 'Food restrictions', value: props.summary.food },
        { label: 'Completed', value: props.counts.Completed },
    ].filter((f) => f !== false),
);

/** A field office counts only its own people, so a share of all the slots would mislead. */
const share = computed(() => {
    const { slots } = props.training;
    const { holding } = props.summary;

    return slots === null || !props.canTransfer || holding + slots <= 0
        ? null
        : (holding / (holding + slots)) * 100;
});

// --------------------------------------------------------- finding people

const search = ref(props.filters.q);

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => reload({ q: value }), 300);
});

function reload(changes: Record<string, string>) {
    const { status, sort, direction, unchecked } = props.filters;
    const query = {
        tab: props.tab === 'participants' ? '' : props.tab,
        q: search.value,
        status,
        sort,
        direction: sort ? direction : '',
        unchecked: unchecked ? '1' : '',
        ...changes,
    };

    router.get(
        participantsIndex(props.training.id),
        Object.fromEntries(Object.entries(query).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const statuses = computed(() =>
    Object.keys(props.counts).map((name) => ({
        name,
        value: name === 'All' ? '' : name,
        on: (props.filters.status || 'All') === name,
    })),
);

const SORTS = [
    { key: 'name', label: 'Participant' },
    { key: 'agency', label: 'Agency' },
    { key: 'office', label: 'Field office' },
    { key: 'status', label: 'Status' },
];

const sortedBy = (key: string) =>
    props.filters.sort === key ? props.filters.direction : null;

const toggleSort = (key: string) =>
    reload({
        sort: key,
        direction: sortedBy(key) === 'asc' ? 'desc' : 'asc',
    });

/** For a phone, where the column headings are not shown. */
const cardSort = computed({
    get: () => props.filters.sort,
    set: (sort) => reload({ sort, direction: '' }),
});

// -------------------------------------------------------------- selection

// The page in view only, so nobody is emailed from a page staff cannot see.
const selectedIds = ref<number[]>([]);
const selected = computed(() =>
    props.participants.data.filter((p) => selectedIds.value.includes(p.id)),
);
/** On the Attendance tab only the camera is set for several people. */
const selectable = computed(
    () =>
        props.tab === 'participants' ||
        (props.tab === 'attendance' && props.checksCamera),
);
const allSelected = computed(
    () =>
        props.participants.data.length > 0 &&
        selected.value.length === props.participants.data.length,
);
watch(
    () => props.tab + props.participants.data.map((p) => p.id).join(),
    () => (selectedIds.value = []),
);

function toggle(id: number, on: boolean) {
    selectedIds.value = on
        ? [...selectedIds.value, id]
        : selectedIds.value.filter((x) => x !== id);
}

const toggleAll = (on: boolean | 'indeterminate') =>
    (selectedIds.value =
        on === true ? props.participants.data.map((p) => p.id) : []);

// ---------------------------------------------------------- one person

/** Kept in the address, so a link from Home can open somebody. */
function openPerson(id: number | null) {
    const url = new URL(window.location.href);
    if (id) url.searchParams.set('person', String(id));
    else url.searchParams.delete('person');
    router.get(
        url.pathname + url.search,
        {},
        {
            only: ['person'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

const holds = (row: ParticipantRow) =>
    ['Paid', 'Free', 'Pending', 'Promissory Note'].includes(row.status);

const historyOf = ref<ParticipantRow | null>(null);
const loadingHistory = ref(false);

function openHistory(row: ParticipantRow) {
    historyOf.value = row;
    loadingHistory.value = true;
    router.reload({
        only: ['history'],
        data: { history: row.id },
        preserveUrl: true,
        onFinish: () => (loadingHistory.value = false),
    });
}

const complete = (row: ParticipantRow) =>
    router.post(
        trainingStatus(props.training.id).url,
        { ids: [row.id], status_training: 'Completed' },
        { preserveScroll: true },
    );

const verify = (row: ParticipantRow) =>
    router.post(verifyDocument(row.id).url, {}, { preserveScroll: true });

// ----------------------------------------------------------- attendance

/** Today while the training runs, its last day once over, its first before it starts. */
const activeDay = ref(
    (
        props.days.find((d) => d.state === 0) ??
        props.days.findLast((d) => d.state < 0) ??
        props.days[0]
    )?.day ?? 1,
);
const active = computed(() =>
    props.days.find((d) => d.day === activeDay.value),
);
const markOf = (row: { attendance: Mark[] }, day = activeDay.value) =>
    row.attendance[day - 1];

const ON: Record<string, string> = {
    Present: 'bg-success text-success-foreground',
    Late: 'bg-warning text-warning-foreground',
    Absent: 'bg-destructive text-destructive-foreground',
    Excused: 'bg-info text-info-foreground',
};

/** Pressing the one already chosen clears it. */
const setMark = (row: ParticipantRow, status: string) =>
    router.post(
        attendanceStore([props.training.id, row.id]).url,
        {
            day: activeDay.value,
            status: markOf(row)?.status === status ? null : status,
        },
        { preserveScroll: true, preserveState: true },
    );

/** Shown at once and saved behind it; put back if saving fails. */
function setCamera(ids: number[], on: boolean, onSuccess?: () => void) {
    const day = activeDay.value;

    router
        .optimistic<{ participants: Paginated<ParticipantRow> }>(
            ({ participants }) => ({
                participants: {
                    ...participants,
                    data: participants.data.map((row) =>
                        ids.includes(row.id)
                            ? {
                                  ...row,
                                  cameraDays: [
                                      ...row.cameraDays.filter(
                                          (d) => d !== day,
                                      ),
                                      ...(on ? [day] : []),
                                  ],
                              }
                            : row,
                    ),
                },
            }),
        )
        .post(
            cameraStore(props.training.id).url,
            { ids, day, on },
            { preserveScroll: true, preserveState: true, onSuccess },
        );
}

const daysPresent = (row: ParticipantRow) =>
    row.attendance.filter((m) => m.status === 'Present' || m.status === 'Late')
        .length;

// ------------------------------------------------------- fetched on demand

const openedFood = (event: Event) => {
    if ((event.target as HTMLDetailsElement).open && !props.restrictions) {
        router.reload({ only: ['restrictions'] });
    }
};

const printing = ref(false);

function printSheet() {
    printing.value = true;
    router.reload({
        only: ['sheet'],
        onSuccess: async () => {
            await nextTick();
            window.print();
        },
        onFinish: () => (printing.value = false),
    });
}

const exportUrl = computed(
    () =>
        exportMethod(props.training.id, {
            query: {
                q: props.filters.q,
                status: props.filters.status,
                sort: props.filters.sort,
                direction: props.filters.direction,
            },
        }).url,
);
</script>

<template>
    <Head :title="'List of Participants - ' + training.name" />

    <div class="grow space-y-6 p-4 sm:p-6 print:hidden">
        <TrainingHeader :heading="heading" :tab="tab">
            <Button
                v-if="canTransfer"
                class="bg-sun text-deep hover:bg-[#ffd04a]"
                as-child
            >
                <Link :href="participantCreate(training.id)"
                    ><UserPlus aria-hidden="true" />Add participant</Link
                >
            </Button>
            <Button class="bg-white/15 text-white hover:bg-white/25" as-child>
                <a :href="exportUrl"
                    ><Download aria-hidden="true" />Export to Excel</a
                >
            </Button>
            <Button
                v-if="canScan"
                class="bg-white/15 text-white hover:bg-white/25"
                as-child
            >
                <Link :href="scannersIndex(training.id)"
                    ><ScanLine aria-hidden="true" />Set up scanner</Link
                >
            </Button>
            <Button
                v-if="canCheckIn"
                class="bg-white/15 text-white hover:bg-white/25"
                as-child
            >
                <Link :href="checkInCode(training.id)"
                    ><QrCode aria-hidden="true" />Show check-in QR</Link
                >
            </Button>
            <Button
                class="bg-white/15 text-white hover:bg-white/25"
                :loading="printing"
                @click="printSheet"
                ><Printer aria-hidden="true" />Print attendance sheet</Button
            >
        </TrainingHeader>

        <dl
            class="grid grid-cols-2 items-end gap-x-6 gap-y-4 rounded-2xl border bg-card px-6 py-5 sm:flex sm:flex-wrap sm:gap-x-12"
        >
            <div class="col-span-2 flex flex-col-reverse sm:w-64">
                <dt class="text-sm text-muted-foreground">
                    Holding a slot{{ canTransfer ? '' : ', ' + officeLabel }}
                </dt>
                <dd>
                    <p>
                        <b class="text-2xl font-bold tabular-nums">{{
                            summary.holding.toLocaleString()
                        }}</b
                        ><span
                            v-if="training.slots !== null"
                            class="ml-2 text-sm text-muted-foreground"
                            >{{ formatCount(training.slots) }} slots left</span
                        >
                    </p>
                    <div
                        v-if="share !== null"
                        class="my-1.5 h-1.5 overflow-hidden rounded-full bg-accent"
                        aria-hidden="true"
                    >
                        <div
                            class="h-full rounded-full bg-primary"
                            :style="{ width: share + '%' }"
                        />
                    </div>
                </dd>
            </div>
            <div
                v-for="figure in figures"
                :key="figure.label"
                class="flex flex-col-reverse"
            >
                <dt class="text-sm text-muted-foreground">
                    {{ figure.label }}
                </dt>
                <dd
                    class="text-2xl font-bold tabular-nums"
                    :class="'work' in figure && figure.value ? 'text-late' : ''"
                >
                    {{ figure.value.toLocaleString() }}
                </dd>
            </div>
        </dl>

        <template v-if="tab === 'participants'">
            <Notice v-if="summary.certificates">
                {{ summary.certificates }} completed participant(s) have no
                certificate yet.
                <Link
                    :href="certificatesIndex(training.id)"
                    class="font-semibold underline underline-offset-4"
                    >Issue certificates</Link
                >
            </Notice>
            <Notice v-if="summary.food">
                <details @toggle="openedFood">
                    <summary class="cursor-pointer">
                        Food restrictions for catering: {{ summary.food }}
                    </summary>
                    <ul
                        class="mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <li
                            v-if="!restrictions"
                            role="status"
                            class="grid gap-2 py-1"
                        >
                            <span class="sr-only">Loading</span
                            ><Skeleton
                                v-for="i in 3"
                                :key="i"
                                class="h-4 w-56"
                            />
                        </li>
                        <li v-for="item in restrictions" :key="item.id">
                            <b class="font-semibold">{{ item.name }}</b>:
                            {{ item.food }}
                        </li>
                    </ul>
                </details>
            </Notice>
        </template>

        <section
            v-if="tab === 'offices'"
            class="overflow-hidden rounded-2xl border bg-card"
        >
            <div class="px-6 py-5">
                <h2 class="text-base font-semibold">By field office</h2>
                <p class="text-sm text-muted-foreground">
                    <template v-if="heading.fee !== 'Free'"
                        >Which office to follow up for a payment.</template
                    >
                    Participants counts everyone still holding a slot.
                </p>
            </div>
            <Table class="[&_td:not(:first-child)]:text-right">
                <TableHeader>
                    <TableRow>
                        <TableHead class="pl-6">Field office</TableHead>
                        <TableHead class="text-right">Participants</TableHead>
                        <template v-if="heading.fee !== 'Free'">
                            <TableHead class="text-right">Paid</TableHead>
                            <TableHead class="text-right"
                                >Promissory Note</TableHead
                            >
                            <TableHead class="text-right"
                                >For Verification</TableHead
                            >
                            <TableHead class="text-right">Pending</TableHead>
                        </template>
                        <TableHead class="pr-6 text-right"
                            >Cancelled or Not Qualified</TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody class="tabular-nums">
                    <TableEmpty v-if="!offices.length" :colspan="7"
                        ><EmptyState
                            title="Nobody has registered for this training yet"
                    /></TableEmpty>
                    <TableRow v-for="office in offices" :key="office.code">
                        <TableCell class="min-w-56 pl-6">{{
                            office.label
                        }}</TableCell>
                        <TableCell class="font-semibold">{{
                            formatCount(office.holding)
                        }}</TableCell>
                        <template v-if="heading.fee !== 'Free'">
                            <TableCell>{{
                                formatCount(office.paid)
                            }}</TableCell>
                            <TableCell>{{
                                formatCount(office.promissory)
                            }}</TableCell>
                            <TableCell>{{
                                formatCount(office.checking)
                            }}</TableCell>
                            <TableCell
                                :class="
                                    office.pending
                                        ? 'font-semibold text-late'
                                        : ''
                                "
                                >{{ office.pending }}</TableCell
                            >
                        </template>
                        <TableCell class="pr-6">{{ office.closed }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>

        <section v-else class="rounded-2xl border bg-card">
            <div class="space-y-4 border-b p-4 sm:px-6">
                <div class="relative lg:max-w-xl">
                    <Search
                        class="absolute top-2.5 left-3 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Find by name, email, agency, or OR number"
                        aria-label="Find participants"
                        class="pl-9"
                    />
                </div>

                <div
                    v-if="tab === 'participants'"
                    role="group"
                    aria-label="Status"
                    class="flex flex-wrap gap-1.5"
                >
                    <Button
                        v-for="status in statuses"
                        :key="status.name"
                        size="sm"
                        :variant="status.on ? 'default' : 'outline'"
                        :aria-pressed="status.on"
                        @click="reload({ status: status.value })"
                        >{{ status.name
                        }}<span class="tabular-nums opacity-75">{{
                            counts[status.name]
                        }}</span></Button
                    >
                </div>

                <div v-else class="flex flex-wrap items-center gap-1.5">
                    <div
                        role="group"
                        aria-label="Day being marked"
                        class="flex flex-wrap gap-1.5"
                    >
                        <Button
                            v-for="day in days"
                            :key="day.day"
                            size="sm"
                            :variant="
                                day.day === activeDay ? 'default' : 'outline'
                            "
                            :aria-pressed="day.day === activeDay"
                            @click="activeDay = day.day"
                            >Day {{ day.day }}, {{ day.label
                            }}{{ day.state === 0 ? ' (today)' : '' }}</Button
                        >
                    </div>
                    <Button
                        v-if="summary.checkedIn !== null"
                        size="sm"
                        :variant="filters.unchecked ? 'default' : 'outline'"
                        :aria-pressed="filters.unchecked"
                        class="sm:ml-4"
                        @click="
                            reload({ unchecked: filters.unchecked ? '' : '1' })
                        "
                        >Not checked in today<span
                            class="tabular-nums opacity-75"
                            >{{ summary.unchecked }}</span
                        ></Button
                    >
                </div>

                <div class="flex items-center justify-between gap-4 lg:hidden">
                    <label
                        v-if="selectable && participants.data.length"
                        class="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            :model-value="allSelected"
                            @update:model-value="toggleAll"
                        />Select all
                    </label>
                    <NativeSelect
                        v-model="cardSort"
                        aria-label="Sort participants"
                        class="ml-auto"
                    >
                        <option value="">Sort by</option>
                        <option
                            v-for="sort in SORTS"
                            :key="sort.key"
                            :value="sort.key"
                        >
                            {{ sort.label }}
                        </option>
                    </NativeSelect>
                </div>
            </div>

            <p
                v-if="tab === 'attendance' && !days.length"
                class="px-6 py-10 text-center text-muted-foreground"
            >
                This training has no dates yet, so there is no day to mark.
            </p>
            <!-- On a phone each row is a card: the same cells, stacked. -->
            <Table
                v-else
                class="[--text-sm:calc(0.875rem_-_1px)] max-lg:block [&_td]:align-top max-lg:[&_td]:block max-lg:[&_td]:px-0 max-lg:[&_td]:py-1 max-lg:[&_thead]:hidden"
            >
                <TableHeader>
                    <TableRow>
                        <TableHead v-if="selectable" class="w-12 pl-6">
                            <Checkbox
                                :model-value="allSelected"
                                aria-label="Select everyone on this page"
                                @update:model-value="toggleAll"
                            />
                        </TableHead>
                        <TableHead
                            v-for="group in tab === 'participants'
                                ? [['name'], ['agency', 'office'], ['status']]
                                : [['name'], ['agency', 'office']]"
                            :key="group[0]"
                            :class="
                                !selectable && group[0] === 'name' ? 'pl-6' : ''
                            "
                        >
                            <template v-for="(key, i) in group" :key="key">
                                <span v-if="i" aria-hidden="true"> / </span>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-sm uppercase hover:underline focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                                    @click="toggleSort(key)"
                                >
                                    {{
                                        SORTS.find((s) => s.key === key)?.label
                                    }}
                                    <template v-if="sortedBy(key)">
                                        <component
                                            :is="
                                                sortedBy(key) === 'asc'
                                                    ? ArrowUp
                                                    : ArrowDown
                                            "
                                            class="size-3"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only">{{
                                            sortedBy(key) === 'asc'
                                                ? 'A to Z'
                                                : 'Z to A'
                                        }}</span>
                                    </template>
                                </button>
                            </template>
                        </TableHead>
                        <TableHead v-if="tab === 'attendance' && checksCamera"
                            >Camera on<span class="block">{{
                                active?.label
                            }}</span></TableHead
                        >
                        <TableHead v-if="tab === 'attendance'" class="pr-6"
                            >Attendance<span class="block">{{
                                active?.label
                            }}</span></TableHead
                        >
                        <TableHead
                            v-else-if="canTransfer"
                            class="pr-6 text-right"
                            >Action</TableHead
                        >
                    </TableRow>
                </TableHeader>
                <ListBody
                    :columns="5"
                    class="max-lg:block max-lg:[&>tr]:block max-lg:aria-busy:[&>tr]:p-4 max-lg:aria-busy:[&>tr>td]:block max-lg:[&>tr>td[colspan]]:block"
                >
                    <TableEmpty
                        v-if="participants.data.length === 0"
                        :colspan="5"
                        ><EmptyState
                            :kind="
                                filters.q || filters.status || filters.unchecked
                                    ? 'search'
                                    : 'nothing'
                            "
                            :title="
                                filters.q || filters.status || filters.unchecked
                                    ? 'Nobody matches'
                                    : 'Nobody has registered for this training yet'
                            "
                            ><Button
                                v-if="
                                    filters.q ||
                                    filters.status ||
                                    filters.unchecked
                                "
                                variant="outline"
                                @click="
                                    search = '';
                                    reload({
                                        q: '',
                                        status: '',
                                        unchecked: '',
                                    });
                                "
                                >Clear filters</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow
                        v-for="row in participants.data"
                        :key="row.id"
                        class="max-lg:relative max-lg:block max-lg:p-4"
                        :class="
                            selectedIds.includes(row.id)
                                ? 'bg-accent hover:bg-accent'
                                : ''
                        "
                    >
                        <TableCell
                            v-if="selectable"
                            class="pl-6 max-lg:absolute max-lg:top-4 max-lg:right-4"
                        >
                            <Checkbox
                                :model-value="selectedIds.includes(row.id)"
                                :aria-label="'Select ' + row.name"
                                @update:model-value="
                                    (v) => toggle(row.id, v === true)
                                "
                            />
                        </TableCell>
                        <TableCell
                            class="min-w-52 max-lg:pr-10!"
                            :class="selectable ? '' : 'lg:pl-6'"
                        >
                            <Link
                                :href="participantShow(row.id)"
                                class="font-medium text-primary underline-offset-4 hover:underline"
                                >{{ row.name }}</Link
                            >
                            <p
                                class="text-sm wrap-anywhere text-muted-foreground"
                            >
                                {{ row.email }}
                            </p>
                            <p
                                v-if="row.isExclusive || row.primeHrm"
                                class="mt-1 flex flex-wrap gap-1"
                            >
                                <Badge
                                    v-if="row.isExclusive"
                                    variant="secondary"
                                    ><ShieldCheck
                                        class="size-3"
                                        aria-hidden="true"
                                    />Exclusive</Badge
                                >
                                <Badge v-if="row.primeHrm" variant="outline"
                                    >PRIME-HRM 20%</Badge
                                >
                            </p>
                        </TableCell>
                        <TableCell class="min-w-48">
                            {{ row.agency || '—' }}
                            <p
                                v-if="row.position"
                                class="text-sm text-muted-foreground"
                            >
                                {{ row.position }}
                            </p>
                            <p
                                v-if="row.office"
                                class="text-sm text-muted-foreground"
                            >
                                {{ row.office }}
                            </p>
                        </TableCell>

                        <TableCell v-if="tab === 'attendance' && checksCamera">
                            <span class="flex items-center gap-2 lg:py-2">
                                <Switch
                                    :model-value="
                                        row.cameraDays.includes(activeDay)
                                    "
                                    :disabled="(active?.state ?? 1) > 0"
                                    :aria-label="`Camera on: ${row.name}, ${active?.label}`"
                                    @update:model-value="
                                        (on) => setCamera([row.id], on)
                                    "
                                />
                                <span
                                    class="text-sm lg:hidden"
                                    aria-hidden="true"
                                    >Camera on</span
                                >
                            </span>
                        </TableCell>
                        <TableCell
                            v-if="tab === 'attendance'"
                            class="lg:w-96 lg:pr-6"
                        >
                            <div
                                role="group"
                                :aria-label="`Attendance of ${row.name}, ${active?.label}`"
                                class="grid grid-cols-4 overflow-hidden rounded-lg border"
                            >
                                <button
                                    v-for="status in attendanceStatuses"
                                    :key="status"
                                    type="button"
                                    class="border-r px-1 py-2 text-sm font-medium last:border-r-0 focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset disabled:opacity-50"
                                    :class="
                                        markOf(row)?.status === status
                                            ? ON[status]
                                            : 'enabled:hover:bg-accent'
                                    "
                                    :aria-pressed="
                                        markOf(row)?.status === status
                                    "
                                    :disabled="(active?.state ?? 1) > 0"
                                    @click="setMark(row, status)"
                                >
                                    {{ status }}
                                </button>
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{
                                    [
                                        markOf(row)?.time &&
                                            (heading.mode === 'Online'
                                                ? 'Checked in '
                                                : 'Arrived ') +
                                                markOf(row)?.time,
                                        days.length > 1 &&
                                            `${daysPresent(row)} of ${days.length} days attended`,
                                    ]
                                        .filter(Boolean)
                                        .join('. ')
                                }}
                            </p>
                        </TableCell>

                        <template v-else>
                            <TableCell class="min-w-56">
                                <p class="flex flex-wrap gap-1">
                                    <Badge
                                        v-if="
                                            row.status === 'Pending' &&
                                            row.proof
                                        "
                                        variant="info"
                                        >For Verification</Badge
                                    >
                                    <Badge
                                        v-else
                                        :variant="statusVariant(row.status)"
                                        >{{ row.status }}</Badge
                                    >
                                    <Badge
                                        v-if="
                                            row.statusTraining &&
                                            row.statusTraining !==
                                                'Not Completed'
                                        "
                                        variant="neutral"
                                        >{{ row.statusTraining }}</Badge
                                    >
                                    <Badge
                                        v-if="row.withdrawing"
                                        variant="outline"
                                        >Asked to withdraw</Badge
                                    >
                                </p>
                                <p
                                    v-if="row.orno"
                                    class="mt-1 text-sm text-muted-foreground tabular-nums"
                                >
                                    OR {{ row.orno
                                    }}<template v-if="row.ordate"
                                        >, {{ row.ordate }}</template
                                    >
                                </p>
                                <p
                                    v-for="c in row.certificates"
                                    :key="c.id"
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    {{ c.label
                                    }}<template v-if="c.number"
                                        >, {{ c.number }}</template
                                    >
                                </p>
                                <p
                                    v-if="row.document"
                                    class="mt-1 flex flex-wrap items-center gap-x-3 text-sm"
                                >
                                    <a
                                        :href="row.document.url"
                                        target="_blank"
                                        rel="noopener"
                                        class="font-medium text-primary hover:underline"
                                        >Supervisory document</a
                                    >
                                    <span
                                        v-if="row.document.verified"
                                        class="text-ok"
                                        >Verified</span
                                    >
                                    <button
                                        v-else
                                        type="button"
                                        class="rounded-sm font-medium text-primary underline underline-offset-4 focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                                        @click="verify(row)"
                                    >
                                        Mark verified
                                    </button>
                                </p>
                                <div
                                    class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1"
                                >
                                    <Button
                                        size="sm"
                                        :aria-label="
                                            'Update status of ' + row.name
                                        "
                                        @click="openPerson(row.id)"
                                        >Update status</Button
                                    >
                                    <a
                                        v-if="row.proof"
                                        :href="row.proof"
                                        target="_blank"
                                        rel="noopener"
                                        class="text-sm font-medium text-primary hover:underline"
                                        >View proof</a
                                    >
                                    <button
                                        type="button"
                                        class="rounded-sm text-sm font-medium text-muted-foreground hover:underline focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                                        :aria-label="
                                            'Payment history of ' + row.name
                                        "
                                        @click="openHistory(row)"
                                    >
                                        History
                                    </button>
                                </div>
                            </TableCell>
                            <TableCell
                                v-if="canTransfer"
                                class="lg:pr-6 lg:text-right"
                            >
                                <Button
                                    v-if="holds(row) && !row.completed"
                                    size="sm"
                                    variant="outline"
                                    :aria-label="
                                        'Mark ' + row.name + ' complete'
                                    "
                                    @click="complete(row)"
                                    >Mark complete</Button
                                >
                                <Button
                                    v-else-if="holds(row)"
                                    size="sm"
                                    variant="outline"
                                    as-child
                                >
                                    <Link
                                        :href="
                                            certificatesIndex(training.id, {
                                                query: { q: row.email },
                                            })
                                        "
                                        :aria-label="
                                            'Certificates of ' + row.name
                                        "
                                        >{{
                                            row.certificates.length
                                                ? 'Certificates'
                                                : 'Issue certificate'
                                        }}</Link
                                    >
                                </Button>
                            </TableCell>
                        </template>
                    </TableRow>
                </ListBody>
            </Table>

            <div
                v-if="selectable && selected.length"
                class="sticky bottom-0 z-10 flex flex-wrap items-center gap-2 border-t bg-card px-4 py-3 shadow-[0_-4px_12px_rgb(0_0_0/0.08)] sm:px-6"
            >
                <p class="text-sm font-medium" role="status">
                    {{ selected.length }} selected
                </p>
                <Button size="sm" variant="ghost" @click="selectedIds = []"
                    >Clear</Button
                >
                <div
                    v-if="tab === 'attendance'"
                    class="flex flex-wrap items-center gap-2 sm:ml-auto"
                >
                    <Button
                        v-for="on in [true, false]"
                        :key="String(on)"
                        size="sm"
                        :variant="on ? 'default' : 'outline'"
                        :disabled="(active?.state ?? 1) > 0"
                        @click="
                            setCamera(
                                selected.map((p) => p.id),
                                on,
                                () => (selectedIds = []),
                            )
                        "
                        >Camera {{ on ? 'on' : 'off' }},
                        {{ active?.label }}</Button
                    >
                </div>
                <div
                    v-else
                    class="flex gap-2 max-sm:w-full max-sm:overflow-x-auto max-sm:p-1 sm:ml-auto sm:flex-wrap"
                >
                    <GroupPayment
                        v-if="heading.fee !== 'Free'"
                        :training-id="training.id"
                        :selected="selected"
                        :officers="officers"
                        @done="selectedIds = []"
                    />
                    <SendParticipantEmail
                        :training-id="training.id"
                        :selected="selected"
                        :emails="emails"
                        @sent="selectedIds = []"
                    />
                    <ParticipantBulkActions
                        v-if="canTransfer"
                        :training-id="training.id"
                        :selected-ids="selectedIds"
                        :total="participants.total"
                        :filters="filters"
                        :training-statuses="trainingStatuses"
                        :targets="transferTargets"
                        @done="selectedIds = []"
                    />
                </div>
            </div>
            <div class="border-t p-4 empty:hidden sm:px-6">
                <DataPagination :meta="participants" unit="participant" />
            </div>
        </section>

        <details
            v-if="tab === 'participants' && revenue"
            class="rounded-2xl border bg-card"
        >
            <summary class="cursor-pointer px-6 py-5 text-base font-semibold">
                Revenue: {{ peso(revenue.collected) }} collected
            </summary>
            <div class="border-t px-6 py-5">
                <p class="text-sm text-muted-foreground">
                    Worked out from the {{ peso(revenue.fee) }} fee and the
                    number of people marked Paid{{
                        canTransfer ? '' : ' in your office'
                    }}. The amount each person paid is not recorded.
                </p>
                <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div
                        v-for="[label, value] in [
                            ['Full fees', revenue.assessed],
                            ['PRIME-HRM discount', revenue.discount],
                            ['Collected', revenue.collected],
                            [
                                `On promissory note (${revenue.promissoryCount})`,
                                revenue.promissory,
                            ],
                        ] as [string, number][]"
                        :key="label"
                    >
                        <dt class="text-sm text-muted-foreground">
                            {{ label }}
                        </dt>
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ peso(value) }}
                        </dd>
                    </div>
                </dl>
                <template v-if="revenue.discounted.length">
                    <h3 class="mt-5 font-semibold">
                        PRIME-HRM discount given to
                        {{ revenue.discounted.length }}, each paying
                        {{ peso(revenue.net) }}
                    </h3>
                    <ul
                        class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <li v-for="p in revenue.discounted" :key="p.id">
                            {{ p.name
                            }}<span v-if="p.orno" class="text-muted-foreground"
                                >, OR {{ p.orno }}</span
                            >
                        </li>
                    </ul>
                </template>
            </div>
        </details>

        <UpdateStatus
            v-if="person"
            :key="person.id"
            :person="person"
            @close="openPerson(null)"
        />

        <Dialog
            :open="historyOf !== null"
            @update:open="(open) => !open && (historyOf = null)"
        >
            <DialogContent class="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Payment history</DialogTitle>
                    <DialogDescription>{{ historyOf?.name }}</DialogDescription>
                </DialogHeader>
                <div v-if="loadingHistory" role="status" class="grid gap-3">
                    <span class="sr-only">Loading</span
                    ><Skeleton v-for="i in 3" :key="i" class="h-5 w-4/5" />
                </div>
                <EmptyState
                    v-else-if="!history?.length"
                    title="Nothing recorded yet"
                    text="Nothing has been recorded about this person's payment yet."
                />
                <ol v-else class="space-y-4">
                    <li
                        v-for="(event, i) in history"
                        :key="i"
                        class="border-l-2 border-primary pl-4"
                    >
                        <p class="font-medium">{{ event.what }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ event.at }}, {{ event.by }}
                        </p>
                        <p v-if="event.detail" class="text-sm wrap-anywhere">
                            {{ event.detail }}
                        </p>
                    </li>
                </ol>
            </DialogContent>
        </Dialog>
    </div>

    <!-- Only on paper: everyone on the training, not the page in view. -->
    <section v-if="sheet" class="hidden bg-white text-black print:block">
        <div class="mb-4 text-center">
            <p class="text-sm">
                Civil Service Commission National Capital Region
            </p>
            <h1 class="mt-1 text-lg font-bold">{{ training.name }}</h1>
            <p class="text-sm">
                {{
                    [training.dateRange, heading.location, officeLabel]
                        .filter(Boolean)
                        .join(', ')
                }}
            </p>
        </div>
        <table
            class="w-full border-collapse text-xs [&_td]:border [&_td]:border-black [&_td]:px-2 [&_td]:py-1.5 [&_th]:border [&_th]:border-black [&_th]:px-2 [&_th]:py-1.5 [&_th]:text-left"
        >
            <thead>
                <tr>
                    <th scope="col">No.</th>
                    <th scope="col">Participant</th>
                    <th scope="col">Agency</th>
                    <th scope="col">FO</th>
                    <th v-for="day in days" :key="day.day" scope="col">
                        {{ day.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, i) in sheet" :key="row.id">
                    <td>{{ i + 1 }}</td>
                    <td>{{ row.name }}</td>
                    <td>{{ row.agency }}</td>
                    <td>{{ row.office }}</td>
                    <td v-for="day in days" :key="day.day" class="min-w-20">
                        {{ markOf(row, day.day)?.status }}
                    </td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
