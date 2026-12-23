<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { index as myTrainings } from '@/routes/my-trainings';
import { index as trainingsIndex } from '@/routes/trainings';
import { store as registrationStore } from '@/routes/registration';

const props = defineProps<{
    training: {
        id: number;
        name: string;
        date_range: string;
        deadline_label: string | null;
        days_until_deadline: number | null;
        registration_closed: boolean;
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
    account: { email: string; values: Record<string, string | number | null> } | null;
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
</script>

<template>
    <Head :title="`Register — ${training.name}`" />

    <PageBanner :title="training.name" eyebrow="Registration Form">
        <dl class="flex flex-wrap gap-x-6 gap-y-1">
            <div v-for="[term, value] in facts" :key="String(term)" class="flex gap-1.5">
                <dt class="text-white/70">{{ term }}:</dt>
                <dd class="font-medium text-white">{{ value }}</dd>
            </div>
        </dl>
    </PageBanner>

    <div class="mx-auto max-w-5xl px-5 pt-4 pb-16">
        <Link :href="trainingsIndex()" class="mb-4 inline-block text-[0.9375rem] font-medium text-seal hover:underline">
            ← Back to CSC NCR Offered Trainings
        </Link>

        <div class="public-card">
        <div
            v-if="training.registration_closed"
            class="mt-7 border border-urgent/30 bg-white px-5 py-4"
        >
            <p class="text-[1.0625rem] text-ink">Registration has closed</p>
            <p class="mt-1.5 text-[0.9375rem] text-ink/70">
                The closing date for this training has passed. The Human Resource
                Division can tell you when the next run is scheduled.
            </p>
        </div>

        <p v-if="!account && !training.registration_closed" class="mb-6 rounded-md bg-wash px-4 py-3 text-[0.9375rem]">
            <Link :href="myTrainings()" class="font-medium text-seal hover:underline">Log in or create an account</Link>
            to have your details filled in for you.
        </p>

        <!-- The generated helper, not a literal path: this app is mounted under
             /otrs_v2/public. -->
        <RegistrationForm v-if="!training.registration_closed" :action="registrationStore(training.id).url"
            :options="options"
            :initial="account?.values"
            :locked-email="account?.email"
        />
        </div>
    </div>
</template>
