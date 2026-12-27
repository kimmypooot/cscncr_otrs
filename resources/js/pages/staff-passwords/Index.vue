<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import { KeyRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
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

const props = defineProps<{ accounts: Account[]; minLength: number }>();

const search = ref('');
const shown = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.accounts.filter((account) =>
        [account.username, account.name, account.office]
            .join(' ')
            .toLowerCase()
            .includes(term),
    );
});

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
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Office passwords" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Office passwords"
            text="Set a new password when a field office is locked out."
        />

        <ListCard
            v-model:search="search"
            placeholder="Office or username"
            label="Search offices"
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Office</TableHead>
                        <TableHead class="max-lg:hidden"
                            >Email on file</TableHead
                        >
                        <TableHead class="max-lg:hidden"
                            >Password last changed</TableHead
                        >
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="shown.length === 0" :colspan="4"
                        ><EmptyState
                            :kind="accounts.length ? 'search' : 'nothing'"
                            :title="
                                accounts.length
                                    ? 'No office matches that search'
                                    : 'No field office accounts'
                            "
                            ><Button
                                v-if="accounts.length"
                                variant="outline"
                                @click="search = ''"
                                >Clear search</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="account in shown" :key="account.id">
                        <TableCell>
                            <b class="font-semibold">{{ account.office }}</b>
                            <p class="text-sm text-muted-foreground">
                                {{ account.username }}, {{ account.name }}
                            </p>
                        </TableCell>
                        <TableCell class="max-lg:hidden"
                            ><Badge
                                :variant="
                                    account.hasEmail ? 'success' : 'warning'
                                "
                                >{{ account.hasEmail ? 'Yes' : 'None' }}</Badge
                            ></TableCell
                        >
                        <TableCell class="max-lg:hidden">{{
                            account.changedAt ?? 'Not recorded'
                        }}</TableCell>
                        <TableCell class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                :aria-label="
                                    'Set a password for ' + account.office
                                "
                                @click="choose(account)"
                            >
                                <KeyRound class="size-3.5" />
                                Set password
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <template #footer
                >Showing {{ shown.length }} of
                {{ accounts.length }} offices</template
            >
        </ListCard>

        <Notice>
            An office with no email on file cannot use "Forgot password", so
            this page is its only way back in.
        </Notice>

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
                        <p class="text-sm text-muted-foreground">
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
