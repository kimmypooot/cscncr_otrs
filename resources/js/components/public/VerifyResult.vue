<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';

/** One look for every verification result: what it is, in words and colour, then the details to compare. */
defineProps<{
    icon: LucideIcon;
    tone: 'good' | 'past' | 'warn' | 'bad';
    title: string;
    text: string;
    fields?: { label: string; value: string }[];
}>();

const TONES = {
    good: 'bg-success text-success-foreground',
    past: 'bg-muted text-foreground',
    warn: 'bg-warning text-warning-foreground',
    bad: 'bg-[#b4121b] text-white',
};
</script>

<template>
    <div class="relative page-width -mt-14 pb-20">
        <div class="max-w-3xl overflow-hidden rounded-2xl border bg-card">
            <div class="flex items-center gap-4 p-6" :class="TONES[tone]">
                <component
                    :is="icon"
                    class="size-12 shrink-0"
                    stroke-width="1.5"
                    aria-hidden="true"
                />
                <div>
                    <h2 class="text-[1.375rem] leading-tight font-semibold">
                        {{ title }}
                    </h2>
                    <p>{{ text }}</p>
                </div>
            </div>
            <dl v-if="fields" class="divide-y px-6">
                <div
                    v-for="field in fields"
                    :key="field.label"
                    class="grid gap-x-6 py-3.5 sm:grid-cols-[220px_1fr]"
                >
                    <dt class="text-muted-foreground">{{ field.label }}</dt>
                    <dd class="font-medium wrap-anywhere">{{ field.value }}</dd>
                </div>
            </dl>
            <div
                class="space-y-3 p-6 text-muted-foreground"
                :class="fields ? 'border-t' : ''"
            >
                <slot />
            </div>
        </div>
    </div>
</template>
