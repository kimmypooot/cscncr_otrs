<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AccountNav from '@/components/public/AccountNav.vue';
import PageBanner from '@/components/public/PageBanner.vue';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { update } from '@/routes/my-trainings/profile';

defineProps<{
    email: string;
    values: Record<string, string | number | null>;
    options: InstanceType<typeof RegistrationForm>['$props']['options'];
    editable: boolean;
    saved: boolean;
}>();
</script>

<template>
    <Head title="Profile Information" />

    <PageBanner title="Profile Information" eyebrow="Participant Account">
        <span class="break-all">Signed in as {{ email }}</span>
    </PageBanner>

    <div class="mx-auto flex max-w-5xl flex-col gap-5 px-5 pt-4 pb-16">
        <AccountNav />

        <p v-if="saved" class="border-l-4 border-seal bg-white px-4 py-3 text-[0.9375rem]" role="status">
            Your profile has been updated.
        </p>
        <p class="text-[0.9375rem] leading-relaxed text-ink/75">
            <template v-if="editable">
                These details are filled in for you when you register, and are updated in your upcoming trainings.
            </template>
            Your name is printed on your certificates. To correct your name or email address, please contact the Human
            Resource Division (HRD).
        </p>

        <div class="public-card">
            <fieldset :disabled="!editable">
                <RegistrationForm profile :action="update().url" :options="options" :initial="values" :locked-email="email" />
            </fieldset>
        </div>
    </div>
</template>
