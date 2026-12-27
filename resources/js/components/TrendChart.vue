<script setup lang="ts">
import { computed } from 'vue';

/** One series of monthly counts as columns, with the same figures as a table for screen readers. */
const props = defineProps<{
    points: { label: string; count: number }[];
    caption: string;
}>();

const max = computed(() => Math.max(1, ...props.points.map((p) => p.count)));
const peak = computed(() =>
    props.points.findIndex((p) => p.count === max.value),
);
</script>

<template>
    <div class="flex flex-col">
        <div
            class="flex min-h-52 flex-1 items-stretch gap-1 border-b pt-6 sm:gap-3"
            aria-hidden="true"
        >
            <div
                v-for="(point, i) in points"
                :key="point.label"
                class="group relative flex flex-1 items-end justify-center"
            >
                <div
                    class="relative w-full rounded-t-md group-hover:bg-sun"
                    :class="i === peak ? 'bg-primary' : 'bg-primary/40'"
                    :style="{ height: (point.count / max) * 100 + '%' }"
                >
                    <span
                        v-if="i === peak"
                        class="absolute bottom-full left-1/2 mb-1 -translate-x-1/2 text-sm font-semibold tabular-nums group-hover:hidden"
                    >
                        {{ point.count.toLocaleString() }}
                    </span>
                    <span
                        class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-md bg-foreground px-2 py-1 text-sm whitespace-nowrap text-background group-hover:block"
                        :class="{
                            'left-0 translate-x-0': i < 2,
                            'right-0 left-auto translate-x-0':
                                i > points.length - 3,
                        }"
                    >
                        {{ point.label }}: {{ point.count.toLocaleString() }}
                    </span>
                </div>
            </div>
        </div>
        <div
            class="mt-1.5 flex gap-1 text-sm text-muted-foreground sm:gap-3"
            aria-hidden="true"
        >
            <span
                v-for="point in points"
                :key="point.label"
                class="flex-1 text-center"
            >
                {{ point.label.slice(0, 3) }}
            </span>
        </div>
        <table class="sr-only">
            <caption>
                {{ caption }}
            </caption>
            <tbody>
                <tr v-for="point in points" :key="point.label">
                    <th scope="row">{{ point.label }}</th>
                    <td>{{ point.count.toLocaleString() }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
