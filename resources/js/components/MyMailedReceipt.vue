<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
import StepHistory from '@/components/StepHistory.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { pesos } from '@/lib/refunds';
import { cancel, store } from '@/routes/my-trainings/mailed-receipt';
import type { CourierSettings, Registration } from '@/types/participant';

/** Asking for the official receipt to be sent by courier, and where it is. */
const props = defineProps<{
    registration: Registration;
    courier: CourierSettings | null;
}>();

const mailed = computed(() => props.registration.mailedReceipt);
const latest = computed(() => mailed.value?.history.at(-1));
const open = ref(false);
const cancelling = ref(false);
const form = useForm({
    address: '',
    mobile: '',
    proof_file: null as File | null,
});
const stop = useForm({ status: '' });
const id = (field: string) => `mail-${props.registration.id}-${field}`;

const send = () =>
    form.submit(store(props.registration.id), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });

const sendCancel = () =>
    stop.submit(cancel(props.registration.id), {
        preserveScroll: true,
        onSuccess: () => (cancelling.value = false),
    });
</script>

<template>
    <section :class="mailed ? 'mt-4 border-t pt-4' : 'mt-3'">
        <template v-if="mailed && latest">
            <h4 class="font-semibold">
                Mailed receipt<span class="sr-only"
                    >: {{ registration.training }}</span
                >
            </h4>
            <p class="mt-1">{{ latest.message }}</p>
            <p v-if="latest.remark" class="mt-1 wrap-anywhere">
                {{ latest.remark }}
            </p>
            <dl
                v-if="mailed.courier"
                class="mt-2 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1"
            >
                <dt class="text-muted-foreground">Courier</dt>
                <dd class="font-semibold wrap-anywhere">
                    {{ mailed.courier }}
                </dd>
                <dt class="text-muted-foreground">Tracking number</dt>
                <dd class="font-semibold wrap-anywhere">
                    {{ mailed.tracking }}
                </dd>
            </dl>
            <p class="mt-1 text-sm wrap-anywhere text-muted-foreground">
                Request no. {{ mailed.id }}, to {{ mailed.address }}
            </p>
            <details class="mt-2">
                <summary class="cursor-pointer py-1 font-medium text-primary">
                    Steps so far
                </summary>
                <StepHistory :steps="mailed.history" class="mt-2" />
            </details>
        </template>
        <!-- One line only: someone may have many past trainings. -->
        <Button
            v-if="courier && registration.canMailReceipt"
            :variant="mailed ? 'outline' : 'link'"
            :class="mailed ? 'mt-3' : 'h-auto p-0 whitespace-normal'"
            @click="open = true"
            >{{ mailed ? 'Ask again' : 'Have your official receipt mailed'
            }}<span class="sr-only">: {{ registration.training }}</span></Button
        >
        <Button
            v-if="mailed?.canCancel"
            variant="outline"
            class="mt-3"
            :aria-label="
                'Cancel the mailed receipt request: ' + registration.training
            "
            @click="cancelling = true"
            >Cancel request</Button
        >

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90dvh] overflow-y-auto">
                <form
                    v-if="courier"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="send"
                >
                    <DialogHeader>
                        <DialogTitle>Have your receipt mailed</DialogTitle>
                        <DialogDescription>
                            {{ registration.training }}, OR No.
                            {{ registration.orno }}. HRD will email you at each
                            step.
                        </DialogDescription>
                    </DialogHeader>
                    <section
                        class="rounded-lg bg-muted p-4"
                        :aria-labelledby="id('pay')"
                    >
                        <h5 :id="id('pay')" class="font-semibold">
                            Pay the courier fee by GCash first
                        </h5>
                        <dl
                            class="mt-2 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5"
                        >
                            <dt class="text-muted-foreground">GCash number</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ courier.gcash_number }}
                            </dd>
                            <dt class="text-muted-foreground">Account name</dt>
                            <dd class="font-semibold wrap-anywhere">
                                {{ courier.account_name }}
                            </dd>
                            <dt class="text-muted-foreground">Courier fee</dt>
                            <dd class="font-semibold">
                                {{ pesos(courier.courier_fee) }}
                            </dd>
                        </dl>
                        <p
                            v-if="courier.instructions"
                            class="mt-2 wrap-anywhere whitespace-pre-line"
                        >
                            {{ courier.instructions }}
                        </p>
                    </section>
                    <div class="grid gap-2">
                        <Label :for="id('file')"
                            >Proof that you paid the courier fee</Label
                        >
                        <FileDrop
                            :id="id('file')"
                            v-model="form.proof_file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            :describedby="id('file-hint')"
                        />
                        <p
                            :id="id('file-hint')"
                            class="text-sm text-muted-foreground"
                        >
                            A screenshot is fine. PDF, JPG or PNG, max 3 MB.
                        </p>
                        <InputError :message="form.errors.proof_file" />
                        <UploadProgress
                            :progress="form.proof_file ? form.progress : null"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label :for="id('address')">Delivery address</Label>
                        <Textarea
                            :id="id('address')"
                            v-model="form.address"
                            maxlength="500"
                            rows="3"
                            autocomplete="street-address"
                            :aria-describedby="id('address-hint')"
                        />
                        <p
                            :id="id('address-hint')"
                            class="text-sm text-muted-foreground"
                        >
                            House number, street, barangay, city or
                            municipality, province and ZIP code.
                        </p>
                        <InputError :message="form.errors.address" />
                    </div>
                    <div class="grid gap-2">
                        <Label :for="id('mobile')"
                            >Mobile number for the courier</Label
                        >
                        <Input
                            :id="id('mobile')"
                            v-model="form.mobile"
                            type="tel"
                            maxlength="20"
                            autocomplete="tel"
                        />
                        <InputError :message="form.errors.mobile" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button :loading="form.processing">Send request</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="cancelling">
            <DialogContent>
                <form class="grid gap-4" @submit.prevent="sendCancel">
                    <DialogHeader>
                        <DialogTitle>Cancel this request?</DialogTitle>
                        <DialogDescription>
                            Your official receipt will not be mailed. If you
                            already paid the courier fee, please contact HRD
                            about it.
                        </DialogDescription>
                    </DialogHeader>
                    <InputError :message="stop.errors.status" />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="cancelling = false"
                            >Keep it</Button
                        >
                        <Button :loading="stop.processing"
                            >Cancel request</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
