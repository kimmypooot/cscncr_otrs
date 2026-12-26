<script setup lang="ts">
import SunRays from '@/components/SunRays.vue';

defineProps<{ title: string }>();
</script>

<template>
    <section
        class="relative isolate overflow-hidden bg-seal pt-40 pb-24 text-white md:pt-28"
    >
        <SunRays
            class="absolute -top-52 -right-28 -z-10 w-[560px] text-white/6"
        />
        <div class="page-width">
            <h1 class="wide max-w-4xl text-[1.75rem] font-bold sm:text-4xl">
                {{ title }}
            </h1>
            <div
                v-if="$slots.default"
                class="mt-2 max-w-3xl text-lg text-white/90"
            >
                <slot />
            </div>
        </div>
    </section>
</template>
