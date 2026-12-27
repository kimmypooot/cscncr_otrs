<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { rating } from '@/lib/ratings';
import { dashboard } from '@/routes';
import { show, store, update } from '@/routes/speakers';
import { formatCount } from '@/lib/utils';

interface Speaker {
    id: number;
    name: string;
    position: string | null;
    organization: string | null;
    active: boolean;
    count: number;
    average: number | null;
}

const props = defineProps<{ speakers: Speaker[] }>();

const search = ref('');
const found = computed(() =>
    props.speakers.filter((s) =>
        `${s.name} ${s.position ?? ''} ${s.organization ?? ''}`
            .toLowerCase()
            .includes(search.value.trim().toLowerCase()),
    ),
);

const open = ref(false);
const editing = ref<number | null>(null);
const form = useForm({
    name: '',
    position: '',
    organization: '',
    active: true,
});
function edit(speaker?: Speaker) {
    editing.value = speaker?.id ?? null;
    form.clearErrors();
    form.name = speaker?.name ?? '';
    form.position = speaker?.position ?? '';
    form.organization = speaker?.organization ?? '';
    form.active = speaker?.active ?? true;
    open.value = true;
}
const save = () =>
    form.submit(editing.value === null ? store() : update(editing.value), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Subject Matter Experts" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Subject Matter Experts"
            text="Everyone who speaks at trainings, and how participants rated them. Choose who speaks at a training on its Evaluations tab."
        >
            <Button @click="edit()"
                ><Plus aria-hidden="true" />Add Subject Matter Expert</Button
            >
        </PageHeader>

        <ListCard
            v-model:search="search"
            placeholder="Name, position, or organization"
            label="Search Subject Matter Experts"
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Subject Matter Expert</TableHead>
                        <TableHead class="text-right">Rating</TableHead>
                        <TableHead class="text-right max-sm:hidden"
                            >Answers</TableHead
                        >
                        <TableHead
                            ><span class="sr-only">Action</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="!found.length" :colspan="4"
                        ><EmptyState
                            :kind="speakers.length ? 'search' : 'nothing'"
                            :title="
                                speakers.length
                                    ? 'No Subject Matter Expert matches that search'
                                    : 'No Subject Matter Experts yet'
                            "
                            ><Button
                                v-if="speakers.length"
                                variant="outline"
                                @click="search = ''"
                                >Clear search</Button
                            ><Button v-else @click="edit()"
                                ><Plus aria-hidden="true" />Add Subject Matter
                                Expert</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="speaker in found" :key="speaker.id">
                        <TableCell class="whitespace-normal">
                            <Link
                                :href="show(speaker.id)"
                                class="font-medium text-primary underline-offset-4 hover:underline"
                                >{{ speaker.name }}</Link
                            >
                            <Badge
                                v-if="!speaker.active"
                                variant="secondary"
                                class="ml-2"
                                >Not active</Badge
                            >
                            <span class="block text-sm text-muted-foreground">{{
                                [speaker.position, speaker.organization]
                                    .filter(Boolean)
                                    .join(', ')
                            }}</span>
                        </TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            rating(speaker.average)
                        }}</TableCell>
                        <TableCell
                            class="text-right tabular-nums max-sm:hidden"
                            >{{ formatCount(speaker.count) }}</TableCell
                        >
                        <TableCell class="text-right">
                            <Button
                                size="sm"
                                variant="outline"
                                :aria-label="'Edit ' + speaker.name"
                                @click="edit(speaker)"
                                ><Pencil aria-hidden="true" />Edit</Button
                            >
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </ListCard>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        editing === null
                            ? 'Add Subject Matter Expert'
                            : 'Edit Subject Matter Expert'
                    }}</DialogTitle>
                    <DialogDescription
                        >The name and position appear on the evaluation
                        form.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            maxlength="160"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="position">Position (optional)</Label>
                        <Input
                            id="position"
                            v-model="form.position"
                            maxlength="160"
                        />
                        <InputError :message="form.errors.position" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="organization"
                            >Office or organization (optional)</Label
                        >
                        <Input
                            id="organization"
                            v-model="form.organization"
                            maxlength="160"
                        />
                        <InputError :message="form.errors.organization" />
                    </div>
                    <div v-if="editing !== null" class="flex items-start gap-3">
                        <Checkbox
                            id="active"
                            class="mt-0.5"
                            :model-value="form.active"
                            @update:model-value="
                                (v) => (form.active = v === true)
                            "
                        />
                        <Label for="active" class="block leading-normal"
                            >Active
                            <span
                                class="block font-normal text-muted-foreground"
                                >Untick to stop offering this Subject Matter
                                Expert for new trainings. Past ratings are
                                kept.</span
                            ></Label
                        >
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button :loading="form.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
