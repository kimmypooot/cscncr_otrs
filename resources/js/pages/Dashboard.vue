<script setup lang="ts">
import CountUp from '@/components/CountUp.vue';
import { CalendarDays } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Award,
    BellRing,
    CalendarPlus,
    ChartColumn,
    ChevronRight,
    CircleCheck,
    Clock,
    DatabaseBackup,
    FileClock,
    ReceiptText,
    RefreshCw,
    ScanLine,
    Search,
    ShieldAlert,
    UserMinus,
    UserPlus,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import ChooseTraining from '@/components/ChooseTraining.vue';
import DateMark from '@/components/DateMark.vue';
import PageHeader from '@/components/PageHeader.vue';
import SunRays from '@/components/SunRays.vue';
import TrendChart from '@/components/TrendChart.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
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
import { activityLog, dashboard } from '@/routes';
import { index as backupsIndex } from '@/routes/backups';
import { index as collectionsIndex } from '@/routes/collections';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as documentsIndex } from '@/routes/documents';
import { index as calendarIndex } from '@/routes/hrd-calendar';
import {
    checkInCode,
    create as participantCreate,
    index as participantsIndex,
    manage as manageParticipants,
} from '@/routes/participants';
import {
    create as programmeCreate,
    index as programmesIndex,
} from '@/routes/programmes';
import { edit as maintenanceEdit } from '@/routes/site-maintenance';
import { remind } from '@/routes/trainings';

interface Programme {
    id: number | null;
    name: string;
    dates: string;
    status: string | null;
    published: boolean;
    ended: boolean;
    registered: number;
    paid: number;
    free: number;
    pending: number;
    promissory: number;
    toReview: number;
    certificatesReady: number;
}

const props = defineProps<{
    scope: string;
    asOf: string;
    totals: {
        registered: number;
        paid: number;
        free: number;
        pending: number;
        promissory: number;
        closed: number;
        toReview: number;
        paidAmount: number;
        pendingAmount: number;
    };
    withdrawals: { count: number; oldest: string | null };
    trend: { label: string; count: number }[];
    programmes: Programme[];
    upcoming: {
        id: number;
        name: string;
        start: string | null;
        end: string | null;
    }[];
    choices: { id: number; label: string }[];
    onlineToday: { id: number; name: string }[];
    reminders: {
        id: number;
        name: string;
        dates: string;
        waiting: number;
        reminded: number;
    }[];
    hrd: {
        siteClosed: boolean;
        published: number;
        lastBackup: string | null;
        backupStale: boolean;
        draftDocuments: number;
        statusUpdates: Record<string, number>;
        failedSignIns: number;
        offices: {
            office: string;
            registered: number;
            paid: number;
            pending: number;
        }[];
        activity: {
            id: number;
            action: string;
            subject: string;
            actor: string | null;
            at: string;
        }[];
    } | null;
}>();

const page = usePage();
const n = (value: number) => value.toLocaleString('en-US');
const peso = (value: number) =>
    '₱' + value.toLocaleString('en-US', { maximumFractionDigits: 0 });
const share = (part: number, whole: number) =>
    whole === 0 ? '0%' : ((part / whole) * 100).toFixed(1) + '%';

// ------------------------------------------------------------------ shortcuts

const asking = ref<'participant' | 'certificates' | 'attendance' | null>(null);
const dialog = (name: 'participant' | 'certificates' | 'attendance') =>
    computed({
        get: () => asking.value === name,
        set: (open) => (asking.value = open ? name : null),
    });
const askParticipant = dialog('participant');
const askCertificates = dialog('certificates');
const askAttendance = dialog('attendance');
const attendanceMode = ref<'online' | 'inPerson' | null>(null);
watch(askAttendance, (open) => open || (attendanceMode.value = null));

const icon = 'size-5 shrink-0 text-primary';
const shortcut =
    'lift flex h-full w-full items-center gap-3 rounded-xl border bg-card p-4 text-left font-medium hover:border-primary hover:text-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none';

