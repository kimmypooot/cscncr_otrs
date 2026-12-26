<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { statusVariant } from '@/lib/status';
import { Button } from '@/components/ui/button';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import PaymentPanel from '@/components/PaymentPanel.vue';
import TrainingHeader from '@/components/TrainingHeader.vue';
import type { PersonPayment, StaffEmail, TrainingHeading } from '@/types/otrs';
import { useMediaQuery } from '@vueuse/core';
import DataPagination from '@/components/DataPagination.vue';
import ParticipantBulkActions from '@/components/ParticipantBulkActions.vue';
import SendParticipantEmail from '@/components/SendParticipantEmail.vue';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Download,
    ExternalLink,
    Paperclip,
    ScanLine,
    Search,
    ShieldCheck,
    UserPlus,
    X,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    create as participantCreate,
    exportMethod,
    index as participantsIndex,
    show as participantShow,
} from '@/routes/participants';
import { index as scannersIndex } from '@/routes/scanners';

interface ParticipantRow {
    id: number;
    name: string;
    email: string;
    agency: string | null;
    office: string;
    officeLabel: string;
    status: string;
    hasPaid: boolean;
    orno: string | null;
    statusTraining: string | null;
    completed: boolean;
    fileCount: number;
    primeHrm: boolean;
    isExclusive: boolean;
    withdrawing: boolean;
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
    person: PersonPayment | null;
    training: {
        id: number;
        name: string;
        dateRange: string;
        slots: number | null;
    };
    participants: Paginated<ParticipantRow>;
    filters: { q: string; status: string };
    counts: Record<string, number>;
    statuses: string[];
    emails: StaffEmail[];
    canTransfer: boolean;
    /** Held in person, so attendance can be scanned. */
    canScan: boolean;
    trainingStatuses: string[];
    transferTargets: { id: number; label: string; slots: number | null }[];
    officeLabel: string;
}>();

const search = ref(props.filters.q);
const activeStatus = computed(() => props.filters.status || 'All');

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => reload({ q: value }), 300);
});

// Selection covers the page in view, so nobody is emailed from a page staff cannot see.
const selectedIds = ref<number[]>([]);
const selected = computed(() =>
    props.participants.data.filter((p) => selectedIds.value.includes(p.id)),
);
const allSelected = computed(
    () =>
        props.participants.data.length > 0 &&
        selected.value.length === props.participants.data.length,
);
watch(
    () => props.participants.data.map((p) => p.id).join(),
    () => (selectedIds.value = []),
);

function toggle(id: number, on: boolean) {
    selectedIds.value = on
        ? [...selectedIds.value, id]
        : selectedIds.value.filter((x) => x !== id);
}

