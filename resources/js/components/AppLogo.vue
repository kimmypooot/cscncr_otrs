<script setup lang="ts">
import { sealUrl } from '@/lib/seal';
</script>

<template>
    <img
        :src="sealUrl"
        alt=""
        class="size-9 shrink-0 rounded-full bg-white p-0.5"
        width="36"
        height="36"
    />
    <div class="grid flex-1 text-left leading-tight whitespace-nowrap">
        <span class="text-base font-semibold text-white">CSC NCR</span>
        <span class="text-sm text-white/80">Training Registration</span>
    </div>
</template>
