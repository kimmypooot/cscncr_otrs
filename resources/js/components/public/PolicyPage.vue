<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import { loginBackground } from '@/lib/seal';

defineProps<{ title: string; intro: string; updated: string }>();
</script>

<template>
    <Head :title="title" />

    <PageBanner :title="title" class="bg-cover bg-center" :style="loginBackground">
        {{ intro }}
    </PageBanner>
    <div class="relative page-width -mt-14 pb-20">
        <article
            class="rounded-2xl border bg-card p-5 leading-relaxed sm:p-7 [&_a]:font-semibold [&_a]:text-primary [&_a]:underline [&_a]:wrap-anywhere [&_h2]:mt-7 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:font-semibold [&_p]:mt-3 [&_p]:max-w-[75ch] [&_ul]:mt-3 [&_ul]:max-w-[75ch] [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-6"
        >
            <p class="text-sm text-muted-foreground">
                Last updated: {{ updated }}
            </p>
            <slot />
        </article>
    </div>
</template>
