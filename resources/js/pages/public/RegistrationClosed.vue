<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index as trainingsIndex } from '@/routes/trainings';

defineProps<{ reason: string }>();
</script>

<template>
    <Head title="Not open for registration" />

    <div class="mx-auto max-w-2xl px-5 py-14">
        <h1 class="font-serif text-[2rem] leading-tight font-600 text-ink">
            Not open for registration
        </h1>
        <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">{{ reason }}</p>
        <p class="mt-6">
            <Link :href="trainingsIndex()" class="text-[0.9375rem] text-seal underline underline-offset-4">
                See what is open
            </Link>
        </p>
    </div>
</template>
