<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Lock, Pencil, Plus, Search, Trash2, TriangleAlert } from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    destroy as officerDestroy,
    store as officerStore,
    update as officerUpdate,
} from '@/routes/collecting-officers';

interface OfficerRow {
    id: number;
    name: string;
    position: string;
    location: string;
    locationLabel: string;
    /** Participant rows whose receipt names this officer. */
    references: number;
    /** The same person is also listed for another office. */
    sharedWithAnotherEntry: boolean;
    canDelete: boolean;
    renameNeedsConsent: boolean;
}

const props = defineProps<{
    officers: OfficerRow[];
    unmatched: { name: string; participants: number }[];
    offices: { code: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const search = ref('');

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (term === '') {
        return props.officers;
    }

    return props.officers.filter((officer) =>
        [
            officer.name,
            officer.position,
            officer.location,
            officer.locationLabel,
        ]
            .join(' ')
            .toLowerCase()
            .includes(term),
    );
});

const totalReferences = computed(() =>
    props.unmatched.reduce((sum, row) => sum + row.participants, 0),
);

// ---------------------------------------------------------------- add / edit

const dialogOpen = ref(false);
const editing = ref<OfficerRow | null>(null);

const form = useForm({
    name: '',
    position: '',
    location: '',
    rewrite_references: false,
});

