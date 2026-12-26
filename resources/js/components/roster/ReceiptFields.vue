<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';

/** The official receipt: its number, its date and who received the money. */
defineProps<{
    officers: string[];
    errors: Partial<Record<string, string>>;
    required?: boolean;
}>();

const orno = defineModel<string>('orno', { required: true });
const ordate = defineModel<string>('ordate', { required: true });
const officer = defineModel<string>('officer', { required: true });
</script>

<template>
    <div class="grid gap-4">
        <div class="grid grid-cols-2 items-start gap-3">
            <div class="grid gap-1.5">
                <Label for="orno">OR No.</Label>
                <Input
                    id="orno"
                    v-model="orno"
                    maxlength="12"
                    :required="required"
                />
                <InputError :message="errors.orno" />
            </div>
            <div class="grid gap-1.5">
                <Label for="ordate">Date of OR</Label>
                <Input
                    id="ordate"
                    v-model="ordate"
                    type="date"
                    :required="required"
                />
                <InputError :message="errors.ordate" />
            </div>
        </div>
        <div class="grid gap-1.5">
            <Label for="collecting_officer">Collecting officer</Label>
            <NativeSelect
                id="collecting_officer"
                v-model="officer"
                class="w-full"
            >
                <option value="">Select</option>
                <option v-for="name in officers" :key="name" :value="name">
                    {{ name }}
                </option>
            </NativeSelect>
            <InputError :message="errors.collecting_officer" />
        </div>
    </div>
</template>
