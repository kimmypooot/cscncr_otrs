<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import Schedule from '@/components/public/Schedule.vue';
import type { RegisterEntry } from '@/types/otrs';

const props = defineProps<{
    register: RegisterEntry[];
    /** The training a shared link is about. */
    opened: number | null;
}>();

const shared = props.register.find((entry) => entry.id === props.opened);
const chosen = ref<RegisterEntry | null>(shared ?? null);
</script>

<template>
    <Head :title="shared?.name ?? 'Training schedule'" />

    <PageBanner title="Training schedule">
        Choose a training to see its details and register.
    </PageBanner>
    <div class="relative page-width -mt-14 pb-20">
        <Schedule v-model:chosen="chosen" :entries="register" />
    </div>
</template>
