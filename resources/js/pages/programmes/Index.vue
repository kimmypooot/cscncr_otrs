<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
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
import {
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
    cycle: string | null;
    fee_label: string;
    slots: number | null;
    date_range: string;
    start_date: string | null;
    deadline: string | null;
    deadline_label: string | null;
    days_until_deadline: number | null;
    registration_closed: boolean;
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

const props = defineProps<{
    programmes: ProgrammeRow[];
    filters: { levels: string[]; modes: string[]; cycles: string[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const activeTab = ref('ALL');
const search = ref('');
const levelFilter = ref('ALL');
const modeFilter = ref('ALL');
const cycleFilter = ref('ALL');

const publishedCount = computed(
    () => props.programmes.filter((p) => p.is_published).length,
);

const tabCounts = computed(() => ({
    ALL: props.programmes.length,
    PUBLISHED: publishedCount.value,
    UNPUBLISHED: props.programmes.length - publishedCount.value,
}));

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.programmes.filter((p) => {
        if (activeTab.value === 'PUBLISHED' && !p.is_published) return false;
        if (activeTab.value === 'UNPUBLISHED' && p.is_published) return false;
        if (levelFilter.value !== 'ALL' && p.level !== levelFilter.value) return false;
        if (modeFilter.value !== 'ALL' && p.mode !== modeFilter.value) return false;
        if (cycleFilter.value !== 'ALL' && p.cycle !== cycleFilter.value) return false;

        if (!term) return true;

        return [p.name, p.location, p.level]
            .filter(Boolean)
            .some((field) => String(field).toLowerCase().includes(term));
    });
});

/** Completed reads as settled; Cancelled as a problem; the rest as in-flight. */
function cycleVariant(cycle: string | null) {
    if (cycle === 'Completed') return 'outline';
    if (cycle === 'Cancelled') return 'destructive';
    return 'secondary';
}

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

/** Why the Delete button is off, in the order the server checks them. */
function deleteBlockedReason(p: ProgrammeRow): string {
    if (p.is_published) {
        return 'Withdraw it from the public catalogue first.';
    }

    return `${p.registrations.toLocaleString()} registration(s) are linked to this programme by name.`;
}
</script>

<template>
    <Head title="Training programmes" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">Training programmes</h1>
                <p class="text-sm text-muted-foreground">
                    The Learning and Development catalogue. Publishing a programme puts it
                    on the public register and opens registration.
                </p>
            </div>
            <Button as-child size="sm">
                <Link :href="programmeCreate()">
                    <Plus class="size-4" />
                    New programme
                </Link>
            </Button>
        </div>

        <!--
            The state of the live site today: 90 programmes, none published. Worth
            stating outright rather than leaving someone to infer it from an empty
            Published tab.
        -->
        <Alert v-if="publishedCount === 0 && programmes.length > 0">
            <TriangleAlert class="size-4" />
            <AlertTitle>Nothing is on the public register</AlertTitle>
            <AlertDescription>
                None of these {{ programmes.length }} programmes is published, so the
                public catalogue shows no courses and no one can register. Publish a
                programme to make it visible.
            </AlertDescription>
        </Alert>

        <Tabs :model-value="activeTab" @update:model-value="(v) => (activeTab = String(v))">
            <TabsList>
                <TabsTrigger value="ALL">All ({{ tabCounts.ALL }})</TabsTrigger>
                <TabsTrigger value="PUBLISHED">
                    On the public register ({{ tabCounts.PUBLISHED }})
                </TabsTrigger>
                <TabsTrigger value="UNPUBLISHED">
                    Not published ({{ tabCounts.UNPUBLISHED }})
                </TabsTrigger>
            </TabsList>
        </Tabs>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-56 flex-1 sm:max-w-sm">
                <Search class="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                <Input v-model="search" placeholder="Programme, venue, or curriculum area" class="pl-8" />
            </div>

            <Select v-model="levelFilter">
                <SelectTrigger class="w-56"><SelectValue placeholder="Curriculum area" /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="ALL">All curriculum areas</SelectItem>
                    <SelectItem v-for="level in filters.levels" :key="level" :value="level">
                        {{ level }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="modeFilter">
                <SelectTrigger class="w-40"><SelectValue placeholder="Mode" /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="ALL">All modes</SelectItem>
                    <SelectItem v-for="mode in filters.modes" :key="mode" :value="mode">
                        {{ mode }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <Select v-model="cycleFilter">
                <SelectTrigger class="w-56"><SelectValue placeholder="Training status" /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="ALL">All training statuses</SelectItem>
                    <SelectItem v-for="cycle in filters.cycles" :key="cycle" :value="cycle">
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
                            <TableHead>Programme</TableHead>
                            <TableHead>Venue / mode</TableHead>
                            <TableHead>Training status</TableHead>
                            <TableHead class="text-right">Fee</TableHead>
                            <TableHead class="text-right">Slots</TableHead>
                            <TableHead class="text-right">Registered</TableHead>
                            <TableHead>Public register</TableHead>
                            <TableHead class="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="filtered.length === 0" :colspan="8">
                            <template v-if="programmes.length === 0">
                                No training programmes yet.
                            </template>
                            <template v-else>No programme matches this filter.</template>
                        </TableEmpty>

                        <TableRow v-for="row in filtered" :key="row.id">
                            <TableCell>
                                <Link
                                    :href="programmeEdit(row.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ row.name }}
                                </Link>
                                <p class="text-xs text-muted-foreground">
                                    {{ row.date_range }}
                                    <template v-if="row.level"> · {{ row.level }}</template>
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
                                    <template v-if="row.registration_closed">
                                        Registration closed {{ row.deadline_label }}
                                    </template>
                                    <template v-else>
                                        Registration closes {{ row.deadline_label }}
                                    </template>
                                </p>
                            </TableCell>

                            <TableCell class="text-muted-foreground">
                                {{ row.location || '—' }}
                                <p class="text-xs">{{ row.mode || '—' }}</p>
                            </TableCell>

                            <TableCell>
                                <Badge :variant="cycleVariant(row.cycle)">{{ row.cycle || '—' }}</Badge>
                            </TableCell>

                            <TableCell class="text-right tabular-nums text-muted-foreground">
                                {{ row.fee_label }}
                            </TableCell>

                            <TableCell class="text-right tabular-nums text-muted-foreground">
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
                                <span v-else class="text-muted-foreground">0</span>
                                <p v-if="row.registrations > 0" class="text-xs text-muted-foreground tabular-nums">
                                    {{ row.paid.toLocaleString() }} paid
                                </p>
                            </TableCell>

                            <TableCell>
                                <Badge v-if="row.is_published">
                                    <Globe class="size-3" />
                                    Published
                                </Badge>
                                <Badge v-else variant="outline">Not published</Badge>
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
                                                ? 'Put this programme on the public register'
                                                : row.publishing_blockers.join(' ')
                                        "
                                        @click="publishing = row"
                                    >
                                        <Globe class="size-3.5" />
                                        Publish
                                    </Button>

                                    <Button variant="ghost" size="sm" as-child>
                                        <Link :href="programmeEdit(row.id)">
                                            <Pencil class="size-3.5" />
                                            <span class="sr-only">Edit {{ row.name }}</span>
                                        </Link>
                                    </Button>

                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        :disabled="!row.can_delete"
                                        :title="
                                            row.can_delete
                                                ? 'Delete this programme'
                                                : deleteBlockedReason(row)
                                        "
                                        @click="deleting = row"
                                    >
                                        <Trash2 class="size-3.5" />
                                        <span class="sr-only">Delete {{ row.name }}</span>
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <p class="text-xs text-muted-foreground">
            Showing {{ filtered.length }} of {{ programmes.length }} programmes.
            Registration counts are matched on the programme name, which is the only
            link registrations have — two runs sharing a name report the same total.
        </p>

        <!-- Publish: the one action here with an effect outside the office. -->
        <AlertDialog :open="publishing !== null" @update:open="(v) => !v && (publishing = null)">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Publish {{ publishing?.name }}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        This puts the programme on the public register at
                        cscncrotrs.com immediately, where anyone can see it and register.
                        Registration will accept up to {{ publishing?.slots }} participants
                        and close on {{ publishing?.deadline_label }}.
                        You can withdraw it again at any time.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmPublish">Publish</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog :open="unpublishing !== null" @update:open="(v) => !v && (unpublishing = null)">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Withdraw {{ unpublishing?.name }}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        It disappears from the public register and no one else can register.
                        <template v-if="unpublishing && unpublishing.registrations > 0">
                            The {{ unpublishing.registrations.toLocaleString() }} registration(s)
                            already taken are kept and stay visible to staff.
                        </template>
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmUnpublish">Withdraw</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog :open="deleting !== null" @update:open="(v) => !v && (deleting = null)">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete {{ deleting?.name }}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        This cannot be undone — the programme row is removed outright, not
                        archived. No one has registered for it, so no registration is
                        affected. Any unused exclusive registration links for it are
                        cancelled.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDelete">Delete</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