const ready = computed(() =>
    props.programmes.filter((p) => p.id !== null && p.certificatesReady > 0),
);
const readyCount = computed(() =>
    ready.value.reduce((sum, p) => sum + p.certificatesReady, 0),
);
/** The trainings with certificates waiting come first, and say so. */
const certificateChoices = computed(() => {
    const waiting = new Map(
        ready.value.map((p) => [p.id, p.certificatesReady]),
    );

    return props.choices
        .map((choice) => ({
            ...choice,
            note: waiting.has(choice.id)
                ? `${n(waiting.get(choice.id)!)} ready to issue`
                : undefined,
        }))
        .sort((a, b) => Number(!!b.note) - Number(!!a.note));
});

// ---------------------------------------------------------- waiting for you

interface Task {
    icon: LucideIcon;
    count?: number;
    text: string;
    action: string;
    href?: string;
    run?: () => void;
}

const reminding = ref<(typeof props.reminders)[number] | null>(null);
const sending = ref(false);
const sendReminders = () =>
    router.post(
        remind(reminding.value!.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onError: (errors) => toast.error(Object.values(errors)[0]),
            onFinish: () => {
                sending.value = false;
                reminding.value = null;
            },
        },
    );

/** Only what somebody can act on; an entry disappears once it is dealt with. */
const tasks = computed<Task[]>(() => {
    const list: (Task & { show: boolean })[] = [
        ...props.reminders.map((training) => ({
            show: true,
            icon: BellRing,
            count: training.waiting,
            text: `participants to remind: ${training.name}, ${training.dates}`,
            action: 'Send reminders',
            run: () => (reminding.value = training),
        })),
        {
            show: props.totals.toReview > 0,
            icon: ReceiptText,
            count: props.totals.toReview,
            text: 'participants uploaded proof of payment but are still Pending',
            action: 'Check payments',
            run: openReview,
        },
        {
            show: props.withdrawals.count > 0,
            icon: UserMinus,
            count: props.withdrawals.count,
            text: 'participants asked to withdraw',
            action: 'Answer the oldest',
            href: props.withdrawals.oldest ?? undefined,
        },
        {
            show: readyCount.value > 0,
            icon: Award,
            count: readyCount.value,
            text: 'certificates are ready to issue',
            action: 'Issue certificates',
            run: () => (asking.value = 'certificates'),
        },
    ];

    if (props.hrd) {
        const h = props.hrd;

        list.push(
            {
                show: h.draftDocuments > 0,
                icon: FileClock,
                count: h.draftDocuments,
                text: 'documents are drafts waiting to be activated',
                action: 'Open documents',
                href: documentsIndex().url,
            },
            {
                show: h.statusUpdates['Accepting Payments'] > 0,
                icon: Clock,
                count: h.statusUpdates['Accepting Payments'],
                text: 'trainings are closed for registration and should be Accepting Payments',
                action: 'Open trainings',
                href: programmesIndex().url,
            },
            {
                show: h.statusUpdates['Completed'] > 0,
                icon: CircleCheck,
                count: h.statusUpdates['Completed'],
                text: 'trainings have ended with all payments settled and can be marked Completed',
                action: 'Open trainings',
                href: programmesIndex().url,
            },
            {
                show: h.backupStale,
                icon: DatabaseBackup,
                text: h.lastBackup
                    ? `The last database backup was on ${h.lastBackup}`
                    : 'There is no database backup',
                action: 'Open backups',
                href: backupsIndex().url,
            },
            {
                show: h.failedSignIns > 0,
                icon: ShieldAlert,
                count: h.failedSignIns,
                text: 'failed sign-ins in the last 24 hours',
                action: 'Open the activity log',
                href: activityLog({ query: { action: 'LOGIN_FAILED' } }).url,
            },
        );
    }

    return list.filter((task) => task.show);
});

// ------------------------------------------------------------- payment status

