<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import { update } from '@/routes/site-maintenance';

const props = defineProps<{
    settings: {
        enabled: boolean;
        title: string;
        message: string;
        eta: string;
        updatedBy: string | null;
        updatedAt: string | null;
    };
}>();

const form = useForm({
    enabled: props.settings.enabled,
    title: props.settings.title,
    message: props.settings.message,
    eta: props.settings.eta,
});

const confirming = ref(false);

/** Only opening or closing the site needs confirming; editing the wording does not. */
function submit() {
    if (form.enabled !== props.settings.enabled) {
        confirming.value = true;
    } else {
        save();
    }
}

function save() {
    form.put(update().url, { preserveScroll: true });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="System Maintenance" />

    <div class="flex max-w-3xl flex-1 flex-col gap-5 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                System Maintenance
            </h1>
            <p class="text-sm text-muted-foreground">
                Closes the public pages of both the old and the new OTRS. Staff
                can still sign in, and document verification stays open.
            </p>
        </div>

        <Alert :variant="settings.enabled ? 'destructive' : 'default'">
            <AlertTitle
                >The public site is
                {{ settings.enabled ? 'closed' : 'open' }}</AlertTitle
            >
            <AlertDescription v-if="settings.updatedAt">
                Last changed {{ settings.updatedAt }}
                <template v-if="settings.updatedBy"
                    >by {{ settings.updatedBy }}</template
                >
            </AlertDescription>
        </Alert>

        <Card>
            <CardContent>
                <form class="flex flex-col gap-5" @submit.prevent="submit">
                    <div class="flex items-center gap-3">
                        <Switch id="enabled" v-model="form.enabled" />
                        <Label for="enabled"
                            >Maintenance Mode (closes the public site)</Label
                        >
                    </div>
                    <div class="grid gap-2">
                        <Label for="title">Maintenance Title</Label>
                        <Input
                            id="title"
                            v-model="form.title"
                            maxlength="150"
                        />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="message">Maintenance Message</Label>
                        <Textarea
                            id="message"
                            v-model="form.message"
                            rows="4"
                            maxlength="2000"
                        />
                        <InputError :message="form.errors.message" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="eta"
                            >Estimated Restoration (optional)</Label
                        >
                        <Input
                            id="eta"
                            v-model="form.eta"
                            maxlength="100"
                            placeholder="26 August 2026, 3:00 PM"
                        />
                        <InputError :message="form.errors.eta" />
                    </div>
                    <div>
                        <Button type="submit" :disabled="form.processing"
                            >Save Changes</Button
                        >
                    </div>
                </form>
            </CardContent>
        </Card>

        <AlertDialog v-model:open="confirming">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {{
                            form.enabled
                                ? 'Close the public site?'
                                : 'Reopen the public site?'
                        }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {{
                            form.enabled
                                ? 'Visitors will see the maintenance page at once, and nobody can register until you reopen it.'
                                : 'Visitors will be able to use the site and register again at once.'
                        }}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="save">
                        {{ form.enabled ? 'Close site' : 'Reopen site' }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
