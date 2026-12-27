<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { CircleCheck, Inbox, SearchX } from '@lucide/vue';
import SunRays from '@/components/SunRays.vue';

/** A page or list with nothing in it: what is missing, why, and what to do next. */
withDefaults(
    defineProps<{
        title: string;
        text?: string;
        /** Nothing yet, nothing that matches, or nothing left to do. */
        kind?: 'nothing' | 'search' | 'done';
        icon?: LucideIcon;
    }>(),
    { kind: 'nothing' },
);

const ICONS = { nothing: Inbox, search: SearchX, done: CircleCheck };
</script>

<template>
    <div class="flex flex-col items-center px-6 py-10 text-center">
        <div
            class="relative flex size-28 items-center justify-center"
            :class="kind === 'done' ? 'text-ok' : 'text-primary'"
            aria-hidden="true"
        >
            <SunRays class="absolute inset-0 size-full opacity-10" />
            <span
                class="relative flex size-14 items-center justify-center rounded-full border bg-card"
            >
                <component
                    :is="icon ?? ICONS[kind]"
                    class="size-7"
                    stroke-width="1.5"
                />
            </span>
        </div>
        <p class="mt-3 text-base font-semibold text-balance">{{ title }}</p>
        <p
            v-if="text"
            class="mt-1 max-w-[46ch] text-[15px] text-pretty text-muted-foreground"
        >
            {{ text }}
        </p>
        <div
            v-if="$slots.default"
            class="mt-5 flex flex-wrap justify-center gap-3"
        >
            <slot />
        </div>
    </div>
</template>
