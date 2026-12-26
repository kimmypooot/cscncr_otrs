<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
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
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import { show, update, updatePerson } from '@/routes/participants';

type Values = Record<string, string | number | null>;

/** The legacy "Update Participant" window. Payment has its own card. */
const props = defineProps<{
    id: number;
    record: Values;
    choices: Record<string, string[]>;
    /** Empty for a field office, which cannot move someone to another office. */
    offices: { code: string; label: string }[];
    /** Opens at once, without its own button. */
    autoOpen?: boolean;
    /** Set when the form corrects the person on all these trainings, not one. */
    person?: {
        email: string;
        trainings: number;
        finished: number;
        others: number;
    };
    /** Set when the form is about this one training, not the person. */
    training?: { name: string; date: string | null };
}>();
const emit = defineEmits<{ close: [] }>();

/** The same list as ParticipantService::CORRECTIONS. */
const CORRECTIONS = ['fname', 'mname', 'lname', 'email', 'mobileno'];

const PER_TRAINING = [
    'status_training',
    'prime_hrm_discount',
    'email',
    'positiontitle',
    'agency_name',
    'remarks',
];

const REQUIRED = ['fname', 'lname', 'email', 'age'];

const fields = computed<
    { name: string; label: string; max?: number; options?: string[] }[]
>(() => [
    { name: 'fname', label: 'First Name', max: 64 },
    { name: 'mname', label: 'Middle Initial', max: 64 },
    { name: 'lname', label: 'Last Name', max: 64 },
    { name: 'email', label: 'Email Address', max: 64 },
    { name: 'age', label: 'Age' },
    { name: 'gender', label: 'Sex', options: props.choices.genders },
    {
        name: 'civilstatus',
        label: 'Civil Status',
        options: props.choices.civil_statuses,
    },
    { name: 'mobileno', label: 'Contact No.', max: 16 },
    { name: 'positiontitle', label: 'Position Title', max: 254 },
    {
        name: 'position_level',
        label: 'Position Level',
        options: props.choices.position_levels,
    },
    {
        name: 'employment_status',
        label: 'Nature of Appointment',
        options: props.choices.employment_statuses,
    },
    { name: 'sector', label: 'Sector', options: props.choices.sectors },
    { name: 'agency_name', label: 'Agency/Office', max: 254 },
    { name: 'agency_unit', label: 'Agency Unit/Division', max: 254 },
    { name: 'agency_address', label: 'Agency Address', max: 254 },
    { name: 'home_address', label: 'Home Address', max: 254 },
    { name: 'food_restrictions', label: 'Food Restrictions', max: 254 },
    { name: 'remarks', label: 'Remarks', max: 254 },
    {
        name: 'status_training',
        label: 'Status of Training',
        options: props.choices.training_statuses,
    },
    {
        name: 'prime_hrm_discount',
        label: 'PRIME-HRM 20% Discount',
        options: ['No', 'Yes'],
    },
]);

const shown = computed(() => {
    if (props.training) {
        return PER_TRAINING.map((name) =>
            fields.value.find((field) => field.name === name)!,
        );
    }

    // Finished trainings take corrections only, so with nothing else there is no more to show.
    return fields.value.filter(
        ({ name }) =>
            !props.person ||
            (name in props.record &&
                (props.person.finished < props.person.trainings ||
                    CORRECTIONS.includes(name))),
    );
});

const open = ref(false);
const form = useForm<Values>({});

/** Older records hold values no longer on the lists; keep them selectable. */
function optionsFor(field: { name: string; options?: string[] }) {
    const current = String(props.record[field.name] ?? '');

    return current === '' || field.options!.includes(current)
        ? field.options!
        : [current, ...field.options!];
}

const original = computed<Values>(() => ({
    ...Object.fromEntries(
        Object.entries(props.record).map(([key, value]) => [key, value ?? '']),
    ),
    // Stored as 'HRep' in places; the list uses 'HREP'.
    location: String(props.record.location ?? '')
        .trim()
        .toUpperCase(),
}));

