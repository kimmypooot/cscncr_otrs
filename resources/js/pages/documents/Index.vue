<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
// Aliased: a prop below is also called `documents` (the row array), and in a
// template the prop wins. Without the alias `documentRoutes.create()` resolves to
// the array and throws at runtime — which is exactly what happened.
import documentRoutes from '@/routes/documents';
import { Badge } from '@/components/ui/badge';
import { downloadCsv } from '@/lib/csv';
import { statusVariant } from '@/lib/status';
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
import StatCard from '@/components/StatCard.vue';
import {
    FileText,
    Paperclip,
    Plus,
    QrCode,
    Search,
    ShieldCheck,
    ShieldX,
} from '@lucide/vue';

interface DocumentRow {
    id: number;
    document_code: string | null;
    document_type: string;
    series_label: string | null;
    series_year: number | null;
    sequence_no: number | null;
    to_for: string;
    subject: string;
    date_issued: string | null;
    status: string;
    effective_status: string;
    has_file: boolean;
    is_external: boolean;
    qr_url: string | null;
    created_at: string | null;
}

const props = defineProps<{
    documents: DocumentRow[];
    stats: Record<string, number>;
    filters: { documentTypes: string[]; statuses: string[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Document Management', href: documentRoutes.index() },
        ],
    },
});

const activeTab = ref('ALL');
const search = ref('');
const typeFilter = ref('ALL');
const fileFilter = ref('ALL');

/**
 * Per-tab counts come from the loaded rows' effective_status, NOT from the
 * server's systemStats(). Those group by the raw stored `status` column and
 * would disagree the moment a status is computed rather than stored — showing
 * a count that does not match the rows the tab actually reveals.
 */
const tabCounts = computed<Record<string, number>>(() => {
    const counts: Record<string, number> = { ALL: props.documents.length };
    for (const status of props.filters.statuses) {
        counts[status] = props.documents.filter(
            (d) => d.effective_status === status,
        ).length;
    }
    return counts;
});

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.documents.filter((doc) => {
        if (
            activeTab.value !== 'ALL' &&
            doc.effective_status !== activeTab.value
        ) {
            return false;
        }
        if (
            typeFilter.value !== 'ALL' &&
            doc.document_type !== typeFilter.value
        ) {
            return false;
        }
        if (fileFilter.value === 'WITH' && !doc.has_file) return false;
        if (fileFilter.value === 'WITHOUT' && doc.has_file) return false;

        if (!term) return true;

        return [doc.document_code, doc.series_label, doc.subject, doc.to_for]
            .filter(Boolean)
            .some((field) => String(field).toLowerCase().includes(term));
    });
});

const formatDate = (value: string | null) =>
    value
        ? new Date(value).toLocaleDateString(undefined, {
              year: 'numeric',
              month: 'short',
              day: 'numeric',
          })
        : '—';

/**
 * Exports whatever is currently filtered, not the whole table — the legacy
 * screen's behaviour, and the reason the button sits next to the filters.
 */
const exportCsv = () =>
    downloadCsv(`documents-${new Date().toISOString().slice(0, 10)}.csv`, [
        [
            'Verification Code',
            'Series Number',
            'Document Type',
            'To / For',
            'Subject',
            'Date Issued',
            'Status',
            'Has File',
            'External Submission',
        ],
        ...filtered.value.map((d) => [
            d.document_code,
            d.series_label,
            d.document_type,
            d.to_for,
            d.subject,
            d.date_issued,
            d.effective_status,
            d.has_file ? 'Yes' : 'No',
            d.is_external ? 'Yes' : 'No',
        ]),
    ]);
</script>

