<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/vue3';
import { index as trainingsIndex } from '@/routes/trainings';

defineProps<{ reason: string }>();
</script>

<template>
    <Head title="Not open for registration" />

    <PageBanner title="Not open for registration" />
    <div class="page-width py-10">
        <div class="max-w-3xl rounded-2xl border bg-card p-6">
            <p>{{ reason }}</p>
            <Button size="lg" class="mt-6" as-child>
                <Link :href="trainingsIndex()">See what is open</Link>
            </Button>
        </div>
    </div>
</template>
