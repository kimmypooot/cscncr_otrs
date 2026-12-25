<script setup lang="ts">
import HeroWaves from '@/components/public/HeroWaves.vue';

defineProps<{ title: string; eyebrow?: string }>();
</script>

<template>
    <section class="public-hero pt-28 text-white">
        <div class="mx-auto max-w-6xl px-5">
            <p
                v-if="eyebrow"
                class="text-[0.8125rem] font-medium tracking-[0.12em] text-mint uppercase"
            >
                {{ eyebrow }}
            </p>
            <h1
                class="mt-1 max-w-4xl text-[1.75rem] leading-tight font-bold text-balance sm:text-[2.25rem]"
            >
                {{ title }}
            </h1>
            <div
                v-if="$slots.default"
                class="mt-3 max-w-3xl text-[1rem] leading-relaxed text-white/85"
            >
                <slot />
            </div>
        </div>
        <HeroWaves class="mt-8" />
    </section>
</template>
