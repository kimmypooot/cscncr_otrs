<script setup lang="ts">
import { Info, TriangleAlert } from '@lucide/vue';

/** Something to know (blue) or to be careful about (yellow), in one line or two. */
withDefaults(defineProps<{ tone?: 'info' | 'warning' }>(), { tone: 'info' });
</script>

<template>
    <div
        class="flex items-start gap-3 rounded-lg p-4 text-[15px]"
        :class="
            tone === 'warning'
                ? 'bg-warning text-warning-foreground'
                : 'bg-secondary'
        "
    >
        <component
            :is="tone === 'warning' ? TriangleAlert : Info"
            class="mt-0.5 size-5 shrink-0"
            aria-hidden="true"
        />
        <div class="min-w-0"><slot /></div>
    </div>
</template>
