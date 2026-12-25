<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import { index as dashboard, offered } from '@/routes/my-trainings';
import type { RegisterEntry } from '@/types/otrs';

defineProps<{ register: RegisterEntry[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'CSC NCR Offered Trainings', href: offered() },
        ],
    },
});
</script>

<template>
    <Head title="CSC NCR Offered Trainings" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold tracking-tight">
            CSC NCR Offered Trainings
        </h1>
        <div class="text-ink"><TrainingRegister :entries="register" /></div>
    </div>
</template>
