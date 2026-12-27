<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { ArrowLeft, Pencil, Plus, Search, Trash2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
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
import { dashboard } from '@/routes';
import { index as programmesIndex } from '@/routes/programmes';
import { destroy, store, update } from '@/routes/training-names';

interface TrainingName {
    id: number;
    name: string;
}

const props = defineProps<{ names: TrainingName[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const search = ref('');
const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.names.filter((entry) =>
        entry.name.toLowerCase().includes(term),
    );
});

const dialogOpen = ref(false);
const editing = ref<TrainingName | null>(null);
const deleting = ref<TrainingName | null>(null);
const form = useForm({ name: '' });

function open(entry: TrainingName | null) {
    editing.value = entry;
    form.name = entry?.name ?? '';
    form.clearErrors();
    dialogOpen.value = true;
}

function submit() {
    form.submit(editing.value ? update(editing.value.id) : store(), {
        preserveScroll: true,
        onSuccess: () => (dialogOpen.value = false),
    });
}

function confirmDelete() {
    if (deleting.value) {
        router.delete(destroy(deleting.value.id).url, { preserveScroll: true });
    }

    deleting.value = null;
}
</script>

<template>
    <Head title="Training names" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Training names"
            text="The names you can choose when adding a training. Changes here do not affect trainings already created."
            :back="{
                title: 'Manage Trainings',
                href: programmesIndex().url,
            }"
        >
            <Button @click="open(null)">
                <Plus class="size-4" />
                Add name
            </Button>
        </PageHeader>

        <ListCard
            v-model:search="search"
            placeholder="Training name"
            label="Search training names"
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Training name</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="filtered.length === 0" :colspan="2"
                        ><EmptyState
                            :kind="names.length ? 'search' : 'nothing'"
                            :title="
                                names.length
                                    ? 'No training name found'
                                    : 'No training names yet'
                            "
                            ><Button
                                v-if="names.length"
                                variant="outline"
                                @click="search = ''"
                                >Clear search</Button
                            ><Button v-else @click="open(null)"
                                ><Plus aria-hidden="true" />Add name</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="entry in filtered" :key="entry.id">
                        <TableCell class="whitespace-normal">{{
                            entry.name
                        }}</TableCell>
                        <TableCell class="text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :aria-label="'Edit ' + entry.name"
                                    @click="open(entry)"
                                    ><Pencil aria-hidden="true" />Edit</Button
                                >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :aria-label="'Delete ' + entry.name"
                                    @click="deleting = entry"
                                    ><Trash2 aria-hidden="true" />Delete</Button
                                >
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <template #footer
                >Showing {{ filtered.length }} of
                {{ names.length }} names</template
            >
        </ListCard>

        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit Training Name' : 'Add Training Name'
                    }}</DialogTitle>
                    <DialogDescription
                        >This name will be offered when adding a
                        training.</DialogDescription
                    >
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="training_name">Training Name</Label>
                        <Input
                            id="training_name"
                            v-model="form.name"
                            maxlength="254"
                            placeholder="Enter Training Name"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialogOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">
                            {{
                                editing
                                    ? 'Update Training Name'
                                    : 'Add Training Name'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <AlertDialog
            :open="deleting !== null"
            @update:open="(v) => !v && (deleting = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete Training Name</AlertDialogTitle>
                    <AlertDialogDescription>
                        "{{ deleting?.name }}" will no longer be offered.
                        Trainings already using it are not changed.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDelete"
                        >Delete</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
