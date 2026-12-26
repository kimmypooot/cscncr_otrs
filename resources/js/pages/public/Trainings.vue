<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import Schedule from '@/components/public/Schedule.vue';
import type { RegisterEntry } from '@/types/otrs';

defineProps<{ register: RegisterEntry[] }>();
</script>

<template>
    <Head title="CSC NCR Offered Trainings" />

    <PageBanner title="CSC NCR Offered Trainings">
        Open for registration, soonest first.
    </PageBanner>
    <div class="page-width py-10"><Schedule :entries="register" /></div>
</template>
