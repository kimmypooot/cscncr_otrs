<script setup lang="ts">
import { computed } from 'vue';

/** A training's dates, large. Dates are ISO (YYYY-MM-DD). */
const props = defineProps<{
    start: string | null;
    end: string | null;
    big?: boolean;
}>();

const parts = (iso: string) => {
    const [year, month, day] = iso.slice(0, 10).split('-').map(Number);
    // Noon, so no time zone can move it to another day.
    const date = new Date(year, month - 1, day, 12);

    return {
        day,
        year,
        long: date.toLocaleDateString('en-PH', { month: 'long' }),
        short: date.toLocaleDateString('en-PH', { month: 'short' }),
    };
};

const mark = computed(() => {
    if (!props.start) return null;

    const a = parts(props.start);
    const b = parts(props.end ?? props.start);

    if (a.long !== b.long || a.year !== b.year) {
        return {
            top: `${a.day}\u00a0${a.short}\u00a0– ${b.day}\u00a0${b.short}`,
            under: a.year === b.year ? `${a.year}` : `${a.year}–${b.year}`,
            long: true,
        };
    }

    return {
        top: a.day === b.day ? `${a.day}` : `${a.day}–${b.day}`,
        under: `${a.long} ${a.year}`,
        long: false,
    };
});
</script>

<template>
    <p v-if="!mark" class="font-semibold">Date to be announced</p>
    <p v-else class="narrow">
        <b
            class="block font-bold"
            :class="
                mark.long
                    ? 'text-[1.375rem] leading-[1.1] tracking-tight whitespace-normal'
                    : big
                      ? 'text-7xl'
                      : 'text-[2.125rem]'
            "
            >{{ mark.top }}</b
        >{{ ' ' }}
        <span
            class="mt-1 block font-semibold"
            :class="big ? 'text-xl' : 'text-base'"
            >{{ mark.under }}</span
        >
    </p>
</template>
