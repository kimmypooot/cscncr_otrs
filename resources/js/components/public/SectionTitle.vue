<script setup lang="ts">
defineProps<{ eyebrow: string; title: string }>();
</script>

<template>
    <div class="mb-9">
        <p
            class="flex items-center gap-3 text-[0.8125rem] font-medium tracking-[0.14em] text-ink/60 uppercase after:h-px after:w-28 after:bg-mint"
        >
            {{ eyebrow }}
        </p>
        <h2
            class="mt-1 text-[1.625rem] leading-tight font-bold text-balance text-seal uppercase sm:text-[2.125rem]"
        >
            {{ title }}
        </h2>
    </div>
</template>
