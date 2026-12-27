<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/** A main figure that counts up to its value. Screen readers get the value only. */
const props = withDefaults(
    defineProps<{ value: number; format?: (value: number) => string }>(),
    { format: (value: number) => value.toLocaleString('en-US') },
);

const LENGTH = 300;
const shown = ref(props.value);
let frame = 0;

function run(from: number) {
    cancelAnimationFrame(frame);

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        shown.value = props.value;

        return;
    }

    const start = performance.now();
    const step = (now: number) => {
        const done = Math.min(1, Math.max(0, now - start) / LENGTH);
        shown.value = Math.round(
            from + (props.value - from) * (1 - (1 - done) ** 3),
        );
        if (done < 1) frame = requestAnimationFrame(step);
    };
    shown.value = from;
    frame = requestAnimationFrame(step);
}

onMounted(() => run(0));
watch(
    () => props.value,
    () => run(shown.value),
);
onBeforeUnmount(() => cancelAnimationFrame(frame));
</script>

<template>
    <span class="tabular-nums"
        ><span class="sr-only">{{ format(value) }}</span
        ><span aria-hidden="true">{{ format(shown) }}</span></span
    >
</template>
