<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

/** The page's only h1, one line on what the page is for, and its buttons. */
defineProps<{
    title: string;
    text?: string;
    back?: { title: string; href: string };
}>();
</script>

<template>
    <header>
        <Link
            v-if="back"
            :href="back.href"
            class="mb-3 inline-flex items-center gap-1.5 font-medium text-primary hover:underline"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />{{ back.title }}
        </Link>
        <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
            <div class="min-w-0">
                <h1 class="wide text-2xl font-bold wrap-anywhere">
                    {{ title }}
                </h1>
                <p
                    v-if="text"
                    class="mt-1.5 max-w-[70ch] text-muted-foreground"
                >
                    {{ text }}
                </p>
            </div>
            <div v-if="$slots.default" class="flex flex-wrap gap-2">
                <slot />
            </div>
        </div>
    </header>
</template>
