<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Download, TriangleAlert } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { manage, show as participantShow } from '@/routes/participants';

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
        agency: string | null;
    }[];
}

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
const person = ref<Person | null>(null);

function view(row: Person) {
    person.value = row;
    open.value = true;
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
            'Agency',
        ],
        ...person.value.trainings.map((t) => [
            t.training,
            t.date,
            t.registered,
            t.status,
            t.statusTraining,
            t.email,
            t.agency,
        ]),
    ]);
}
</script>

<template>
    <Head title="All participants" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="All participants"
            text="Everyone who has registered for any training. Open a person to see all their trainings."
        />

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
                        <TableHead class="max-lg:hidden">Office</TableHead>
                        <TableHead>Payment</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty
                        v-if="participants.data.length === 0"
                        :colspan="4"
                        >No participants match.</TableEmpty
                    >
                    <TableRow v-for="row in participants.data" :key="row.id">
                        <TableCell>
                            <b class="font-semibold">{{ row.name }}</b>
                            <span class="block text-sm text-muted-foreground">{{
                                row.positiontitle || '—'
                            }}</span>
                        </TableCell>
                        <TableCell class="max-lg:hidden">{{
                            row.office || '—'
                        }}</TableCell>
                        <TableCell>
                            <Badge
                                v-if="row.trainings.length"
                                :variant="
                                    statusVariant(row.trainings[0].status)
                                "
                                >{{ row.trainings[0].status }}</Badge
                            >
                            <span
                                v-if="row.trainings.length > 1"
                                class="mt-1 block text-sm text-muted-foreground"
                                >Latest of
                                {{ row.trainings.length }} trainings</span
                            >
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                :aria-label="'Open ' + row.name"
                                @click="view(row)"
                                >Open</Button
                            >
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <template v-if="participants.total" #footer>
                <DataPagination :meta="participants" unit="participant" />
            </template>
        </ListCard>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-5xl">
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
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name of Training</TableHead>
                            <TableHead>Date of Training</TableHead>
                            <TableHead>Reg Time and Date</TableHead>
                            <TableHead>Payment Status</TableHead>
                            <TableHead>Training Status</TableHead>
                            <TableHead>Email / Agency</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="t in person?.trainings" :key="t.id">
                            <TableCell class="whitespace-normal">
                                <Link
                                    :href="participantShow(t.id)"
                                    class="font-medium hover:underline"
                                    >{{ t.training }}</Link
                                >
                            </TableCell>
                            <TableCell class="whitespace-normal">{{
                                t.date || '—'
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                t.registered || '—'
                            }}</TableCell>
                            <TableCell
                                ><Badge :variant="statusVariant(t.status)">{{
                                    t.status
                                }}</Badge></TableCell
                            >
                            <TableCell>{{ t.statusTraining || '—' }}</TableCell>
                            <TableCell
                                class="text-xs whitespace-normal text-muted-foreground"
                            >
                                {{ t.email || '—' }}<br />{{ t.agency || '—' }}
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
            </DialogContent>
        </Dialog>
    </div>
</template>
