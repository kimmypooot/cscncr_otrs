<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import { login } from '@/routes';
import { code as sendCode, index as logIn, register, signIn, signOut } from '@/routes/my-trainings';

const props = defineProps<{ creating: boolean; sentTo: string | null; registeringFor: string | null }>();

const emailForm = useForm({ email: '', creating: props.creating });
const codeForm = useForm({ code: '' });

function resend() {
    codeForm.clearErrors();
    emailForm.email = props.sentTo ?? '';
    emailForm.post(sendCode().url, { preserveScroll: true });
}

const tabs = [
    { label: 'Log In', href: logIn().url, current: !props.creating },
    { label: 'Register', href: register().url, current: props.creating },
];

const fieldClass =
    'w-full rounded-md border border-rule bg-white px-3 py-2 text-[0.9375rem] text-ink focus:border-seal focus:ring-2 focus:ring-seal/20 focus:outline-none';
const labelClass = 'mb-1 block text-[0.875rem] text-ink/75';
const errorClass = 'mt-1 block text-[0.875rem] leading-relaxed text-urgent';
const buttonClass =
    'rounded-md bg-seal px-5 py-2.5 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60';
const linkClass = 'text-[0.9375rem] font-medium text-seal hover:underline';
</script>

<template>
    <Head :title="creating ? 'Create Your Account' : 'Participant Login'" />

    <PageBanner :title="creating ? 'Create Your Account' : 'Participant Login'" eyebrow="Participant Account">
        <template v-if="creating">One account for all your CSC NCR trainings.</template>
        <template v-else>Open your dashboard: trainings, QR code, certificates, profile and proof of payment.</template>
    </PageBanner>

    <div class="mx-auto max-w-xl px-5 pt-4 pb-16">
        <div class="public-card">
            <nav class="mb-6 grid grid-cols-2 border-b border-rule text-center" aria-label="Participant account">
                <Link
                    v-for="tab in tabs"
                    :key="tab.label"
                    :href="tab.href"
                    class="-mb-px border-b-2 py-2.5 font-medium"
                    :class="tab.current ? 'border-seal text-seal' : 'border-transparent text-ink/65 hover:text-seal'"
                    :aria-current="tab.current ? 'page' : undefined"
                >
                    {{ tab.label }}
                </Link>
            </nav>

            <p v-if="registeringFor" class="mb-5 border-l-4 border-seal pl-3 text-[0.9375rem]">
                Please log in or create an account to register for <strong>{{ registeringFor }}</strong>.
            </p>

            <form v-if="!sentTo" class="flex flex-col gap-5" novalidate @submit.prevent="emailForm.post(sendCode().url)">
                <p v-if="creating" class="text-[0.9375rem] leading-relaxed text-ink/75">
                    Enter the email address you want to use. We will send you a code to confirm it is yours, then ask for your
                    details. If you have registered for a CSC NCR training before, use the same email address so your
                    trainings appear.
                </p>
                <p v-else class="text-[0.9375rem] leading-relaxed text-ink/75">
                    Enter your email address. We will send you a code to log in. No password is needed.
                </p>
                <label class="block">
                    <span :class="labelClass">Email Address</span>
                    <input
                        v-model="emailForm.email"
                        type="email"
                        autocomplete="email"
                        maxlength="64"
                        placeholder="yourname@email.com"
                        :class="fieldClass"
                        required
                    />
                    <span v-if="emailForm.errors.email" :class="errorClass" role="alert">{{ emailForm.errors.email }}</span>
                </label>
                <div>
                    <button type="submit" :class="buttonClass" :disabled="emailForm.processing">{{ creating ? 'Continue' : 'Send Code' }}</button>
                </div>
                <p class="text-[0.9375rem] text-ink/75">
                    <template v-if="creating">Already have an account? <Link :href="logIn()" :class="linkClass">Log In</Link></template>
                    <template v-else>No account yet? <Link :href="register()" :class="linkClass">Register</Link></template>
                </p>
            </form>

            <form v-else class="flex flex-col gap-5" novalidate @submit.prevent="codeForm.post(signIn().url)">
                <p class="text-[0.9375rem] text-ink/75" role="status">
                    A 6-digit code was sent to <strong>{{ sentTo }}</strong>. The code works for 10 minutes. Please check your spam folder as well.
                </p>
                <label class="block">
                    <span :class="labelClass">6-digit Code</span>
                    <input
                        v-model="codeForm.code"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        :class="fieldClass"
                        required
                    />
                    <span v-if="codeForm.errors.code" :class="errorClass" role="alert">{{ codeForm.errors.code }}</span>
                    <span v-if="emailForm.errors.email" :class="errorClass" role="alert">{{ emailForm.errors.email }}</span>
                </label>
                <div class="flex flex-wrap items-center gap-5">
                    <button type="submit" :class="buttonClass" :disabled="codeForm.processing">{{ creating ? 'Confirm Email Address' : 'Log In' }}</button>
                    <button type="button" :class="linkClass" :disabled="emailForm.processing" @click="resend">Send a new code</button>
                    <button type="button" :class="linkClass" @click="router.post(signOut().url)">Use a different email</button>
                </div>
            </form>

            <p class="mt-6 border-t border-rule pt-4 text-[0.875rem] text-ink/65">
                CSC staff? <Link :href="login()" class="font-medium text-seal hover:underline">Go to the Staff Login</Link>
            </p>
            <p class="mt-4 border-t border-rule pt-4 text-[0.875rem] text-ink/65">
                No longer have access to the email address you registered with? Please contact the Human Resource Division (HRD).
            </p>
        </div>
    </div>
</template>
