<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as participantsIndex,
    store as participantStore,
} from '@/routes/participants';
import { formatCount } from '@/lib/utils';

defineProps<{
    training: {
        id: number;
        name: string;
        dateRange: string;
        slots: number | null;
    };
    options: InstanceType<typeof RegistrationForm>['$props']['options'];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Add a participant" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Add a participant"
            :text="`${training.name}, ${training.dateRange}. ${formatCount(training.slots ?? 0)} slots left. Salary grade, position level and employment status may be left blank. The participant is emailed how to see the registration, so check the email address.`"
            :back="{
                title: 'Participants of this training',
                href: participantsIndex(training.id).url,
            }"
        />

        <div class="max-w-4xl">
            <RegistrationForm
                staff
                :action="participantStore(training.id).url"
                :options="options"
            >
                <Button variant="outline" size="lg" as-child
                    ><Link :href="participantsIndex(training.id)"
                        >Cancel</Link
                    ></Button
                >
            </RegistrationForm>
        </div>
    </div>
</template>
