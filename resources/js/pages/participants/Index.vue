<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import DataPagination from '@/components/DataPagination.vue';
import { Award, Paperclip, Search, ShieldCheck } from '@lucide/vue';
import { dashboard } from '@/routes';
import { index as participantsIndex, show as participantShow } from '@/routes/participants';
import { index as certificatesIndex } from '@/routes/certificates';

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
    training: { id: number; name: string; dateRange: string; slots: number | null };
    participants: Paginated<ParticipantRow>;
    filters: { q: string; status: string };
    counts: Record<string, number>;
    statuses: string[];
    canTransfer: boolean;
    officeLabel: string;
}>();

const search = ref(props.filters.q);
const activeStatus = computed(() => props.filters.status || 'All');

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => reload({ q: value }), 300);
});

function reload(changes: Record<string, string>) {
    router.get(
        participantsIndex(props.training.id),
        { q: search.value, status: props.filters.status, ...changes },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function selectStatus(status: string) {
    reload({ status: status === 'All' ? '' : status });
}

/** Paid reads as settled; everything else is an outstanding state worth seeing. */
function statusVariant(row: ParticipantRow) {
    if (row.hasPaid) return 'default';
    if (row.status === 'Cancelled' || row.status === 'Not Qualified') return 'outline';
    return 'secondary';
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head :title="training.name" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">{{ training.name }}</h1>
                <p class="text-sm text-muted-foreground">
                    {{ training.dateRange }} · {{ officeLabel }}
                </p>
            </div>
            <div class="flex items-center gap-3">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="certificatesIndex(training.id)">
                        <Award class="size-4" />
                        Certificates
                    </Link>
                </Button>
            <p class="text-sm text-muted-foreground tabular-nums">
                {{ participants.total.toLocaleString() }} registered
                <template v-if="training.slots !== null">
                    · {{ training.slots }} slots left
                </template>
            </p>
            </div>
        </div>

        <Tabs :model-value="activeStatus" @update:model-value="(v) => selectStatus(String(v))">
            <TabsList class="flex-wrap">
                <TabsTrigger value="All">All ({{ counts.All ?? 0 }})</TabsTrigger>
                <TabsTrigger v-for="status in statuses" :key="status" :value="status">
                    {{ status }} ({{ counts[status] ?? 0 }})
                </TabsTrigger>
            </TabsList>
        </Tabs>

        <div class="relative max-w-sm">
            <Search class="absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
            <Input v-model="search" placeholder="Name, email, agency, or OR number" class="pl-8" />
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-[22%]">Name of Participant</TableHead>
                            <TableHead class="w-[22%]">Agency/Office</TableHead>
                            <TableHead v-if="canTransfer" class="w-[9%]">Field Office</TableHead>
                            <TableHead class="w-[11%]">Registration Type</TableHead>
                            <TableHead class="w-[11%]">Payment Status</TableHead>
                            <TableHead class="w-[9%]">OR No.</TableHead>
                            <TableHead class="w-[11%]">Training Status</TableHead>
                            <TableHead class="w-[5%] text-right">Files</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="participants.data.length === 0" :colspan="canTransfer ? 8 : 7">
                            <template v-if="filters.q || filters.status">
                                No participants match this filter.
                            </template>
                            <template v-else>
                                Nobody has registered for this programme yet.
                            </template>
                        </TableEmpty>
                        <TableRow v-for="row in participants.data" :key="row.id">
                            <TableCell>
                                <Link
                                    :href="participantShow(row.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ row.name }}
                                </Link>
                                <p class="text-xs text-muted-foreground">{{ row.email }}</p>
                            </TableCell>
                            <TableCell class="text-muted-foreground">{{ row.agency || '—' }}</TableCell>
                            <TableCell v-if="canTransfer" class="text-muted-foreground">
                                {{ row.office || '—' }}
                            </TableCell>
                            <TableCell class="whitespace-nowrap">
                                <Badge v-if="row.isExclusive" variant="secondary">
                                    <ShieldCheck class="size-3" />
                                    Exclusive
                                </Badge>
                                <span v-else class="text-muted-foreground">Normal</span>
                                <Badge v-if="row.primeHrm" variant="outline" class="ml-1">
                                    PRIME-HRM 20%
                                </Badge>
                            </TableCell>
                            <TableCell class="whitespace-nowrap">
                                <Badge :variant="statusVariant(row)">{{ row.status }}</Badge>
                            </TableCell>
                            <TableCell class="whitespace-nowrap tabular-nums text-muted-foreground">
                                {{ row.orno || '—' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ row.statusTraining || '—' }}
                            </TableCell>
                            <TableCell class="whitespace-nowrap text-right">
                                <span
                                    v-if="row.fileCount > 0"
                                    class="inline-flex items-center gap-1 text-muted-foreground"
                                >
                                    <Paperclip class="size-3.5" />
                                    <span class="tabular-nums">{{ row.fileCount }}</span>
                                </span>
                                <span v-else class="text-muted-foreground">—</span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <DataPagination :meta="participants" unit="participant" />
    </div>
</template>
