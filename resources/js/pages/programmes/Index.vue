<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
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
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
    Search,
    Trash2,
    TriangleAlert,
    Users,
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
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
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

/** Completed reads as settled; Cancelled as a problem; the rest as in-flight. */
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
        return 'Withdraw it from the public catalogue first.';
    }

    return `${p.registrations.toLocaleString()} registration(s) are linked to this training by name.`;
}
</script>

<template>
    <Head title="Manage Trainings" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Manage Trainings
                </h1>
                <p class="text-sm text-muted-foreground">
                    List of CSC NCR - Learning and Development Offered Training
                    Programs. Publishing a training displays it to the public
                    and opens registration.
                </p>
            </div>
            <div class="flex gap-2">
                <Button as-child size="sm" variant="outline">
                    <Link :href="trainingNamesIndex()"
                        >Manage Training Names</Link
                    >
                </Button>
                <Button as-child size="sm">
                    <Link :href="programmeCreate()">
                        <Plus class="size-4" />
                        Add Training
                    </Link>
                </Button>
            </div>
        </div>

        <!--
            The state of the live site today: 90 trainings, none published. Worth
            stating outright rather than leaving someone to infer it from an empty
            Published tab.
        -->
        <Alert v-if="publishedCount === 0 && programmes.length > 0">
            <TriangleAlert class="size-4" />
            <AlertTitle>No training is displayed to the public</AlertTitle>
            <AlertDescription>
                None of the {{ programmes.length }} trainings is published, so
                the public catalogue shows no courses and no one can register.
                Publish a training to make it visible.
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
                    Active Trainings ({{ tabCounts.PUBLISHED }})
                </TabsTrigger>
                <TabsTrigger value="UNPUBLISHED">
                    Inactive Trainings ({{ tabCounts.UNPUBLISHED }})
                </TabsTrigger>
            </TabsList>
        </Tabs>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-56 flex-1 sm:max-w-sm">
                <Search
                    class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    placeholder="Name, place, or curriculum area"
                    class="pl-8"
                />
            </div>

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
                <SelectTrigger class="w-56"
                    ><SelectValue placeholder="Curriculum Area"
                /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="ALL">All Curriculum Areas</SelectItem>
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
                <SelectTrigger class="w-40"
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
                <SelectTrigger class="w-56"
                    ><SelectValue placeholder="Training status"
                /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="ALL">All training statuses</SelectItem>
                    <SelectItem
                        v-for="cycle in filters.cycles"
                        :key="cycle"
                        :value="cycle"
                    >
                        {{ cycle }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name of Training</TableHead>
                            <TableHead>Place / Mode</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Reg Fee</TableHead>
                            <TableHead class="text-right">Slots</TableHead>
                            <TableHead class="text-right">Total Pax</TableHead>
                            <TableHead>Display to Public</TableHead>
                            <TableHead class="text-right">Action</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="filtered.length === 0" :colspan="8">
                            <template v-if="programmes.length === 0">
                                No trainings yet.
                            </template>
                            <template v-else
                                >No training matches this filter.</template
                            >
                        </TableEmpty>

                        <template v-for="group in byYear" :key="group.year">
                            <TableRow class="bg-muted hover:bg-muted">
                                <TableHead
                                    scope="colgroup"
                                    :colspan="8"
                                    class="text-base font-semibold text-foreground"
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
                                        :href="programmeEdit(row.id)"
                                        class="font-medium underline-offset-4 hover:underline"
                                    >
                                        {{ row.name }}
                                    </Link>
                                    <p class="text-xs text-muted-foreground">
                                        {{ row.date_range }}
                                        <template v-if="row.level">
                                            · {{ row.level }}</template
                                        >
                                        <template v-if="row.pillar">
                                            · {{ row.pillar }}</template
                                        >
                                    </p>
                                    <p
                                        v-if="row.deadline_label"
                                        class="text-xs"
                                        :class="
                                            row.registration_closed
                                                ? 'text-muted-foreground'
                                                : 'text-foreground'
                                        "
                                    >
                                        <template
                                            v-if="row.registration_closed"
                                        >
                                            Registration closed
                                            {{ row.deadline_label }}
                                        </template>
                                        <template
                                            v-else-if="row.late_registration"
                                        >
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

                                <TableCell class="text-muted-foreground">
                                    {{ row.location || '—' }}
                                    <p class="text-xs">{{ row.mode || '—' }}</p>
                                </TableCell>

                                <TableCell>
                                    <Badge
                                        :variant="statusVariant(row.cycle)"
                                        >{{ row.cycle || '—' }}</Badge
                                    >
                                </TableCell>

                                <TableCell
                                    class="text-right text-muted-foreground tabular-nums"
                                >
                                    {{ row.fee_label }}
                                </TableCell>

                                <TableCell
                                    class="text-right text-muted-foreground tabular-nums"
                                >
                                    {{ row.slots ?? '—' }}
                                </TableCell>

                                <TableCell class="text-right">
                                    <Link
                                        v-if="row.registrations > 0"
                                        :href="participantsIndex(row.id)"
                                        class="inline-flex items-center gap-1 tabular-nums underline-offset-4 hover:underline"
                                    >
                                        <Users class="size-3.5" />
                                        {{ row.registrations.toLocaleString() }}
                                    </Link>
                                    <span v-else class="text-muted-foreground"
                                        >0</span
                                    >
                                    <p
                                        v-if="row.registrations > 0"
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ row.paid.toLocaleString() }} paid
                                    </p>
                                </TableCell>

                                <TableCell>
                                    <Badge
                                        v-if="row.is_published"
                                        variant="success"
                                    >
                                        <Globe class="size-3" />
                                        Active
                                    </Badge>
                                    <Badge v-else variant="outline"
                                        >Inactive</Badge
                                    >
                                </TableCell>

                                <TableCell class="text-right">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            v-if="row.is_published"
                                            variant="outline"
                                            size="sm"
                                            @click="unpublishing = row"
                                        >
                                            <EyeOff class="size-3.5" />
                                            Unpublish
                                        </Button>
                                        <Button
                                            v-else
                                            variant="outline"
                                            size="sm"
                                            :disabled="!row.can_publish"
                                            :title="
                                                row.can_publish
                                                    ? 'Display this training to the public'
                                                    : row.publishing_blockers.join(
                                                          ' ',
                                                      )
                                            "
                                            @click="publishing = row"
                                        >
                                            <Globe class="size-3.5" />
                                            Publish
                                        </Button>

                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                        >
                                            <Link :href="programmeEdit(row.id)">
                                                <Pencil class="size-3.5" />
                                                <span class="sr-only"
                                                    >Edit {{ row.name }}</span
                                                >
                                            </Link>
                                        </Button>

                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            :disabled="!row.can_delete"
                                            :title="
                                                row.can_delete
                                                    ? 'Delete this training'
                                                    : deleteBlockedReason(row)
                                            "
                                            @click="deleting = row"
                                        >
                                            <Trash2 class="size-3.5" />
                                            <span class="sr-only"
                                                >Delete {{ row.name }}</span
                                            >
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </template>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <p class="text-xs text-muted-foreground">
            Showing {{ filtered.length }} of {{ programmes.length }} trainings.
        </p>

        <!-- Publish: the one action here with an effect outside the office. -->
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
                        <p class="text-xs text-muted-foreground">
                            {{ training.dateRange }} ·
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
                    <AlertDialogTitle
                        >Publish {{ publishing?.name }}?</AlertDialogTitle
                    >
                    <AlertDialogDescription>
                        This puts the training on the public register at
                        cscncrotrs.com immediately, where anyone can see it and
                        register. Registration will accept up to
                        {{ publishing?.slots }} participants and
                        <template v-if="publishing?.late_registration">
                            stay open until the training starts, because
                            registration after the deadline is allowed.
                        </template>
                        <template v-else
                            >close on
                            {{ publishing?.deadline_label }}.</template
                        >
                        You can withdraw it again at any time.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmPublish"
                        >Publish</AlertDialogAction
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
                        >Withdraw {{ unpublishing?.name }}?</AlertDialogTitle
                    >
                    <AlertDialogDescription>
                        It disappears from the public register and no one else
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
                        >Withdraw</AlertDialogAction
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
                    <AlertDialogTitle
                        >Delete {{ deleting?.name }}?</AlertDialogTitle
                    >
                    <AlertDialogDescription>
                        This cannot be undone — the training row is removed
                        outright, not archived. No one has registered for it, so
                        no registration is affected. Any unused exclusive
                        registration links for it are cancelled.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDelete"
                        >Delete</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
