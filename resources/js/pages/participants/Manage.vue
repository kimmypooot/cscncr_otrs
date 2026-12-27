<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Download, Pencil, Plus, Trash2, TriangleAlert } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import EditParticipant from '@/components/EditParticipant.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { downloadCsv } from '@/lib/csv';
import { statusVariant } from '@/lib/status';
import { dashboard } from '@/routes';
import { participants as chooseForParticipants } from '@/routes/choose';
import {
    destroy as participantDestroy,
    manage,
    show as participantShow,
} from '@/routes/participants';

interface Person {
    id: number;
    name: string;
    positiontitle: string | null;
    mobileno: string | null;
    email: string | null;
    agency: string | null;
    office: string;
    trainings: {
        id: number;
        training: string;
        date: string | null;
        registered: string | null;
        status: string;
        statusTraining: string | null;
        email: string | null;
        position: string | null;
        agency: string | null;
    }[];
}

type Editing = Pick<
    InstanceType<typeof EditParticipant>['$props'],
    'id' | 'record' | 'choices' | 'person' | 'training'
>;

const props = defineProps<{
    participants: {
        data: Person[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { q: string; office: string };
    offices: { code: string; label: string }[];
    /** Only when asked for: one registration's full details. */
    editing?: Editing;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const search = ref(props.filters.q);
const office = ref(props.filters.office);

function reload() {
    router.get(
        manage().url,
        { q: search.value || undefined, office: office.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(reload, 300);
});

const open = ref(false);
/**
 * The open person's registrations. A person has no id of their own, and the
 * row's id is their latest registration, which may be the one deleted.
 */
const registrations = ref<number[]>([]);
const person = computed(
    () =>
        props.participants.data.find((row) =>
            row.trainings.some((t) => registrations.value.includes(t.id)),
        ) ?? null,
);
// Their last registration was deleted, or an edit took them off this list.
watch(person, (now) => {
    if (now === null) open.value = false;
});

function view(row: Person) {
    registrations.value = row.trainings.map((t) => t.id);
    open.value = true;
}

// A copy: the prop is gone after a save is refused, and the form must stay.
const editing = ref<Editing | null>(null);

/** One registration, or the person on all of theirs. */
function edit(id: number, person = false) {
    router.reload({
        only: ['editing'],
        data: { edit: id, person: person ? 1 : undefined },
        preserveUrl: true,
        onSuccess: () => (editing.value = props.editing ?? null),
    });
}

const deleting = ref<Person['trainings'][number] | null>(null);
const confirmingDelete = ref(false);

function confirmDelete(registration: Person['trainings'][number]) {
    deleting.value = registration;
    confirmingDelete.value = true;
}

function deleteRegistration() {
    if (deleting.value === null) return;

    router.delete(
        participantDestroy(deleting.value.id, { query: { stay: 1 } }).url,
        { preserveScroll: true, preserveState: true },
    );
}

const contact = computed((): [string, string | null | undefined][] => [
    ['Position', person.value?.positiontitle],
    ['Agency', person.value?.agency],
    ['Mobile number', person.value?.mobileno],
    ['Email', person.value?.email],
]);

const emails = computed(
    () =>
        new Set(
            person.value?.trainings
                .map((t) => t.email?.trim().toLowerCase())
                .filter(Boolean),
        ).size,
);

function exportTrainings() {
    if (person.value === null) return;

    downloadCsv(`${person.value.name}_List of Attended Trainings.csv`, [
        [
            'Name of Training',
            'Date of Training',
            'Reg Time and Date',
            'Payment Status',
            'Training Status',
            'Email',
            'Position',
            'Agency',
        ],
        ...person.value.trainings.map((t) => [
            t.training,
            t.date,
            t.registered,
            t.status,
            t.statusTraining,
            t.email,
            t.position,
            t.agency,
        ]),
    ]);
}
</script>

<template>
    <Head title="All participants" />

    <!-- One size smaller than the other pages. -->
    <div
        class="grow space-y-6 p-4 text-[14px] [--text-sm:13px] sm:p-6 [&_h1]:text-[19px] sm:[&_table]:text-[14px]!"
    >
        <PageHeader
            title="All participants"
            text="Everyone who has registered for any training. Edit corrects a person on all their trainings; Details shows each training, to edit or delete on its own."
        >
            <Button as-child>
                <Link :href="chooseForParticipants()">
                    <Plus aria-hidden="true" />
                    Add a participant
                </Link>
            </Button>
        </PageHeader>

        <ListCard
            v-model:search="search"
            placeholder="Name, email, agency, OR No., or training"
            label="Search participants"
        >
            <template #tools>
                <Label for="office">Office</Label>
                <NativeSelect
                    id="office"
                    v-model="office"
                    class="max-w-60"
                    @change="reload"
                >
                    <option value="">All offices</option>
                    <option
                        v-for="item in offices"
                        :key="item.code"
                        :value="item.code"
                    >
                        {{ item.label }}
                    </option>
                </NativeSelect>
            </template>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead class="max-md:hidden">Position</TableHead>
                        <TableHead class="max-md:hidden">Agency</TableHead>
                        <TableHead class="max-lg:hidden">Office</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody :columns="5">
                    <TableEmpty
                        v-if="participants.data.length === 0"
                        :colspan="5"
                        ><EmptyState
                            :kind="
                                filters.q || filters.office
                                    ? 'search'
                                    : 'nothing'
                            "
                            :title="
                                filters.q || filters.office
                                    ? 'No participants match'
                                    : 'No participants yet'
                            "
                            ><Button
                                v-if="filters.q || filters.office"
                                variant="outline"
                                @click="
                                    search = '';
                                    office = '';
                                    reload();
                                "
                                >Clear filters</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="row in participants.data" :key="row.id">
                        <TableCell class="whitespace-normal">
                            <b class="font-semibold">{{ row.name }}</b>
                        </TableCell>
                        <TableCell class="whitespace-normal max-md:hidden">{{
                            row.positiontitle || '—'
                        }}</TableCell>
                        <TableCell class="whitespace-normal max-md:hidden">{{
                            row.agency || '—'
                        }}</TableCell>
                        <TableCell class="max-lg:hidden">{{
                            row.office || '—'
                        }}</TableCell>
                        <TableCell
                            class="space-y-1 space-x-2 text-right whitespace-normal sm:whitespace-nowrap"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                :aria-label="'Details of ' + row.name"
                                @click="view(row)"
                                >Details</Button
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                :aria-label="'Edit ' + row.name"
                                @click="edit(row.id, true)"
                                >Edit</Button
                            >
                        </TableCell>
                    </TableRow>
                </ListBody>
            </Table>
            <template v-if="participants.total" #footer>
                <DataPagination :meta="participants" unit="participant" />
            </template>
        </ListCard>

        <Dialog v-model:open="open">
            <DialogContent
                class="max-h-[85vh] overflow-y-auto text-[14px] [--text-sm:13px] sm:max-w-5xl"
            >
                <DialogHeader>
                    <DialogTitle
                        >List of Attended Trainings -
                        {{ person?.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Every training registered for under this name, whatever
                        its status.
                    </DialogDescription>
                </DialogHeader>
                <dl
                    class="grid gap-x-8 gap-y-4 rounded-xl bg-secondary p-4 sm:grid-cols-2"
                >
                    <div
                        v-for="[label, value] in contact"
                        :key="label"
                        class="min-w-0"
                    >
                        <dt class="text-sm text-muted-foreground">
                            {{ label }}
                        </dt>
                        <dd class="font-medium wrap-anywhere">
                            {{ value || '—' }}
                        </dd>
                    </div>
                </dl>
                <Alert v-if="emails > 1">
                    <TriangleAlert class="size-4" />
                    <AlertDescription>
                        {{ emails }} different email addresses were used under
                        this name. Check the email and agency: these may be
                        different people.
                    </AlertDescription>
                </Alert>
                <!-- Too many columns for a small screen: there, each training is a list of its labels and values. -->
                <Table class="max-lg:block [&_th]:whitespace-normal">
                    <TableHeader class="max-lg:hidden">
                        <TableRow>
                            <TableHead>Name of Training</TableHead>
                            <TableHead>Date of Training</TableHead>
                            <TableHead>Reg Time and Date</TableHead>
                            <TableHead>Payment Status</TableHead>
                            <TableHead>Training Status</TableHead>
                            <TableHead>Email / Position / Agency</TableHead>
                            <TableHead class="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody
                        class="max-lg:block max-lg:[&_td]:flex max-lg:[&_td]:justify-between max-lg:[&_td]:gap-4 max-lg:[&_td]:py-1.5 max-lg:[&_td]:text-right max-lg:[&_td]:before:shrink-0 max-lg:[&_td]:before:text-left max-lg:[&_td]:before:text-muted-foreground max-lg:[&_td]:before:content-[attr(data-label)]"
                    >
                        <TableRow
                            v-for="t in person?.trainings"
                            :key="t.id"
                            class="max-lg:block max-lg:py-2"
                        >
                            <TableCell data-label="Training">
                                <Link
                                    :href="participantShow(t.id)"
                                    class="font-medium hover:underline"
                                    >{{ t.training }}</Link
                                >
                            </TableCell>
                            <TableCell data-label="Date">{{
                                t.date || '—'
                            }}</TableCell>
                            <TableCell
                                data-label="Registered"
                                class="tabular-nums lg:min-w-28"
                                >{{ t.registered || '—' }}</TableCell
                            >
                            <TableCell data-label="Payment"
                                ><Badge :variant="statusVariant(t.status)">{{
                                    t.status
                                }}</Badge></TableCell
                            >
                            <TableCell data-label="Training status">{{
                                t.statusTraining || '—'
                            }}</TableCell>
                            <TableCell
                                data-label="Email, position, agency"
                                class="text-xs wrap-anywhere text-muted-foreground lg:min-w-44"
                            >
                                <span
                                    >{{ t.email || '—' }}<br />{{
                                        t.position || '—'
                                    }}<br />{{ t.agency || '—' }}</span
                                >
                            </TableCell>
                            <TableCell
                                data-label="Actions"
                                class="text-right whitespace-nowrap"
                            >
                                <span>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="'Edit ' + t.training"
                                        title="Edit this training"
                                        @click="edit(t.id)"
                                    >
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="'Delete ' + t.training"
                                        title="Delete this training"
                                        @click="confirmDelete(t)"
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <DialogFooter>
                    <Button variant="outline" @click="exportTrainings">
                        <Download class="size-4" />
                        Export to Excel
                    </Button>
                    <Button @click="open = false">Close</Button>
                </DialogFooter>

                <AlertDialog v-model:open="confirmingDelete">
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle
                                >Delete this registration?</AlertDialogTitle
                            >
                            <AlertDialogDescription>
                                {{ person?.name }} will be removed from
                                {{ deleting?.training }} ({{
                                    deleting?.date || 'no date'
                                }}, {{ deleting?.email || 'no email' }}). Their
                                other trainings are not changed.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <AlertDialogAction @click="deleteRegistration"
                                >Delete</AlertDialogAction
                            >
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </DialogContent>
        </Dialog>

        <EditParticipant
            v-if="editing"
            :id="editing.id"
            :key="editing.id"
            auto-open
            :record="editing.record"
            :choices="editing.choices"
            :offices="offices"
            :person="editing.person"
            :training="editing.training"
            @close="editing = null"
        />
    </div>
</template>
