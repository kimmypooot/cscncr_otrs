<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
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
import { activityLog, dashboard } from '@/routes';

interface Entry {
    id: number;
    at: string;
    action: string;
    actor: string | null;
    subject: string;
    detail: string | null;
    /** Both sides are null when the values are private. */
    changes: { field: string; from: string | null; to: string | null }[];
    /** What a deleted participant's record held, by name only. */
    recorded: string[];
}

const props = defineProps<{
    entries: {
        data: Entry[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        q: string;
        action: string;
        actor: string;
        from: string;
        to: string;
    };
    actions: { value: string; label: string }[];
    actors: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const EMPTY = { q: '', action: '', actor: '', from: '', to: '' };
const filters = reactive({ ...props.filters });
const filtered = computed(() => Object.values(filters).some(Boolean));

const reload = () =>
    router.get(
        activityLog().url,
        Object.fromEntries(Object.entries(filters).filter(([, v]) => v)),
        { preserveState: true, preserveScroll: true, replace: true },
    );

let timer: ReturnType<typeof setTimeout> | undefined;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(reload, 300);
});

const words = (change: Entry['changes'][number]) =>
    change.from === null && change.to === null
        ? 'changed'
        : `${change.from || 'blank'} to ${change.to || 'blank'}`;
</script>

<template>
    <Head title="Activity log" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Activity log"
            text="Who changed what, here and in the old OTRS. Newest first."
        />

        <ListCard>
            <template #tools>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="grid min-w-56 flex-1 gap-1 sm:max-w-sm">
                        <Label for="q">Search</Label>
                        <div class="relative">
                            <Search
                                class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                id="q"
                                v-model="filters.q"
                                type="search"
                                class="pl-8"
                                placeholder="Name, user or record number"
                            />
                        </div>
                    </div>
                    <div class="grid gap-1">
                        <Label for="action">Action</Label>
                        <NativeSelect id="action" v-model="filters.action">
                            <option value="">All actions</option>
                            <option
                                v-for="action in actions"
                                :key="action.value"
                                :value="action.value"
                            >
                                {{ action.label }}
                            </option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1">
                        <Label for="actor">User</Label>
                        <NativeSelect id="actor" v-model="filters.actor">
                            <option value="">All users</option>
                            <option
                                v-for="actor in actors"
                                :key="actor"
                                :value="actor"
                            >
                                {{ actor }}
                            </option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1">
                        <Label for="from">From</Label>
                        <Input id="from" v-model="filters.from" type="date" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="to">To</Label>
                        <Input id="to" v-model="filters.to" type="date" />
                    </div>
                    <Button
                        v-if="filtered"
                        variant="outline"
                        @click="Object.assign(filters, EMPTY)"
                        >Clear</Button
                    >
                </div>
            </template>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>When</TableHead>
                        <TableHead>User</TableHead>
                        <TableHead>What</TableHead>
                        <TableHead>Change</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody :columns="4">
                    <TableEmpty v-if="entries.data.length === 0" :colspan="4"
                        ><EmptyState
                            :kind="filtered ? 'search' : 'nothing'"
                            :title="
                                filtered
                                    ? 'Nothing matches'
                                    : 'Nothing recorded yet'
                            "
                            ><Button
                                v-if="filtered"
                                variant="outline"
                                @click="Object.assign(filters, EMPTY)"
                                >Clear filters</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow
                        v-for="entry in entries.data"
                        :key="entry.id"
                        class="align-top"
                    >
                        <TableCell class="whitespace-nowrap tabular-nums">{{
                            entry.at
                        }}</TableCell>
                        <TableCell class="whitespace-nowrap">{{
                            entry.actor ?? 'Unknown'
                        }}</TableCell>
                        <TableCell class="min-w-64 whitespace-normal">
                            <p class="font-medium">{{ entry.action }}</p>
                            <p
                                class="text-sm wrap-anywhere text-muted-foreground"
                            >
                                {{ entry.detail || entry.subject }}
                            </p>
                            <p
                                v-if="entry.detail && entry.subject"
                                class="text-sm text-muted-foreground"
                            >
                                {{ entry.subject }}
                            </p>
                        </TableCell>
                        <TableCell class="min-w-64 whitespace-normal">
                            <ul v-if="entry.changes.length">
                                <li
                                    v-for="change in entry.changes"
                                    :key="change.field"
                                    class="wrap-anywhere"
                                >
                                    <span class="text-muted-foreground"
                                        >{{ change.field }}:</span
                                    >
                                    {{ words(change) }}
                                </li>
                            </ul>
                            <p v-else-if="entry.recorded.length">
                                <span class="text-muted-foreground"
                                    >The record held:</span
                                >
                                {{ entry.recorded.join(', ') }}
                            </p>
                            <template v-else>—</template>
                        </TableCell>
                    </TableRow>
                </ListBody>
            </Table>
            <template v-if="entries.total" #footer
                ><DataPagination :meta="entries"
            /></template>
        </ListCard>
    </div>
</template>
