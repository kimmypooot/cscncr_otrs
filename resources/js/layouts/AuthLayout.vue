<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSplitLayout.vue';

const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
    participant?: boolean;
}>();
</script>

<template>
    <AuthLayout
        :title="title"
        :description="description"
        :participant="participant"
    >
        <slot />
    </AuthLayout>
</template>
