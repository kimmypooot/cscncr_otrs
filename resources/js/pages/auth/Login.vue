<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Lock, LogIn, User } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { index as participantLogin } from '@/routes/my-trainings';
import { request as forgotPassword } from '@/routes/password';

/**
 * Staff sign-in.
 *
 * Accounts come from the legacy `users_cscncr` table and are identified by
 * USERNAME, not email — see App\Models\StaffUser. The starter kit's email
 * field, "remember me" box and sign-up link have all been removed rather than
 * hidden:
 *
 *  - remember me needs a remember_token column the table does not have;
 *  - registration would create a staff account, which is HRD's to do and not
 *    something anyone on the internet should be able to do for themselves;
 *  - accounts are provisioned by HRD, so there is nothing to sign up for.
 *
 * Password reset IS now handled here rather than in the legacy admin — see
 * routes/passwords.php — and enforces the same policy and audit trail. The
 * Fortify `canResetPassword` prop is not what the link below reacts to: that
 * flag reports whether Fortify's own reset feature is enabled, and it is
 * deliberately not, because this application implements the flow itself.
 */
defineOptions({
    layout: {
        title: 'Admin Sign In',
        description: 'Enter your credentials to access the OTRS dashboard.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Admin Sign In" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="username">Username</Label>
                <div class="relative">
                    <User
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="username"
                        type="text"
                        name="username"
                        required
                        v-focus
                        :tabindex="1"
                        class="pl-10"
                        autocapitalize="none"
                        autocomplete="username"
                        spellcheck="false"
                        placeholder="Enter your username"
                    />
                </div>
                <InputError :message="errors.username" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <div class="relative">
                    <Lock
                        class="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        :tabindex="2"
                        class="pl-10"
                        autocomplete="current-password"
                        placeholder="Enter your password"
                    />
                </div>
                <InputError :message="errors.password" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                :tabindex="3"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                <LogIn v-else class="size-4" />
                Log In
            </Button>
        </div>

        <p class="text-center text-sm text-muted-foreground">
            <TextLink :href="forgotPassword()">Forgot your password?</TextLink>
        </p>
        <p class="text-center text-sm text-muted-foreground">
            Training participant?
            <TextLink :href="participantLogin()"
                >Go to the Participant Login</TextLink
            >
        </p>
    </Form>
</template>
