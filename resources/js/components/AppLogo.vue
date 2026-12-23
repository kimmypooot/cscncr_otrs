<script setup lang="ts">
import { sealUrl } from '@/lib/seal';
</script>

<template>
    <img :src="sealUrl" alt="" class="size-8 shrink-0" width="32" height="32" />
    <div class="ml-1 grid flex-1 text-left leading-tight">
        <span class="text-[0.8125rem] font-bold text-white">CSC NCR</span>
        <span class="text-[0.6875rem]">Training Registration</span>
    </div>
</template>
