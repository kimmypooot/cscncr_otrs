<script setup lang="ts">
import { computed } from 'vue';

/** How much of a file has been sent. Pass a form's own progress. */
const props = defineProps<{
    progress?: { percentage?: number } | null;
}>();
const percent = computed(() => Math.round(props.progress?.percentage ?? 0));
</script>

<template>
    <div v-if="progress" class="mt-3 grid gap-1.5 text-sm">
        <span>{{
            percent < 100 ? `Uploading, ${percent}%` : 'Almost done'
        }}</span>
        <div
            role="progressbar"
            aria-label="File upload"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-valuenow="percent"
            class="h-2 overflow-hidden rounded-full bg-accent"
        >
            <div
                class="h-full rounded-full bg-primary transition-[width] duration-200 motion-reduce:transition-none"
                :style="{ width: percent + '%' }"
            ></div>
        </div>
    </div>
</template>