const values = ref<Values>({});

function edit() {
    values.value = { ...original.value };
    form.clearErrors();
    open.value = true;
}

onMounted(() => props.autoOpen && edit());
watch(open, (isOpen) => !isOpen && emit('close'));

function submit() {
    // Only what changed: an old value no longer on a list must not block the rest.
    form.transform(() =>
        Object.fromEntries(
            Object.entries(values.value).filter(
                ([key, value]) => String(value) !== String(original.value[key]),
            ),
        ),
    ).put((props.person ? updatePerson : update)(props.id).url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Button v-if="!autoOpen" variant="outline" @click="edit">
        <Pencil aria-hidden="true" />
        Edit details
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere">{{
                    training ? `Edit ${training.name}` : 'Update Participant'
                }}</DialogTitle>
                <DialogDescription v-if="person">
                    <template v-if="person.trainings === 1"
                        >Changes this person's one training</template
                    ><template v-else
                        >Changes all {{ person.trainings }} trainings of this
                        person</template
                    >{{ person.email ? ` under ${person.email}` : '' }}.
                    <template v-if="person.finished">
                        {{
                            person.finished === person.trainings
                                ? 'All are finished, so only the name, email and contact number can be corrected here.'
                                : `${person.finished} finished: only the name, email and contact number change there.`
                        }}
                    </template>
                    <template v-if="person.others">
                        {{ person.others }} more under this name used another
                        email address and will not change. To correct those,
                        open Details and click the training's name.
                    </template>
                </DialogDescription>
                <DialogDescription v-else-if="training">
                    {{ record.lname }}, {{ record.fname
                    }}{{ training.date ? `, ${training.date}` : '' }}. Changes
                    this training only.
                </DialogDescription>
                <DialogDescription v-else
                    >Payment details are updated in the Payment section of the
                    participant's record.</DialogDescription
                >
            </DialogHeader>
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <div
                    v-for="field in shown"
                    :key="field.name"
                    class="grid content-start gap-1.5"
                >
                    <Label :for="`edit_${field.name}`">{{ field.label }}</Label>
                    <NativeSelect
                        v-if="field.options"
                        :id="`edit_${field.name}`"
                        v-model="values[field.name]"
                        class="w-full"
                    >
                        <NativeSelectOption
                            v-if="!original[field.name]"
                            value=""
                            >Select</NativeSelectOption
                        >
                        <NativeSelectOption
                            v-for="option in optionsFor(field)"
                            :key="option"
                            :value="option"
                        >
                            {{ option }}
                        </NativeSelectOption>
                    </NativeSelect>
                    <Input
                        v-else
                        :id="`edit_${field.name}`"
                        v-model="values[field.name] as string"
                        :type="
                            field.name === 'age'
                                ? 'number'
                                : field.name === 'email'
                                  ? 'email'
                                  : 'text'
                        "
                        :maxlength="field.max"
                        :required="REQUIRED.includes(field.name)"
                    />
                    <InputError :message="form.errors[field.name]" />
                </div>

                <div
                    v-if="offices.length && !person"
                    class="grid content-start gap-1.5 sm:col-span-2"
                >
                    <Label for="edit_location">CSC Field Office</Label>
                    <NativeSelect
                        id="edit_location"
                        v-model="values.location"
                        class="w-full"
                    >
                        <NativeSelectOption v-if="!original.location" value=""
                            >Select</NativeSelectOption
                        >
                        <NativeSelectOption
                            v-for="office in offices"
                            :key="office.code"
                            :value="office.code"
                        >
                            {{ office.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                    <InputError :message="form.errors.location" />
                </div>

                <p
                    v-if="training"
                    class="text-sm text-muted-foreground sm:col-span-2"
                >
                    To change the payment, open the
                    <Link :href="show(id)" class="text-primary underline"
                        >full record</Link
                    >.
                </p>

                <DialogFooter class="sm:col-span-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Save Changes</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
