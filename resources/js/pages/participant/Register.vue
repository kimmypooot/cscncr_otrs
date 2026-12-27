<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import DateTile from '@/components/DateTile.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { offered } from '@/routes/my-trainings';
import { store as registrationStore } from '@/routes/registration';

const props = defineProps<{
    training: {
        id: number;
        name: string;
        date_range: string;
        start_date: string | null;
        end_date: string | null;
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
    /** The salary grade rule, for a supervisory course only. */
    supervisory: { minimum: number; assumed: number } | null;
    /** Set when a slot is held for this person. */
    heldUntil: string | null;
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
    <PageHeader
        title="Register for a training"
        text="You are registering yourself only. To register someone else, they need to log in with their own email address."
        :back="{ title: 'Find a Training', href: offered().url }"
    />

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_340px]">
        <div class="min-w-0">
            <Notice v-if="heldUntil" class="mb-6"
                >This slot is held for you until {{ heldUntil }}.</Notice
            >
            <RegistrationForm
                :action="registrationStore(training.id).url"
                :options="options"
                :initial="account.values"
                :locked-email="account.email"
                name-locked
                :supervisory="supervisory"
                summary
            />
        </div>
        <aside
            class="rounded-2xl bg-seal p-6 text-white max-lg:order-first lg:sticky lg:top-6"
        >
            <DateTile :start="training.start_date" :end="training.end_date" />
            <h2 class="mt-4 text-lg leading-snug font-semibold">
                {{ training.name }}
            </h2>
            <dl class="mt-4 space-y-2">
                <div
                    v-for="[term, value] in facts"
                    :key="String(term)"
                    class="flex justify-between gap-4"
                >
                    <dt class="text-white/85">{{ term }}</dt>
                    <dd class="text-right font-semibold">{{ value }}</dd>
                </div>
            </dl>
        </aside>
    </div>
</template>
