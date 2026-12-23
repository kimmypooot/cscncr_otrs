<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AccountNav from '@/components/public/AccountNav.vue';
import PageBanner from '@/components/public/PageBanner.vue';
import { index as trainingsIndex } from '@/routes/trainings';
import { file, proof } from '@/routes/my-trainings';

interface Registration {
    id: number;
    name: string;
    training: string;
    dates: string | null;
    upcoming: boolean;
    mode: string | null;
    venue: string | null;
    fee: string | null;
    status: string;
    orno: string;
    ordate: string;
    statusTraining: string | null;
    hasProof: boolean;
    canUpload: boolean;
    hasCertificate: boolean;
    /** Null unless the training is face to face. */
    attendance: { date: string; today: boolean; time: string | null }[] | null;
}

const props = defineProps<{ email: string; created: boolean; received: number | null; registrations: Registration[] }>();

const sections = computed(() =>
    [
        { title: 'Upcoming Trainings', empty: 'You have no upcoming trainings.', rows: props.registrations.filter((r) => r.upcoming) },
        { title: 'Previous Trainings', empty: '', rows: props.registrations.filter((r) => !r.upcoming) },
    ].filter((section) => section.rows.length || section.empty),
);

/** Only facts that exist; an online training has no use for a blank OR number. */
const facts = (r: Registration) =>
    [
        ['Participant Name', r.name],
        ['Date of Training', r.dates],
        ['Mode of Training', r.mode],
        ['Venue', r.venue],
        ['Payment Status', r.status],
        ['OR No.', r.orno],
        ['Date of OR', r.orno ? r.ordate : ''],
        ['Proof of Payment', r.hasProof ? 'Submitted' : 'Not yet submitted'],
        ['Status of Training', r.statusTraining],
    ].filter(([, value]) => value);

const showingQr = ref<number | null>(null);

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
const linkClass = 'text-[0.9375rem] font-medium text-seal hover:underline';
const buttonClass =
    'rounded-md bg-seal px-4 py-2 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60';
</script>

<template>
    <Head title="My Trainings" />

    <PageBanner title="My Trainings" eyebrow="Participant Account">
        <span class="break-all">Signed in as {{ email }}</span>
    </PageBanner>

    <div class="mx-auto flex max-w-4xl flex-col gap-4 px-5 pt-4 pb-16">
        <AccountNav />

        <p v-if="created" class="border-l-4 border-seal bg-white px-4 py-3 text-[0.9375rem]" role="status">
            Your account has been created. You can now register for a training.
        </p>
        <Link v-if="!registrations.length" :href="trainingsIndex()" :class="[buttonClass, 'self-start']">
            See the CSC NCR Offered Trainings
        </Link>

        <template v-for="section in sections" :key="section.title">
        <h2 class="mt-3 text-[1.25rem] font-bold text-seal">{{ section.title }}</h2>
        <p v-if="!section.rows.length" class="text-[0.9375rem] text-ink/70">{{ section.empty }}</p>

        <section v-for="r in section.rows" :key="r.id" class="public-card">
            <h3 class="text-[1.125rem] font-semibold text-seal">{{ r.training }}</h3>
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-[0.9375rem] sm:grid-cols-2">
                <div v-for="[label, value] in facts(r)" :key="String(label)">
                    <dt class="text-[0.8125rem] text-ink/65">{{ label }}</dt>
                    <dd>{{ value }}</dd>
                </div>
            </dl>

            <div v-if="r.canUpload" class="mt-4 rounded-md bg-wash px-4 py-3 text-[0.9375rem]">
                <p class="font-semibold">Payment details</p>
                <p v-if="r.fee">Registration Fee: {{ r.fee }}</p>
                <p>Account name: CSC NCR</p>
                <p>Account number: 0662 1002 18</p>
                <p>Branch: LBP Quezon Avenue Branch</p>
                <p class="mt-1 text-[0.8125rem] text-ink/65">Disregard these details if the training is free of charge.</p>
            </div>

            <div v-if="r.attendance" class="mt-4">
                <p class="text-[0.8125rem] text-ink/65">Attendance</p>
                <p v-for="day in r.attendance" :key="day.date" class="text-[0.9375rem]">
                    {{ day.date }}: {{ day.time ? `Present, ${day.time}` : 'Not recorded' }}
                </p>
            </div>

            <div v-if="(r.attendance && r.upcoming) || r.hasProof || r.hasCertificate" class="mt-4 flex flex-wrap items-center gap-5">
                <button
                    v-if="r.attendance && r.upcoming"
                    type="button"
                    :class="buttonClass"
                    :aria-expanded="showingQr === r.id"
                    @click="showingQr = showingQr === r.id ? null : r.id"
                >
                    {{ showingQr === r.id ? 'Hide My QR Code' : 'My QR Code' }}
                </button>
                <a v-if="r.hasCertificate" :href="file([r.id, 'certificate']).url" target="_blank" rel="noopener" :class="linkClass">
                    View Certificate
                </a>
                <a v-if="r.hasProof" :href="file([r.id, 'proof']).url" target="_blank" rel="noopener" :class="linkClass">
                    View Proof of Payment
                </a>
            </div>

            <div v-if="showingQr === r.id" class="mt-4 text-center">
                <img :src="file([r.id, 'qr']).url" :alt="`QR code of ${r.name} for ${r.training}`" class="mx-auto w-full max-w-72" />
                <p class="mt-2 text-[0.9375rem]">Show this to the CSC staff at the venue to record your attendance.</p>
                <a :href="file([r.id, 'qr']).url" :download="`QR-Code-${r.id}.svg`" :class="linkClass">Download QR Code</a>
            </div>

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
        </template>
    </div>
</template>
