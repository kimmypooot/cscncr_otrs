<script setup lang="ts">
import { useIntervalFn } from '@vueuse/core';
import { ref } from 'vue';
import { manilaTime } from '@/lib/office';

// shortcut: device clock, use the server or PAGASA time if the office needs it exact
const time = ref(manilaTime(new Date()));
useIntervalFn(() => (time.value = manilaTime(new Date())), 10_000);
</script>

<template>
    <div class="border-b-3 border-csc-red bg-deep text-[13px] text-white">
        <div
            class="page-width flex flex-wrap items-center justify-between gap-x-6 py-2"
        >
            <p class="font-semibold">Republic of the Philippines</p>
            <p>
                <span class="max-sm:sr-only">Philippine Standard Time: </span
                ><span class="sm:hidden" aria-hidden="true">PhST: </span
                >{{ time }}
            </p>
        </div>
    </div>
</template>