<template>
    <Head title="Document Management" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Total Documents"
                :value="stats.total_documents"
                :icon="FileText"
            />
            <StatCard
                label="Verified Today"
                :value="stats.verifications_today"
                :icon="ShieldCheck"
                tone="success"
            />
            <StatCard
                label="Total Verifications"
                :value="stats.total_verifications"
                :icon="QrCode"
            />
            <StatCard
                label="Invalid Attempts Today"
                :value="stats.invalid_attempts_today"
                :icon="ShieldX"
                tone="danger"
            />
        </div>

        <Card>
            <CardHeader class="flex flex-row items-start justify-between gap-4">
                <div>
                    <CardTitle
                        >Outgoing Document Control Log — CSC NCR HRD</CardTitle
                    >
                    <CardDescription>
                        Each document type has its own numbering series.
                    </CardDescription>
                </div>
                <Button as-child>
                    <Link :href="documentRoutes.create()">
                        <Plus class="size-4" />
                        New Document
                    </Link>
                </Button>
            </CardHeader>

            <CardContent class="flex flex-col gap-4">
                <Tabs v-model="activeTab">
                    <TabsList>
                        <TabsTrigger value="ALL">
                            All
                            <Badge
                                variant="secondary"
                                class="ml-2 tabular-nums"
                                >{{ tabCounts.ALL }}</Badge
                            >
                        </TabsTrigger>
                        <TabsTrigger
                            v-for="status in filters.statuses"
                            :key="status"
                            :value="status"
                        >
                            {{
                                status.charAt(0) + status.slice(1).toLowerCase()
                            }}
                            <Badge
                                variant="secondary"
                                class="ml-2 tabular-nums"
                                >{{ tabCounts[status] }}</Badge
                            >
                        </TabsTrigger>
                    </TabsList>
                </Tabs>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div class="relative flex-1">
                        <Search
                            class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            placeholder="Search code, series number, subject or recipient…"
                            class="pl-8"
                        />
                    </div>

                    <Select v-model="typeFilter">
                        <SelectTrigger class="sm:w-60">
                            <SelectValue placeholder="All Types" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="ALL">All Types</SelectItem>
                            <SelectItem
                                v-for="type in filters.documentTypes"
                                :key="type"
                                :value="type"
                            >
                                {{ type }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="fileFilter">
                        <SelectTrigger class="sm:w-44">
                            <SelectValue placeholder="Any File Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="ALL">Any File Status</SelectItem>
                            <SelectItem value="WITH">With File</SelectItem>
                            <SelectItem value="WITHOUT">No File</SelectItem>
                        </SelectContent>
                    </Select>

                    <Button variant="outline" @click="exportCsv"
                        >Export CSV</Button
                    >
                </div>

                <div class="overflow-x-auto rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Series No.</TableHead>
                                <TableHead>Subject</TableHead>
                                <TableHead>To / For</TableHead>
                                <TableHead>Date</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead class="text-right"
                                    >Verification Code</TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableEmpty
                                v-if="filtered.length === 0"
                                :colspan="6"
                            >
                                No documents match these filters.
                            </TableEmpty>
                            <TableRow
                                v-for="doc in filtered"
                                :key="doc.id"
                                class="cursor-pointer"
                            >
                                <TableCell
                                    class="font-medium whitespace-nowrap"
                                >
                                    <Link
                                        :href="documentRoutes.show(doc.id)"
                                        class="hover:underline"
                                    >
                                        {{
                                            doc.series_label ??
                                            doc.document_type
                                        }}
                                    </Link>
                                    <div class="mt-1 flex items-center gap-1">
                                        <Badge
                                            v-if="doc.is_external"
                                            variant="outline"
                                            class="text-xs"
                                        >
                                            External submission
                                        </Badge>
                                        <Paperclip
                                            v-if="doc.has_file"
                                            class="size-3.5 text-muted-foreground"
                                            aria-label="Has attached file"
                                        />
                                        <QrCode
                                            v-if="doc.qr_url"
                                            class="size-3.5 text-muted-foreground"
                                            aria-label="QR generated"
                                        />
                                    </div>
                                </TableCell>
                                <TableCell class="max-w-md">{{
                                    doc.subject
                                }}</TableCell>
                                <TableCell
                                    class="max-w-xs text-muted-foreground"
                                    >{{ doc.to_for }}</TableCell
                                >
                                <TableCell class="whitespace-nowrap">{{
                                    formatDate(doc.date_issued)
                                }}</TableCell>
                                <TableCell>
                                    <Badge
                                        :variant="
                                            statusVariant(doc.effective_status)
                                        "
                                    >
                                        {{ doc.effective_status }}
                                    </Badge>
                                </TableCell>
                                <TableCell
                                    class="text-right font-mono text-xs text-muted-foreground"
                                >
                                    {{ doc.document_code ?? '—' }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <p class="text-sm text-muted-foreground">
                    Showing {{ filtered.length }} of
                    {{ documents.length }} documents.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
