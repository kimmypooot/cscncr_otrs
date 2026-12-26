<script setup lang="ts">
import SunRays from '@/components/SunRays.vue';

defineProps<{ title: string }>();
</script>

<template>
    <section
        class="public-hero relative isolate overflow-hidden pt-36 pb-10 text-white md:pt-30"
    >
        <SunRays
            class="absolute -top-40 -right-36 -z-10 w-[520px] text-white/7"
        />
        <div class="page-width">
            <h1 class="wide max-w-4xl text-2xl font-bold sm:text-3xl">
                {{ title }}
            </h1>
            <div v-if="$slots.default" class="mt-2 max-w-3xl text-white/90">
                <slot />
            </div>
        </div>
    </section>
</template>
