<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { update } from '@/routes/staff-passwords';

interface Account {
    id: number;
    username: string;
    name: string;
    office: string;
    hasEmail: boolean;
    changedAt: string | null;
}

defineProps<{ accounts: Account[]; minLength: number }>();

const open = ref(false);
const target = ref<Account | null>(null);
const form = useForm({ password: '', password_confirmation: '' });

function choose(account: Account) {
    target.value = account;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function submit() {
    if (target.value === null) {
        return;
    }

    form.put(update(target.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Password Management" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Password Management for CSC Field Offices
            </h1>
            <p class="text-sm text-muted-foreground">
                Set a new password when an office is locked out. An office with
                no email on file cannot use "Forgot password", so this is its
                only way back in.
            </p>
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Username</TableHead>
                            <TableHead>Name</TableHead>
                            <TableHead>Email</TableHead>
                            <TableHead>Password last changed</TableHead>
                            <TableHead></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="accounts.length === 0" :colspan="5">
                            No field office accounts.
                        </TableEmpty>
                        <TableRow v-for="account in accounts" :key="account.id">
                            <TableCell class="font-medium">{{
                                account.username
                            }}</TableCell>
                            <TableCell>
                                {{ account.name }}
                                <p class="text-xs text-muted-foreground">
                                    {{ account.office }}
                                </p>
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ account.hasEmail ? 'Yes' : 'None' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ account.changedAt ?? 'Not recorded' }}
                            </TableCell>
                            <TableCell class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="choose(account)"
                                >
                                    <KeyRound class="size-3.5" />
                                    Set password
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Set password for {{ target?.username }}</DialogTitle
                    >
                    <DialogDescription>
                        This replaces the current password at once and signs
                        that account out everywhere. Give the new one to the
                        office yourself; nothing is emailed.
                    </DialogDescription>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="password">New Password</Label>
                        <PasswordInput
                            id="password"
                            v-model="form.password"
                            autocomplete="new-password"
                            required
                        />
                        <p class="text-xs text-muted-foreground">
                            At least {{ minLength }} characters, without the
                            office's username.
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
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing"
                            >Save</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
