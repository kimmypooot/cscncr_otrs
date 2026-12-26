<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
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
import { update } from '@/routes/participants';

type Values = Record<string, string | number | null>;

/** The legacy "Update Participant" window. Payment has its own card. */
const props = defineProps<{
    id: number;
    record: Values;
    choices: Record<string, string[]>;
    /** Empty for a field office, which cannot move someone to another office. */
    offices: { code: string; label: string }[];
}>();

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

function submit() {
    // Only what changed: an old value no longer on a list must not block the rest.
    form.transform(() =>
        Object.fromEntries(
            Object.entries(values.value).filter(
                ([key, value]) =>
                    REQUIRED.includes(key) ||
                    String(value) !== String(original.value[key]),
            ),
        ),
    ).put(update(props.id).url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Button variant="outline" @click="edit">
        <Pencil aria-hidden="true" />
        Edit details
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>Update Participant</DialogTitle>
                <DialogDescription
                    >Payment details are updated in the Payment
                    section.</DialogDescription
                >
            </DialogHeader>
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <div
                    v-for="field in fields"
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
                    v-if="offices.length"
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
