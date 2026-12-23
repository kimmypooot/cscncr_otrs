<script setup lang="ts">
import { sealUrl } from '@/lib/seal';
</script>

<template>
    <img :src="sealUrl" alt="" class="size-8 shrink-0" width="32" height="32" />
    <div class="ml-1 grid flex-1 text-left leading-tight">
        <span class="truncate text-sm font-bold text-white">CSC NCR</span>
        <span class="truncate text-xs">Training Registration</span>
    </div>
</template>
