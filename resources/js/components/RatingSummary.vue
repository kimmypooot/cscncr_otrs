<script setup lang="ts">
import { rating, type RatingSummary } from '@/lib/ratings';

/** How a speaker was rated: each statement's average, then the comments. */
defineProps<{
    statements: Record<string, string>;
    summary: RatingSummary;
}>();
</script>

<template>
    <div class="grid gap-4">
        <dl class="grid gap-3">
            <div v-for="(statement, key) in statements" :key="key">
                <div class="flex items-baseline justify-between gap-4">
                    <dt>{{ statement }}</dt>
                    <dd class="font-semibold tabular-nums">
                        {{ rating(summary.averages[key]) }}
                    </dd>
                </div>
                <div
                    class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-accent"
                    aria-hidden="true"
                >
                    <div
                        class="h-full rounded-full bg-primary"
                        :style="{
                            width:
                                ((summary.averages[key] ?? 0) / 5) * 100 + '%',
                        }"
                    />
                </div>
            </div>
        </dl>
        <details v-if="summary.comments.length">
            <summary class="cursor-pointer font-medium text-primary">
                Comments ({{ summary.comments.length }})
            </summary>
            <ul class="mt-2 list-disc space-y-1.5 pl-5">
                <li
                    v-for="(comment, i) in summary.comments"
                    :key="i"
                    class="wrap-anywhere whitespace-pre-line"
                >
                    {{ comment }}
                </li>
            </ul>
        </details>
    </div>
</template>
