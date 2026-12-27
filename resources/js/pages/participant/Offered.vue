<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import { index as agencyRequests } from '@/routes/my-trainings/agency-requests';
import type { RegisterEntry } from '@/types/otrs';

defineProps<{ register: RegisterEntry[]; registeredIds: number[] }>();
</script>

<template>
    <Head title="Find a Training" />
    <PageHeader
        title="Find a Training"
        text="CSC NCR Offered Trainings, soonest first."
    />
    <p class="mt-3">
        Need a training for your own agency?
        <Link
            :href="agencyRequests()"
            class="font-medium text-primary underline"
            >Request a training</Link
        >
    </p>
    <h2 class="sr-only">Trainings</h2>
    <div class="mt-6">
        <TrainingRegister :entries="register" :registered-ids="registeredIds" />
    </div>
</template>
