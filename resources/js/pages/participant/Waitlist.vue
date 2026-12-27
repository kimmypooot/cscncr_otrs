<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import DateTile from '@/components/DateTile.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { index as myTrainings, offered } from '@/routes/my-trainings';
import { join } from '@/routes/my-trainings/waitlist';

const props = defineProps<{
    training: {
        id: number;
        name: string;
        start: string | null;
        end: string | null;
        dates: string;
    };
    /** Their place on the list, once they have joined. */
    mine: number | null;
    hours: number;
}>();

const form = useForm({});
const send = () => form.submit(join(props.training.id));
const failed = () => (form.errors as Record<string, string>).waitlist;
</script>

<template>
    <Head title="Waitlist" />
    <PageHeader
        :title="mine ? 'You are on the waitlist' : 'This training is full'"
    />

    <div class="mt-6 max-w-3xl rounded-2xl border bg-card p-6 sm:p-8">
        <div class="flex flex-wrap items-center gap-6">
            <DateTile :start="training.start" :end="training.end" />
            <div class="min-w-0 flex-1 basis-64">
                <h2 class="text-lg font-semibold wrap-anywhere">
                    {{ training.name }}
                </h2>
                <p class="text-muted-foreground">{{ training.dates }}</p>
            </div>
        </div>
        <p class="mt-6 max-w-[64ch]">
            {{
                mine
                    ? 'We will email you when a slot opens. My Trainings will show it too.'
                    : 'Join the waitlist and we will email you when a slot opens.'
            }}
            The slot is held for you for {{ hours }} hours, so you have time to
            register. Being on the list does not guarantee a slot.
        </p>
        <InputError class="mt-4" :message="failed()" />
        <div class="mt-6 flex flex-wrap gap-3">
            <Button
                v-if="!mine"
                size="lg"
                :loading="form.processing"
                @click="send"
                >Join the waitlist</Button
            >
            <Button v-else size="lg" as-child>
                <Link :href="myTrainings()">Go to My Trainings</Link>
            </Button>
            <Button size="lg" variant="outline" as-child>
                <Link :href="offered()">See other trainings</Link>
            </Button>
        </div>
    </div>
</template>
