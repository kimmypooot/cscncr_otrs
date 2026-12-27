<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/my-trainings';
import { store } from '@/routes/my-trainings/check-in';

/** Where the code shown in an online session leads, once logged in. */
defineProps<{
    training: string;
    /** Null when the training is not held today. */
    day: number | null;
    email: string;
    /** People sharing this account who are on the training. */
    people: {
        id: number;
        name: string;
        allowed: boolean;
        here: boolean;
        time: string | null;
    }[];
}>();

const form = useForm({});
const error = (key: string) => (form.errors as Record<string, string>)[key];
</script>

<template>
    <Head title="Check in" />

    <div class="flex max-w-xl flex-col gap-4">
        <PageHeader
            title="Check in"
            :text="day ? `${training}, day ${day}` : training"
        />

        <div class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6">
            <p v-if="!people.length">
                <b class="font-semibold">{{ email }}</b> is not registered for
                this training. If you registered with another email address, log
                out, log in with that one, then scan the code again.
            </p>
            <p v-else-if="day === null">This training is not held today.</p>
            <template v-else>
                <div
                    v-for="person in people"
                    :key="person.id"
                    class="grid gap-3"
                >
                    <h2 class="text-lg font-semibold">{{ person.name }}</h2>
                    <p
                        v-if="person.here"
                        class="flex items-center gap-2 font-medium text-ok"
                        role="status"
                    >
                        <CircleCheck
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />You are checked in{{
                            person.time ? `, ${person.time}` : ''
                        }}
                    </p>
                    <Button
                        v-else-if="person.allowed"
                        size="lg"
                        :disabled="form.processing"
                        :aria-label="`Check in ${person.name}`"
                        @click="
                            form.post(store(person.id).url, {
                                preserveScroll: true,
                            })
                        "
                        >Check in</Button
                    >
                    <p v-else>
                        Your payment is still pending, so you cannot check in
                        yet. Please upload your proof of payment in My
                        Trainings, or contact HRD.
                    </p>
                </div>
                <InputError :message="error('present')" />
            </template>
            <Button variant="outline" as-child>
                <Link :href="index()">Go to My Trainings</Link>
            </Button>
        </div>
    </div>
</template>
