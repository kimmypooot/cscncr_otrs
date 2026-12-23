<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit, update } from '@/routes/password';

/**
 * Change your own password.
 *
 * Port of admin/hrd/change_pw.php. The policy is stated on the form rather than
 * only enforced on submit, because the legacy version of this form accepted any
 * non-empty string and staff have no reason to expect otherwise.
 *
 * This is the only screen in settings that writes to the legacy staff row, and
 * it writes the password and nothing else — there is no profile screen beside
 * it, and no delete-account button. See routes/settings.php.
 */
defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Password',
                href: edit(),
            },
        ],
    },
});

defineProps<{
    minLength: number;
}>();

const page = usePage();
const status = computed(() => page.props.status as string | undefined);
</script>

<template>
    <Head title="Change password" />

    <h1 class="sr-only">Change password</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Change password"
            description="Choose a new password for your OTRS account"
        />

        <p
            v-if="status"
            class="text-sm font-medium text-green-600"
            data-test="password-status"
        >
            {{ status }}
        </p>

        <Form
            v-bind="update.form()"
            :reset-on-success="[
                'current_password',
                'password',
                'password_confirmation',
            ]"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-2">
                <Label for="current_password">Current password</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    required
                    autocomplete="current-password"
                    placeholder="Current password"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="password">New password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="New password"
                />
                <p class="text-xs text-muted-foreground">
                    At least {{ minLength }} characters. It must not contain
                    your username, and must not be an obvious password.
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm new password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Confirm new password"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div>
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    Change password
                </Button>
            </div>
        </Form>
    </div>
</template>
