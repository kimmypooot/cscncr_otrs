<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { index as dashboard, offered, profile } from '@/routes/my-trainings';
import { store as registrationStore } from '@/routes/registration';

const props = defineProps<{
    training: {
        id: number;
        name: string;
        date_range: string;
        deadline_label: string | null;
        days_until_deadline: number | null;
        fee_label: string;
        mode: string | null;
        location: string | null;
        level: string | null;
        target: string | null;
        slots: number | null;
    };
    options: {
        genders: string[];
        civil_statuses: string[];
        sectors: string[];
        position_levels: string[];
        employment_statuses: string[];
        locations: string[];
    };
    account: { email: string; values: Record<string, string | number | null> };
}>();

const facts = computed(() =>
    [
        ['Date', props.training.date_range],
        ['Venue', props.training.location],
        ['Mode', props.training.mode],
        ['Fee', props.training.fee_label],
        ['Registration Deadline', props.training.deadline_label],
    ].filter(([, value]) => value),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'CSC NCR Offered Trainings', href: offered() },
        ],
    },
});
</script>

<template>
    <Head :title="`Register — ${training.name}`" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div>
            <p class="text-sm text-muted-foreground">Registration Form</p>
            <h1 class="text-xl font-semibold tracking-tight">
                {{ training.name }}
            </h1>
            <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                <div
                    v-for="[term, value] in facts"
                    :key="String(term)"
                    class="flex gap-1.5"
                >
                    <dt class="text-muted-foreground">{{ term }}:</dt>
                    <dd class="font-medium">{{ value }}</dd>
                </div>
            </dl>
        </div>

        <p class="max-w-5xl rounded-md border bg-card px-4 py-3 text-sm">
            Your details are filled in from your
            <Link
                :href="profile()"
                class="font-medium text-primary hover:underline"
                >Profile Information</Link
            >. You are registering yourself only. To register someone else, they
            need to log in with their own email address.
        </p>

        <div class="public-card max-w-5xl text-ink">
            <RegistrationForm
                :action="registrationStore(training.id).url"
                :options="options"
                :initial="account.values"
                :locked-email="account.email"
                name-locked
            />
        </div>
    </div>
</template>
