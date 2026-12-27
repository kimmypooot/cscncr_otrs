<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
// Aliased: a prop below is also called `documents` (the row array), and in a
// template the prop wins. Without the alias `documentRoutes.create()` resolves to
// the array and throws at runtime — which is exactly what happened.
import documentRoutes from '@/routes/documents';
import { Badge } from '@/components/ui/badge';
import { downloadCsv } from '@/lib/csv';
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
import StatCard from '@/components/StatCard.vue';
import {
    FileText,
    Paperclip,
    Plus,
    QrCode,
    ShieldCheck,
    ShieldX,
} from '@lucide/vue';
import { formatCount } from '@/lib/utils';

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
    <Head title="Documents" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Documents"
            text="Office orders and memos, each with a number and a QR code anyone can verify."
        >
            <Button as-child>
                <Link :href="documentRoutes.create()"
                    ><Plus aria-hidden="true" />New document</Link
                >
            </Button>
        </PageHeader>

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

        <Tabs v-model="activeTab">
            <TabsList>
                <TabsTrigger value="ALL">
                    All
                    <Badge variant="secondary" class="ml-2 tabular-nums">{{
                        tabCounts.ALL
                    }}</Badge>
                </TabsTrigger>
                <TabsTrigger
                    v-for="status in filters.statuses"
                    :key="status"
                    :value="status"
                >
                    {{ status.charAt(0) + status.slice(1).toLowerCase() }}
                    <Badge variant="secondary" class="ml-2 tabular-nums">{{
                        tabCounts[status]
                    }}</Badge>
                </TabsTrigger>
            </TabsList>
        </Tabs>

        <ListCard
            v-model:search="search"
            placeholder="Code, series number, subject, or recipient"
            label="Search documents"
        >
            <template #tools>
                <Select v-model="typeFilter">
                    <SelectTrigger class="sm:w-60" aria-label="Document type">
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
                    <SelectTrigger class="sm:w-44" aria-label="File status">
                        <SelectValue placeholder="Any File Status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="ALL">Any File Status</SelectItem>
                        <SelectItem value="WITH">With File</SelectItem>
                        <SelectItem value="WITHOUT">No File</SelectItem>
                    </SelectContent>
                </Select>

                <Button variant="outline" @click="exportCsv">Export CSV</Button>
            </template>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Document</TableHead>
                        <TableHead class="max-lg:hidden">To / For</TableHead>
                        <TableHead class="max-lg:hidden">Date</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="filtered.length === 0" :colspan="5"
                        ><EmptyState
                            :kind="documents.length ? 'search' : 'nothing'"
                            :title="
                                documents.length
                                    ? 'No documents match these filters'
                                    : 'No documents yet'
                            "
                            ><Button
                                v-if="documents.length"
                                variant="outline"
                                @click="
                                    activeTab = 'ALL';
                                    search = '';
                                    typeFilter = 'ALL';
                                    fileFilter = 'ALL';
                                "
                                >Clear filters</Button
                            ><Button v-else as-child
                                ><Link :href="documentRoutes.create()"
                                    ><Plus aria-hidden="true" />New
                                    document</Link
                                ></Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="doc in filtered" :key="doc.id">
                        <TableCell class="max-w-lg">
                            <b class="font-semibold">{{
                                doc.series_label ?? doc.document_type
                            }}</b>
                            <span class="block text-sm text-muted-foreground">{{
                                doc.subject
                            }}</span>
                            <span
                                class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground"
                            >
                                <span>Code {{ doc.document_code ?? '—' }}</span>
                                <Paperclip
                                    v-if="doc.has_file"
                                    class="size-3.5"
                                    aria-label="Has attached file"
                                />
                                <QrCode
                                    v-if="doc.qr_url"
                                    class="size-3.5"
                                    aria-label="QR generated"
                                />
                                <Badge v-if="doc.is_external" variant="outline"
                                    >External submission</Badge
                                >
                            </span>
                        </TableCell>
                        <TableCell class="max-w-xs max-lg:hidden">{{
                            doc.to_for
                        }}</TableCell>
                        <TableCell class="whitespace-nowrap max-lg:hidden">{{
                            formatDate(doc.date_issued)
                        }}</TableCell>
                        <TableCell
                            ><Badge
                                :variant="statusVariant(doc.effective_status)"
                                class="capitalize"
                                >{{ doc.effective_status.toLowerCase() }}</Badge
                            ></TableCell
                        >
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="documentRoutes.show(doc.id)"
                                    :aria-label="
                                        'Open ' +
                                        (doc.series_label ?? doc.document_type)
                                    "
                                    >Open</Link
                                >
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <template #footer
                >Showing {{ formatCount(filtered.length) }} of
                {{ formatCount(documents.length) }} documents</template
            >
        </ListCard>
    </div>
</template>
