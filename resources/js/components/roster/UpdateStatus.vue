<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import ReceiptFields from '@/components/roster/ReceiptFields.vue';
import WithdrawalAnswer from '@/components/roster/WithdrawalAnswer.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { payment } from '@/routes/participants';
import { destroy as proofDestroy } from '@/routes/participants/proof';
import type { PersonPayment } from '@/types/otrs';

/** One window to choose what a person's status becomes. Give it a `key` of the person's id. */
const props = defineProps<{ person: PersonPayment }>();
const emit = defineEmits<{ close: [] }>();

const RETURN = 'Return the proof';

const form = useForm({
    choice: '',
    orno: props.person.orno ?? '',
    ordate: props.person.ordate ?? '',
    collecting_officer: props.person.collecting_officer ?? '',
    reason: '',
});

/** Only what this person's status can become from where it is now. */
const options = computed(() => {
    const { status, proof, free } = props.person;
    const owes = status === 'Pending' || status === 'Promissory Note';
    const list: { value: string; label?: string; hint: string }[] = [];

    if (free) {
        if (status !== 'Free') {
            list.push({
                // Stored as Pending: "Free" is how it reads on a training with no fee.
                value: 'Pending',
                label: 'Free',
                hint: 'They are taking part after all. There is nothing to pay.',
            });
        }
    } else if (status === 'Paid') {
        list.push({
            value: 'Paid',
            label: 'Correct the receipt',
            hint: 'They stay Paid. Change the OR number, date or officer.',
        });
    } else {
        list.push({
            value: 'Paid',
            hint: proof
                ? 'The proof is correct. Enter the OR number and date.'
                : 'They paid at the office. Enter the OR number and date.',
        });
    }

    if (owes && proof) {
        list.push({
            value: RETURN,
            label: 'Return to participant',
            hint: 'The proof has a problem. They can correct it and send it again.',
        });
    }

    if (!free && status !== 'Promissory Note') {
        list.push({
            value: 'Promissory Note',
            hint:
                status === 'Paid'
                    ? 'Marked Paid by mistake. The OR stays in the payment history.'
                    : 'They will pay later. The certificate waits for the payment.',
        });
    }

    if (!free && status !== 'Pending') {
        list.push({
            value: 'Pending',
            hint:
                status === 'Cancelled' || status === 'Not Qualified'
                    ? 'They are taking part after all, and still have to pay.'
                    : 'Marked by mistake. The old entry stays in the payment history.',
        });
    }

    if (status !== 'Not Qualified') {
        list.push({
            value: 'Not Qualified',
            hint: 'They do not meet the requirements of this training.',
        });
    }

    if (status !== 'Cancelled') {
        list.push({
            value: 'Cancelled',
            hint: 'They are no longer attending. The number of slots does not change by itself.',
        });
    }

    return list;
});

/** The office's officers, plus whoever is already recorded, so saving never drops a name. */
const officers = computed(() => {
    const recorded = props.person.collecting_officer;

    return recorded && !props.person.officers.includes(recorded)
        ? [recorded, ...props.person.officers]
        : props.person.officers;
});

function save() {
    const done = {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('close'),
    };

    if (form.choice === RETURN) {
        form.transform(({ reason }) => ({ reason })).delete(
            proofDestroy(props.person.id).url,
            done,
        );

        return;
    }

    form.transform((data) => ({
        status: data.choice,
        // A receipt belongs to money received; the history keeps the old one.
        // Cancelled is the exception: the server keeps it, for a refund.
        ...(data.choice === 'Paid'
            ? {
                  orno: data.orno,
                  ordate: data.ordate,
                  collecting_officer: data.collecting_officer,
              }
            : {}),
    })).post(payment(props.person.id).url, done);
}

const error = (key: string) => (form.errors as Record<string, string>)[key];
</script>

<template>
    <Dialog open @update:open="(open) => !open && emit('close')">
        <DialogContent class="max-h-[90svh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>Update status</DialogTitle>
                <DialogDescription class="wrap-anywhere">
                    {{ person.name }} is now {{ person.status
                    }}<template v-if="person.orno"
                        >, OR {{ person.orno }}</template
                    >.
                </DialogDescription>
            </DialogHeader>

            <WithdrawalAnswer
                v-if="person.withdrawal"
                :person="person"
                class="rounded-lg"
                @done="emit('close')"
            />

            <a
                v-if="person.proof?.url"
                :href="person.proof.url"
                target="_blank"
                rel="noopener"
                class="block overflow-hidden rounded-lg border bg-muted focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
            >
                <img
                    v-if="person.proof.image"
                    :src="person.proof.image"
                    :alt="'Proof of payment of ' + person.name"
                    class="h-40 w-full object-contain"
                />
                <span
                    class="flex items-center justify-center gap-2 px-4 py-2.5 font-medium text-primary hover:underline"
                    >Open proof of payment<ExternalLink
                        class="size-4"
                        aria-hidden="true"
                /></span>
            </a>
            <p v-else-if="person.proof" class="text-sm text-muted-foreground">
                The proof of payment is recorded, but its file is missing.
            </p>

            <form class="space-y-4" @submit.prevent="save">
                <fieldset class="space-y-2">
                    <legend class="mb-2 text-sm font-medium">
                        Change it to
                    </legend>
                    <template v-for="option in options" :key="option.value"
                        ><label
                            class="flex cursor-pointer items-start gap-3 rounded-lg border bg-card px-4 py-2.5 has-checked:border-primary has-checked:bg-secondary has-focus-visible:ring-3 has-focus-visible:ring-ring"
                        >
                            <input
                                v-model="form.choice"
                                type="radio"
                                name="choice"
                                :value="option.value"
                                class="mt-1 size-4 shrink-0 accent-primary"
                            />
                            <span>
                                <b class="block font-semibold">{{
                                    option.label ?? option.value
                                }}</b>
                                <span class="text-sm text-muted-foreground">{{
                                    option.hint
                                }}</span>
                            </span>
                        </label>
                        <ReceiptFields
                            v-if="
                                option.value === 'Paid' &&
                                form.choice === 'Paid'
                            "
                            class="px-1 pt-1 pb-3"
                            v-model:orno="form.orno"
                            v-model:ordate="form.ordate"
                            v-model:officer="form.collecting_officer"
                            :officers="officers"
                            :errors="form.errors"
                        />
                        <div
                            v-if="
                                option.value === RETURN &&
                                form.choice === RETURN
                            "
                            class="grid gap-1.5 px-1 pt-1 pb-3"
                        >
                            <Label for="reason"
                                >What is wrong with the proof?</Label
                            >
                            <Textarea
                                id="reason"
                                v-model="form.reason"
                                maxlength="300"
                                rows="2"
                                required
                                aria-describedby="reason-hint"
                            />
                            <p
                                id="reason-hint"
                                class="text-sm text-muted-foreground"
                            >
                                Emailed to the participant.
                            </p>
                            <InputError :message="form.errors.reason" />
                        </div>
                    </template>
                    <InputError :message="error('status')" />
                </fieldset>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('close')"
                        >Close</Button
                    >
                    <Button
                        type="submit"
                        :loading="form.processing"
                        :disabled="!form.choice"
                        >Save</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
