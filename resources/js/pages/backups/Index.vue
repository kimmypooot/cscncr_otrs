<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Database, Download, TriangleAlert } from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    download as backupDownload,
    store as backupStore,
} from '@/routes/backups';

defineProps<{
    backups: { name: string; size: string; modified: string }[];
    retention: number;
}>();

const page = usePage();
/**
 * No fields are posted — the button is the whole form — but the server returns
 * errors keyed to `backup` (rate limited, or the dump failed), so the error bag
 * has to admit that key.
 */
const form = useForm<{ backup?: string }>({});

function createBackup() {
    form.post(backupStore().url, { preserveScroll: true });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Backup Database" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Backup Database
                </h1>
                <p class="text-sm text-muted-foreground">
                    The most recent {{ retention }} are kept. Older ones are
                    removed automatically.
                </p>
            </div>
            <Button :disabled="form.processing" @click="createBackup">
                <Database class="size-4" />
                {{ form.processing ? 'Backing up…' : 'Backup Database' }}
            </Button>
        </div>

        <Alert v-if="page.props.flash?.status">
            <AlertDescription>{{ page.props.flash.status }}</AlertDescription>
        </Alert>

        <Alert v-if="form.errors.backup" variant="destructive">
            <AlertDescription>{{ form.errors.backup }}</AlertDescription>
        </Alert>

        <!--
            Stated plainly because a green backup here is not a complete backup:
            the dump covers the database only, and the 4.2 GB of participant
            uploads and certificates is the part that cannot be regenerated.
        -->
        <Alert>
            <TriangleAlert class="size-4" />
            <AlertDescription>
                This backs up the database only. Participant uploads,
                certificates and document QR files are not included and need
                their own file-level backup.
            </AlertDescription>
        </Alert>

        <Card>
            <CardHeader>
                <CardTitle>Available backups</CardTitle>
                <CardDescription>
                    Each file contains every participant record and every staff
                    password hash. Treat a downloaded copy accordingly.
                </CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>File Name of Database</TableHead>
                            <TableHead>Date Created</TableHead>
                            <TableHead class="text-right">Size</TableHead>
                            <TableHead class="w-24"></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="backups.length === 0" :colspan="4">
                            No backups yet.
                        </TableEmpty>
                        <TableRow v-for="backup in backups" :key="backup.name">
                            <TableCell class="font-mono text-xs">{{
                                backup.name
                            }}</TableCell>
                            <TableCell class="text-muted-foreground">{{
                                backup.modified
                            }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                backup.size
                            }}</TableCell>
                            <TableCell class="text-right">
                                <Button variant="outline" size="sm" as-child>
                                    <a :href="backupDownload(backup.name).url">
                                        <Download class="size-4" />
                                        Download
                                    </a>
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
