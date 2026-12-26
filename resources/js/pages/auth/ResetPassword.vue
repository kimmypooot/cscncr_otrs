<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { request, store } from '@/routes/password';

/**
 * Set a new password from an emailed link.
 *
 * Port of admin/reset_password.php. The token comes from the URL and is posted
 * back in a hidden field; the server resolves it by SHA-256 hash, so the raw
 * value never appears in the database.
 *
 * `validLink` is resolved before the form renders so an expired link says so
 * instead of accepting a password and then refusing it. Telling the visitor
 * that a particular 64-hex token is not valid discloses nothing — it is 256
 * bits, and knowing one is wrong does not narrow down the right one.
 */
defineOptions({
    layout: {
        title: 'Set your new password',
        description: 'You will use it each time you log in.',
    },
});

defineProps<{
    token: string;
    validLink: boolean;
    minLength: number;
}>();
</script>

<template>
    <Head title="Reset Password" />

    <div v-if="!validLink" class="flex flex-col gap-4">
        <p
            class="rounded-xl bg-warning px-4 py-3 text-warning-foreground"
            data-test="invalid-link"
        >
            This reset link is invalid, has already been used, or has expired.
            Reset links are valid for a short time only.
        </p>
        <p>
            <TextLink :href="request()">Request a new link</TextLink>
        </p>
    </div>

    <Form
        v-else
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <input type="hidden" name="token" :value="token" />

        <div class="grid gap-2">
            <Label for="password">New password</Label>
            <PasswordInput
                id="password"
                name="password"
                required
                v-focus
                autocomplete="new-password"
                placeholder="New password"
            />
            <p class="text-sm text-muted-foreground">
                At least {{ minLength }} characters. It must not contain your
                username, and must not be an obvious password.
            </p>
            <InputError :message="errors.password" />
        </div>

        <div class="grid gap-2">
            <Label for="password_confirmation">Type it again</Label>
            <PasswordInput
                id="password_confirmation"
                name="password_confirmation"
                required
                autocomplete="new-password"
                placeholder="Confirm new password"
            />
            <InputError :message="errors.password_confirmation" />
        </div>

        <InputError :message="errors.token" />

        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Save new password
        </Button>
    </Form>
</template>
