<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
// Aliased: a prop below is also called `documents` (the row array), and in a
// template the prop wins. Without the alias `documentRoutes.create()` resolves to
// the array and throws at runtime — which is exactly what happened.
import documentRoutes from '@/routes/documents';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Paperclip, Plus, QrCode, Search } from '@lucide/vue';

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
        breadcrumbs: [{ title: 'Document Management', href: documentRoutes.index() }],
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
        if (activeTab.value !== 'ALL' && doc.effective_status !== activeTab.value) {
            return false;
        }
        if (typeFilter.value !== 'ALL' && doc.document_type !== typeFilter.value) {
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

const statusVariant = (status: string) => {
    switch (status) {
        case 'ACTIVE':
            return 'default';
        case 'DRAFT':
            return 'secondary';
        case 'REVOKED':
            return 'destructive';
        default:
            return 'outline';
    }
};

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
const exportCsv = () => {
    const header = [
        'Verification Code',
        'Series Number',
        'Document Type',
        'To / For',
        'Subject',
        'Date Issued',
        'Status',
        'Has File',
        'External Submission',
    ];

    const escape = (value: unknown) => {
        const text = value === null || value === undefined ? '' : String(value);
        return /[",\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
    };

    const rows = filtered.value.map((d) =>
        [
            d.document_code,
            d.series_label,
            d.document_type,
            d.to_for,
            d.subject,
            d.date_issued,
            d.effective_status,
            d.has_file ? 'Yes' : 'No',
            d.is_external ? 'Yes' : 'No',
        ]
            .map(escape)
            .join(','),
    );

    const blob = new Blob([[header.join(','), ...rows].join('\n')], {
        type: 'text/csv;charset=utf-8;',
    });

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `documents-${new Date().toISOString().slice(0, 10)}.csv`;
    link.click();
    URL.revokeObjectURL(url);
};
</script>

<template>
    <Head title="Document Management" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Total documents</CardDescription>
                    <CardTitle class="text-3xl tabular-nums">{{ stats.total_documents }}</CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Verifications today</CardDescription>
                    <CardTitle class="text-3xl tabular-nums">{{ stats.verifications_today }}</CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Total verifications</CardDescription>
                    <CardTitle class="text-3xl tabular-nums">{{ stats.total_verifications }}</CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Invalid attempts today</CardDescription>
                    <CardTitle class="text-3xl tabular-nums">{{ stats.invalid_attempts_today }}</CardTitle>
                </CardHeader>
            </Card>
        </div>

        <Card>
            <CardHeader class="flex flex-row items-start justify-between gap-4">
                <div>
                    <CardTitle>Document repository</CardTitle>
                    <CardDescription>
                        Outgoing document control log. Each type is its own numbering series.
                    </CardDescription>
                </div>
                <Button as-child>
                    <Link :href="documentRoutes.create()">
                        <Plus class="size-4" />
                        New document
                    </Link>
                </Button>
            </CardHeader>

            <CardContent class="flex flex-col gap-4">
                <Tabs v-model="activeTab">
                    <TabsList>
                        <TabsTrigger value="ALL">
                            All
                            <Badge variant="secondary" class="ml-2 tabular-nums">{{ tabCounts.ALL }}</Badge>
                        </TabsTrigger>
                        <TabsTrigger
                            v-for="status in filters.statuses"
                            :key="status"
                            :value="status"
                        >
                            {{ status.charAt(0) + status.slice(1).toLowerCase() }}
                            <Badge variant="secondary" class="ml-2 tabular-nums">{{ tabCounts[status] }}</Badge>
                        </TabsTrigger>
                    </TabsList>
                </Tabs>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div class="relative flex-1">
                        <Search class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            v-model="search"
                            placeholder="Search code, series number, subject or recipient…"
                            class="pl-8"
                        />
                    </div>

                    <Select v-model="typeFilter">
                        <SelectTrigger class="sm:w-60">
                            <SelectValue placeholder="All document types" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="ALL">All document types</SelectItem>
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
                            <SelectValue placeholder="Any file state" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="ALL">Any file state</SelectItem>
                            <SelectItem value="WITH">Has file</SelectItem>
                            <SelectItem value="WITHOUT">No file</SelectItem>
                        </SelectContent>
                    </Select>

                    <Button variant="outline" @click="exportCsv">Export CSV</Button>
                </div>

                <div class="overflow-x-auto rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Series number</TableHead>
                                <TableHead>Subject</TableHead>
                                <TableHead>To / For</TableHead>
                                <TableHead>Date issued</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead class="text-right">Verification code</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableEmpty v-if="filtered.length === 0" :colspan="6">
                                No documents match these filters.
                            </TableEmpty>
                            <TableRow
                                v-for="doc in filtered"
                                :key="doc.id"
                                class="cursor-pointer"
                            >
                                <TableCell class="font-medium whitespace-nowrap">
                                    <Link :href="documentRoutes.show(doc.id)" class="hover:underline">
                                        {{ doc.series_label ?? doc.document_type }}
                                    </Link>
                                    <div class="mt-1 flex items-center gap-1">
                                        <Badge v-if="doc.is_external" variant="outline" class="text-xs">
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
                                <TableCell class="max-w-md">{{ doc.subject }}</TableCell>
                                <TableCell class="max-w-xs text-muted-foreground">{{ doc.to_for }}</TableCell>
                                <TableCell class="whitespace-nowrap">{{ formatDate(doc.date_issued) }}</TableCell>
                                <TableCell>
                                    <Badge :variant="statusVariant(doc.effective_status)">
                                        {{ doc.effective_status }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="text-right font-mono text-xs text-muted-foreground">
                                    {{ doc.document_code ?? '—' }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <p class="text-sm text-muted-foreground">
                    Showing {{ filtered.length }} of {{ documents.length }} documents.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
