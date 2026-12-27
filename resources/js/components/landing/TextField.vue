<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

defineProps<{
    id: string;
    label: string;
    max: number;
    /** More than one line of room. */
    rows?: number;
    hint?: string;
    optional?: boolean;
    error?: string;
}>();
const text = defineModel<string>({ required: true });
</script>

<template>
    <div class="grid gap-2">
        <Label :for="id">{{ label }}</Label>
        <Textarea
            v-if="rows"
            :id="id"
            v-model="text"
            :rows="rows"
            :maxlength="max"
            :required="!optional"
            :aria-describedby="hint ? id + '-hint' : undefined"
        />
        <Input
            v-else
            :id="id"
            v-model="text"
            :maxlength="max"
            :required="!optional"
            :aria-describedby="hint ? id + '-hint' : undefined"
        />
        <p v-if="hint" :id="id + '-hint'" class="text-sm text-muted-foreground">
            {{ hint }}
        </p>
        <InputError :message="error" />
    </div>
</template>
