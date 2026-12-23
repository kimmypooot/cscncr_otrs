<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

/**
 * Staff sign-in.
 *
 * Accounts come from the legacy `users_cscncr` table and are identified by
 * USERNAME, not email — see App\Models\StaffUser. The starter kit's email
 * field, "remember me" box, password-reset link and sign-up link have all been
 * removed rather than hidden:
 *
 *  - remember me needs a remember_token column the table does not have;
 *  - password reset and registration would write to a table otrs_v2 treats as
 *    read-only, bypassing the legacy password policy and audit trail;
 *  - accounts are provisioned by HRD, so there is nothing to sign up for.
 *
 * Password changes and resets stay in the legacy admin for now.
 */
defineOptions({
    layout: {
        title: 'Sign in',
        description: 'Use the username and password issued by the Human Resource Division',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Sign in" />

    <div v-if="status" class="mb-4 text-center text-sm font-medium text-green-600">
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
                <Input
                    id="username"
                    type="text"
                    name="username"
                    required
                    v-focus
                    :tabindex="1"
                    autocapitalize="none"
                    autocomplete="username"
                    spellcheck="false"
                    placeholder="e.g. cscncr.hrd"
                />
                <InputError :message="errors.username" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    placeholder="Password"
                />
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
                Sign in
            </Button>
        </div>

        <p class="text-center text-sm text-muted-foreground">
            Forgotten your password? Contact the Human Resource Division to have it
            reset.
        </p>
    </Form>
</template>
