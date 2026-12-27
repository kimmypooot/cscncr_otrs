<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Notice from '@/components/Notice.vue';
import CertificatePreview from '@/components/CertificatePreview.vue';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { image, update } from '@/routes/certificate-signatory';
import type { Signatory } from '@/types/otrs';

const props = defineProps<{ signatory: Signatory }>();

const form = useForm({
    name: props.signatory.name ?? '',
    title: props.signatory.title ?? '',
    signature: null as File | null,
});

/** Changes after each save, so the browser fetches the new picture. */
const version = ref(0);

function save() {
    form.post(update(props.signatory.signer).url, {
        preserveScroll: true,
        onSuccess: () => {
            form.signature = null;
            version.value++;
        },
    });
}
</script>

<template>
    <section class="space-y-4" :aria-labelledby="signatory.signer + '-heading'">
        <div>
            <h2
                :id="signatory.signer + '-heading'"
                class="text-lg font-semibold"
            >
                {{ signatory.label }}
            </h2>
            <p class="text-sm text-muted-foreground">
                Signs: {{ signatory.signs.join(', ') }}
            </p>
        </div>

        <Notice v-if="!signatory.hasSignature" tone="warning">
            No signature is saved yet, so these formats cannot be issued for
            online trainings.
        </Notice>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <Card>
                <CardContent>
                    <form class="flex flex-col gap-5" @submit.prevent="save">
                        <div class="grid gap-2">
                            <Label :for="signatory.signer + '-name'"
                                >Name</Label
                            >
                            <Input
                                :id="signatory.signer + '-name'"
                                v-model="form.name"
                                maxlength="100"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="signatory.signer + '-title'"
                                >Title</Label
                            >
                            <Input
                                :id="signatory.signer + '-title'"
                                v-model="form.title"
                                maxlength="100"
                                required
                            />
                            <InputError :message="form.errors.title" />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="signatory.signer + '-signature'"
                                >Signature</Label
                            >
                            <img
                                v-if="signatory.hasSignature"
                                :src="
                                    image(signatory.signer, {
                                        query: { v: version },
                                    }).url
                                "
                                alt="The signature saved now"
                                class="h-20 w-fit rounded-md border bg-white p-2"
                            />
                            <FileDrop
                                :id="signatory.signer + '-signature'"
                                v-model="form.signature"
                                accept=".png"
                                :describedby="
                                    signatory.signer + '-signature-hint'
                                "
                            />
                            <p
                                :id="signatory.signer + '-signature-hint'"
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
                    :kind="signatory.signs[0]"
                    :signatory="form.name"
                    :title="form.title"
                />
            </div>
        </div>
    </section>
</template>
