<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { ExternalLink, FileText, FileX } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import WithdrawalAnswer from '@/components/roster/WithdrawalAnswer.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { payment } from '@/routes/participants';
import type { PersonPayment } from '@/types/otrs';

/** The receipt, and what was paid. Give it a `key` of the person's id: the form belongs to one person. */
const props = defineProps<{ person: PersonPayment; statuses: string[] }>();

/** "Free" is how a held slot reads on a training with no fee; it is stored as Pending. */
const stored = () =>
    props.person.status === 'Free' ? 'Pending' : props.person.status;
const choices = computed(() =>
    props.person.free
        ? [
              { value: 'Pending', label: 'Free' },
              ...['Not Qualified', 'Cancelled'].map((s) => ({
                  value: s,
                  label: s,
              })),
          ]
        : props.statuses.map((s) => ({ value: s, label: s })),
);

const form = useForm({
    status: stored(),
    orno: props.person.orno ?? '',
    ordate: props.person.ordate ?? '',
    collecting_officer: props.person.collecting_officer ?? '',
});

/** The office's officers, plus whoever is already recorded, so saving never drops a name. */
const officers = computed(() => {
    const recorded = props.person.collecting_officer;

    return recorded && !props.person.officers.includes(recorded)
        ? [recorded, ...props.person.officers]
        : props.person.officers;
});

const DOTS: Record<string, string> = {
    Paid: 'bg-ok',
    Free: 'bg-ok',
    Pending: 'bg-sun',
    'Promissory Note': 'bg-promise',
    'Not Qualified': 'bg-late',
};

const save = () =>
    form.post(payment(props.person.id).url, {
        preserveScroll: true,
        preserveState: true,
    });
</script>

<template>
    <div>
        <!-- Approving changes the status, so the form below starts again from it. -->
        <WithdrawalAnswer
            :person="person"
            class="border-t"
            @done="form.status = stored()"
        />

        <a
            v-if="person.proof?.url"
            :href="person.proof.url"
            target="_blank"
            rel="noopener"
            class="group block border-y bg-muted focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
        >
            <img
                v-if="person.proof.image"
                :src="person.proof.image"
                :alt="'Proof of payment of ' + person.name"
                class="h-48 w-full object-contain"
            />
            <span
                class="flex items-center justify-center gap-2 px-4 py-3 font-medium text-primary group-hover:underline"
                ><FileText
                    v-if="!person.proof.image"
                    class="size-5"
                    aria-hidden="true" />Open proof of payment<ExternalLink
                    class="size-4"
                    aria-hidden="true"
            /></span>
        </a>
        <p
            v-else-if="person.proof || !person.free"
            class="flex items-center justify-center gap-2 border-y bg-muted px-4 py-6 text-center text-muted-foreground"
        >
            <FileX class="size-5 shrink-0" aria-hidden="true" />{{
                person.proof
                    ? 'The proof of payment is recorded, but its file is missing.'
                    : 'No proof of payment yet'
            }}
        </p>

        <form class="space-y-4 p-5" @submit.prevent="save">
            <fieldset>
                <legend class="mb-1.5 text-sm font-medium">
                    Payment status
                </legend>
                <div class="grid grid-cols-2 gap-1.5">
                    <label
                        v-for="{ value, label } in choices"
                        :key="value"
                        class="flex cursor-pointer items-center gap-2 rounded-lg border bg-card px-3 py-2 text-sm font-medium has-checked:border-primary has-checked:bg-secondary has-focus-visible:ring-3 has-focus-visible:ring-ring"
                    >
                        <input
                            v-model="form.status"
                            type="radio"
                            name="payment-status"
                            :value="value"
                            class="sr-only"
                        />
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :class="DOTS[label] ?? 'bg-muted-foreground'"
                            aria-hidden="true"
                        ></span
                        >{{ label }}
                    </label>
                </div>
                <InputError :message="form.errors.status" />
            </fieldset>
            <div v-if="!person.free" class="grid grid-cols-2 items-start gap-3">
                <div class="grid gap-1.5">
                    <Label for="orno">OR No.</Label>
                    <Input id="orno" v-model="form.orno" maxlength="12" />
                    <InputError :message="form.errors.orno" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="ordate">Date of OR</Label>
                    <Input id="ordate" v-model="form.ordate" type="date" />
                    <InputError :message="form.errors.ordate" />
                </div>
            </div>
            <div v-if="!person.free" class="grid gap-1.5">
                <Label for="collecting_officer">Collecting officer</Label>
                <NativeSelect
                    id="collecting_officer"
                    v-model="form.collecting_officer"
                    class="w-full"
                >
                    <option value="">Select</option>
                    <option v-for="name in officers" :key="name" :value="name">
                        {{ name }}
                    </option>
                </NativeSelect>
                <InputError :message="form.errors.collecting_officer" />
            </div>
            <Button type="submit" class="w-full" :loading="form.processing">{{
                person.free ? 'Save status' : 'Save payment'
            }}</Button>
        </form>
    </div>
</template>
