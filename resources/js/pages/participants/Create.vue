<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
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
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Add Participant" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            :title="`Add Participant for ${training.name}, ${training.dateRange}`"
            :text="`${training.slots ?? 0} slots left. Salary grade, position level and employment status may be left blank. No email is sent to the participant.`"
            :back="{
                title: 'Back to List of Participants',
                href: participantsIndex(training.id).url,
            }"
        />

        <div class="rounded-2xl border bg-card p-5 sm:p-7">
            <RegistrationForm
                staff
                :action="participantStore(training.id).url"
                :options="options"
                :locked-office="lockedOffice"
            />
        </div>
    </div>
</template>
