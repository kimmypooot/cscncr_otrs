<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Globe } from '@lucide/vue';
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
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import { courier as courierRoute, update } from '@/routes/site-maintenance';

const props = defineProps<{
    courier: boolean;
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
    title: props.settings.title,
    message: props.settings.message,
    eta: props.settings.eta,
});

const confirming = ref(false);

/** Opening or closing the site also saves the message, so visitors never see an old one. */
function save(enabled: boolean) {
    form.transform((data) => ({ ...data, enabled })).put(update().url, {
        preserveScroll: true,
    });
}

function setCourier(enabled: boolean) {
    router.put(courierRoute().url, { enabled }, { preserveScroll: true });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Site settings" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Site settings"
            text="Turn features on or off, and close the public pages of both the old and the new OTRS while you work on them. Staff can still log in, and documents can still be verified."
        />

        <section
            class="flex flex-wrap items-center gap-5 rounded-2xl p-6"
            :class="
                settings.enabled
                    ? 'bg-warning text-warning-foreground'
                    : 'bg-success text-success-foreground'
            "
        >
            <Globe class="size-10" stroke-width="1.5" aria-hidden="true" />
            <div class="mr-auto">
                <h2 class="text-xl font-semibold">
                    The public site is
                    {{ settings.enabled ? 'closed' : 'open' }}
                </h2>
                <p>
                    {{
                        settings.enabled
                            ? 'Visitors see the message below.'
                            : 'Anyone can see trainings and register.'
                    }}
                </p>
                <p v-if="settings.updatedAt" class="text-sm">
                    Last changed {{ settings.updatedAt }}
                    <template v-if="settings.updatedBy"
                        >by {{ settings.updatedBy }}</template
                    >
                </p>
            </div>
            <Button
                size="lg"
                class="bg-[#14173a] text-white hover:bg-[#2a2e5c]"
                :disabled="form.processing"
                @click="confirming = true"
                >{{ settings.enabled ? 'Reopen site' : 'Close site' }}</Button
            >
        </section>

        <Card class="max-w-3xl">
            <CardContent class="flex items-center justify-between gap-4">
                <div>
                    <Label for="courier" class="text-base font-semibold"
                        >Courier delivery of official receipts</Label
                    >
                    <p class="text-sm text-muted-foreground">
                        Paid participants can ask for their receipt to be sent
                        by courier.
                    </p>
                </div>
                <Switch
                    id="courier"
                    :model-value="courier"
                    @update:model-value="setCourier"
                />
            </CardContent>
        </Card>

        <Card class="max-w-3xl">
            <CardHeader
                ><CardTitle class="text-base"
                    >Message shown while closed</CardTitle
                ></CardHeader
            >
            <CardContent>
                <form
                    class="flex flex-col gap-5"
                    @submit.prevent="save(settings.enabled)"
                >
                    <div class="grid gap-2">
                        <Label for="title">Title</Label>
                        <Input
                            id="title"
                            v-model="form.title"
                            maxlength="150"
                        />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="message">Message</Label>
                        <Textarea
                            id="message"
                            v-model="form.message"
                            rows="4"
                            maxlength="2000"
                        />
                        <InputError :message="form.errors.message" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="eta">Expected back (optional)</Label>
                        <Input
                            id="eta"
                            v-model="form.eta"
                            maxlength="100"
                            placeholder="26 August 2026, 3:00 PM"
                        />
                        <InputError :message="form.errors.eta" />
                    </div>
                    <div>
                        <Button type="submit" :loading="form.processing"
                            >Save message</Button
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
                            settings.enabled
                                ? 'Reopen the public site?'
                                : 'Close the public site?'
                        }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {{
                            settings.enabled
                                ? 'Visitors will be able to use the site and register again at once.'
                                : 'Visitors will see the maintenance page at once, and nobody can register until you reopen it.'
                        }}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="save(!settings.enabled)">
                        {{ settings.enabled ? 'Reopen site' : 'Close site' }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
