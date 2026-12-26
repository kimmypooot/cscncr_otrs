<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import RefundHistory from '@/components/RefundHistory.vue';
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
import { refund } from '@/routes/my-trainings';
import type { Registration } from '@/types/participant';

/** Asking for a fee back, and where that request is. */
const props = defineProps<{ registration: Registration }>();

const latest = computed(() => props.registration.refund?.history.at(-1));
const open = ref(false);
const form = useForm({
    amount: '',
    reason: '',
    account_name: '',
    bank_name: '',
    account_number: '',
});
const id = (field: string) => `refund-${props.registration.id}-${field}`;

const send = () =>
    form.post(refund(props.registration.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
</script>

<template>
    <section class="mt-4 border-t pt-4">
        <h4 class="font-semibold">
            Refund<span class="sr-only">: {{ registration.training }}</span>
        </h4>
        <template v-if="registration.refund && latest">
            <p class="mt-1">{{ latest.message }}</p>
            <p v-if="latest.remark" class="mt-1 wrap-anywhere">
                {{ latest.remark }}
            </p>
            <p class="mt-1 text-sm text-muted-foreground">
                Refund no. {{ registration.refund.id }},
                {{ pesos(registration.refund.amount) }}
            </p>
            <details class="mt-2">
                <summary class="cursor-pointer py-1 font-medium text-primary">
                    Steps so far
                </summary>
                <RefundHistory
                    :steps="registration.refund.history"
                    class="mt-2"
                />
            </details>
        </template>
        <p v-else class="mt-1">
            You paid for this training (OR No. {{ registration.orno }}). You can
            ask for your fee back.
        </p>
        <Button
            v-if="registration.canRefund"
            variant="outline"
            class="mt-3"
            :aria-label="'Ask for a refund of ' + registration.training"
            @click="open = true"
            >{{
                registration.refund ? 'Ask again' : 'Ask for a refund'
            }}</Button
        >

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90dvh] overflow-y-auto">
                <form class="grid gap-4" novalidate @submit.prevent="send">
                    <DialogHeader>
                        <DialogTitle>Ask for a refund</DialogTitle>
                        <DialogDescription>
                            {{ registration.training }}, OR No.
                            {{ registration.orno }}. HRD will check your request
                            and email you at each step.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-2">
                        <Label :for="id('amount')" class="leading-normal"
                            >Amount on your official receipt, in pesos</Label
                        >
                        <Input
                            :id="id('amount')"
                            v-model="form.amount"
                            inputmode="decimal"
                        />
                        <InputError :message="form.errors.amount" />
                    </div>
                    <div class="grid gap-2">
                        <Label :for="id('reason')"
                            >Why are you asking for a refund?</Label
                        >
                        <Textarea
                            :id="id('reason')"
                            v-model="form.reason"
                            maxlength="500"
                            rows="3"
                        />
                        <InputError :message="form.errors.reason" />
                    </div>
                    <fieldset class="grid gap-4 border-t pt-4">
                        <legend class="sr-only">Where to send it</legend>
                        <p class="font-semibold" aria-hidden="true">
                            Where to send it
                        </p>
                        <div class="grid gap-2">
                            <Label :for="id('bank')">Bank</Label>
                            <Input
                                :id="id('bank')"
                                v-model="form.bank_name"
                                maxlength="160"
                            />
                            <InputError :message="form.errors.bank_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="id('name')">Name on the account</Label>
                            <Input
                                :id="id('name')"
                                v-model="form.account_name"
                                maxlength="160"
                            />
                            <InputError :message="form.errors.account_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="id('number')">Account number</Label>
                            <Input
                                :id="id('number')"
                                v-model="form.account_number"
                                inputmode="numeric"
                                maxlength="30"
                                autocomplete="off"
                                :aria-describedby="id('number-hint')"
                            />
                            <p
                                :id="id('number-hint')"
                                class="text-sm text-muted-foreground"
                            >
                                Only HRD can see it. Please check it: the refund
                                goes to this account.
                            </p>
                            <InputError :message="form.errors.account_number" />
                        </div>
                    </fieldset>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button :disabled="form.processing"
                            >Send request</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>
