<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import Schedule from '@/components/public/Schedule.vue';
import type { RegisterEntry } from '@/types/otrs';

defineProps<{ register: RegisterEntry[] }>();
</script>

<template>
    <Head title="Training schedule" />

    <PageBanner title="Training schedule">
        Choose a training to see its details and register.
    </PageBanner>
    <div class="relative page-width -mt-14 pb-20">
        <Schedule :entries="register" />
    </div>
</template>
