<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    CircleCheck,
    Clock,
    DatabaseBackup,
    FileClock,
    FileText,
    Plus,
    ReceiptText,
    RefreshCw,
    Search,
    ShieldAlert,
    Users,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import StatCard from '@/components/StatCard.vue';
import TrendChart from '@/components/TrendChart.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { dashboard } from '@/routes';
import { index as backupsIndex } from '@/routes/backups';
import { index as collectionsIndex } from '@/routes/collections';
import {
    create as documentCreate,
    index as documentsIndex,
} from '@/routes/documents';
import { index as calendarIndex } from '@/routes/hrd-calendar';
import {
    index as participantsIndex,
    manage as manageParticipants,
} from '@/routes/participants';
import {
    create as programmeCreate,
    index as programmesIndex,
} from '@/routes/programmes';
import { edit as maintenanceEdit } from '@/routes/site-maintenance';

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
    trend: { label: string; count: number }[];
    programmes: Programme[];
    upcoming: { id: number; name: string; dateRange: string }[];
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

// ------------------------------------------------------------ needs attention

interface Task {
    icon: LucideIcon;
    count?: number;
    text: string;
    href?: string;
}

/** Only what somebody can act on; an entry disappears once it is dealt with. */
const tasks = computed<Task[]>(() => {
    const list: (Task & { show: boolean })[] = [
        {
            show: props.totals.toReview > 0,
            icon: ReceiptText,
            count: props.totals.toReview,
            text: 'participants uploaded proof of payment but are still Pending',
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
                href: documentsIndex().url,
            },
            {
                show: h.statusUpdates['Accepting Payments'] > 0,
                icon: Clock,
                count: h.statusUpdates['Accepting Payments'],
                text: 'trainings are closed for registration and should be Accepting Payments',
                href: programmesIndex().url,
            },
            {
                show: h.statusUpdates['Completed'] > 0,
                icon: CircleCheck,
                count: h.statusUpdates['Completed'],
                text: 'trainings have ended with all payments settled and can be marked Completed',
                href: programmesIndex().url,
            },
            {
                show: h.backupStale,
                icon: DatabaseBackup,
                text: h.lastBackup
                    ? `The last database backup was on ${h.lastBackup}`
                    : 'There is no database backup',
                href: backupsIndex().url,
            },
            {
                show: h.failedSignIns > 0,
                icon: ShieldAlert,
                count: h.failedSignIns,
                text: 'failed sign-ins in the last 24 hours',
            },
        );
    }

    return list.filter((task) => task.show);
});

// ------------------------------------------------------------- payment status

