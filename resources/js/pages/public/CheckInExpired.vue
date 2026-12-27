<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';

defineProps<{ training: string }>();
</script>

<template>
    <Head title="Check-in code expired" />

    <PageBanner title="This check-in code has expired">{{
        training
    }}</PageBanner>
    <section class="page-width py-10">
        <p class="max-w-xl">
            The code changes every few minutes. Please scan the one on screen
            now, or ask the host for a new link. If the session has ended, tell
            HRD so they can check your attendance.
        </p>
    </section>
</template>
