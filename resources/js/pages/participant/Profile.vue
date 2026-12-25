<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { index as dashboard, profile } from '@/routes/my-trainings';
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

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Profile Information', href: profile() },
        ],
    },
});
</script>

<template>
    <Head :title="newAccount ? 'Create Your Account' : 'Profile Information'" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold tracking-tight">
            {{ newAccount ? 'Create Your Account' : 'Profile Information' }}
        </h1>

        <p
            v-if="saved"
            class="rounded-md bg-success px-4 py-3 text-sm text-success-foreground"
            role="status"
        >
            Your profile has been updated.
        </p>
        <p class="max-w-5xl text-sm leading-relaxed text-muted-foreground">
            <template v-if="newAccount">
                Please fill in your details to create your account. They will be
                filled in for you each time you register for a training.
            </template>
            <template v-else>
                These details are filled in for you when you register, and are
                updated in your upcoming trainings.
            </template>
            Your name is printed on your certificates<template
                v-if="nameEditable"
                >, so please check the spelling.</template
            ><template v-else
                >. To correct your name or email address, please contact the
                Human Resource Division (HRD).</template
            >
        </p>

        <div class="public-card max-w-5xl text-ink">
            <RegistrationForm
                profile
                :new-account="newAccount"
                :name-locked="!nameEditable"
                :action="update().url"
                :options="options"
                :initial="values"
                :locked-email="email"
            />
        </div>
    </div>
</template>