const statuses = computed(() => [
    { label: 'Paid', count: props.totals.paid, fill: 'bg-[#2fae72]' },
    {
        label: 'Promissory Note',
        count: props.totals.promissory,
        fill: 'bg-[#8fa2ff]',
    },
    { label: 'Pending', count: props.totals.pending, fill: 'bg-sun' },
    { label: 'Free', count: props.totals.free, fill: 'bg-[#7fd4e8]' },
    {
        label: 'Cancelled or Not Qualified',
        count: props.totals.closed,
        fill: 'bg-white/45',
    },
]);

// -------------------------------------------------------------------- offices

const allOffices = ref(false);
const offices = computed(() =>
    allOffices.value
        ? (props.hrd?.offices ?? [])
        : (props.hrd?.offices.slice(0, 5) ?? []),
);
const mostPending = computed(() =>
    Math.max(1, ...(props.hrd?.offices.map((o) => o.pending) ?? [])),
);

// ----------------------------------------------------------------- programmes

const REVIEW = 'Needs review';
const ALL = 'All';
const PAGE = 15;

const tab = ref(ALL);
const search = ref('');
const showAll = ref(false);
const programmesCard = ref<HTMLElement | null>(null);

const inTab = (p: Programme, name: string) =>
    name === ALL || (name === REVIEW ? p.toReview > 0 : p.status === name);

const tabs = computed(() =>
    [
        ALL,
        REVIEW,
        ...new Set(props.programmes.flatMap((p) => p.status || [])),
    ].map((name) => ({
        name,
        count: props.programmes.filter((p) => inTab(p, name)).length,
    })),
);

const matching = computed(() => {
    const term = search.value.trim().toLowerCase();
    const list = props.programmes.filter(
        (p) => inTab(p, tab.value) && p.name.toLowerCase().includes(term),
    );

    return tab.value === REVIEW
        ? list.sort((a, b) => b.toReview - a.toReview)
        : list;
});

const visible = computed(() =>
    showAll.value ? matching.value : matching.value.slice(0, PAGE),
);

function openReview() {
    tab.value = REVIEW;
    search.value = '';
    programmesCard.value?.scrollIntoView({ block: 'start' });
}

const rosterOf = (p: Programme) =>
    participantsIndex(
        p.id!,
        tab.value === REVIEW
            ? { query: { status: 'For Verification' } }
            : undefined,
    ).url;

const greeting = computed(() => {
    const [, hour, half] = props.asOf.match(/(\d+):\d+ (AM|PM)/) ?? [];

    return half === 'AM'
        ? 'Good morning'
        : hour === '12' || Number(hour) < 6
          ? 'Good afternoon'
          : 'Good evening';
});

