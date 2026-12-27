<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { keepApart, merge } from '@/routes/duplicate-accounts';
import { show } from '@/routes/participants';
import type { DuplicateGroup } from '@/types/duplicates';

/** One person with more than one account, for HRD to check and merge. Temporary. */
const props = defineProps<{ group: DuplicateGroup }>();

const form = useForm({
    keep: props.group.keep,
    // Nothing is chosen beforehand where there is something to check.
    emails: props.group.likely
        ? props.group.accounts.map((a) => a.email)
        : [props.group.keep],
});
const apart = useForm({});
const confirming = ref(false);

const moving = computed(() =>
    props.group.accounts.filter(
        (a) => form.emails.includes(a.email) && a.email !== form.keep,
    ),
);
const registrations = computed(() =>
    moving.value.reduce((sum, a) => sum + a.trainings.length, 0),
);
const kept = computed(() =>
    props.group.accounts.find((a) => a.email === form.keep),
);

function choose(email: string) {
    form.keep = email;

    if (!form.emails.includes(email)) {
        form.emails.push(email);
    }
}

const submit = () =>
    form.post(merge(props.group.key).url, { preserveScroll: true });
const different = () =>
    apart.post(keepApart(props.group.key).url, { preserveScroll: true });
</script>

<template>
    <Card>
        <CardContent class="space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="mr-auto text-lg font-semibold wrap-anywhere">
                    {{ group.person }}
                </h2>
                <Badge
                    v-for="reason in group.reasons"
                    :key="reason"
                    variant="secondary"
                    >{{ reason }}</Badge
                >
                <Badge
                    v-for="warning in group.warnings"
                    :key="warning"
                    class="bg-warning text-warning-foreground"
                    >{{ warning }}</Badge
                >
            </div>

            <ul class="grid gap-4 lg:grid-cols-2">
                <li
                    v-for="account in group.accounts"
                    :key="account.email"
                    class="space-y-3 rounded-lg border p-4"
                    :class="
                        form.emails.includes(account.email)
                            ? 'border-primary bg-secondary/40'
                            : ''
                    "
                >
                    <p class="font-semibold wrap-anywhere">
                        {{ account.email }}
                    </p>
                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                        <label class="flex items-center gap-2">
                            <input
                                v-model="form.emails"
                                type="checkbox"
                                class="size-4 accent-primary"
                                :value="account.email"
                                :disabled="account.email === form.keep"
                            />
                            Same person<span class="sr-only"
                                >: {{ account.email }}</span
                            >
                        </label>
                        <label class="flex items-center gap-2">
                            <input
                                type="radio"
                                class="size-4 accent-primary"
                                :name="`keep-${group.key}`"
                                :value="account.email"
                                :checked="account.email === form.keep"
                                @change="choose(account.email)"
                            />
                            Keep this email<span class="sr-only"
                                >: {{ account.email }}</span
                            >
                        </label>
                    </div>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm"
                    >
                        <dt class="text-muted-foreground">Name</dt>
                        <dd class="wrap-anywhere">
                            {{ account.names.join('; ') }}
                        </dd>
                        <dt class="text-muted-foreground">Mobile</dt>
                        <dd>{{ account.mobiles.join(', ') || 'None' }}</dd>
                        <template v-if="account.birthdate">
                            <dt class="text-muted-foreground">Birthdate</dt>
                            <dd>{{ account.birthdate }}</dd>
                        </template>
                        <dt class="text-muted-foreground">Agency</dt>
                        <dd class="wrap-anywhere">{{ account.agency }}</dd>
                        <dt class="text-muted-foreground">Login</dt>
                        <dd>
                            {{
                                account.hasPassword
                                    ? 'Has a password'
                                    : 'No password yet'
                            }}
                        </dd>
                    </dl>
                    <p
                        v-if="account.sharedWith"
                        class="rounded-md bg-warning px-3 py-2 text-sm text-warning-foreground"
                    >
                        {{ account.sharedWith }} other
                        {{ account.sharedWith === 1 ? 'person' : 'people' }}
                        registered with this email. Their registrations will not
                        move.
                    </p>
                    <details :open="account.trainings.length <= 3">
                        <summary class="cursor-pointer text-sm font-medium">
                            {{ account.trainings.length }}
                            {{
                                account.trainings.length === 1
                                    ? 'registration'
                                    : 'registrations'
                            }}
                        </summary>
                        <ul class="mt-2 space-y-1.5 text-sm">
                            <li
                                v-for="training in account.trainings"
                                :key="training.id"
                            >
                                <Link
                                    :href="show(training.id)"
                                    class="text-primary hover:underline"
                                    >{{ training.name }}</Link
                                >
                                <span class="text-muted-foreground">
                                    {{
                                        [training.date, training.status]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}</span
                                >
                                <b v-if="training.twice" class="text-late">
                                    Registered twice</b
                                >
                            </li>
                        </ul>
                    </details>
                </li>
            </ul>

            <p v-if="group.twice" class="text-sm text-late">
                This person is registered twice for the same training. Merging
                keeps both registrations. Open the extra one to settle it.
            </p>
            <InputError :message="form.errors.emails ?? form.errors.keep" />

            <div class="flex flex-wrap gap-2">
                <Button
                    :disabled="moving.length === 0"
                    :loading="form.processing"
                    @click="confirming = true"
                    >Merge into one account</Button
                >
                <Button
                    variant="outline"
                    :loading="apart.processing"
                    @click="different"
                    >Different people</Button
                >
            </div>
        </CardContent>
    </Card>

    <AlertDialog v-model:open="confirming">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>Merge into {{ form.keep }}?</AlertDialogTitle>
                <AlertDialogDescription as="div" class="space-y-2">
                    <p>
                        {{ registrations }}
                        {{
                            registrations === 1
                                ? 'registration'
                                : 'registrations'
                        }}
                        of {{ group.person }} will move from
                        {{ moving.map((a) => a.email).join(', ') }}. Payments
                        and certificates stay as they are.
                    </p>
                    <p>
                        Whoever can open {{ form.keep }} will see these
                        registrations and certificates. No email is sent, so
                        please tell the participant which address to log in
                        with.
                    </p>
                    <p v-if="kept?.sharedWith" class="font-semibold text-late">
                        Other people also use this email. They will see these
                        registrations too.
                    </p>
                </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>Cancel</AlertDialogCancel>
                <AlertDialogAction @click="submit">Merge</AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
