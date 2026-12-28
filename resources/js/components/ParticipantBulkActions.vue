<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    CalendarClock,
    Check,
    ChevronsUpDown,
    CircleCheck,
} from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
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
import { NativeSelect } from '@/components/ui/native-select';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { reschedule, trainingStatus, transfer } from '@/routes/participants';
import { formatCount } from '@/lib/utils';

type Action = 'status' | 'transfer' | 'reschedule';

const props = defineProps<{
    trainingId: number;
    selectedIds: number[];
    /** Everyone matching the current tab and search, on every page. */
    total: number;
    filters: { q: string; status: string };
    trainingStatuses: string[];
    targets: { id: number; label: string; slots: number | null }[];
}>();

const emit = defineEmits<{ done: [] }>();

const TITLES: Record<Action, string> = {
    status: 'Update Training Status',
    transfer: "Transfer Participant's Training",
    reschedule: "Reschedule Participant's Training",
};

const action = ref<Action>('status');
const open = ref(false);
const pickerOpen = ref(false);
const scope = ref<'selected' | 'all'>('selected');
const form = useForm({
    status_training: '',
    training_id: '',
    start_date: '',
    end_date: '',
});

const count = computed(() =>
    scope.value === 'all' ? props.total : props.selectedIds.length,
);
const targetOptions = computed(() =>
    props.targets.map((t) => ({
        id: String(t.id),
        full: t.slots !== null && t.slots <= 0,
        text: `${t.label} (${
            t.slots === null
                ? 'no limit'
                : t.slots > 0
                  ? formatCount(t.slots) + ' slots'
                  : 'Full'
        })`,
    })),
);
const chosenTarget = computed(() =>
    targetOptions.value.find((t) => t.id === form.training_id),
);
const error = (key: string) => (form.errors as Record<string, string>)[key];

watch(
    () => form.start_date,
    (start) => {
        if (!form.end_date || form.end_date < start) form.end_date = start;
    },
);

function choose(next: Action) {
    action.value = next;
    scope.value =
        props.selectedIds.length || next === 'transfer' ? 'selected' : 'all';
    form.reset();
    form.clearErrors();
    open.value = true;
}

function submit() {
    const url = {
        status: trainingStatus(props.trainingId).url,
        transfer: transfer().url,
        reschedule: reschedule(props.trainingId).url,
    }[action.value];

    form.transform((data) =>
        action.value === 'transfer'
            ? {
                  participant_ids: props.selectedIds,
                  training_id: data.training_id,
              }
            : {
                  ...data,
                  ...(scope.value === 'all'
                      ? { all: true, ...props.filters }
                      : { ids: props.selectedIds }),
              },
    ).post(url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('done');
        },
    });
}
</script>

