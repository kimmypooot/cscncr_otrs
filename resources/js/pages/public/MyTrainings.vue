<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import { proof, signOut } from '@/routes/my-trainings';

defineProps<{
    email: string;
    received: number | null;
    registrations: {
        id: number;
        name: string;
        training: string;
        dates: string | null;
        status: string;
        statusTraining: string | null;
        hasProof: boolean;
        canUpload: boolean;
    }[];
}>();

/** The registration whose upload form is open; one at a time. */
const uploading = ref<number | null>(null);
const form = useForm({ proof_file: null as File | null, consent: false });

function open(id: number) {
    form.reset();
    form.clearErrors();
    uploading.value = id;
}

function submit(id: number) {
    form.post(proof(id).url, { preserveScroll: true, onSuccess: () => (uploading.value = null) });
}

const errorClass = 'mt-1 block text-[0.875rem] leading-relaxed text-urgent';
const buttonClass =
    'rounded-md bg-seal px-4 py-2 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60';
</script>

<template>
    <Head title="My Trainings" />

    <PageBanner title="My Trainings" eyebrow="Participant Account">
        <span class="break-all">Signed in as {{ email }}</span>
    </PageBanner>

    <div class="mx-auto flex max-w-4xl flex-col gap-4 px-5 pt-4 pb-16">
        <button
            type="button"
            class="self-end text-[0.9375rem] font-medium text-seal hover:underline"
            @click="router.post(signOut().url)"
        >
            Log Out
        </button>

        <section v-for="r in registrations" :key="r.id" class="public-card">
            <h2 class="text-[1.125rem] font-semibold text-seal">{{ r.training }}</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-[0.9375rem] sm:grid-cols-2">
                <div><dt class="text-[0.8125rem] text-ink/65">Participant Name</dt><dd>{{ r.name }}</dd></div>
                <div><dt class="text-[0.8125rem] text-ink/65">Date of Training</dt><dd>{{ r.dates }}</dd></div>
                <div><dt class="text-[0.8125rem] text-ink/65">Payment Status</dt><dd>{{ r.status }}</dd></div>
                <div><dt class="text-[0.8125rem] text-ink/65">Status of Training</dt><dd>{{ r.statusTraining }}</dd></div>
                <div>
                    <dt class="text-[0.8125rem] text-ink/65">Proof of Payment</dt>
                    <dd>{{ r.hasProof ? 'Submitted' : 'Not yet submitted' }}</dd>
                </div>
            </dl>

            <p v-if="received === r.id" class="mt-4 border-l-4 border-seal bg-wash px-4 py-3 text-[0.9375rem]" role="status">
                Submitted Successfully! Your proof of payment has been received. Our team will process it shortly.
            </p>

            <button v-if="r.canUpload && uploading !== r.id" type="button" class="mt-4" :class="buttonClass" @click="open(r.id)">
                {{ r.hasProof ? 'Replace Proof of Payment' : 'Upload Proof of Payment' }}
            </button>

            <form v-if="uploading === r.id" class="mt-4 flex flex-col gap-4 border-t border-rule pt-4" novalidate @submit.prevent="submit(r.id)">
                <label class="block">
                    <span class="mb-1 block text-[0.875rem] text-ink/75">Proof of Payment</span>
                    <input
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="w-full rounded-md border border-rule bg-white px-3 py-2 text-[0.9375rem]"
                        required
                        @change="form.proof_file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                    />
                    <span class="mt-1 block text-[0.8125rem] leading-relaxed text-ink/65">
                        Must clearly show a confirmed or completed payment transaction. Screenshots of online payments and
                        mobile bank transfers are accepted. Accepted formats: PDF, JPG, PNG. Max 3MB.
                    </span>
                    <span v-if="form.errors.proof_file" :class="errorClass" role="alert">{{ form.errors.proof_file }}</span>
                </label>
                <div>
                    <p class="text-[0.875rem] leading-relaxed text-ink/75">
                        In compliance with the <strong>Data Privacy Act of 2012</strong>, the personal information you
                        provide on this form will be collected and used strictly for official communication and processing
                        purposes related to your training enrollment.
                    </p>
                    <label class="mt-3 flex items-start gap-2 text-[0.9375rem]">
                        <input v-model="form.consent" type="checkbox" class="mt-1 size-4 accent-seal" required />
                        I consent to the collection and use of my information as described above.
                    </label>
                    <span v-if="form.errors.consent" :class="errorClass" role="alert">{{ form.errors.consent }}</span>
                </div>
                <div class="flex items-center gap-5">
                    <button type="submit" :class="buttonClass" :disabled="form.processing">
                        {{ form.processing ? 'Uploading, please wait…' : 'Submit Proof of Payment' }}
                    </button>
                    <button type="button" class="text-[0.9375rem] font-medium text-seal hover:underline" @click="uploading = null">
                        Cancel
                    </button>
                </div>
            </form>
        </section>
    </div>
</template>
