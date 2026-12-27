<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { statusVariant } from '@/lib/status';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    EyeOff,
    Globe,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import { index as trainingNamesIndex } from '@/routes/training-names';
import {
    applyStatus,
    create as programmeCreate,
    destroy as programmeDestroy,
    edit as programmeEdit,
    publish as programmePublish,
    unpublish as programmeUnpublish,
} from '@/routes/programmes';
import { index as participantsIndex } from '@/routes/participants';
import { formatCount } from '@/lib/utils';

interface ProgrammeRow {
    id: number;
    name: string;
    location: string | null;
    mode: string | null;
    level: string | null;
    pillar: string;
    cycle: string | null;
    fee_label: string;
    slots: number | null;
    date_range: string;
    start_date: string | null;
    deadline: string | null;
    deadline_label: string | null;
    days_until_deadline: number | null;
    registration_closed: boolean;
    late_registration: boolean;
    special_event: boolean;
    /** `status = 'Active'` — the public publish gate, not the cycle label. */
    is_published: boolean;
    status: string | null;
    publishing_blockers: string[];
    can_publish: boolean;
    registrations: number;
    paid: number;
    can_rename: boolean;
    can_delete: boolean;
}

interface StatusSuggestion {
    id: number;
    name: string;
    dateRange: string;
    current: string;
    suggested: string;
    outstanding: number;
}

