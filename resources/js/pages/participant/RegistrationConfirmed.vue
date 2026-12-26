<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Check, Mail } from '@lucide/vue';
import BankDetails from '@/components/BankDetails.vue';
import { Button } from '@/components/ui/button';
import { index as home, offered } from '@/routes/my-trainings';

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

    <div class="mx-auto max-w-3xl">
        <!-- Nothing is looked up by id, so a reload or a shared link lands
             here with no payload and discloses nothing. -->
        <template v-if="registration">
            <span
                class="grid size-14 place-items-center rounded-full bg-success text-success-foreground"
                ><Check class="size-7" aria-hidden="true"
            /></span>
            <h1 class="wide mt-4 text-2xl font-bold">You're registered</h1>
            <p class="mt-2 text-lg">
                {{ registration.name }} is registered for
                <strong>{{ registration.training }}</strong> on
                {{ registration.dates }}.
            </p>

            <section class="mt-6 rounded-2xl border bg-card p-6">
                <h2 class="text-lg font-semibold">
                    Your slot is reserved. Pay to confirm it.
                </h2>
                <BankDetails class="mt-5" />
                <p class="mt-5">
                    Keep your receipt, then upload it on My Trainings. These
                    payment details stay there until you have paid. Disregard
                    them if this training is free of charge.
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <Button size="lg" as-child
                        ><Link :href="home()">Go to My Trainings</Link></Button
                    >
                    <Button size="lg" variant="outline" as-child
                        ><Link :href="offered()"
                            >Find another training</Link
                        ></Button
                    >
                </div>
            </section>

            <p
                v-if="registration.emailed"
                class="mt-5 flex items-start gap-2 text-muted-foreground"
            >
                <Mail class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                A copy of these details is on its way to
                {{ registration.email }}.
            </p>
            <p v-else class="mt-5 text-late">
                Your registration is recorded, but the confirmation email could
                not be sent. The payment details above are complete — keep a
                copy. There is no need to register again.
            </p>
        </template>

        <template v-else>
            <h1 class="wide text-2xl font-bold">Nothing to show here</h1>
            <p class="mt-3">
                This page shows a registration only once, right after it is
                submitted. If you have already registered, check your email for
                the confirmation and payment details, or see My Trainings.
            </p>
            <div class="mt-6 flex flex-wrap gap-3">
                <Button size="lg" as-child
                    ><Link :href="home()">Go to My Trainings</Link></Button
                >
                <Button size="lg" variant="outline" as-child
                    ><Link :href="offered()">Find a training</Link></Button
                >
            </div>
        </template>
    </div>
</template>
