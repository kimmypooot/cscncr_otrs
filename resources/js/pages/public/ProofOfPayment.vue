<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { store } from '@/routes/proof-of-payment';

const props = defineProps<{
    trainings: { id: number; label: string }[];
    choices: { id: number; name: string }[];
    received: boolean;
}>();

const form = useForm({
    training_id: '' as number | '',
    email: '',
    participant_id: '' as number | '',
    proof_file: null as File | null,
    consent: false,
    replace: false,
});

const fileInput = ref<HTMLInputElement | null>(null);

// Kept here because the server sends the names once, and later errors must not lose them.
const people = ref<{ id: number; name: string }[]>([]);
watch(
    () => props.choices,
    (choices) => {
        if (choices.length) people.value = choices;
    },
);

const askReplace = ref(false);
watch(
    () => form.errors.replace,
    (message) => {
        if (message) askReplace.value = true;
    },
);

watch([() => form.training_id, () => form.email], () => {
    people.value = [];
    form.participant_id = '';
});
// Agreeing to replace one person's file must not carry over to another's.
watch([() => form.training_id, () => form.email, () => form.participant_id], () => {
    askReplace.value = false;
    form.replace = false;
});

function submit() {
    form.post(store().url, {
        preserveScroll: 'errors',
        onSuccess: () => {
            form.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
}

const steps = [
    ['Select Training', 'Choose your enrolled training program'],
    ['Enter Your Email', 'Use the email address you registered with'],
    ['Upload Receipt', 'Attach your payment document'],
];

const fieldClass =
    'w-full border border-rule bg-white px-3 py-2 text-[0.9375rem] text-ink focus:border-seal focus:ring-2 focus:ring-seal/20 focus:outline-none';
const labelClass = 'mb-1 block text-[0.8125rem] text-ink/65';
const errorClass = 'mt-1 block text-[0.875rem] leading-relaxed text-urgent';
</script>

<template>
    <Head title="Upload Proof of Payment" />

    <PageBanner title="Upload Proof of Payment" eyebrow="Official Gov't Portal">
        Submit your payment confirmation for enrolled CSC NCR training programs quickly and securely.
    </PageBanner>

    <div class="mx-auto grid max-w-6xl items-start gap-6 px-5 pt-4 pb-16 lg:grid-cols-[19rem_1fr]">
      <aside class="rounded-lg bg-seal p-7 text-white shadow-md">
        <h2 class="text-[1.0625rem] font-semibold">How it works</h2>
        <ol class="mt-5 flex flex-col gap-5">
            <li v-for="([title, body], i) in steps" :key="title" class="flex gap-3">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-mint font-semibold text-navy" aria-hidden="true">{{ i + 1 }}</span>
                <span class="text-[0.875rem] text-white/80"><strong class="block text-[0.9375rem] text-white">{{ title }}</strong>{{ body }}</span>
            </li>
        </ol>
      </aside>
      <div class="public-card">
        <h2 class="text-[1.25rem] font-bold text-seal">Proof of Payment</h2>
        <p class="mt-1 text-[0.9375rem] text-ink/70">Complete the form below to upload your payment receipt.</p>
        <div v-if="received" class="mt-8 border-l-4 border-seal bg-white px-5 py-4" role="status">
            <p class="font-semibold text-ink">Submitted Successfully!</p>
            <p class="mt-1 text-[0.9375rem] text-ink/75">
                Your proof of payment has been received. Our team will process it shortly.
            </p>
        </div>

        <form class="mt-8 flex flex-col gap-5" novalidate @submit.prevent="submit">
            <label class="block">
                <span :class="labelClass">Training Program</span>
                <select v-model="form.training_id" :class="fieldClass" required>
                    <option value="" disabled>Select a training program</option>
                    <option v-for="t in trainings" :key="t.id" :value="t.id">{{ t.label }}</option>
                </select>
                <span v-if="form.errors.training_id" :class="errorClass" role="alert">{{ form.errors.training_id }}</span>
            </label>

            <label class="block">
                <span :class="labelClass">Email Address</span>
                <input v-model="form.email" type="email" autocomplete="email" maxlength="64" :class="fieldClass" required />
                <span v-if="form.errors.email" :class="errorClass" role="alert">{{ form.errors.email }}</span>
            </label>

            <label v-if="people.length" class="block">
                <span :class="labelClass">Participant Name</span>
                <select v-model="form.participant_id" :class="fieldClass" required>
                    <option value="" disabled>Select participant</option>
                    <option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
                <span v-if="form.errors.participant_id" :class="errorClass" role="alert">{{ form.errors.participant_id }}</span>
            </label>

            <label class="block">
                <span :class="labelClass">Proof of Payment</span>
                <input
                    ref="fileInput"
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    :class="fieldClass"
                    required
                    @change="form.proof_file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
                <span class="mt-1 block text-[0.8125rem] leading-relaxed text-ink/65">
                    Must clearly show a confirmed or completed payment transaction. Screenshots of online payments and
                    mobile bank transfers are accepted. Accepted formats: PDF, JPG, PNG. Max 3MB.
                </span>
                <span v-if="form.errors.proof_file" :class="errorClass" role="alert">{{ form.errors.proof_file }}</span>
            </label>

            <div class="border-t border-rule pt-5">
                <p class="text-[0.875rem] leading-relaxed text-ink/75">
                    In compliance with the <strong>Data Privacy Act of 2012</strong>, the personal information you provide
                    on this form will be collected and used strictly for official communication and processing purposes
                    related to your training enrollment.
                </p>
                <label class="mt-3 flex items-start gap-2 text-[0.9375rem] text-ink">
                    <input v-model="form.consent" type="checkbox" class="mt-1 size-4 accent-seal" required />
                    I consent to the collection and use of my information as described above.
                </label>
                <span v-if="form.errors.consent" :class="errorClass" role="alert">{{ form.errors.consent }}</span>
            </div>

            <div v-if="askReplace" class="border-l-4 border-urgent bg-white px-4 py-3">
                <p class="text-[0.9375rem] text-ink" role="alert">
                    A proof of payment record already exists for this participant. Would you like to replace it?
                </p>
                <label class="mt-2 flex items-center gap-2 text-[0.9375rem] text-ink">
                    <input v-model="form.replace" type="checkbox" class="size-4 accent-seal" />
                    Yes, replace
                </label>
            </div>

            <div>
                <button
                    type="submit"
                    class="rounded-md bg-seal px-5 py-2.5 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60"
                    :disabled="form.processing || (askReplace && !form.replace)"
                >
                    {{ form.processing ? 'Uploading, please wait…' : 'Submit Proof of Payment' }}
                </button>
            </div>
        </form>
      </div>
    </div>
</template>
