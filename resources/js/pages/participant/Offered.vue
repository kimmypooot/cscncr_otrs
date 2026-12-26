<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import type { RegisterEntry } from '@/types/otrs';

defineProps<{ register: RegisterEntry[]; registeredIds: number[] }>();
</script>

<template>
    <Head title="Find a Training" />
    <PageHeader
        title="Find a Training"
        text="CSC NCR Offered Trainings, soonest first."
    />
    <h2 class="sr-only">Trainings</h2>
    <div class="mt-6">
        <TrainingRegister :entries="register" :registered-ids="registeredIds" />
    </div>
</template>