<template>
    <div class="flex shrink-0 items-center gap-2 sm:flex-wrap">
        <Button
            variant="outline"
            size="sm"
            :disabled="total === 0"
            @click="choose('status')"
        >
            <CircleCheck class="size-4" />
            Update Training Status
        </Button>
        <Button
            variant="outline"
            size="sm"
            :disabled="selectedIds.length === 0"
            @click="choose('transfer')"
        >
            <ArrowRightLeft class="size-4" />
            Transfer Training
        </Button>
        <Button
            variant="outline"
            size="sm"
            :disabled="total === 0"
            @click="choose('reschedule')"
        >
            <CalendarClock class="size-4" />
            Reschedule Date
        </Button>
    </div>

    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ TITLES[action] }}</DialogTitle>
                <DialogDescription>
                    <template v-if="action === 'status'"
                        >Only participants marked Completed can be issued a
                        certificate.</template
                    >
                    <template v-else-if="action === 'transfer'">
                        Each person's slot moves with them.
                        {{ selectedIds.length }} participant(s) selected.
                    </template>
                    <template v-else>
                        This changes the dates on these registrations only, not
                        the training itself. To move people to another schedule
                        of this course, use Transfer Training.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <form class="flex min-w-0 flex-col gap-4" @submit.prevent="submit">
                <div v-if="action !== 'transfer'" class="grid gap-2">
                    <Label for="scope">Apply to</Label>
                    <NativeSelect id="scope" v-model="scope">
                        <option
                            value="selected"
                            :disabled="selectedIds.length === 0"
                        >
                            Selected participants ({{ selectedIds.length }})
                        </option>
                        <option value="all">
                            Everyone in this list{{
                                filters.status || filters.q
                                    ? ', as filtered'
                                    : ''
                            }}
                            ({{ total.toLocaleString() }})
                        </option>
                    </NativeSelect>
                    <InputError :message="error('ids')" />
                </div>

                <div v-if="action === 'status'" class="grid gap-2">
                    <Label for="status_training">Select the new status</Label>
                    <NativeSelect
                        id="status_training"
                        v-model="form.status_training"
                        required
                    >
                        <option value="" disabled>Select status...</option>
                        <option
                            v-for="status in trainingStatuses"
                            :key="status"
                            :value="status"
                        >
                            {{ status }}
                        </option>
                    </NativeSelect>
                    <InputError :message="error('status_training')" />
                </div>

                <div v-else-if="action === 'transfer'" class="grid gap-2">
                    <Label for="training_id"
                        >Select New Training to Transfer</Label
                    >
                    <Popover v-model:open="pickerOpen" modal>
                        <PopoverTrigger as-child>
                            <Button
                                id="training_id"
                                type="button"
                                variant="outline"
                                role="combobox"
                                :aria-expanded="pickerOpen"
                                class="h-auto min-h-9 w-full min-w-0 justify-between bg-card px-3 text-left font-normal whitespace-normal"
                                :class="{
                                    'text-muted-foreground': !chosenTarget,
                                }"
                            >
                                {{ chosenTarget?.text ?? 'Select training...' }}
                                <ChevronsUpDown class="size-4 opacity-50" />
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent
                            class="w-(--reka-popover-trigger-width) p-0"
                        >
                            <Command v-model="form.training_id">
                                <CommandInput
                                    placeholder="Search trainings..."
                                    aria-label="Search trainings"
                                />
                                <CommandList class="max-h-60">
                                    <CommandEmpty>No match.</CommandEmpty>
                                    <CommandGroup
                                        ><CommandItem
                                            v-for="t in targetOptions"
                                            :key="t.id"
                                            :value="t.id"
                                            :disabled="t.full"
                                            class="justify-between"
                                            @select="pickerOpen = false"
                                        >
                                            {{ t.text }}
                                            <Check
                                                v-if="t.id === form.training_id"
                                            /> </CommandItem
                                    ></CommandGroup>
                                </CommandList>
                            </Command>
                        </PopoverContent>
                    </Popover>
                    <InputError
                        :message="
                            error('training_id') ??
                            error('newTrainingId') ??
                            error('participant_ids')
                        "
                    />
                </div>

                <div v-else class="grid items-start gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="start_date">Start Date</Label>
                        <Input
                            id="start_date"
                            v-model="form.start_date"
                            type="date"
                            required
                        />
                        <InputError :message="error('start_date')" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="end_date">End Date</Label>
                        <Input
                            id="end_date"
                            v-model="form.end_date"
                            type="date"
                            :min="form.start_date"
                            required
                        />
                        <InputError :message="error('end_date')" />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :loading="form.processing"
                        :disabled="
                            count === 0 ||
                            (action === 'transfer' && !form.training_id)
                        "
                    >
                        {{
                            {
                                status: 'Update',
                                transfer: 'Transfer',
                                reschedule: 'Reschedule',
                            }[action]
                        }}
                        {{
                            (action === 'transfer'
                                ? selectedIds.length
                                : count
                            ).toLocaleString()
                        }}
                        participant(s)
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
