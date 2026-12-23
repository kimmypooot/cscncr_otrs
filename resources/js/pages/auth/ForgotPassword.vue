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
        title: 'Forgotten password',
        description:
            'Enter your username and the email address on your OTRS account',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Forgotten password" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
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
                placeholder="e.g. cscncr.hrd"
            />
            <InputError :message="errors.username" />
        </div>

        <div class="grid gap-2">
            <Label for="email">Registered email address</Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                autocomplete="email"
                placeholder="name@csc.gov.ph"
            />
            <InputError :message="errors.email" />
        </div>

        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Email a reset link
        </Button>

        <p class="text-center text-sm text-muted-foreground">
            Remembered it?
            <TextLink :href="login()">Back to sign in</TextLink>
        </p>
    </Form>
</template>
