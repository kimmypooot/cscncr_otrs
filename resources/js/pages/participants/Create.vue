<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as participantsIndex,
    store as participantStore,
} from '@/routes/participants';

defineProps<{
    training: {
        id: number;
        name: string;
        dateRange: string;
        slots: number | null;
    };
    options: InstanceType<typeof RegistrationForm>['$props']['options'];
    lockedOffice: { code: string | null; label: string } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Add Participant" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <Button variant="ghost" size="sm" class="self-start" as-child>
            <Link :href="participantsIndex(training.id)">
                <ArrowLeft class="size-4" />
                Back to List of Participants
            </Link>
        </Button>

        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Add Participant for {{ training.name }},
                {{ training.dateRange }}
            </h1>
            <p class="text-sm text-muted-foreground">
                {{ training.slots ?? 0 }} slots left. Salary grade, position
                level and employment status may be left blank. No email is sent
                to the participant.
            </p>
        </div>

        <div class="max-w-5xl rounded-2xl border bg-card p-5 sm:p-7">
            <RegistrationForm
                staff
                :action="participantStore(training.id).url"
                :options="options"
                :locked-office="lockedOffice"
            />
        </div>
    </div>
</template>
