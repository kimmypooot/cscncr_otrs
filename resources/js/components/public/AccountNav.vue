<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { index as myTrainings, profile, signOut } from '@/routes/my-trainings';
import { index as trainingsIndex } from '@/routes/trainings';

const page = usePage();

const items = [
    { label: 'My Trainings', href: myTrainings().url, component: 'public/MyTrainings' },
    { label: 'Profile Information', href: profile().url, component: 'public/MyProfile' },
    { label: 'CSC NCR Offered Trainings', href: trainingsIndex().url, component: '' },
];
</script>

<template>
    <nav class="flex flex-wrap items-center gap-x-6 gap-y-1 border-b border-rule" aria-label="My account">
        <Link
            v-for="item in items"
            :key="item.label"
            :href="item.href"
            class="-mb-px border-b-2 py-2.5 text-[0.9375rem] font-medium"
            :class="page.component === item.component ? 'border-seal text-seal' : 'border-transparent text-ink/70 hover:text-seal'"
            :aria-current="page.component === item.component ? 'page' : undefined"
        >
            {{ item.label }}
        </Link>
        <button
            type="button"
            class="py-2.5 text-[0.9375rem] font-medium text-ink/70 hover:text-seal sm:ml-auto"
            @click="router.post(signOut().url)"
        >
            Log Out
        </button>
    </nav>
</template>
