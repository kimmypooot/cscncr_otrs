<script setup lang="ts">
import { computed } from 'vue';

/**
 * A training's dates as a page of a desk calendar. Dates are ISO (YYYY-MM-DD).
 * It is white paper in dark mode too.
 */
const props = defineProps<{ start: string | null; end: string | null }>();

const format = (iso: string, options: Intl.DateTimeFormatOptions) =>
    new Date(iso.slice(0, 10)).toLocaleDateString('en-PH', {
        ...options,
        timeZone: 'UTC',
    });
const full = (iso: string) =>
    format(iso, { month: 'long', day: 'numeric', year: 'numeric' });
const day = (iso: string) => Number(iso.slice(8, 10));

const tile = computed(() => {
    const { start } = props;
    if (!start) return null;
    const end = props.end ?? start;
    const oneMonth = start.slice(0, 7) === end.slice(0, 7);
    const oneDay = start.slice(0, 10) === end.slice(0, 10);

    return {
        spoken: oneDay ? full(start) : `${full(start)} to ${full(end)}`,
        months: oneMonth
            ? [format(start, { month: 'long' })]
            : [start, end].map((iso) => format(iso, { month: 'short' })),
        days: oneDay
            ? [`${day(start)}`]
            : oneMonth
              ? [`${day(start)}–${day(end)}`]
              : [`${day(start)}`, `${day(end)}`],
        year: [...new Set([start.slice(0, 4), end.slice(0, 4)])].join('–'),
        oneDay,
    };
});
</script>

<template>
    <p v-if="!tile" class="font-semibold">Date to be announced</p>
    <div v-else class="relative w-30 pt-1.5 text-center">
        <p class="sr-only">{{ tile.spoken }}</p>
        <div aria-hidden="true">
            <!-- The two rings that hold the page. -->
            <i
                v-for="side in ['left-7', 'right-7']"
                :key="side"
                class="absolute top-0 z-10 h-3.5 w-1.5 rounded-full bg-[#8b95c4] ring-2 ring-white"
                :class="side"
            />
            <div
                class="overflow-hidden rounded-xl border border-[#c3cae3] bg-white text-[#14173a] shadow-sm"
            >
                <p
                    class="grid auto-cols-fr grid-flow-col bg-seal pt-3 pb-1.5 text-sm leading-tight font-semibold text-white"
                >
                    <span v-for="month in tile.months" :key="month">{{
                        month
                    }}</span>
                </p>
                <p
                    class="narrow grid auto-cols-fr grid-flow-col divide-x divide-[#c3cae3] pt-2.5 font-bold text-seal"
                    :class="tile.oneDay ? 'text-[2.5rem]' : 'text-[2rem]'"
                >
                    <span v-for="(number, i) in tile.days" :key="i">{{
                        number
                    }}</span>
                </p>
                <p class="pt-1.5 pb-2 text-sm leading-tight font-semibold">
                    {{ tile.year }}
                </p>
            </div>
        </div>
    </div>
</template>
