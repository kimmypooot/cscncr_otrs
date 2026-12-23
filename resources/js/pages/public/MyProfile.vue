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
    /** No account yet: this form creates it. */
    newAccount: boolean;
    nameEditable: boolean;
    saved: boolean;
}>();
</script>

<template>
    <Head :title="newAccount ? 'Create Your Account' : 'Profile Information'" />

    <PageBanner :title="newAccount ? 'Create Your Account' : 'Profile Information'" eyebrow="Participant Account">
        <span class="break-all">Signed in as {{ email }}</span>
    </PageBanner>

    <div class="mx-auto flex max-w-5xl flex-col gap-5 px-5 pt-4 pb-16">
        <AccountNav />

        <p v-if="saved" class="border-l-4 border-seal bg-white px-4 py-3 text-[0.9375rem]" role="status">
            Your profile has been updated.
        </p>
        <p class="text-[0.9375rem] leading-relaxed text-ink/75">
            <template v-if="newAccount">
                Please fill in your details to create your account. They will be filled in for you each time you register
                for a training.
            </template>
            <template v-else>
                These details are filled in for you when you register, and are updated in your upcoming trainings.
            </template>
            Your name is printed on your certificates<template v-if="nameEditable">, so please check the spelling.</template
            ><template v-else>. To correct your name or email address, please contact the Human Resource Division (HRD).</template>
        </p>

        <div class="public-card">
            <RegistrationForm
                profile
                :new-account="newAccount"
                :name-editable="nameEditable"
                :action="update().url"
                :options="options"
                :initial="values"
                :locked-email="email"
            />
        </div>
    </div>
</template>
