<script setup lang="ts">
import { Search } from '@lucide/vue';
import { Input } from '@/components/ui/input';

/** A list: its search and filters on top, the table, then the count, in one card. */
defineProps<{ placeholder?: string; label?: string }>();
const search = defineModel<string>('search', { default: '' });
</script>

<template>
    <section
        class="overflow-hidden rounded-2xl border bg-card [&_table]:text-[15px] max-sm:[&_table]:text-sm [&_td]:py-3.5 max-sm:[&_td]:px-1.5 [&_td:first-child]:pl-4 sm:[&_td:first-child]:pl-6 [&_td:last-child]:pr-4 sm:[&_td:last-child]:pr-6 max-sm:[&_th]:px-1.5 [&_th:first-child]:pl-4 sm:[&_th:first-child]:pl-6 [&_th:last-child]:pr-4 sm:[&_th:last-child]:pr-6"
    >
        <div
            v-if="placeholder || $slots.tools"
            class="flex flex-wrap items-center gap-3 border-b p-4"
        >
            <div
                v-if="placeholder"
                class="relative min-w-52 flex-1 sm:max-w-sm"
            >
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="search"
                    class="pl-9"
                    :placeholder="placeholder"
                    :aria-label="label ?? placeholder"
                />
            </div>
            <slot name="tools" />
        </div>
        <slot />
        <div
            v-if="$slots.footer"
            class="border-t px-4 py-3 text-sm text-muted-foreground sm:px-6"
        >
            <slot name="footer" />
        </div>
    </section>
</template>
