<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { Head, Link } from '@inertiajs/vue3';
import { index as trainingsIndex } from '@/routes/trainings';

defineProps<{ reason: string }>();
</script>

<template>
    <Head title="Not open for registration" />

    <PageBanner title="Not open for registration" />
    <div class="mx-auto max-w-3xl px-5 pt-4 pb-16">
        <div class="public-card">
            <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                {{ reason }}
            </p>
            <p class="mt-6">
                <Link
                    :href="trainingsIndex()"
                    class="text-[0.9375rem] text-seal underline underline-offset-4"
                >
                    See what is open
                </Link>
            </p>
        </div>
    </div>
</template>
