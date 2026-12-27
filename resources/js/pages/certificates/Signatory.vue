<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import CertificatePreview from '@/components/CertificatePreview.vue';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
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
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const form = useForm({
    name: props.signatory.name ?? '',
    title: props.signatory.title ?? '',
    signature: null as File | null,
});

/** Changes after each save, so the browser fetches the new picture. */
const version = ref(0);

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
    <Head title="Certificate signatory" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Certificate signatory"
            text="The Regional Director's details, as printed on every certificate. Certificates already issued do not change."
        />

        <Notice v-if="!signatory.hasSignature" tone="warning">
            No signature is saved yet, so certificates for online trainings
            cannot be issued.
        </Notice>

        <div class="grid items-start gap-6 xl:grid-cols-2">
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
                            <FileDrop
                                id="signature"
                                v-model="form.signature"
                                accept=".png"
                                describedby="signature-hint"
                            />
                            <p
                                id="signature-hint"
                                class="text-sm text-muted-foreground"
                            >
                                A PNG with a transparent background, up to 1 MB.
                                It is printed on online trainings only; the
                                others are signed by hand.
                            </p>
                            <InputError :message="form.errors.signature" />
                            <UploadProgress
                                :progress="
                                    form.signature ? form.progress : null
                                "
                            />
                        </div>
                        <div>
                            <Button type="submit" :loading="form.processing"
                                >Save</Button
                            >
                        </div>
                    </form>
                </CardContent>
            </Card>
            <div class="rounded-2xl bg-secondary p-6">
                <p class="mb-4 font-semibold">Where it appears</p>
                <CertificatePreview
                    :signatory="form.name"
                    :title="form.title"
                />
            </div>
        </div>
    </div>
</template>