const refreshing = ref(false);
const refresh = () =>
    router.reload({
        onStart: () => (refreshing.value = true),
        onFinish: () => (refreshing.value = false),
    });

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Home" />

    <!-- Kept open while sending: closing it would hide that emails are going out. -->
    <Dialog
        :open="reminding !== null"
        @update:open="(open) => !open && !sending && (reminding = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Send reminders</DialogTitle>
                <DialogDescription v-if="reminding">
                    This emails
                    {{ n(Math.min(reminding.waiting, 50)) }} participant(s) of
                    {{ reminding.name }}, {{ reminding.dates }}, straight away.
                    <template v-if="reminding.waiting > 50">
                        Emails go out 50 at a time, so press it again for the
                        rest.
                    </template>
                    <template v-if="reminding.reminded">
                        {{ n(reminding.reminded) }} already reminded will not be
                        emailed again.
                    </template>
                </DialogDescription>
            </DialogHeader>
            <p v-if="sending" class="text-muted-foreground" role="status">
                Sending emails. This can take a minute or two; please keep this
                page open.
            </p>
            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="sending"
                    @click="reminding = null"
                    >Cancel</Button
                >
                <Button :loading="sending" @click="sendReminders"
                    >Send reminders</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <div class="grow space-y-8 p-4 sm:p-6">
        <PageHeader
            :title="`${greeting}, ${String(page.props.auth.user.type).toUpperCase()}`"
            :text="`${scope}, as of ${asOf}`"
        >
            <Button variant="outline" :disabled="refreshing" @click="refresh">
                <RefreshCw
                    :class="{ 'animate-spin': refreshing }"
                    aria-hidden="true"
                />Refresh
            </Button>
        </PageHeader>

        <Link
            v-if="hrd?.siteClosed"
            :href="maintenanceEdit()"
            class="flex items-center gap-3 rounded-xl bg-warning px-5 py-4 text-warning-foreground hover:underline"
        >
            <ShieldAlert class="size-5 shrink-0" aria-hidden="true" />
            <span
                ><b>The public site is closed.</b> Nobody can register until you
                open it again.</span
            >
        </Link>

        <nav aria-label="Common tasks">
            <h2 class="mb-3 text-base font-semibold">
                What do you want to do?
            </h2>
            <ul
                class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,12.5rem),1fr))] gap-3"
                :class="hrd ? '' : 'max-w-xl'"
            >
                <li v-if="hrd">
                    <Link :href="programmeCreate()" :class="shortcut"
                        ><CalendarPlus :class="icon" aria-hidden="true" />Add a
                        training</Link
                    >
                </li>
                <li v-if="hrd">
                    <button
                        type="button"
                        :class="shortcut"
                        @click="asking = 'participant'"
                    >
                        <UserPlus :class="icon" aria-hidden="true" />Add a
                        participant
                    </button>
                </li>
                <li>
                    <button
                        type="button"
                        :class="shortcut"
                        @click="asking = 'attendance'"
                    >
                        <ScanLine :class="icon" aria-hidden="true" />Record
                        attendance
                    </button>
                </li>
                <template v-if="hrd">
                    <li>
                        <button
                            type="button"
                            :class="shortcut"
                            @click="asking = 'certificates'"
                        >
                            <Award :class="icon" aria-hidden="true" />Issue
                            certificates
                        </button>
                    </li>
                    <li>
                        <Link :href="collectionsIndex()" :class="shortcut"
                            ><ChartColumn
                                :class="icon"
                                aria-hidden="true"
                            />Print collections</Link
                        >
                    </li>
                </template>
            </ul>
        </nav>

        <section>
            <h2 class="mb-3 text-base font-semibold">Waiting for you</h2>
            <div v-if="tasks.length === 0" class="rounded-2xl border bg-card">
                <EmptyState kind="done" title="Nothing is waiting for you" />
            </div>
            <ul v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <li v-for="task in tasks" :key="task.text">
                    <component
                        :is="task.href ? Link : 'button'"
                        v-bind="
                            task.href
                                ? { href: task.href }
                                : { type: 'button', onClick: task.run }
                        "
                        class="group flex h-full w-full lift items-start gap-4 rounded-2xl border bg-card p-6 text-left hover:border-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span
                            class="grid size-11 shrink-0 place-items-center rounded-xl"
                            :class="
                                task.icon === ReceiptText
                                    ? 'bg-sun text-deep'
                                    : task.icon === Award
                                      ? 'bg-success text-success-foreground'
                                      : 'bg-info text-info-foreground'
                            "
                            ><component
                                :is="task.icon"
                                class="size-5"
                                aria-hidden="true"
                        /></span>
                        <span class="min-w-0 flex-1">
                            <b class="block leading-snug font-semibold"
                                ><template v-if="task.count">{{
                                    n(task.count) + ' '
                                }}</template
                                >{{ task.text }}</b
                            >
                            <span
                                class="mt-3 inline-flex items-center gap-1 font-semibold text-primary group-hover:underline"
                                >{{ task.action
                                }}<ChevronRight
                                    class="size-4"
                                    aria-hidden="true"
                            /></span>
                        </span>
                    </component>
                </li>
            </ul>
        </section>

        <div class="grid grid-flow-dense gap-6 xl:grid-cols-3">
            <section
                class="relative isolate flex flex-col overflow-hidden rounded-2xl bg-seal p-6 text-white sm:p-7 xl:col-span-2"
            >
                <SunRays
                    class="absolute -top-32 -right-28 -z-10 w-[420px] text-white/7"
                />
                <h2 class="font-semibold">Paid, at full fee</h2>
                <p class="wide mt-2 text-3xl font-bold">
                    <CountUp :value="totals.paidAmount" :format="peso" />
                </p>
                <p class="mt-2 text-white/90">
                    {{ n(totals.paid) }} paid out of
                    {{ n(totals.registered) }} registrations. Another
                    {{ peso(totals.pendingAmount) }} is still pending.
                </p>
                <div
                    class="mt-8 flex h-5 gap-1 overflow-hidden rounded-full xl:mt-auto"
                    aria-hidden="true"
                >
                    <div
                        v-for="status in statuses.filter((s) => s.count > 0)"
                        :key="status.label"
                        :class="status.fill"
                        :style="{ flexGrow: status.count, flexBasis: 0 }"
                        :title="status.label + ': ' + n(status.count)"
                    ></div>
                </div>
                <dl class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
                    <div v-for="status in statuses" :key="status.label">
                        <dt
                            class="flex items-start gap-2 text-sm text-white/90"
                        >
                            <span
                                class="mt-1 size-3 shrink-0 rounded-full"
                                :class="status.fill"
                                aria-hidden="true"
                            ></span
                            >{{ status.label }}
                        </dt>
                        <dd class="mt-1 font-semibold tabular-nums">
                            <CountUp :value="status.count" />{{ ' '
                            }}<span class="font-normal text-white/80">{{
                                share(status.count, totals.registered)
                            }}</span>
                        </dd>
                    </div>
                </dl>
            </section>

            <section v-if="hrd" class="rounded-2xl border bg-card p-6">
                <h2 class="text-base font-semibold">
                    Pending payments by office
                </h2>
                <p class="mb-3 text-muted-foreground">
                    Highest first, with the share already paid
                </p>
                <table class="w-full">
                    <thead class="sr-only">
                        <tr>
                            <th>CSC Field Office</th>
                            <th>Pending</th>
                            <th>Share already paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="office in offices" :key="office.office">
                            <th
                                scope="row"
                                class="w-20 py-1.5 pr-3 text-left font-medium"
                            >
                                {{ office.office }}
                            </th>
                            <td class="py-1.5">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="h-3 rounded-r bg-sun"
                                        :style="{
                                            width:
                                                (office.pending / mostPending) *
                                                    70 +
                                                '%',
                                        }"
                                        aria-hidden="true"
                                    ></div>
                                    <span class="tabular-nums">{{
                                        n(office.pending)
                                    }}</span>
                                </div>
                            </td>
                            <td
                                class="w-24 py-1.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ share(office.paid, office.registered) }}
                                paid
                            </td>
                        </tr>
                    </tbody>
                </table>
                <Button
                    v-if="hrd.offices.length > 5"
                    variant="ghost"
                    size="sm"
                    class="mt-2"
                    @click="allOffices = !allOffices"
                >
                    {{
                        allOffices
                            ? 'Show fewer'
                            : 'Show all ' + hrd.offices.length + ' offices'
                    }}
                </Button>
            </section>

            <section
                class="flex flex-col rounded-2xl border bg-card p-6"
                :class="hrd ? 'xl:col-span-2' : 'xl:col-span-3'"
            >
                <h2 class="text-base font-semibold">
                    Registrations each month
                </h2>
                <p class="text-muted-foreground">
                    Last 12 months, by the date each person registered
                </p>
                <TrendChart
                    class="mt-4 flex-1"
                    :points="trend"
                    caption="Registrations per month"
                />
            </section>

            <section class="flex flex-col rounded-2xl border bg-card p-6">
                <h2 class="text-base font-semibold">Coming up</h2>
                <EmptyState
                    v-if="!upcoming.length"
                    :icon="CalendarDays"
                    title="No trainings are scheduled from today onward"
                />
                <ul class="mt-2 divide-y">
                    <li
                        v-for="training in upcoming"
                        :key="training.id"
                        class="flex items-start gap-4 py-4"
                    >
                        <DateMark
                            class="w-28 shrink-0 text-primary [&_b]:text-3xl [&_span]:text-sm"
                            :start="training.start"
                            :end="training.end"
                        />
                        <Link
                            :href="participantsIndex(training.id)"
                            class="inline-block py-0.5 font-medium hover:underline"
                            >{{ training.name }}</Link
                        >
                    </li>
                </ul>
                <Link
                    v-if="hrd"
                    :href="calendarIndex()"
                    class="mt-auto pt-3 font-medium text-primary hover:underline"
                    >Open the calendar</Link
                >
            </section>

            <section
                v-if="hrd"
                class="rounded-2xl border bg-card p-6 xl:col-span-3"
            >
                <h2 class="text-base font-semibold">Recent activity</h2>
                <EmptyState
                    v-if="!hrd.activity.length"
                    title="Nothing recorded yet"
                />
                <ul class="mt-2 grid gap-x-10 md:grid-cols-2">
                    <li
                        v-for="entry in hrd.activity"
                        :key="entry.id"
                        class="border-b py-2.5"
                    >
                        <p class="wrap-anywhere">
                            <b class="font-medium">{{ entry.action }}</b
                            >{{ ' ' }}
                            <span class="text-muted-foreground">{{
                                entry.subject
                            }}</span>
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ entry.actor ?? 'Unknown' }}, {{ entry.at }}
                        </p>
                    </li>
                </ul>
                <Button variant="outline" class="mt-4" as-child>
                    <Link :href="activityLog()">Open the activity log</Link>
                </Button>
            </section>
        </div>

        <section
            ref="programmesCard"
            class="scroll-mt-4 space-y-4 rounded-2xl border bg-card p-6"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">
                    Trainings and registered participants
                </h2>
                <div class="relative w-full sm:w-72">
                    <Search
                        class="absolute top-3 left-3 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        class="pl-9"
                        placeholder="Search trainings"
                        aria-label="Search trainings"
                    />
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="item in tabs"
                    :key="item.name"
                    size="sm"
                    :variant="tab === item.name ? 'default' : 'outline'"
                    :aria-pressed="tab === item.name"
                    @click="tab = item.name"
                >
                    {{ item.name }}
                    <span class="tabular-nums opacity-75">{{
                        item.count
                    }}</span>
                </Button>
            </div>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name of Training</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Registered</TableHead>
                        <TableHead class="w-40">Paid</TableHead>
                        <TableHead class="text-right">Pending</TableHead>
                        <TableHead class="text-right"
                            >Promissory Note</TableHead
                        >
                        <TableHead class="text-right">To review</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="visible.length === 0" :colspan="7"
                        ><EmptyState
                            :kind="programmes.length ? 'search' : 'nothing'"
                            :title="
                                programmes.length
                                    ? 'No training matches'
                                    : 'No registrations yet for this office'
                            "
                            ><Button
                                v-if="programmes.length"
                                variant="outline"
                                @click="
                                    search = '';
                                    tab = ALL;
                                "
                                >Clear filters</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow
                        v-for="programme in visible"
                        :key="programme.name + programme.dates"
                    >
                        <TableCell class="whitespace-normal">
                            <Link
                                v-if="programme.id"
                                :href="rosterOf(programme)"
                                class="inline-block py-0.5 font-medium hover:underline"
                            >
                                {{ programme.name }}
                            </Link>
                            <Link
                                v-else-if="hrd"
                                :href="
                                    manageParticipants({
                                        query: { q: programme.name },
                                    })
                                "
                                class="inline-block py-0.5 font-medium hover:underline"
                            >
                                {{ programme.name }}
                            </Link>
                            <span v-else class="font-medium">{{
                                programme.name
                            }}</span>
                            <p class="text-sm text-muted-foreground">
                                {{ programme.dates
                                }}<template v-if="programme.id === null">
                                    , no longer in Manage Trainings</template
                                >
                            </p>
                        </TableCell>
                        <TableCell>
                            <Badge
                                v-if="programme.status"
                                :variant="statusVariant(programme.status)"
                            >
                                {{ programme.status }}
                            </Badge>
                            <p
                                v-if="
                                    programme.ended &&
                                    programme.status !== 'Completed'
                                "
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Ended
                            </p>
                            <p
                                v-if="programme.published"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Published
                            </p>
                        </TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            n(programme.registered)
                        }}</TableCell>
                        <TableCell>
                            <p v-if="programme.free">Free</p>
                            <div
                                v-else
                                class="flex items-center gap-2 tabular-nums"
                            >
                                <div
                                    class="h-2 flex-1 overflow-hidden rounded bg-accent"
                                    aria-hidden="true"
                                >
                                    <div
                                        class="h-full bg-ok"
                                        :style="{
                                            width: share(
                                                programme.paid,
                                                programme.registered,
                                            ),
                                        }"
                                    ></div>
                                </div>
                                {{ n(programme.paid) }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            n(programme.pending)
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            n(programme.promissory)
                        }}</TableCell>
                        <TableCell class="text-right tabular-nums">
                            <strong v-if="programme.toReview">{{
                                n(programme.toReview)
                            }}</strong>
                            <span v-else class="text-muted-foreground">0</span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <Button
                v-if="matching.length > PAGE"
                variant="ghost"
                size="sm"
                class="self-center"
                @click="showAll = !showAll"
            >
                {{ showAll ? 'Show fewer' : 'Show all ' + matching.length }}
            </Button>
        </section>

        <ChooseTraining
            v-if="hrd"
            v-model:open="askParticipant"
            title="Add a participant"
            :choices="choices"
            :href="(id) => participantCreate(id).url"
        />
        <ChooseTraining
            v-if="hrd"
            v-model:open="askCertificates"
            title="Issue certificates"
            :choices="certificateChoices"
            :href="(id) => certificatesIndex(id).url"
        />
        <Dialog v-model:open="askAttendance">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Record attendance</DialogTitle>
                    <DialogDescription
                        >Is the training online or face to
                        face?</DialogDescription
                    >
                </DialogHeader>
                <div
                    role="group"
                    aria-label="How the training is held"
                    class="grid grid-cols-2 gap-3"
                >
                    <Button
                        :variant="
                            attendanceMode === 'online' ? 'default' : 'outline'
                        "
                        :aria-pressed="attendanceMode === 'online'"
                        @click="attendanceMode = 'online'"
                        >Online</Button
                    >
                    <Button
                        :variant="
                            attendanceMode === 'inPerson'
                                ? 'default'
                                : 'outline'
                        "
                        :aria-pressed="attendanceMode === 'inPerson'"
                        @click="attendanceMode = 'inPerson'"
                        >Face to Face</Button
                    >
                </div>
                <template v-if="attendanceMode === 'online'">
                    <p>
                        {{
                            hrd
                                ? 'Show the check-in QR in the session. Participants scan it to check themselves in.'
                                : 'Participants check themselves in from the QR shown in the session. To mark somebody by hand, open the attendance list.'
                        }}
                    </p>
                    <p v-if="!onlineToday.length" class="text-muted-foreground">
                        No online training is held today.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="training in onlineToday"
                            :key="training.id"
                            class="flex items-center justify-between gap-3 py-2"
                        >
                            <span class="font-medium">{{ training.name }}</span>
                            <Button size="sm" class="shrink-0" as-child>
                                <Link
                                    :href="
                                        hrd
                                            ? checkInCode(training.id)
                                            : participantsIndex(training.id, {
                                                  query: { tab: 'attendance' },
                                              })
                                    "
                                    >{{
                                        hrd ? 'Show QR' : 'Open attendance'
                                    }}</Link
                                >
                            </Button>
                        </li>
                    </ul>
                </template>
                <template v-else-if="attendanceMode === 'inPerson'">
                    <ol class="list-decimal space-y-2 pl-5">
                        <li>Log in to this site on your phone.</li>
                        <li>Open the phone's camera.</li>
                        <li>
                            Point it at the participant's QR code. They will find
                            it under My Account.
                        </li>
                        <li>Open the link, then mark the day they attended.</li>
                    </ol>
                    <p>
                        Many people, or a venue without internet? Open the
                        training's Participants page and press
                        <b>Set up scanner</b>.
                    </p>
                </template>
            </DialogContent>
        </Dialog>
    </div>
</template>
