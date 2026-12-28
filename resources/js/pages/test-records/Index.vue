<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { destroy } from '@/routes/test-records';

interface TestRecord {
    key: string;
    title: string;
    lines: string[];
    /** What is deleted along with it. */
    with: string | null;
    added: string | null;
    /** Its own page, to check it before deleting. */
    url: string | null;
}

interface Section {
    kind: string;
    title: string;
    text: string;
    items: TestRecord[];
}

const props = defineProps<{ sections: Section[]; since: string }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const ticked = ref<string[]>([]);
const asking = ref(false);
const deleting = ref(false);
const refused = ref<string[]>([]);

const filled = computed(() => props.sections.filter((s) => s.items.length));
// Read from the list, so a record already deleted never counts.
const chosen = computed(() =>
    filled.value
        .map((section) => ({
            ...section,
            items: section.items.filter((i) => ticked.value.includes(i.key)),
        }))
        .filter((section) => section.items.length),
);
const keys = computed(() =>
    chosen.value.flatMap((section) => section.items.map((i) => i.key)),
);

function tick(items: TestRecord[], on: boolean) {
    const changed = items.map((i) => i.key);
    ticked.value = [
        ...ticked.value.filter((key) => !changed.includes(key)),
        ...(on ? changed : []),
    ];
}

const allTicked = (section: Section) =>
    section.items.every((i) => ticked.value.includes(i.key));

function confirmDelete() {
    refused.value = [];
    router.delete(destroy().url, {
        data: { records: keys.value },
        preserveScroll: true,
        onStart: () => (deleting.value = true),
        onError: (errors) => (refused.value = Object.values(errors)),
        onFinish: () => {
            deleting.value = false;
            asking.value = false;
        },
    });
}
</script>

<template>
    <Head title="Test records" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Test records"
            :text="`Tick what was made while testing, then delete it. Only records added since ${since} are listed.`"
        />

        <Notice tone="warning">
            Real registrations made since {{ since }} are listed here too, so
            check each record before ticking it. Deleting cannot be undone here.
            A copy stays in the Activity Log, and uploaded files are kept.
        </Notice>

        <div
            v-if="refused.length"
            class="rounded-lg border border-late p-4 text-late"
            role="alert"
        >
            <p class="font-semibold">Not deleted</p>
            <ul class="mt-1 list-disc pl-5">
                <li v-for="why in refused" :key="why" class="wrap-anywhere">
                    {{ why }}
                </li>
            </ul>
        </div>

        <Card v-if="filled.length === 0">
            <CardContent>
                <EmptyState
                    kind="done"
                    title="No records left to check"
                    :text="`Nothing has been added since ${since}.`"
                />
            </CardContent>
        </Card>

        <Card v-for="section in filled" :key="section.kind">
            <CardHeader>
                <CardTitle
                    >{{ section.title }} ({{ section.items.length }})</CardTitle
                >
                <CardDescription>{{ section.text }}</CardDescription>
            </CardHeader>
            <CardContent>
                <Label class="border-b pb-3">
                    <Checkbox
                        :model-value="allTicked(section)"
                        :aria-label="'Tick all: ' + section.title"
                        @update:model-value="
                            (v) => tick(section.items, v === true)
                        "
                    />Tick all
                </Label>
                <ul class="divide-y">
                    <li
                        v-for="item in section.items"
                        :key="item.key"
                        class="flex items-start gap-3 py-3"
                    >
                        <Checkbox
                            :id="item.key"
                            class="mt-1"
                            :model-value="ticked.includes(item.key)"
                            @update:model-value="
                                (v) => tick([item], v === true)
                            "
                        />
                        <div class="min-w-0 flex-1">
                            <label
                                :for="item.key"
                                class="font-semibold wrap-anywhere"
                                >{{ item.title }}</label
                            >
                            <p
                                v-for="line in item.lines"
                                :key="line"
                                class="wrap-anywhere"
                            >
                                {{ line }}
                            </p>
                            <p v-if="item.with" class="text-late">
                                {{ item.with }}
                            </p>
                            <p
                                v-if="item.added"
                                class="text-sm text-muted-foreground"
                            >
                                Added {{ item.added }}
                            </p>
                        </div>
                        <Button
                            v-if="item.url"
                            as-child
                            variant="outline"
                            size="sm"
                        >
                            <Link
                                :href="item.url"
                                :aria-label="'View ' + item.title"
                                >View</Link
                            >
                        </Button>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <div
            v-if="keys.length"
            class="sticky bottom-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card p-4 shadow-lg"
        >
            <p aria-live="polite"><b>{{ keys.length }}</b> ticked</p>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" @click="ticked = []"
                    >Clear ticks</Button
                >
                <Button variant="destructive" @click="asking = true"
                    ><Trash2 aria-hidden="true" />Delete ticked records</Button
                >
            </div>
        </div>

        <AlertDialog v-model:open="asking">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle
                        >Delete {{ keys.length }}
                        {{
                            keys.length === 1 ? 'record' : 'records'
                        }}?</AlertDialogTitle
                    >
                    <AlertDialogDescription
                        >These leave the live system and cannot be brought back
                        from this page.</AlertDialogDescription
                    >
                </AlertDialogHeader>
                <div class="max-h-72 space-y-3 overflow-y-auto">
                    <div v-for="section in chosen" :key="section.kind">
                        <p class="font-semibold">{{ section.title }}</p>
                        <ul class="list-disc pl-5">
                            <li
                                v-for="item in section.items"
                                :key="item.key"
                                class="wrap-anywhere"
                            >
                                {{ item.title }}
                            </li>
                        </ul>
                    </div>
                </div>
                <AlertDialogFooter>
                    <AlertDialogCancel :disabled="deleting"
                        >Cancel</AlertDialogCancel
                    >
                    <Button
                        variant="destructive"
                        :loading="deleting"
                        @click="confirmDelete"
                        >Delete</Button
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
