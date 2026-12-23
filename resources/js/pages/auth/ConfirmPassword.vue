<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

/**
 * Password confirmation.
 *
 * Fortify registers this route in its core with no feature flag to switch it
 * off, so the page has to exist or the route returns a 500. Nothing in otrs_v2
 * currently gates an action behind it — the features that did (two-factor
 * setup, passkey management) are disabled. It only verifies the password
 * against the stored hash and writes nothing, so it is safe against the
 * read-only legacy table.
 */
defineOptions({
    layout: {
        title: 'Confirm your password',
        description: 'Please confirm your password before continuing',
    },
});
</script>

<template>
    <Head title="Confirm password" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-2">
            <Label for="password">Password</Label>
            <PasswordInput
                id="password"
                name="password"
                required
                v-focus
                autocomplete="current-password"
                placeholder="Password"
            />
            <InputError :message="errors.password" />
        </div>

        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Confirm password
        </Button>
    </Form>
</template>
