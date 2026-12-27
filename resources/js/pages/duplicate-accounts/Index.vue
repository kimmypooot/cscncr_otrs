<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import DataPagination from '@/components/DataPagination.vue';
import DuplicateGroupCard from '@/components/DuplicateGroup.vue';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { dashboard } from '@/routes';
import {
    index as duplicateAccountsIndex,
    undo as undoDecision,
} from '@/routes/duplicate-accounts';
import type { DuplicateGroup } from '@/types/duplicates';

interface Decision {
    id: number;
    person: string;
    /** Null when they were marked as different people. */
    email: string | null;
    registrations: number;
    by: string;
    at: string;
}

const props = defineProps<{
    groups: {
        data: DuplicateGroup[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
    counts: { likely: number; check: number };
    filters: { q: string; show: string };
    decisions: Decision[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const search = ref(props.filters.q);
const show = ref(props.filters.show);
const undoError = ref('');

function reload() {
    router.get(
        duplicateAccountsIndex().url,
        { q: search.value || undefined, show: show.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(reload, 300);
});

function undo(decision: Decision) {
    undoError.value = '';
    router.post(
        undoDecision(decision.id).url,
        {},
        {
            preserveScroll: true,
            onError: (errors) => (undoError.value = errors.undo ?? ''),
        },
    );
}
</script>

<template>
    <Head title="Duplicate accounts" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Duplicate accounts"
            text="People registered under more than one email address. Merging puts their registrations under the one address you keep."
        />

        <Notice tone="warning">
            Check that it is the same person before merging. The owner of the
            email you keep will be able to see the registrations and
            certificates.
        </Notice>

        <div class="flex flex-wrap items-end gap-3">
            <div class="grid gap-1">
                <Label for="show">Show</Label>
                <NativeSelect id="show" v-model="show" @change="reload">
                    <option value="">
                        All ({{ counts.likely + counts.check }})
                    </option>
                    <option value="likely">
                        Likely the same person ({{ counts.likely }})
                    </option>
                    <option value="check">
                        Check carefully ({{ counts.check }})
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
                    type="search"
                    class="pl-8"
                    placeholder="Name or email address"
                    aria-label="Search duplicate accounts"
                />
            </div>
        </div>

        <Card v-if="groups.data.length === 0">
            <CardContent>
                <EmptyState
                    :kind="filters.q || filters.show ? 'search' : 'nothing'"
                    :title="
                        filters.q || filters.show
                            ? 'No duplicate accounts match'
                            : 'No duplicate accounts left'
                    "
                    ><Button
                        v-if="filters.q || filters.show"
                        variant="outline"
                        @click="
                            search = '';
                            show = '';
                            reload();
                        "
                        >Clear filters</Button
                    ></EmptyState
                >
            </CardContent>
        </Card>
        <DuplicateGroupCard
            v-for="group in groups.data"
            :key="group.key"
            :group="group"
        />

        <DataPagination :meta="groups" unit="participant" />

        <Card v-if="decisions.length">
            <CardHeader>
                <CardTitle>Latest decisions</CardTitle>
            </CardHeader>
            <CardContent>
                <p v-if="undoError" class="mb-3 text-late" role="alert">
                    {{ undoError }}
                </p>
                <ul class="divide-y">
                    <li
                        v-for="decision in decisions"
                        :key="decision.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <div class="min-w-0">
                            <b class="wrap-anywhere">{{ decision.person }}</b>
                            <p class="wrap-anywhere">
                                {{
                                    decision.email === null
                                        ? 'Marked as different people'
                                        : `${decision.registrations} registration(s) moved to ${decision.email}`
                                }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ decision.by }}, {{ decision.at }}
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            :aria-label="'Undo: ' + decision.person"
                            @click="undo(decision)"
                            >Undo</Button
                        >
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