function openAdd() {
    editing.value = null;
    form.defaults({
        name: '',
        position: '',
        location: '',
        rewrite_references: false,
    });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(officer: OfficerRow) {
    editing.value = officer;
    form.defaults({
        name: officer.name,
        position: officer.position,
        location: officer.location,
        rewrite_references: false,
    });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

/**
 * The name is the link to the receipts, so changing it is the one edit with a
 * consequence outside this table. The warning appears only once the field has
 * actually been changed away from the stored value, and only for an officer
 * whose name no other entry carries — the server applies exactly this test.
 */
const renamingAwayFromReferences = computed(() => {
    const officer = editing.value;

    if (officer === null || !officer.renameNeedsConsent) {
        return false;
    }

    return form.name.trim().toUpperCase() !== officer.name.trim().toUpperCase();
});

function submit() {
    if (editing.value === null) {
        form.post(officerStore().url, {
            preserveScroll: true,
            onSuccess: () => (dialogOpen.value = false),
        });

        return;
    }

    form.put(officerUpdate(editing.value.id).url, {
        preserveScroll: true,
        onSuccess: () => (dialogOpen.value = false),
    });
}

// ------------------------------------------------------------------- deleting

const deleting = ref<OfficerRow | null>(null);

function confirmDelete() {
    const officer = deleting.value;

    if (officer === null) {
        return;
    }

    useForm({}).delete(officerDestroy(officer.id).url, {
        preserveScroll: true,
        onFinish: () => (deleting.value = null),
    });
}
</script>

<template>
    <Head title="Collecting officers" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Collecting officers"
            text="Staff allowed to receive payments. You choose one of them when recording a payment, and the name is printed on the receipt."
        >
            <Button @click="openAdd">
                <Plus class="size-4" />
                Add officer
            </Button>
        </PageHeader>

        <!--
            Receipts naming an officer this list no longer holds. These are real
            and historical — the legacy delete endpoint removed officers with an
            unconditional DELETE — so the panel is shown, not hidden behind a
            toggle. Re-adding an entry with a matching name reconciles them.
        -->
        <Alert v-if="unmatched.length > 0" variant="destructive">
            <TriangleAlert class="size-4" />
            <AlertTitle>
                {{ totalReferences.toLocaleString() }} participant record(s)
                name an officer who is not on this list
            </AlertTitle>
            <AlertDescription>
                <ul class="mt-1 list-inside list-disc">
                    <li v-for="row in unmatched" :key="row.name">
                        {{ row.name }}:
                        {{ row.participants.toLocaleString() }} record(s)
                    </li>
                </ul>
                <p class="mt-2">
                    Their receipts still name a real officer, but this system
                    can no longer say who that was. Adding an entry with the
                    same spelling reconnects them.
                </p>
            </AlertDescription>
        </Alert>

        <ListCard
            v-model:search="search"
            placeholder="Name, position, or office"
            label="Search collecting officers"
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead class="max-lg:hidden">Position</TableHead>
                        <TableHead>Office</TableHead>
                        <TableHead class="text-right max-lg:hidden"
                            >On receipts</TableHead
                        >
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="filtered.length === 0" :colspan="5"
                        ><EmptyState
                            :kind="search ? 'search' : 'nothing'"
                            :title="
                                search
                                    ? 'No officer matches that search'
                                    : 'No collecting officers have been added yet'
                            "
                            ><Button
                                v-if="search"
                                variant="outline"
                                @click="search = ''"
                                >Clear search</Button
                            ><Button v-else @click="openAdd"
                                ><Plus aria-hidden="true" />Add officer</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="officer in filtered" :key="officer.id">
                        <TableCell>
                            <b class="font-semibold">{{ officer.name }}</b>
                            <p
                                v-if="officer.sharedWithAnotherEntry"
                                class="text-sm text-muted-foreground"
                            >
                                Also listed for another office
                            </p>
                        </TableCell>
                        <TableCell class="max-lg:hidden">{{
                            officer.position
                        }}</TableCell>
                        <TableCell>
                            {{ officer.location }}
                            <p class="text-sm text-muted-foreground">
                                {{ officer.locationLabel }}
                            </p>
                        </TableCell>
                        <TableCell class="text-right max-lg:hidden">
                            <Badge
                                v-if="officer.references > 0"
                                variant="secondary"
                            >
                                {{ officer.references.toLocaleString() }}
                            </Badge>
                            <span v-else class="text-muted-foreground">—</span>
                        </TableCell>
                        <TableCell class="text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :aria-label="'Edit ' + officer.name"
                                    @click="openEdit(officer)"
                                >
                                    <Pencil aria-hidden="true" />Edit
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :aria-label="'Delete ' + officer.name"
                                    :disabled="!officer.canDelete"
                                    :title="
                                        officer.canDelete
                                            ? 'Delete'
                                            : 'Cannot be deleted. Receipts name this officer, and no other entry has the same name'
                                    "
                                    @click="deleting = officer"
                                >
                                    <component
                                        :is="officer.canDelete ? Trash2 : Lock"
                                        aria-hidden="true"
                                    />Delete
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <template #footer
                >Showing {{ filtered.length }} of
                {{ officers.length }} officers</template
            >
        </ListCard>

        <p class="max-w-[80ch] text-sm text-muted-foreground">
            "On receipts" counts the participant records naming this officer. An
            officer who is on a receipt and listed only once is locked and
            cannot be deleted, so every receipt keeps its officer.
        </p>

        <!-- Add / edit -->
        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editing
                                ? 'Edit Collecting Officer'
                                : 'Add Collecting Officer'
                        }}
                    </DialogTitle>
                    <DialogDescription v-if="editing">
                        {{ editing.name }}, {{ editing.locationLabel }}
                    </DialogDescription>
                </DialogHeader>

                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="name">Name of Collecting Officer</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            maxlength="64"
                            autofocus
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="position">Position</Label>
                        <Input
                            id="position"
                            v-model="form.position"
                            maxlength="64"
                        />
                        <p
                            v-if="form.errors.position"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.position }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="location">Select FO</Label>
                        <Select v-model="form.location">
                            <SelectTrigger id="location">
                                <SelectValue
                                    placeholder="Select Field Office"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="office in offices"
                                    :key="office.code"
                                    :value="office.code"
                                >
                                    {{ office.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="form.errors.location"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.location }}
                        </p>
                    </div>

                    <Alert
                        v-if="renamingAwayFromReferences"
                        variant="destructive"
                    >
                        <TriangleAlert class="size-4" />
                        <AlertTitle>
                            {{ editing?.references.toLocaleString() }}
                            receipt(s) name "{{ editing?.name }}"
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                No other entry carries that name, so renaming it
                                here would leave those records naming an officer
                                this system can no longer identify.
                            </p>
                            <label class="mt-3 flex items-start gap-2">
                                <Checkbox
                                    :model-value="form.rewrite_references"
                                    @update:model-value="
                                        (v) =>
                                            (form.rewrite_references =
                                                v === true)
                                    "
                                />
                                <span class="text-sm">
                                    Also correct the receipts: update all
                                    {{ editing?.references.toLocaleString() }}
                                    participant record(s) to the new name. Do
                                    this to fix a misspelling. For a genuine
                                    change of name, add a new entry instead and
                                    leave this one as the historical record.
                                </span>
                            </label>
                        </AlertDescription>
                    </Alert>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialogOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                form.processing ||
                                (renamingAwayFromReferences &&
                                    !form.rewrite_references)
                            "
                        >
                            {{ editing ? 'Update' : 'Save' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete -->
        <AlertDialog
            :open="deleting !== null"
            @update:open="(v) => !v && (deleting = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle
                        >Remove {{ deleting?.name }}?</AlertDialogTitle
                    >
                    <AlertDialogDescription>
                        <template v-if="deleting && deleting.references > 0">
                            {{ deleting.references.toLocaleString() }}
                            participant record(s) name {{ deleting.name }}, but
                            the same name is listed for another office, so those
                            receipts keep resolving. This entry only stops
                            {{ deleting.locationLabel }} offering them for new
                            payments.
                        </template>
                        <template v-else>
                            No participant record names this officer, so nothing
                            else changes.
                        </template>
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDelete"
                        >Remove</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
