<script setup lang="ts">
import { sealUrl } from '@/lib/seal';
import type { User } from '@/types';

type Props = {
    user: User;
    showEmail?: boolean;
};

withDefaults(defineProps<Props>(), {
    showEmail: false,
});
</script>

<template>
    <img
        :src="sealUrl"
        alt=""
        width="32"
        height="32"
        class="size-8 shrink-0 rounded-full bg-white object-contain"
    />

    <div class="grid min-w-0 flex-1 text-left text-[0.8125rem] leading-tight">
        <span class="font-medium wrap-anywhere">{{ user.name }}</span>
        <span
            v-if="showEmail"
            class="text-xs wrap-anywhere text-muted-foreground"
            >{{ user.email }}</span
        >
    </div>
</template>
