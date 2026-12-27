<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/EmptyState.vue';
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { index as emailLogIndex } from '@/routes/email-log';

const props = defineProps<{
    emails: {
        data: {
            id: number;
            name: string | null;
            email: string;
            subject: string;
            sent: boolean;
            /** Null when OTRS sent it by itself. */
            by: string | null;
            at: string;
        }[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { q: string; status: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const search = ref(props.filters.q);
const status = ref(props.filters.status);

function reload() {
    router.get(
        emailLogIndex().url,
        { q: search.value || undefined, status: status.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(reload, 300);
});
</script>

<template>
    <Head title="Sent emails" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Sent emails"
            text="Emails sent from OTRS. Sent means the mail server accepted it; it can still be returned if the address does not exist."
        />

        <div class="flex flex-wrap items-end gap-3">
            <div class="grid gap-1">
                <Label for="status">Show</Label>
                <NativeSelect id="status" v-model="status" @change="reload">
                    <option value="">All emails</option>
                    <option value="sent">Sent</option>
                    <option value="failed">Failed</option>
                </NativeSelect>
            </div>
            <div class="relative min-w-56 flex-1 sm:max-w-md">
                <Search
                    class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="search"
                    type="search"
                    class="pl-8"
                    placeholder="Name, email address, or subject"
                    aria-label="Search emails"
                />
            </div>
        </div>

        <Card class="overflow-hidden py-0">
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>When</TableHead>
                            <TableHead>To</TableHead>
                            <TableHead>Subject</TableHead>
                            <TableHead>Sent by</TableHead>
                            <TableHead>Result</TableHead>
                        </TableRow>
                    </TableHeader>
                    <ListBody :columns="5">
                        <TableEmpty v-if="emails.data.length === 0" :colspan="5"
                            ><EmptyState
                                :kind="
                                    filters.q || filters.status
                                        ? 'search'
                                        : 'nothing'
                                "
                                :title="
                                    filters.q || filters.status
                                        ? 'No emails match'
                                        : 'No emails yet'
                                "
                                :text="
                                    filters.q || filters.status
                                        ? undefined
                                        : 'Emails sent before this page existed are not listed.'
                                "
                                ><Button
                                    v-if="filters.q || filters.status"
                                    variant="outline"
                                    @click="
                                        search = '';
                                        status = '';
                                        reload();
                                    "
                                    >Clear filters</Button
                                ></EmptyState
                            ></TableEmpty
                        >
                        <TableRow v-for="row in emails.data" :key="row.id">
                            <TableCell class="tabular-nums">{{
                                row.at
                            }}</TableCell>
                            <TableCell class="whitespace-normal">
                                <span v-if="row.name" class="font-medium">{{
                                    row.name
                                }}</span>
                                <span
                                    class="block wrap-anywhere text-muted-foreground"
                                    >{{ row.email }}</span
                                >
                            </TableCell>
                            <TableCell class="whitespace-normal">{{
                                row.subject
                            }}</TableCell>
                            <TableCell class="text-muted-foreground">{{
                                row.by ?? 'OTRS (automatic)'
                            }}</TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        row.sent ? 'secondary' : 'destructive'
                                    "
                                    >{{ row.sent ? 'Sent' : 'Failed' }}</Badge
                                >
                            </TableCell>
                        </TableRow>
                    </ListBody>
                </Table>
            </CardContent>
        </Card>

        <DataPagination :meta="emails" unit="email" />
    </div>
</template>
