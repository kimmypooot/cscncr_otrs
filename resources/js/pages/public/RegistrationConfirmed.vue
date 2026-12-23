<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index as trainingsIndex } from '@/routes/trainings';

defineProps<{
    registration: {
        name: string;
        training: string;
        dates: string;
        email: string;
        emailed: boolean;
    } | null;
}>();
</script>

<template>
    <Head title="Registration received" />

    <div class="mx-auto max-w-2xl px-5 py-14">
        <!-- Nothing is looked up by id, so a reload or a shared link lands
             here with no payload and discloses nothing. -->
        <template v-if="registration">
            <h1 class="font-serif text-[2rem] leading-tight font-600 text-ink">
                Registration received
            </h1>

            <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                {{ registration.name }} is registered for
                <strong class="font-600">{{ registration.training }}</strong> on
                {{ registration.dates }}.
            </p>

            <div class="mt-8 border-y border-rule py-6">
                <h2 class="font-serif text-[1.125rem] font-600 text-ink">
                    Your slot is reserved, not yet confirmed
                </h2>
                <p class="mt-2 text-[0.9375rem] leading-relaxed text-ink/75">
                    To confirm it, settle the registration fee and upload your proof of
                    payment. Disregard the payment details if this programme is free of
                    charge.
                </p>

                <dl class="mt-5 flex flex-col gap-1.5 text-[0.9375rem] text-ink/80">
                    <div class="flex gap-2">
                        <dt class="text-ink/55">Account name</dt>
                        <dd class="font-600">CSC NCR</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-ink/55">Account number</dt>
                        <dd class="font-600 tabular-nums">0662 1002 18</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-ink/55">Branch</dt>
                        <dd>LBP Quezon Avenue Branch</dd>
                    </div>
                </dl>

                <p class="mt-5">
                    <!-- Legacy app, at the domain root: root-absolute on purpose. -->
                    <a
                        href="/proof_payment"
                        class="bg-seal px-4 py-2 text-[0.9375rem] text-white transition-colors hover:bg-seal-ink"
                    >
                        Upload proof of payment
                    </a>
                </p>
            </div>

            <p v-if="registration.emailed" class="mt-6 text-[0.9375rem] text-ink/65">
                A copy of these details is on its way to {{ registration.email }}.
            </p>
            <p v-else class="mt-6 text-[0.9375rem] leading-relaxed text-urgent">
                Your registration is recorded, but the confirmation email could not be
                sent. The payment details above are complete — keep a copy. There is no
                need to register again.
            </p>

            <p class="mt-8">
                <Link :href="trainingsIndex()" class="text-[0.9375rem] text-seal underline underline-offset-4">
                    Back to the register
                </Link>
            </p>
        </template>

        <template v-else>
            <h1 class="font-serif text-[2rem] leading-tight font-600 text-ink">
                Nothing to show here
            </h1>
            <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                This page shows a registration only once, right after it is submitted.
                If you have already registered, check your email for the confirmation
                and payment details.
            </p>
            <p class="mt-6">
                <Link :href="trainingsIndex()" class="text-[0.9375rem] text-seal underline underline-offset-4">
                    Back to the register
                </Link>
            </p>
        </template>
    </div>
</template>
