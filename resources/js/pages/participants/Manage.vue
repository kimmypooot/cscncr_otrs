<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ClipboardCheck, Download, Search, TriangleAlert } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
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
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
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
    <Head title="Manage Participants Data" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Manage Participants Data
            </h1>
            <p class="text-sm text-muted-foreground">
                Everyone who has registered, across all trainings. People are
                matched by name.
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <div class="grid gap-1">
                <Label for="office">Filter by</Label>
                <NativeSelect id="office" v-model="office" @change="reload">
                    <option value="">Consolidated Data</option>
                    <option
                        v-for="item in offices"
                        :key="item.code"
                        :value="item.code"
                    >
                        {{ item.label }}
                    </option>
                </NativeSelect>
            </div>
            <div class="relative min-w-56 flex-1 sm:max-w-md">
                <Search
                    class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="search"
                    class="pl-8"
                    placeholder="Name, email, agency, OR No., or training"
                    aria-label="Search participants"
                />
            </div>
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name of Participant</TableHead>
                            <TableHead>Position Title</TableHead>
                            <TableHead>Mobile No.</TableHead>
                            <TableHead>Email</TableHead>
                            <TableHead>Agency</TableHead>
                            <TableHead>FO</TableHead>
                            <TableHead class="text-right">Action</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty
                            v-if="participants.data.length === 0"
                            :colspan="7"
                        >
                            No participants match.
                        </TableEmpty>
                        <TableRow
                            v-for="row in participants.data"
                            :key="row.id"
                        >
                            <TableCell class="font-medium whitespace-normal">{{
                                row.name
                            }}</TableCell>
                            <TableCell
                                class="whitespace-normal text-muted-foreground"
                                >{{ row.positiontitle || '—' }}</TableCell
                            >
                            <TableCell
                                class="text-muted-foreground tabular-nums"
                                >{{ row.mobileno || '—' }}</TableCell
                            >
                            <TableCell class="text-muted-foreground">{{
                                row.email || '—'
                            }}</TableCell>
                            <TableCell
                                class="whitespace-normal text-muted-foreground"
                                >{{ row.agency || '—' }}</TableCell
                            >
                            <TableCell class="text-muted-foreground">{{
                                row.office || '—'
                            }}</TableCell>
                            <TableCell class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    title="View Attended Trainings"
                                    :aria-label="
                                        'View Attended Trainings of ' + row.name
                                    "
                                    @click="view(row)"
                                >
                                    <ClipboardCheck class="size-4" />
                                    <span class="tabular-nums">{{
                                        row.trainings.length
                                    }}</span>
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <DataPagination :meta="participants" unit="participant" />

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
