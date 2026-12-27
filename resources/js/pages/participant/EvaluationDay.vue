<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { evaluation, index } from '@/routes/my-trainings';

/** A scanned code that does not lead straight to one form. */
defineProps<{
    training: string;
    day: number;
    email: string;
    /** People sharing this account who can answer. */
    people: { id: number; name: string }[];
    reason: 'not-registered' | 'other-day' | 'none';
    next: { day: number; date: string } | null;
}>();
</script>

<template>
    <Head title="Evaluate the Subject Matter Experts" />

    <div class="flex max-w-xl flex-col gap-4">
        <PageHeader
            title="Evaluate the Subject Matter Experts"
            :text="training"
        />

        <div class="grid gap-4 rounded-2xl border bg-card p-5 sm:p-6">
            <template v-if="people.length">
                <h2 class="text-lg font-semibold">Who is answering?</h2>
                <Button v-for="person in people" :key="person.id" as-child>
                    <Link :href="evaluation([person.id, day])">{{
                        person.name
                    }}</Link>
                </Button>
            </template>
            <template v-else>
                <p v-if="reason === 'not-registered'">
                    <b class="font-semibold">{{ email }}</b> is not registered
                    for this training. If you registered with another email
                    address, log out and log in with that one.
                </p>
                <p v-else-if="next">
                    There is nothing to answer for day {{ day }} right now. The
                    next one you have not sent is for day {{ next.day }},
                    {{ next.date }}.
                </p>
                <p v-else>There is nothing for you to answer for this day.</p>
                <Button variant="outline" as-child>
                    <Link :href="index()">Go to My Trainings</Link>
                </Button>
            </template>
        </div>
    </div>
</template>
