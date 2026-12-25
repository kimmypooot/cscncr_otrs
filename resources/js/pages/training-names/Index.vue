<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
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
import { Card, CardContent } from '@/components/ui/card';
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
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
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
    <Head title="Manage Training Names" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <Button variant="ghost" size="sm" class="self-start" as-child>
            <Link :href="programmesIndex()">
                <ArrowLeft class="size-4" />
                Back to Manage Trainings
            </Link>
        </Button>

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Manage Training Names
                </h1>
                <p class="text-sm text-muted-foreground">
                    The names offered when adding a training. Changes here do
                    not affect trainings already created.
                </p>
            </div>
            <Button size="sm" @click="open(null)">
                <Plus class="size-4" />
                Add Training Name
            </Button>
        </div>

        <div class="relative max-w-sm">
            <Search
                class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
            />
            <Input
                v-model="search"
                placeholder="Training name"
                aria-label="Search training names"
                class="pl-8"
            />
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Training Name</TableHead>
                            <TableHead class="text-right">Action</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="filtered.length === 0" :colspan="2"
                            >No training name found.</TableEmpty
                        >
                        <TableRow v-for="entry in filtered" :key="entry.id">
                            <TableCell class="whitespace-normal">{{
                                entry.name
                            }}</TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        @click="open(entry)"
                                    >
                                        <Pencil class="size-3.5" />
                                        <span class="sr-only"
                                            >Edit {{ entry.name }}</span
                                        >
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        @click="deleting = entry"
                                    >
                                        <Trash2 class="size-3.5" />
                                        <span class="sr-only"
                                            >Delete {{ entry.name }}</span
                                        >
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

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
