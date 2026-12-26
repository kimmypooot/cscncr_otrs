<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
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
    upcoming: { id: number; name: string; dateRange: string }[];
    choices: { id: number; label: string }[];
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

const icon = 'size-5 shrink-0 text-primary';
const shortcut =
    'flex h-full w-full items-center gap-3 rounded-xl border bg-card p-4 text-left font-medium hover:border-primary hover:text-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none';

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
        : (props.hrd?.offices.slice(0, 8) ?? []),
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
        tab.value === REVIEW ? { query: { status: 'Pending' } } : undefined,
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
                <Button :disabled="sending" @click="sendReminders"
                    >Send reminders</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <div class="grow space-y-8 p-4 sm:p-6">
        <PageHeader :title="greeting" :text="`${scope}, as of ${asOf}`">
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
                <li>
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
            <p
                v-if="tasks.length === 0"
                class="flex items-center gap-3 rounded-2xl border bg-card p-6"
            >
                <CircleCheck class="size-5 text-ok" aria-hidden="true" />Nothing
                is waiting for you.
            </p>
            <ul v-else class="divide-y rounded-2xl border bg-card px-6">
                <li
                    v-for="task in tasks"
                    :key="task.text"
                    class="flex flex-wrap items-center gap-x-4 gap-y-2 py-4"
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-xl bg-sun text-deep"
                        ><component
                            :is="task.icon"
                            class="size-5"
                            aria-hidden="true"
                    /></span>
                    <p class="min-w-48 flex-1">
                        <b v-if="task.count" class="tabular-nums">{{
                            n(task.count)
                        }}</b>
                        {{ task.text }}
                    </p>
                    <Button v-if="task.href" variant="outline" as-child>
                        <Link :href="task.href"
                            >{{ task.action }}<ChevronRight aria-hidden="true"
                        /></Link>
                    </Button>
                    <Button
                        v-else-if="task.run"
                        variant="outline"
                        @click="task.run"
                        >{{ task.action }}<ChevronRight aria-hidden="true"
                    /></Button>
                </li>
            </ul>
        </section>

        <div class="grid gap-6 xl:grid-cols-3">
            <section
                class="relative isolate flex flex-col overflow-hidden rounded-2xl bg-seal p-6 text-white sm:p-7 xl:col-span-2"
            >
                <SunRays
                    class="absolute -top-32 -right-28 -z-10 w-[420px] text-white/7"
                />
                <h2 class="font-semibold">Paid, at full fee</h2>
                <p class="wide mt-2 text-3xl font-bold">
                    {{ peso(totals.paidAmount) }}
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
                <dl class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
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
                            {{ n(status.count) }}
                            <span class="font-normal text-white/80">{{
                                share(status.count, totals.registered)
                            }}</span>
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="flex flex-col rounded-2xl border bg-card p-6">
                <h2 class="text-base font-semibold">Coming up</h2>
                <p v-if="!upcoming.length" class="mt-3 text-muted-foreground">
                    No trainings are scheduled from today onward.
                </p>
                <ul class="mt-2 divide-y">
                    <li
                        v-for="training in upcoming"
                        :key="training.id"
                        class="py-3"
                    >
                        <Link
                            :href="participantsIndex(training.id)"
                            class="font-medium hover:underline"
                            >{{ training.name }}</Link
                        >
                        <p class="text-muted-foreground">
                            {{ training.dateRange }}
                        </p>
                    </li>
                </ul>
                <Link
                    v-if="hrd"
                    :href="calendarIndex()"
                    class="mt-auto pt-3 font-medium text-primary hover:underline"
                    >Open the calendar</Link
                >
            </section>

            <section class="rounded-2xl border bg-card p-6 xl:col-span-2">
                <h2 class="text-base font-semibold">
                    Registrations each month
                </h2>
                <p class="text-muted-foreground">
                    Last 12 months, by the date each person registered
                </p>
                <TrendChart
                    class="mt-4"
                    :points="trend"
                    caption="Registrations per month"
                />
            </section>

            <section v-if="hrd" class="rounded-2xl border bg-card p-6">
                <h2 class="text-base font-semibold">Recent activity</h2>
                <p
                    v-if="!hrd.activity.length"
                    class="mt-3 text-muted-foreground"
                >
                    Nothing recorded yet.
                </p>
                <ul class="mt-2 divide-y">
                    <li
                        v-for="entry in hrd.activity"
                        :key="entry.id"
                        class="py-2"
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
                <Button variant="outline" class="mt-3 w-full" as-child>
                    <Link :href="activityLog()">Open the activity log</Link>
                </Button>
            </section>

            <section
                v-if="hrd"
                class="rounded-2xl border bg-card p-6 xl:col-span-3"
            >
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
                                class="w-28 py-1.5 pr-3 text-left font-medium"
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
                                                    80 +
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
                                class="w-32 py-1.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ share(office.paid, office.registered) }}
                                paid
                            </td>
                        </tr>
                    </tbody>
                </table>
                <Button
                    v-if="hrd.offices.length > 8"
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
                    <TableEmpty v-if="visible.length === 0" :colspan="7">
                        {{
                            programmes.length
                                ? 'No training matches.'
                                : 'No registrations yet for this office.'
                        }}
                    </TableEmpty>
                    <TableRow
                        v-for="programme in visible"
                        :key="programme.name + programme.dates"
                    >
                        <TableCell class="whitespace-normal">
                            <Link
                                v-if="programme.id"
                                :href="rosterOf(programme)"
                                class="font-medium hover:underline"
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
                                class="font-medium hover:underline"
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
                            <div class="flex items-center gap-2 tabular-nums">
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
                        >There is nothing to open here first. Attendance starts
                        from the participant's QR code.</DialogDescription
                    >
                </DialogHeader>
                <ol class="list-decimal space-y-2 pl-5">
                    <li>Log in to this site on your phone.</li>
                    <li>Open the phone's camera.</li>
                    <li>
                        Point it at the participant's QR code. They will find it
                        under My Account.
                    </li>
                    <li>Open the link, then mark the day they attended.</li>
                </ol>
            </DialogContent>
        </Dialog>
    </div>
</template>
