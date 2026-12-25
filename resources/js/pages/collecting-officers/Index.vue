<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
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
import { Card, CardContent } from '@/components/ui/card';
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
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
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
    <Head title="Manage Collecting Officer" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Manage Collecting Officer
                </h1>
                <p class="text-sm text-muted-foreground">
                    CSC staff authorised to receive training payments. Their
                    names are written onto participant records and printed on
                    receipts.
                </p>
            </div>
            <Button size="sm" @click="openAdd">
                <Plus class="size-4" />
                Add Collecting Officer
            </Button>
        </div>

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
                        {{ row.name }} —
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

        <div class="relative max-w-sm">
            <Search
                class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
            />
            <Input
                v-model="search"
                placeholder="Name, position, or office"
                class="pl-8"
            />
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>RO/FO</TableHead>
                            <TableHead>Name of Collecting Officer</TableHead>
                            <TableHead>Position</TableHead>
                            <TableHead class="text-right"
                                >On receipts</TableHead
                            >
                            <TableHead class="text-right">Action</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="filtered.length === 0" :colspan="5">
                            <template v-if="search"
                                >No officer matches that search.</template
                            >
                            <template v-else
                                >No collecting officers have been added
                                yet.</template
                            >
                        </TableEmpty>
                        <TableRow v-for="officer in filtered" :key="officer.id">
                            <TableCell>
                                <span class="font-medium">{{
                                    officer.location
                                }}</span>
                                <p class="text-xs text-muted-foreground">
                                    {{ officer.locationLabel }}
                                </p>
                            </TableCell>
                            <TableCell>
                                <span class="font-medium">{{
                                    officer.name
                                }}</span>
                                <p
                                    v-if="officer.sharedWithAnotherEntry"
                                    class="text-xs text-muted-foreground"
                                >
                                    Also listed for another office
                                </p>
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ officer.position }}
                            </TableCell>
                            <TableCell class="text-right">
                                <Badge
                                    v-if="officer.references > 0"
                                    variant="secondary"
                                >
                                    {{ officer.references.toLocaleString() }}
                                </Badge>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label="Edit"
                                        @click="openEdit(officer)"
                                    >
                                        <Pencil class="size-3.5" />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label="Delete"
                                        :disabled="!officer.canDelete"
                                        :title="
                                            officer.canDelete
                                                ? 'Delete'
                                                : 'Cannot be deleted — receipts name this officer and no other entry carries the name'
                                        "
                                        @click="deleting = officer"
                                    >
                                        <Lock
                                            v-if="!officer.canDelete"
                                            class="size-3.5"
                                        />
                                        <Trash2 v-else class="size-3.5" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <p class="text-xs text-muted-foreground">
            "On receipts" counts participant records naming this officer. An
            officer who is named on a receipt and listed only once cannot be
            deleted — removing them would leave those receipts naming somebody
            this system can no longer identify.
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
                        {{ editing.name }} — {{ editing.locationLabel }}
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
                                    Also correct the receipts — update all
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