const props = defineProps<{
    programmes: ProgrammeRow[];
    statusSuggestions: StatusSuggestion[];
    filters: { levels: string[]; modes: string[]; cycles: string[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const activeTab = ref('ALL');
const search = ref('');

// The list opens on this year's trainings; other years are one choice away.
const currentYear = new Date()
    .toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' })
    .slice(0, 4);
const yearFilter = ref(currentYear);

const levelFilter = ref('ALL');
const modeFilter = ref('ALL');
const cycleFilter = ref('ALL');

/** Every year too: this year may have no training yet. */
function clearFilters() {
    search.value = '';
    for (const filter of [
        activeTab,
        yearFilter,
        levelFilter,
        modeFilter,
        cycleFilter,
    ])
        filter.value = 'ALL';
}

const publishedCount = computed(
    () => props.programmes.filter((p) => p.is_published).length,
);

const yearOf = (p: ProgrammeRow) => p.start_date?.slice(0, 4) ?? 'No date';

// Newest first, undated last. This year is always offered, even before it has a training.
const years = computed(() =>
    [...new Set([currentYear, ...props.programmes.map(yearOf)])].sort(
        (a, b) => (Number(b) || 0) - (Number(a) || 0),
    ),
);

const inYear = computed(() =>
    props.programmes.filter(
        (p) => yearFilter.value === 'ALL' || yearOf(p) === yearFilter.value,
    ),
);

const tabCounts = computed(() => {
    const published = inYear.value.filter((p) => p.is_published).length;

    return {
        ALL: inYear.value.length,
        PUBLISHED: published,
        UNPUBLISHED: inYear.value.length - published,
    };
});

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return inYear.value.filter((p) => {
        if (activeTab.value === 'PUBLISHED' && !p.is_published) return false;
        if (activeTab.value === 'UNPUBLISHED' && p.is_published) return false;
        if (levelFilter.value !== 'ALL' && p.level !== levelFilter.value)
            return false;
        if (modeFilter.value !== 'ALL' && p.mode !== modeFilter.value)
            return false;
        if (cycleFilter.value !== 'ALL' && p.cycle !== cycleFilter.value)
            return false;

        if (!term) return true;

        return [p.name, p.location, p.level]
            .filter(Boolean)
            .some((field) => String(field).toLowerCase().includes(term));
    });
});

const byYear = computed(() =>
    years.value
        .map((year) => ({
            year,
            rows: filtered.value.filter((p) => yearOf(p) === year),
        }))
        .filter((group) => group.rows.length > 0),
);

// ------------------------------------------------------------- publish gate

const publishing = ref<ProgrammeRow | null>(null);
const unpublishing = ref<ProgrammeRow | null>(null);
const deleting = ref<ProgrammeRow | null>(null);

function confirmPublish() {
    const programme = publishing.value;
    if (programme === null) return;

    useForm({}).post(programmePublish(programme.id).url, {
        preserveScroll: true,
        onFinish: () => (publishing.value = null),
    });
}

function confirmUnpublish() {
    const programme = unpublishing.value;
    if (programme === null) return;

    useForm({}).delete(programmeUnpublish(programme.id).url, {
        preserveScroll: true,
        onFinish: () => (unpublishing.value = null),
    });
}

function confirmDelete() {
    const programme = deleting.value;
    if (programme === null) return;

    useForm({}).delete(programmeDestroy(programme.id).url, {
        preserveScroll: true,
        onFinish: () => (deleting.value = null),
    });
}

// -------------------------------------------------------- suggested statuses

const suggestionGroups = computed(() =>
    [
        {
            status: 'Accepting Payments',
            reason: 'closed for registration but still marked Ongoing Registration',
            effect: 'Participants can still upload their proof of payment.',
        },
        {
            status: 'Completed',
            reason: 'ended, with no Pending or Promissory Note participants left',
            effect: 'These trainings will no longer be listed on the proof of payment page.',
        },
    ]
        .map((group) => ({
            ...group,
            trainings: props.statusSuggestions.filter(
                (s) => s.suggested === group.status,
            ),
        }))
        .filter((group) => group.trainings.length > 0),
);

const applying = ref<string | null>(null);
const applyingGroup = computed(() =>
    suggestionGroups.value.find((g) => g.status === applying.value),
);

function confirmApply() {
    const group = applyingGroup.value;
    if (group === undefined) return;

    router.post(
        applyStatus().url,
        { status: group.status, ids: group.trainings.map((t) => t.id) },
        { preserveScroll: true, onFinish: () => (applying.value = null) },
    );
}

/** Why the Delete button is off, in the order the server checks them. */
function deleteBlockedReason(p: ProgrammeRow): string {
    if (p.is_published) {
        return 'Hide it from the public first.';
    }

    return `${p.registrations.toLocaleString()} registration(s) are linked to this training by name.`;
}
</script>

<template>
    <Head title="Manage Trainings" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Manage Trainings"
            text="Add a training, show it to the public, then open it to work on its participants and certificates."
        >
            <div class="flex gap-2">
                <Button as-child variant="outline">
                    <Link :href="trainingNamesIndex()">Training names</Link>
                </Button>
                <Button as-child>
                    <Link :href="programmeCreate()">
                        <Plus class="size-4" />
                        Add training
                    </Link>
                </Button>
            </div>
        </PageHeader>

        <!--
            The state of the live site today: 90 trainings, none published. Worth
            stating outright rather than leaving someone to infer it from an empty
            Published tab.
        -->
        <Alert v-if="publishedCount === 0 && programmes.length > 0">
            <TriangleAlert class="size-4" />
            <AlertTitle>No training is shown to the public</AlertTitle>
            <AlertDescription>
                All {{ programmes.length }} trainings are hidden, so nobody can
                register. Select Show on the ones that are ready.
            </AlertDescription>
        </Alert>

        <Alert v-for="group in suggestionGroups" :key="group.status">
            <TriangleAlert class="size-4" />
            <AlertTitle
                >{{ group.trainings.length }} training(s) should be
                {{ group.status }}</AlertTitle
            >
            <AlertDescription>
                <p>They are {{ group.reason }}.</p>
                <Button size="sm" class="mt-2" @click="applying = group.status"
                    >Review and update</Button
                >
            </AlertDescription>
        </Alert>

        <Tabs
            :model-value="activeTab"
            @update:model-value="(v) => (activeTab = String(v))"
        >
            <TabsList>
                <TabsTrigger value="ALL">All ({{ tabCounts.ALL }})</TabsTrigger>
                <TabsTrigger value="PUBLISHED">
                    Shown to public ({{ tabCounts.PUBLISHED }})
                </TabsTrigger>
                <TabsTrigger value="UNPUBLISHED">
                    Hidden ({{ tabCounts.UNPUBLISHED }})
                </TabsTrigger>
            </TabsList>
        </Tabs>

        <ListCard
            v-model:search="search"
            placeholder="Name, place, or curriculum area"
            label="Search trainings"
        >
            <template #tools>
                <Select v-model="yearFilter">
                    <SelectTrigger class="w-36" aria-label="Year"
                        ><SelectValue placeholder="Year"
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="ALL">All years</SelectItem>
                        <SelectItem
                            v-for="year in years"
                            :key="year"
                            :value="year"
                            >{{ year }}</SelectItem
                        >
                    </SelectContent>
                </Select>

                <Select v-model="levelFilter">
                    <SelectTrigger class="w-56" aria-label="Curriculum area"
                        ><SelectValue placeholder="Curriculum Area"
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="ALL"
                            >All Curriculum Areas</SelectItem
                        >
                        <SelectItem
                            v-for="level in filters.levels"
                            :key="level"
                            :value="level"
                        >
                            {{ level }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="modeFilter">
                    <SelectTrigger class="w-40" aria-label="Mode"
                        ><SelectValue placeholder="Mode"
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="ALL">All modes</SelectItem>
                        <SelectItem
                            v-for="mode in filters.modes"
                            :key="mode"
                            :value="mode"
                        >
                            {{ mode }}
                        </SelectItem>
                    </SelectContent>
                </Select>

                <Select v-model="cycleFilter">
                    <SelectTrigger class="w-56" aria-label="Training status"
                        ><SelectValue placeholder="Training status"
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="ALL"
                            >All training statuses</SelectItem
                        >
                        <SelectItem
                            v-for="cycle in filters.cycles"
                            :key="cycle"
                            :value="cycle"
                        >
                            {{ cycle }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </template>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Training</TableHead>
                        <TableHead class="max-lg:hidden">Status</TableHead>
                        <TableHead class="text-right max-lg:hidden"
                            >Registered</TableHead
                        >
                        <TableHead>Public</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="filtered.length === 0" :colspan="5"
                        ><EmptyState
                            :kind="programmes.length ? 'search' : 'nothing'"
                            :title="
                                programmes.length
                                    ? 'No training matches this filter'
                                    : 'No trainings yet'
                            "
                            :text="
                                programmes.length
                                    ? undefined
                                    : 'Add the first one, then show it to the public.'
                            "
                            ><Button
                                v-if="programmes.length"
                                variant="outline"
                                @click="clearFilters"
                                >Clear filters</Button
                            ><Button v-else as-child
                                ><Link :href="programmeCreate()"
                                    ><Plus aria-hidden="true" />Add
                                    training</Link
                                ></Button
                            ></EmptyState
                        ></TableEmpty
                    >

                    <template v-for="group in byYear" :key="group.year">
                        <TableRow class="bg-muted hover:bg-muted">
                            <TableHead
                                scope="colgroup"
                                :colspan="5"
                                class="text-base font-semibold tracking-normal text-foreground normal-case"
                            >
                                {{ group.year }}
                                <span
                                    class="ml-1 text-xs font-normal text-muted-foreground"
                                >
                                    {{ group.rows.length }} training(s)
                                </span>
                            </TableHead>
                        </TableRow>
                        <TableRow v-for="row in group.rows" :key="row.id">
                            <TableCell>
                                <Link
                                    :href="participantsIndex(row.id)"
                                    class="inline-block py-0.5 font-semibold text-primary underline-offset-4 hover:underline"
                                >
                                    {{ row.name }}
                                </Link>
                                <p class="text-sm text-muted-foreground">
                                    {{ row.date_range }}.
                                    {{
                                        [row.mode, row.fee_label]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        [row.location, row.level, row.pillar]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                </p>
                                <p
                                    v-if="row.deadline_label"
                                    class="text-sm"
                                    :class="
                                        row.registration_closed
                                            ? 'text-muted-foreground'
                                            : 'text-foreground'
                                    "
                                >
                                    <template v-if="row.registration_closed">
                                        Registration closed
                                        {{ row.deadline_label }}
                                    </template>
                                    <template v-else-if="row.late_registration">
                                        Deadline was
                                        {{ row.deadline_label }}, still
                                        accepting registrations
                                    </template>
                                    <template v-else>
                                        Registration closes
                                        {{ row.deadline_label }}
                                    </template>
                                </p>
                            </TableCell>

                            <TableCell class="max-lg:hidden">
                                <Badge
                                    :variant="statusVariant(row.cycle)"
                                    class="whitespace-normal"
                                    >{{ row.cycle || '—' }}</Badge
                                >
                            </TableCell>

                            <TableCell
                                class="text-right tabular-nums max-lg:hidden"
                            >
                                <b>{{ row.registrations.toLocaleString() }}</b>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        row.fee_label === 'Free'
                                            ? 'Free'
                                            : row.paid.toLocaleString() +
                                              ' paid'
                                    }}
                                </p>
                                <p
                                    v-if="row.slots !== null"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ formatCount(row.slots) }}
                                    {{ row.slots === 1 ? 'slot' : 'slots' }}
                                    left
                                </p>
                            </TableCell>

                            <TableCell>
                                <span
                                    class="inline-flex items-center gap-1.5"
                                    :class="
                                        row.is_published
                                            ? 'font-medium text-ok'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <component
                                        :is="row.is_published ? Globe : EyeOff"
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{ row.is_published ? 'Shown' : 'Hidden' }}
                                </span>
                            </TableCell>

                            <TableCell class="text-right">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <Button
                                        v-if="row.is_published"
                                        variant="outline"
                                        size="sm"
                                        :aria-label="'Hide ' + row.name"
                                        @click="unpublishing = row"
                                        >Hide</Button
                                    >
                                    <Button
                                        v-else
                                        variant="outline"
                                        size="sm"
                                        :aria-label="
                                            'Show ' +
                                            row.name +
                                            ' to the public'
                                        "
                                        @click="publishing = row"
                                        >Show</Button
                                    >
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="programmeEdit(row.id)"
                                            :aria-label="'Edit ' + row.name"
                                            ><Pencil
                                                aria-hidden="true"
                                            />Edit</Link
                                        >
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        :aria-label="'Delete ' + row.name"
                                        @click="deleting = row"
                                        ><Trash2
                                            aria-hidden="true"
                                        />Delete</Button
                                    >
                                </div>
                            </TableCell>
                        </TableRow>
                    </template>
                </TableBody>
            </Table>
            <template #footer
                >Showing {{ filtered.length }} of
                {{ programmes.length }} trainings</template
            >
        </ListCard>

        <AlertDialog
            :open="applyingGroup !== undefined"
            @update:open="(v) => !v && (applying = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Set {{ applyingGroup?.trainings.length }} training(s) to
                        {{ applyingGroup?.status }}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {{ applyingGroup?.effect }} You can change any of them
                        back by editing the training.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <ul
                    class="max-h-72 divide-y overflow-y-auto rounded-md border text-sm"
                    tabindex="0"
                    aria-label="Trainings to update"
                >
                    <li
                        v-for="training in applyingGroup?.trainings"
                        :key="training.id"
                        class="px-3 py-2"
                    >
                        <p class="font-medium">{{ training.name }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ training.dateRange }},
                            {{ training.outstanding.toLocaleString() }} Pending
                            or Promissory Note
                        </p>
                    </li>
                </ul>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmApply"
                        >Update Status</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog
            :open="publishing !== null"
            @update:open="(v) => !v && (publishing = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{
                        publishing?.can_publish
                            ? 'Show ' + publishing.name + ' to the public?'
                            : publishing?.name + ' cannot be shown yet'
                    }}</AlertDialogTitle>
                    <AlertDialogDescription
                        v-if="publishing && !publishing.can_publish"
                        as="div"
                    >
                        <ul class="list-disc space-y-1 pl-5">
                            <li
                                v-for="reason in publishing.publishing_blockers"
                                :key="reason"
                            >
                                {{ reason }}
                            </li>
                        </ul>
                    </AlertDialogDescription>
                    <AlertDialogDescription v-else>
                        This puts the training on the public website at
                        cscncrotrs.com immediately, where anyone can see it and
                        register. Registration will accept up to
                        {{ formatCount(publishing?.slots ?? 0) }} participants
                        and
                        <template v-if="publishing?.late_registration">
                            stay open until the training starts, because
                            registration after the deadline is allowed.
                        </template>
                        <template v-else
                            >close on
                            {{ publishing?.deadline_label }}.</template
                        >
                        You can hide it again at any time.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{{
                        publishing?.can_publish ? 'Cancel' : 'Close'
                    }}</AlertDialogCancel>
                    <AlertDialogAction
                        v-if="publishing?.can_publish"
                        @click="confirmPublish"
                        >Show to public</AlertDialogAction
                    >
                    <AlertDialogAction v-else-if="publishing" as-child
                        ><Link :href="programmeEdit(publishing.id)"
                            >Edit training</Link
                        ></AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog
            :open="unpublishing !== null"
            @update:open="(v) => !v && (unpublishing = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle
                        >Hide {{ unpublishing?.name }}?</AlertDialogTitle
                    >
                    <AlertDialogDescription>
                        It disappears from the public website and no one else
                        can register.
                        <template
                            v-if="
                                unpublishing && unpublishing.registrations > 0
                            "
                        >
                            The
                            {{ unpublishing.registrations.toLocaleString() }}
                            registration(s) already taken are kept and stay
                            visible to staff.
                        </template>
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmUnpublish"
                        >Hide</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog
            :open="deleting !== null"
            @update:open="(v) => !v && (deleting = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{
                        deleting?.can_delete
                            ? 'Delete ' + deleting.name + '?'
                            : deleting?.name + ' cannot be deleted'
                    }}</AlertDialogTitle>
                    <AlertDialogDescription
                        v-if="deleting && !deleting.can_delete"
                        >{{
                            deleteBlockedReason(deleting)
                        }}</AlertDialogDescription
                    >
                    <AlertDialogDescription v-else>
                        This cannot be undone. No one has registered for it, so
                        no registration is affected. Any unused exclusive
                        registration links for it are cancelled.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{{
                        deleting?.can_delete ? 'Cancel' : 'Close'
                    }}</AlertDialogCancel>
                    <AlertDialogAction
                        v-if="deleting?.can_delete"
                        @click="confirmDelete"
                        >Delete</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