function reload(changes: Record<string, string>) {
    router.get(
        participantsIndex(props.training.id),
        {
            q: search.value,
            status: props.filters.status,
            ...(props.person ? { person: props.person.id } : {}),
            ...changes,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function selectStatus(status: string) {
    reload({ status: status === 'All' ? '' : status });
}

/** Beside the list where there is room, over it where there is not. */
const roomy = useMediaQuery('(min-width: 1280px)');

/** Kept in the address, so saving a payment comes back to the same person, page and search. */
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

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head :title="'List of Participants - ' + training.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader :heading="heading">
            <Button class="bg-sun text-deep hover:bg-[#ffd04a]" as-child>
                <Link :href="participantCreate(training.id)"
                    ><UserPlus aria-hidden="true" />Add participant</Link
                >
            </Button>
            <Button class="bg-white/15 text-white hover:bg-white/25" as-child>
                <a :href="exportMethod(training.id, { query: filters }).url"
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
        </TrainingHeader>

        <div class="flex flex-wrap justify-between gap-x-6 gap-y-1">
            <p class="text-muted-foreground">
                Select a name to see the receipt and record the payment. Tick
                names to email or update them together.
            </p>
            <p class="tabular-nums">
                {{ officeLabel }}:
                {{ participants.total.toLocaleString() }} registered<template
                    v-if="training.slots !== null"
                    >, {{ training.slots }} slots left</template
                >
            </p>
        </div>

        <div
            class="grid items-start gap-6"
            :class="person ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : ''"
        >
            <section class="min-w-0 rounded-2xl border bg-card">
                <div class="flex flex-wrap items-center gap-2 border-b p-4">
                    <div
                        role="group"
                        aria-label="Payment status"
                        class="flex flex-wrap gap-1.5"
                    >
                        <Button
                            v-for="status in ['All', ...statuses]"
                            :key="status"
                            size="sm"
                            :variant="
                                activeStatus === status ? 'default' : 'outline'
                            "
                            :aria-pressed="activeStatus === status"
                            @click="selectStatus(status)"
                            >{{ status
                            }}<span class="tabular-nums opacity-75">{{
                                counts[status] ?? 0
                            }}</span></Button
                        >
                    </div>
                    <div class="relative ml-auto w-full sm:w-72">
                        <Search
                            class="absolute top-3 left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Name, email, agency, or OR number"
                            aria-label="Search participants"
                            class="pl-9"
                        />
                    </div>
                </div>
                <div
                    class="flex flex-wrap items-center gap-x-6 gap-y-3 border-b bg-muted/40 px-4 py-3"
                >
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
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-10 pl-4">
                                <Checkbox
                                    :model-value="allSelected"
                                    aria-label="Select everyone on this page"
                                    @update:model-value="
                                        (v) =>
                                            (selectedIds =
                                                v === true
                                                    ? participants.data.map(
                                                          (p) => p.id,
                                                      )
                                                    : [])
                                    "
                                />
                            </TableHead>
                            <TableHead>Participant</TableHead>
                            <TableHead v-if="canTransfer">FO</TableHead>
                            <TableHead>Payment</TableHead>
                            <TableHead>Training status</TableHead>
                            <TableHead class="text-right">Files</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty
                            v-if="participants.data.length === 0"
                            :colspan="canTransfer ? 6 : 5"
                        >
                            {{
                                filters.q || filters.status
                                    ? 'No participants match this filter.'
                                    : 'Nobody has registered for this training yet.'
                            }}
                        </TableEmpty>
                        <TableRow
                            v-for="row in participants.data"
                            :key="row.id"
                            :class="
                                row.id === person?.id
                                    ? 'bg-accent shadow-[inset_4px_0_0_var(--primary)] hover:bg-accent'
                                    : ''
                            "
                        >
                            <TableCell class="pl-4">
                                <Checkbox
                                    :model-value="selectedIds.includes(row.id)"
                                    :aria-label="'Select ' + row.name"
                                    @update:model-value="
                                        (v) => toggle(row.id, v === true)
                                    "
                                />
                            </TableCell>
                            <TableCell class="min-w-56 whitespace-normal">
                                <button
                                    type="button"
                                    class="rounded-sm text-left focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                                    :aria-pressed="row.id === person?.id"
                                    @click="openPerson(row.id)"
                                >
                                    <b
                                        class="font-medium text-primary underline-offset-4 hover:underline"
                                        >{{ row.name }}</b
                                    >
                                    <span
                                        class="block text-sm wrap-anywhere text-muted-foreground"
                                        >{{ row.email }}</span
                                    >
                                </button>
                                <p
                                    v-if="row.agency"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ row.agency }}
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
                            <TableCell v-if="canTransfer">{{
                                row.office || '—'
                            }}</TableCell>
                            <TableCell>
                                <Badge :variant="statusVariant(row.status)">{{
                                    row.status
                                }}</Badge>
                                <Badge
                                    v-if="row.withdrawing"
                                    variant="outline"
                                    class="ml-1"
                                    >Asked to withdraw</Badge
                                >
                                <p
                                    v-if="row.orno"
                                    class="mt-1 text-sm text-muted-foreground tabular-nums"
                                >
                                    OR {{ row.orno }}
                                </p>
                            </TableCell>
                            <TableCell>{{
                                row.statusTraining || '—'
                            }}</TableCell>
                            <TableCell class="pr-4 text-right">
                                <span
                                    v-if="row.fileCount > 0"
                                    class="inline-flex items-center gap-1 tabular-nums"
                                    ><Paperclip
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{ row.fileCount }}</span
                                >
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <div class="border-t p-4 empty:hidden">
                    <DataPagination :meta="participants" unit="participant" />
                </div>
            </section>

            <aside
                v-if="person && roomy"
                aria-label="Payment"
                class="sticky top-4 max-h-[calc(100svh-2rem)] overflow-y-auto rounded-2xl border bg-card"
            >
                <div class="flex items-start gap-3 p-5">
                    <div class="min-w-0 flex-1">
                        <h2 class="text-base font-semibold wrap-anywhere">
                            {{ person.name }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{
                                [person.position, person.office]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p>
                    </div>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Close"
                        @click="openPerson(null)"
                        ><X aria-hidden="true"
                    /></Button>
                </div>
                <PaymentPanel
                    :key="person.id"
                    :person="person"
                    :statuses="statuses"
                />
                <div class="px-5 pb-5">
                    <Button variant="outline" class="w-full" as-child>
                        <Link :href="participantShow(person.id)"
                            >Open full record<ExternalLink aria-hidden="true"
                        /></Link>
                    </Button>
                </div>
            </aside>
        </div>

        <Sheet
            :open="!!person && !roomy"
            @update:open="(v) => !v && openPerson(null)"
        >
            <SheetContent class="w-full gap-0 overflow-y-auto p-0">
                <SheetTitle class="sr-only">Payment</SheetTitle>
                <SheetDescription class="sr-only"
                    >Record the payment of this participant.</SheetDescription
                >
                <template v-if="person">
                    <div class="flex items-start gap-3 p-5">
                        <div class="min-w-0 flex-1">
                            <h2 class="text-base font-semibold wrap-anywhere">
                                {{ person.name }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    [person.position, person.office]
                                        .filter(Boolean)
                                        .join(', ')
                                }}
                            </p>
                        </div>
                    </div>
                    <PaymentPanel
                        :key="person.id"
                        :person="person"
                        :statuses="statuses"
                    />
                    <div class="px-5 pb-5">
                        <Button variant="outline" class="w-full" as-child>
                            <Link :href="participantShow(person.id)"
                                >Open full record<ExternalLink
                                    aria-hidden="true"
                            /></Link>
                        </Button>
                    </div>
                </template>
            </SheetContent>
        </Sheet>
    </div>
</template>
