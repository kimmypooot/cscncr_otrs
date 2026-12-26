<script setup lang="ts">
import type { RefundStep } from '@/lib/refunds';

/** The steps a refund went through, first to last. */
defineProps<{ steps: RefundStep[] }>();
</script>

<template>
    <ol class="grid gap-3 border-l-2 pl-4">
        <li v-for="(step, i) in steps" :key="i">
            <b class="font-semibold">{{ step.label }}</b>
            <span class="ml-2 text-sm text-muted-foreground">
                {{ step.at }}<template v-if="step.by">, {{ step.by }}</template>
            </span>
            <p v-if="step.remark" class="wrap-anywhere whitespace-pre-line">
                {{ step.remark }}
            </p>
        </li>
    </ol>
</template>
