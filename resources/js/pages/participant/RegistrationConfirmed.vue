<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index as dashboard, offered, section } from '@/routes/my-trainings';

defineProps<{
    registration: {
        name: string;
        training: string;
        dates: string;
        email: string;
        emailed: boolean;
    } | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});
</script>

<template>
    <Head title="Registration received" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold tracking-tight">
            {{
                registration ? 'Registration Received' : 'Nothing to show here'
            }}
        </h1>
        <div class="public-card max-w-3xl text-ink">
            <!-- Nothing is looked up by id, so a reload or a shared link lands
             here with no payload and discloses nothing. -->
            <template v-if="registration">
                <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                    {{ registration.name }} is registered for
                    <strong class="font-semibold">{{
                        registration.training
                    }}</strong>
                    on {{ registration.dates }}.
                </p>

                <div class="mt-8 border-y border-rule py-6">
                    <h2 class="text-[1.125rem] font-semibold text-ink">
                        Your slot is reserved, not yet confirmed
                    </h2>
                    <p
                        class="mt-2 text-[0.9375rem] leading-relaxed text-ink/75"
                    >
                        To confirm it, settle the registration fee and upload
                        your proof of payment. Disregard the payment details if
                        this training is free of charge.
                    </p>

                    <dl
                        class="mt-5 flex flex-col gap-1.5 text-[0.9375rem] text-ink/80"
                    >
                        <div class="flex gap-2">
                            <dt class="text-ink/55">Account name</dt>
                            <dd class="font-semibold">CSC NCR</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="text-ink/55">Account number</dt>
                            <dd class="font-semibold tabular-nums">
                                0662 1002 18
                            </dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="text-ink/55">Branch</dt>
                            <dd>LBP Quezon Avenue Branch</dd>
                        </div>
                    </dl>

                    <p class="mt-5">
                        <Link
                            :href="section('trainings')"
                            class="rounded-md bg-seal px-4 py-2 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink"
                        >
                            Upload Proof of Payment
                        </Link>
                    </p>
                </div>

                <p
                    v-if="registration.emailed"
                    class="mt-6 text-[0.9375rem] text-ink/65"
                >
                    A copy of these details is on its way to
                    {{ registration.email }}.
                </p>
                <p
                    v-else
                    class="mt-6 text-[0.9375rem] leading-relaxed text-urgent"
                >
                    Your registration is recorded, but the confirmation email
                    could not be sent. The payment details above are complete —
                    keep a copy. There is no need to register again.
                </p>

                <p class="mt-8">
                    <Link
                        :href="offered()"
                        class="text-[0.9375rem] text-seal underline underline-offset-4"
                    >
                        Back to CSC NCR Offered Trainings
                    </Link>
                </p>
            </template>

            <template v-else>
                <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                    This page shows a registration only once, right after it is
                    submitted. If you have already registered, check your email
                    for the confirmation and payment details.
                </p>
                <p class="mt-6">
                    <Link
                        :href="offered()"
                        class="text-[0.9375rem] text-seal underline underline-offset-4"
                    >
                        Back to CSC NCR Offered Trainings
                    </Link>
                </p>
            </template>
        </div>
    </div>
</template>
