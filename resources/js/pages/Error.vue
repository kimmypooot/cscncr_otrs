<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { FileQuestionMark, Lock, TriangleAlert } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { sealUrl } from '@/lib/seal';
import { home } from '@/routes';

/** No layout around it: a missing address has no session to draw a menu from. */
const props = defineProps<{ status: 403 | 404 | 500 }>();

const SAYS = {
    403: {
        icon: Lock,
        title: 'No access',
        text: 'This account cannot open this page. If you need it, please ask HRD.',
    },
    404: {
        icon: FileQuestionMark,
        title: 'Not found',
        text: 'This page or file does not exist, or was removed. Please check the address.',
    },
    500: {
        icon: TriangleAlert,
        title: 'Something went wrong',
        text: 'The problem is on our side. Please try again in a few minutes.',
    },
};
const says = computed(() => SAYS[props.status]);
</script>

<template>
    <Head :title="says.title" />

    <main
        class="flex min-h-screen flex-col items-center justify-center gap-6 px-5 py-10"
    >
        <div class="flex items-center gap-3">
            <img
                :src="sealUrl"
                alt=""
                width="40"
                height="40"
                class="size-10 rounded-full bg-white"
            />
            <b>CSC NCR Trainings</b>
        </div>
        <div class="w-full max-w-xl appear rounded-2xl border bg-card">
            <h1 class="sr-only">{{ says.title }}</h1>
            <EmptyState :icon="says.icon" :title="says.title" :text="says.text">
                <!-- A full page load, so nothing from the failed page is kept. -->
                <Button as-child
                    ><a :href="home().url">Go to the home page</a></Button
                >
            </EmptyState>
        </div>
    </main>
</template>
