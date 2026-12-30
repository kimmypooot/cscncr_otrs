<script setup lang="ts">
import InputError from "@/components/InputError.vue";
import { SCALE } from "@/lib/ratings";

/** One statement of the evaluation, answered on the five-point scale. */
defineProps<{
    name: string;
    statement: string;
    error?: string;
}>();
const value = defineModel<number | string | null>();
</script>

<template>
    <fieldset :data-missing="error ? '' : undefined">
        <legend class="mb-2 font-medium">{{ statement }}</legend>
        <div class="grid gap-1.5 sm:grid-cols-5">
            <label
                v-for="option in SCALE"
                :key="option.value"
                class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-sm hover:bg-accent has-checked:border-primary has-checked:bg-accent has-checked:font-medium has-focus-visible:ring-3 has-focus-visible:ring-ring sm:flex-col sm:justify-center sm:text-center"
            >
                <input
                    v-model="value"
                    type="radio"
                    class="size-4 shrink-0 accent-primary"
                    :name="name"
                    :value="option.value"
                    :aria-describedby="error ? `${name}-error` : undefined"
                />{{ option.label }}
            </label>
        </div>
        <InputError :id="`${name}-error`" class="mt-1.5" :message="error" />
    </fieldset>
</template>
