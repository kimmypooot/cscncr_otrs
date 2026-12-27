<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Database, Download } from '@lucide/vue';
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
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Backup database" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Backup database"
            :text="`Make a copy of all records. Do this before any big change. The newest ${retention} are kept, and older ones are removed automatically.`"
        >
            <Button :disabled="form.processing" @click="createBackup">
                <Database class="size-4" />
                {{ form.processing ? 'Backing up…' : 'Back up now' }}
            </Button>
        </PageHeader>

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
        <Notice tone="warning">
            <b>Database only.</b> Participant uploads, certificates and document
            QR files are not included and need their own file-level backup.
        </Notice>

        <ListCard>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Backed up on</TableHead>
                        <TableHead class="text-right">Size</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="backups.length === 0" :colspan="3"
                        ><EmptyState title="No backups yet"
                    /></TableEmpty>
                    <TableRow v-for="backup in backups" :key="backup.name">
                        <TableCell>
                            <b class="font-semibold">{{ backup.modified }}</b>
                            <span
                                class="block text-sm wrap-anywhere text-muted-foreground"
                                >{{ backup.name }}</span
                            >
                        </TableCell>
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
        </ListCard>

        <Notice>
            Each file holds every participant record and every staff password
            hash. Keep downloaded copies somewhere safe.
        </Notice>
    </div>
</template>
