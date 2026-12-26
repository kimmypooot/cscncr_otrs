<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

/**
 * Request a password reset link.
 *
 * Port of admin/forgot_pw.php. BOTH fields are required and both must match the
 * same account: staff sign in by username, so that is what they know, and the
 * email is what the link can be delivered to. The link only ever goes to the
 * address already on the record, never to the one typed here.
 *
 * The response is identical whether or not the pair matched — see
 * PasswordResetController::email(). Nothing on this page should ever be made to
 * react to the outcome.
 */
defineOptions({
    layout: {
        title: 'Forgot your password?',
        description:
            "Enter your username and the email address on file. We'll email you a secure reset link.",
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Forgot Password" />

    <div
        v-if="status"
        class="mb-6 rounded-xl bg-success px-4 py-3 text-success-foreground"
        role="status"
        data-test="reset-status"
    >
        {{ status }}
    </div>

    <Form
        v-bind="email.form()"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-2">
            <Label for="username">Username</Label>
            <Input
                id="username"
                type="text"
                name="username"
                required
                v-focus
                autocapitalize="none"
                autocomplete="username"
                spellcheck="false"
                placeholder="Enter your username"
            />
            <InputError :message="errors.username" />
        </div>

        <div class="grid gap-2">
            <Label for="email">Registered email</Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                autocomplete="email"
                placeholder="Enter your registered email"
            />
            <InputError :message="errors.email" />
        </div>

        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Send reset link
        </Button>

        <p class="text-center">
            <TextLink :href="login()">Back to login</TextLink>
        </p>
    </Form>
</template>
