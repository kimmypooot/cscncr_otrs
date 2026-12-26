<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import PageHeader from '@/components/PageHeader.vue';
import RegistrationForm from '@/components/RegistrationForm.vue';
import { section } from '@/routes/my-trainings';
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
    <Head
        :title="newAccount ? 'Create your account' : 'Edit your information'"
    />

    <div class="flex flex-col gap-4">
        <PageHeader
            :title="
                newAccount ? 'Create your account' : 'Edit your information'
            "
            :back="
                newAccount
                    ? undefined
                    : { title: 'My Account', href: section('account').url }
            "
        />

        <p
            v-if="saved"
            class="rounded-md bg-success px-4 py-3 text-success-foreground"
            role="status"
        >
            Your profile has been updated.
        </p>
        <p class="max-w-[80ch] text-muted-foreground">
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

        <div class="max-w-4xl">
            <RegistrationForm
                profile
                :new-account="newAccount"
                :name-locked="!nameEditable"
                :action="update().url"
                :options="options"
                :initial="values"
                :locked-email="email"
            >
                <Button v-if="!newAccount" variant="outline" size="lg" as-child
                    ><Link :href="section('account')">Cancel</Link></Button
                >
            </RegistrationForm>
        </div>
    </div>
</template>
