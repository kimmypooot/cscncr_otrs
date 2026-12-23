<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { Card } from '@/components/ui/card';

defineProps<{
    label: string;
    value: string | number;
    icon: LucideIcon;
    tone?: 'success' | 'warning' | 'danger';
    note?: string;
}>();

const TONES = {
    default: 'bg-accent text-accent-foreground',
    success: 'bg-success text-success-foreground',
    warning: 'bg-warning text-warning-foreground',
    danger: 'bg-destructive/10 text-destructive',
};
</script>

<template>
    <Card class="flex-row items-center gap-4 px-5 py-5">
        <span
            class="flex size-12 shrink-0 items-center justify-center rounded-full"
            :class="TONES[tone ?? 'default']"
        >
            <component :is="icon" class="size-6" aria-hidden="true" />
        </span>
        <div class="min-w-0">
            <p class="text-sm font-medium text-muted-foreground">{{ label }}</p>
            <p class="text-2xl font-bold tabular-nums">{{ value }}</p>
            <p v-if="note" class="text-sm text-muted-foreground">{{ note }}</p>
        </div>
    </Card>
</template>
