<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { index as trainingsIndex } from '@/routes/trainings';
import { about as verifyAbout } from '@/routes/verification';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import type { RegisterEntry } from '@/types/otrs';

const props = defineProps<{
    register: RegisterEntry[];
}>();

const openCount = computed(() => props.register.length);

/**
 * What the office commits to, taken from its own mandate as published on the
 * legacy site. Three items, and they are not a sequence, so they get rules
 * rather than numbers.
 */
const mandate = [
    'Promote morale, efficiency and integrity in the civil service.',
    'Enhance the skills and capabilities of government employees.',
    'Adopt measures to promote responsiveness in public service.',
];

/**
 * Registering genuinely is a sequence, so numbering it is information rather
 * than decoration — the one place on this page where numbered markers earn
 * their keep.
 */
const steps = [
    {
        title: 'Select a Course',
        body: 'Check the eligibility note on each entry. Some courses are open only to staff with supervisory functions.',
    },
    {
        title: 'Register before the closing date',
        body: 'Registration closes on the date shown against each training, or earlier once the slots are filled.',
    },
    {
        title: 'Settle the fee and send your proof',
        body: 'Trainings that charge a fee ask for proof of payment before your slot is confirmed.',
    },
];
</script>

<template>
    <Head title="Online Training Registration System" />

    <!--
        The register leads the page.

        A visitor arrives with one question — what can I register for — and this
        office's whole working vocabulary is the numbered official listing. So
        the first screen is the listing itself, not a banner about it.
    -->
    <section class="border-b border-rule bg-white">
        <div class="mx-auto max-w-5xl px-5 py-12 sm:py-16">
            <h1 class="max-w-2xl font-serif text-[2rem] leading-[1.15] font-600 text-balance text-ink sm:text-[2.625rem]">
                Welcome to CSC NCR Online Training Registration System
            </h1>

            <p class="mt-5 max-w-[62ch] text-[1.0625rem] leading-relaxed text-ink/70">
                The Civil Service Commission runs these Learning and Development trainings for public servants in
                government agencies across the region. Registration is handled here.
            </p>

            <div class="mt-10">
                <div class="mb-3 flex items-baseline justify-between gap-4 border-b border-rule pb-2.5">
                    <h2 class="font-serif text-[1.125rem] font-600 text-ink">
                        CSC NCR Offered Trainings
                    </h2>
                    <p v-if="openCount" class="text-[0.8125rem] text-ink/55 tabular-nums">
                        {{ openCount }} {{ openCount === 1 ? 'training' : 'trainings' }}
                    </p>
                </div>

                <TrainingRegister :entries="register" :limit="6" />

                <p v-if="openCount > 6" class="mt-5">
                    <Link
                        :href="trainingsIndex()"
                        class="text-[0.9375rem] text-seal underline underline-offset-4 hover:text-seal-ink"
                    >
                        See all {{ openCount }} trainings
                    </Link>
                </p>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-5xl px-5 py-14">
        <div class="grid gap-12 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
            <div>
                <h2 class="font-serif text-[1.5rem] font-600 text-ink">
                    About the agency
                </h2>

                <div class="mt-5 flex flex-col gap-4 text-[1rem] leading-relaxed text-ink/75">
                    <p>
                        The Civil Service Commission is the central personnel agency of the
                        Philippine government. CSC NCR delivers personnel administration
                        services to government agencies within the National Capital Region.
                    </p>
                    <p>
                        This registration system was built by the Information Technology
                        Group of CSC NCR to make it easier for public servants to find and
                        join the division's Learning and Development trainings.
                    </p>
                </div>

                <ul class="mt-7 flex flex-col divide-y divide-rule border-y border-rule">
                    <li
                        v-for="item in mandate"
                        :key="item"
                        class="py-3 text-[0.9375rem] leading-relaxed text-ink/75"
                    >
                        {{ item }}
                    </li>
                </ul>
            </div>

            <div>
                <h2 class="font-serif text-[1.5rem] font-600 text-ink">
                    How to register
                </h2>

                <ol class="mt-5 flex flex-col gap-5">
                    <li v-for="(step, index) in steps" :key="step.title" class="flex gap-4">
                        <span
                            class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full border border-seal/25 font-serif text-[0.875rem] text-seal tabular-nums"
                            aria-hidden="true"
                        >
                            {{ index + 1 }}
                        </span>
                        <div>
                            <h3 class="text-[0.9375rem] font-600 text-ink">{{ step.title }}</h3>
                            <p class="mt-1 text-[0.9375rem] leading-relaxed text-ink/70">
                                {{ step.body }}
                            </p>
                        </div>
                    </li>
                </ol>

                <div class="mt-8 border-t border-rule pt-5">
                    <h3 class="text-[0.9375rem] font-600 text-ink">
                        Checking a document is genuine
                    </h3>
                    <p class="mt-1 text-[0.9375rem] leading-relaxed text-ink/70">
                        Orders and memoranda issued by the division carry a QR code. Scanning
                        it confirms the record against this office's own register.
                    </p>
                    <p class="mt-2.5">
                        <Link
                            :href="verifyAbout()"
                            class="text-[0.9375rem] text-seal underline underline-offset-4 hover:text-seal-ink"
                        >
                            Verify a document
                        </Link>
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
