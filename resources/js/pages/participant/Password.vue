<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { section } from '@/routes/my-trainings';
import { update } from '@/routes/my-trainings/password';

const props = defineProps<{
    email: string;
    needsCurrent: boolean;
    newAccount: boolean;
    saved: boolean;
}>();

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const title = props.needsCurrent ? 'Change Password' : 'Set Your Password';

function submit() {
    form.post(update().url, {
        preserveScroll: true,
        onFinish: () => form.reset(),
    });
}
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-col gap-4">
        <div>
            <PageHeader
                :title="title"
                :back="
                    needsCurrent
                        ? { title: 'My Account', href: section('account').url }
                        : undefined
                "
            />
            <p class="text-sm text-muted-foreground">
                <template v-if="needsCurrent"
                    >You will be logged out on your other devices.</template
                >
                <template v-else-if="newAccount"
                    >Your email address is confirmed. Set a password, then fill
                    in your details.</template
                >
                <template v-else
                    >Next time, log in with your email address and this
                    password.</template
                >
            </p>
        </div>

        <Card class="max-w-xl rounded-2xl shadow-none">
            <CardContent>
                <p
                    v-if="saved"
                    class="mb-5 rounded-md bg-success px-4 py-3 text-sm text-success-foreground"
                    role="status"
                >
                    Your password has been changed.
                </p>
                <form class="flex flex-col gap-5" @submit.prevent="submit">
                    <!-- Tells the browser's password manager which account this is. -->
                    <input
                        type="email"
                        name="username"
                        autocomplete="username"
                        :value="email"
                        class="hidden"
                        readonly
                        tabindex="-1"
                    />
                    <div v-if="needsCurrent" class="grid gap-2">
                        <Label for="current_password">Current Password</Label>
                        <PasswordInput
                            id="current_password"
                            v-model="form.current_password"
                            autocomplete="current-password"
                            required
                        />
                        <InputError :message="form.errors.current_password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password">New Password</Label>
                        <PasswordInput
                            id="password"
                            v-model="form.password"
                            autocomplete="new-password"
                            aria-describedby="password-help"
                            required
                        />
                        <p
                            id="password-help"
                            class="text-sm text-muted-foreground"
                        >
                            At least 8 characters, with both letters and
                            numbers.
                        </p>
                        <InputError :message="form.errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password_confirmation"
                            >Confirm New Password</Label
                        >
                        <PasswordInput
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            autocomplete="new-password"
                            required
                        />
                    </div>
                    <Button
                        type="submit"
                        size="lg"
                        class="self-start"
                        :disabled="form.processing"
                    >
                        {{ needsCurrent ? 'Change Password' : 'Save Password' }}
                    </Button>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