const statuses = computed(() => [
    { label: 'Paid', count: props.totals.paid, fill: 'bg-chart-2' },
    {
        label: 'Promissory Note',
        count: props.totals.promissory,
        fill: 'bg-chart-3',
    },
    { label: 'Pending', count: props.totals.pending, fill: 'bg-chart-4' },
    {
        label: 'Cancelled or Not Qualified',
        count: props.totals.closed,
        fill: 'bg-chart-5',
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

const refreshing = ref(false);
const refresh = () =>
    router.reload({
        onStart: () => (refreshing.value = true),
        onFinish: () => (refreshing.value = false),
    });

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <!-- Command bar -->
        <section
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-linear-to-r from-[#0b1c45] to-[#142c66] px-5 py-5 text-white"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    Command Center
                </h1>
                <p class="text-sm text-white/80">
                    {{ scope }} · as of {{ asOf }}
                </p>
                <div
                    v-if="hrd"
                    class="mt-3 flex flex-wrap gap-2 text-xs font-medium"
                >
                    <Link
                        :href="maintenanceEdit()"
                        class="flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 hover:bg-white/20"
                    >
                        <span
                            class="size-2 rounded-full"
                            :class="
                                hrd.siteClosed ? 'bg-red-400' : 'bg-emerald-400'
                            "
                        ></span>
                        Public site {{ hrd.siteClosed ? 'closed' : 'open' }}
                    </Link>
                    <Link
                        :href="programmesIndex()"
                        class="flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 hover:bg-white/20"
                    >
                        <span
                            class="size-2 rounded-full"
                            :class="
                                hrd.published
                                    ? 'bg-emerald-400'
                                    : 'bg-amber-300'
                            "
                        ></span>
                        {{
                            hrd.published
                                ? n(hrd.published) +
                                  ' published for registration'
                                : 'No training published'
                        }}
                    </Link>
                    <Link
                        :href="backupsIndex()"
                        class="flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 hover:bg-white/20"
                    >
                        <span
                            class="size-2 rounded-full"
                            :class="
                                hrd.backupStale
                                    ? 'bg-red-400'
                                    : 'bg-emerald-400'
                            "
                        ></span>
                        {{
                            hrd.lastBackup
                                ? 'Last backup ' + hrd.lastBackup
                                : 'No backup'
                        }}
                    </Link>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <template v-if="hrd">
                    <Button size="sm" variant="secondary" as-child>
                        <Link :href="programmeCreate()"
                            ><Plus class="size-4" />Add Training</Link
                        >
                    </Button>
                    <Button size="sm" variant="secondary" as-child>
                        <Link :href="documentCreate()"
                            ><FileText class="size-4" />New Document</Link
                        >
                    </Button>
                </template>
                <Button
                    size="sm"
                    variant="secondary"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': refreshing }"
                    />
                    Refresh
                </Button>
            </div>
        </section>

        <!-- Headline figures -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Total Pax"
                :value="n(totals.registered)"
                :note="n(programmes.length) + ' trainings'"
                :icon="Users"
            />
            <StatCard
                label="Paid"
                :value="n(totals.paid)"
                :note="peso(totals.paidAmount) + ' at full fee'"
                :icon="CircleCheck"
                tone="success"
            />
            <StatCard
                label="Pending"
                :value="n(totals.pending)"
                :note="peso(totals.pendingAmount) + ' at full fee'"
                :icon="Clock"
                tone="warning"
            />
            <StatCard
                label="Promissory Note"
                :value="n(totals.promissory)"
                note="Not in either amount"
                :icon="ReceiptText"
            />
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <!-- Needs attention -->
            <Card class="gap-3 xl:col-span-2">
                <CardHeader>
                    <CardTitle>Needs attention</CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="tasks.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing is waiting on you.
                    </p>
                    <ul class="divide-y">
                        <li
                            v-for="task in tasks"
                            :key="task.text"
                            class="flex items-center gap-3 py-3"
                        >
                            <component
                                :is="task.icon"
                                class="size-5 shrink-0 text-destructive"
                                aria-hidden="true"
                            />
                            <p class="min-w-0 flex-1 text-sm">
                                <strong
                                    v-if="task.count"
                                    class="text-base tabular-nums"
                                    >{{ n(task.count) }}</strong
                                >
                                {{ task.text }}
                            </p>
                            <Button
                                v-if="task.href"
                                size="sm"
                                variant="outline"
                                as-child
                            >
                                <Link
                                    :href="task.href"
                                    :aria-label="'Open: ' + task.text"
                                >
                                    Open<ArrowRight class="size-4" />
                                </Link>
                            </Button>
                            <Button
                                v-else-if="task.icon === ReceiptText"
                                size="sm"
                                variant="outline"
                                @click="openReview"
                            >
                                Review<ArrowRight class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <!-- Payment status -->
            <Card class="gap-4">
                <CardHeader>
                    <CardTitle>Payment status</CardTitle>
                    <CardDescription>
                        {{ share(totals.paid, totals.registered) }} of
                        registrations are paid
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
                    <div
                        class="flex h-4 gap-0.5 overflow-hidden rounded"
                        aria-hidden="true"
                    >
                        <div
                            v-for="status in statuses.filter(
                                (s) => s.count > 0,
                            )"
                            :key="status.label"
                            :class="status.fill"
                            :style="{ flexGrow: status.count, flexBasis: 0 }"
                            :title="status.label + ': ' + n(status.count)"
                        ></div>
                    </div>
                    <dl class="flex flex-col gap-2 text-sm">
                        <div
                            v-for="status in statuses"
                            :key="status.label"
                            class="flex items-center gap-2"
                        >
                            <span
                                class="size-3 shrink-0 rounded-sm"
                                :class="status.fill"
                                aria-hidden="true"
                            ></span>
                            <dt class="flex-1">{{ status.label }}</dt>
                            <dd class="tabular-nums">
                                <strong>{{ n(status.count) }}</strong>
                                <span
                                    class="ml-2 inline-block w-12 text-right text-muted-foreground"
                                >
                                    {{ share(status.count, totals.registered) }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                    <Link
                        v-if="hrd"
                        :href="collectionsIndex()"
                        class="text-sm font-medium text-primary hover:underline"
                    >
                        Open Report of Collections
                    </Link>
                </CardContent>
            </Card>

            <!-- Trend -->
            <Card class="gap-4 xl:col-span-2">
                <CardHeader>
                    <CardTitle>Registrations per month</CardTitle>
                    <CardDescription
                        >Last 12 months, counted by the date each person
                        registered</CardDescription
                    >
                </CardHeader>
                <CardContent>
                    <TrendChart
                        :points="trend"
                        caption="Registrations per month"
                    />
                </CardContent>
            </Card>

            <!-- Upcoming -->
            <Card class="gap-3">
                <CardHeader>
                    <CardTitle>Coming up</CardTitle>
                </CardHeader>
                <CardContent class="flex flex-1 flex-col gap-3">
                    <p
                        v-if="upcoming.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No trainings are scheduled from today onward.
                    </p>
                    <ul class="flex flex-col gap-3">
                        <li
                            v-for="training in upcoming"
                            :key="training.id"
                            class="border-l-4 border-chart-1 pl-3"
                        >
                            <Link
                                :href="participantsIndex(training.id)"
                                class="text-sm font-medium hover:underline"
                            >
                                {{ training.name }}
                            </Link>
                            <p class="text-xs text-muted-foreground">
                                {{ training.dateRange }}
                            </p>
                        </li>
                    </ul>
                    <Link
                        v-if="hrd"
                        :href="calendarIndex()"
                        class="mt-auto text-sm font-medium text-primary hover:underline"
                    >
                        Open HRD Calendar of Activities
                    </Link>
                </CardContent>
            </Card>

            <template v-if="hrd">
                <!-- Offices -->
                <Card class="gap-4 xl:col-span-2">
                    <CardHeader>
                        <CardTitle>Breakdown per CSC Field Office</CardTitle>
                        <CardDescription
                            >Pending payments, highest first, with the share
                            already paid</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <table class="w-full text-sm">
                            <thead class="sr-only">
                                <tr>
                                    <th>CSC Field Office</th>
                                    <th>Pending</th>
                                    <th>Paid share</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="office in offices"
                                    :key="office.office"
                                >
                                    <th
                                        scope="row"
                                        class="w-28 py-1.5 pr-3 text-left font-medium"
                                    >
                                        {{ office.office }}
                                    </th>
                                    <td class="py-1.5">
                                        <div class="flex items-center gap-2">
                                            <div
                                                class="h-3 rounded-r bg-chart-4"
                                                :style="{
                                                    width:
                                                        (office.pending /
                                                            mostPending) *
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
                                        {{
                                            share(
                                                office.paid,
                                                office.registered,
                                            )
                                        }}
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
                                    : 'Show all ' +
                                      hrd.offices.length +
                                      ' offices'
                            }}
                        </Button>
                    </CardContent>
                </Card>

                <!-- Activity -->
                <Card class="gap-3">
                    <CardHeader>
                        <CardTitle>Recent activity</CardTitle>
                        <CardDescription
                            >Audited actions in both systems, except
                            sign-ins</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <p
                            v-if="hrd.activity.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            Nothing recorded yet.
                        </p>
                        <ul class="divide-y">
                            <li
                                v-for="entry in hrd.activity"
                                :key="entry.id"
                                class="py-2 text-sm"
                            >
                                <p class="font-medium">
                                    {{ entry.action }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >{{ entry.subject }}</span
                                    >
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ entry.actor ?? 'Unknown' }} ·
                                    {{ entry.at }}
                                </p>
                            </li>
                        </ul>
                    </CardContent>
                </Card>
            </template>
        </div>

        <!-- Trainings -->
        <div ref="programmesCard" class="scroll-mt-4">
            <Card class="gap-4">
                <CardHeader
                    class="flex flex-row flex-wrap items-center justify-between gap-3"
                >
                    <CardTitle>
                        List of Trainings and Registered Participants{{
                            hrd ? '' : ' of ' + scope
                        }}
                    </CardTitle>
                    <div class="relative w-full sm:w-72">
                        <Search
                            class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="search"
                            class="pl-8"
                            placeholder="Search trainings"
                            aria-label="Search trainings"
                        />
                    </div>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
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
                                <TableHead class="text-right"
                                    >Total Pax</TableHead
                                >
                                <TableHead class="w-40">Paid</TableHead>
                                <TableHead class="text-right"
                                    >Pending</TableHead
                                >
                                <TableHead class="text-right"
                                    >Promissory Note</TableHead
                                >
                                <TableHead class="text-right"
                                    >To review</TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableEmpty
                                v-if="visible.length === 0"
                                :colspan="7"
                            >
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
                                    <p class="text-xs text-muted-foreground">
                                        {{ programme.dates
                                        }}<template
                                            v-if="programme.id === null"
                                        >
                                            · no longer in Manage
                                            Trainings</template
                                        >
                                    </p>
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        v-if="programme.status"
                                        :variant="
                                            statusVariant(programme.status)
                                        "
                                    >
                                        {{ programme.status }}
                                    </Badge>
                                    <p
                                        v-if="
                                            programme.ended &&
                                            programme.status !== 'Completed'
                                        "
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Ended
                                    </p>
                                    <p
                                        v-if="programme.published"
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Published
                                    </p>
                                </TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    n(programme.registered)
                                }}</TableCell>
                                <TableCell>
                                    <div
                                        class="flex items-center gap-2 tabular-nums"
                                    >
                                        <div
                                            class="h-2 flex-1 overflow-hidden rounded bg-accent"
                                            aria-hidden="true"
                                        >
                                            <div
                                                class="h-full bg-chart-2"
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
                                    <span v-else class="text-muted-foreground"
                                        >0</span
                                    >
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
                        {{
                            showAll
                                ? 'Show fewer'
                                : 'Show all ' + matching.length
                        }}
                    </Button>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
