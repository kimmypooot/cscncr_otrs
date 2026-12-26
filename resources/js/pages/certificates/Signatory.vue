<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { image, update } from '@/routes/certificate-signatory';

const props = defineProps<{
    signatory: {
        name: string | null;
        title: string | null;
        hasSignature: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const form = useForm({
    name: props.signatory.name ?? '',
    title: props.signatory.title ?? '',
    signature: null as File | null,
});

/** Changes after each save, so the browser fetches the new picture and clears the file field. */
const version = ref(0);

function pick(event: Event) {
    form.signature = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function save() {
    form.post(update().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.signature = null;
            version.value++;
        },
    });
}
</script>

<template>
    <Head title="Certificate Signatory" />

    <div class="flex max-w-3xl flex-1 flex-col gap-5 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Certificate Signatory
            </h1>
            <p class="text-sm text-muted-foreground">
                The Regional Director's details, as printed on every
                certificate. Certificates already issued do not change.
            </p>
        </div>

        <Alert v-if="!signatory.hasSignature">
            <AlertDescription>
                No signature is saved yet, so certificates for online trainings
                cannot be issued.
            </AlertDescription>
        </Alert>

        <Card>
            <CardContent>
                <form class="flex flex-col gap-5" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            maxlength="100"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="title">Title</Label>
                        <Input
                            id="title"
                            v-model="form.title"
                            maxlength="100"
                            placeholder="Director IV"
                            required
                        />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="signature">Signature</Label>
                        <img
                            v-if="signatory.hasSignature"
                            :src="image({ query: { v: version } }).url"
                            alt="The signature saved now"
                            class="h-20 w-fit rounded-md border bg-white p-2"
                        />
                        <Input
                            id="signature"
                            :key="version"
                            type="file"
                            accept="image/png"
                            aria-describedby="signature-hint"
                            @change="pick"
                        />
                        <p
                            id="signature-hint"
                            class="text-sm text-muted-foreground"
                        >
                            A PNG with a transparent background, up to 1 MB. It
                            is printed on online trainings only; the others are
                            signed by hand.
                        </p>
                        <InputError :message="form.errors.signature" />
                    </div>
                    <div>
                        <Button type="submit" :disabled="form.processing"
                            >Save Changes</Button
                        >
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
