<script setup lang="ts">
import { computed, ref, watch, watchEffect } from 'vue';
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import { LogIn, Mail } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import PrivacyNotice from '@/components/public/PrivacyNotice.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login as staffLogin } from '@/routes';
import { privacy as privacyPolicy, terms } from '@/routes/public';
import {
    code as sendCode,
    forgot,
    google as googleSignIn,
    index as loginPage,
    logIn,
    register,
    signIn,
    signOut,
} from '@/routes/my-trainings';

/**
 * Participant log in, register and set or reset password, in the staff login's
 * layout. The last two are the same steps: email address, code, password.
 */
const props = defineProps<{
    mode: 'login' | 'register' | 'forgot';
    sentTo: string | null;
    registeringFor: string | null;
    google: boolean;
}>();

const page = usePage();

const HEADINGS = {
    login: [
        'Participant login',
        'See your trainings, payments and certificates.',
    ],
    register: [
        'Create your account',
        'We will email you a code to confirm the address is yours.',
    ],
    forgot: [
        'Set or reset your password',
        'Step 1 of 3. Enter the email address you registered with. We will send you a code.',
    ],
};

watchEffect(() => {
    const [title, description] = HEADINGS[props.mode];
    setLayoutProps({
        title,
        description:
            props.sentTo && props.mode !== 'login'
                ? (props.mode === 'forgot' ? 'Step 2 of 3. ' : '') +
                  'Enter the code from your email.'
                : description,
        participant: true,
    });
});

const loginForm = useForm({ email: '', password: '' });
const emailForm = useForm({ email: '' });
const codeForm = useForm({ code: '' });

const askForCode = (options = {}, mode = props.mode) =>
    emailForm
        .transform((data) => ({ ...data, mode }))
        .post(sendCode().url, options);

/** Creating an account with an address that already has one: with a password, or from an earlier registration. */
const existing = computed(() => {
    const errors = emailForm.errors as Record<string, string | undefined>;
    return errors.has_password
        ? 'password'
        : errors.has_registration
          ? 'registration'
          : null;
});
watch(
    () => emailForm.email,
    () => emailForm.clearErrors(),
);

function resend() {
    codeForm.clearErrors();
    emailForm.email = props.sentTo ?? '';
    askForCode({ preserveScroll: true });
}

const choice =
    'lift rounded-xl border bg-card p-4 hover:border-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none';

const privacy = ref<InstanceType<typeof PrivacyNotice> | null>(null);
</script>

<template>
    <Head :title="HEADINGS[mode][0]" />

    <p v-if="registeringFor" class="mb-6 rounded-xl bg-secondary px-4 py-3">
        Please log in or create an account to register for
        <strong>{{ registeringFor }}</strong>.
    </p>

    <div v-if="google && !sentTo" class="mb-6 grid gap-3">
        <!-- A plain link: the browser itself has to leave for Google. -->
        <Button as-child variant="outline" class="relative w-full">
            <a :href="googleSignIn().url">
                <!-- Google's own mark and colours, which its branding rules ask for. -->
                <svg class="size-5" viewBox="0 0 48 48" aria-hidden="true">
                    <path
                        fill="#EA4335"
                        d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
                    />
                    <path
                        fill="#4285F4"
                        d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
                    />
                    <path
                        fill="#FBBC05"
                        d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
                    />
                    <path
                        fill="#34A853"
                        d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
                    />
                </svg>
                Continue with Google
                <span
                    class="absolute -top-2.5 right-3 rounded-full bg-primary px-2 py-0.5 text-[0.65rem] leading-none font-bold tracking-wide text-primary-foreground uppercase"
                    >Recommended</span
                >
            </a>
        </Button>
        <InputError :message="page.props.errors.google" />
        <p class="text-center text-sm text-muted-foreground">
            No code or password needed. Or use your email address below.
        </p>
    </div>

    <form
        v-if="mode === 'login'"
        class="grid gap-6"
        @submit.prevent="
            loginForm.post(logIn().url, {
                onFinish: () => loginForm.reset('password'),
            })
        "
    >
        <div class="grid gap-2">
            <Label for="email">Email address</Label>
            <div class="relative">
                <Mail
                    class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="email"
                    v-model="loginForm.email"
                    v-focus
                    type="email"
                    class="pl-10"
                    autocomplete="username"
                    maxlength="64"
                    placeholder="yourname@email.com"
                    required
                />
            </div>
            <InputError :message="loginForm.errors.email" />
        </div>
        <div class="grid gap-2">
            <Label for="password">Password</Label>
            <PasswordInput
                id="password"
                v-model="loginForm.password"
                autocomplete="current-password"
                placeholder="Enter your password"
                required
            />
            <InputError :message="loginForm.errors.password" />
        </div>
        <Button type="submit" class="w-full" :loading="loginForm.processing">
            <LogIn class="size-4" />
            Log in
        </Button>
        <TextLink :href="forgot()" class="justify-self-center py-1 font-medium"
            >Forgot your password?</TextLink
        >
        <div class="grid gap-3 border-t pt-6">
            <h2 class="font-semibold">No password yet?</h2>
            <Link :href="forgot()" :class="choice">
                <b class="block text-primary">I joined a training before</b>
                <span class="text-muted-foreground"
                    >You already have an account. Just set a password.</span
                >
            </Link>
            <Link :href="register()" :class="choice">
                <b class="block text-primary">I'm new here</b>
                <span class="text-muted-foreground"
                    >Create your account with your email address.</span
                >
            </Link>
        </div>
    </form>

    <form v-else-if="!sentTo" class="grid gap-6" @submit.prevent="askForCode()">
        <div class="grid gap-2">
            <Label for="email">Email address</Label>
            <div class="relative">
                <Mail
                    class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="email"
                    v-model="emailForm.email"
                    v-focus
                    type="email"
                    class="pl-10"
                    autocomplete="email"
                    maxlength="64"
                    placeholder="yourname@email.com"
                    required
                />
            </div>
            <InputError :message="emailForm.errors.email" />
            <p v-if="mode === 'register'" class="text-sm text-muted-foreground">
                If you have registered for a CSC NCR training before, use the
                same email address so your trainings appear.
            </p>
        </div>
        <div
            v-if="existing"
            class="grid gap-4 rounded-xl bg-secondary p-4"
            role="alert"
        >
            <p v-if="existing === 'password'">
                <strong>You already have an account.</strong> Please log in with
                this email address and your password.
            </p>
            <p v-else>
                <strong>You already have an account</strong> because you
                registered for a CSC NCR training before. You only need to set
                your password. We will send a code to this email address.
            </p>
            <Button v-if="existing === 'password'" as-child class="w-full"
                ><Link :href="loginPage()">Log in</Link></Button
            >
            <Button
                type="button"
                class="w-full"
                :variant="existing === 'password' ? 'outline' : 'default'"
                :loading="emailForm.processing"
                @click="askForCode({}, 'forgot')"
            >
                {{
                    existing === 'password'
                        ? 'Reset your password'
                        : 'Set your password'
                }}
            </Button>
        </div>
        <Button
            v-else
            type="submit"
            class="w-full"
            :loading="emailForm.processing"
            >Send code</Button
        >
        <p class="text-center">
            {{
                mode === 'register'
                    ? 'Already have an account?'
                    : 'Remember your password?'
            }}
            <TextLink :href="loginPage()">Log in</TextLink>
        </p>
    </form>

    <form
        v-else
        class="grid gap-6"
        @submit.prevent="codeForm.post(signIn().url)"
    >
        <p class="rounded-xl bg-secondary p-4" role="status">
            A 6-digit code was sent to
            <strong class="wrap-anywhere">{{ sentTo }}</strong>. It works for 10
            minutes. Please check your spam folder as well.
        </p>
        <div class="grid gap-2">
            <Label for="code">6-digit code</Label>
            <Input
                id="code"
                v-model="codeForm.code"
                v-focus
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                class="text-center text-2xl tracking-[0.4em]"
                required
            />
            <InputError
                :message="codeForm.errors.code ?? emailForm.errors.email"
            />
        </div>
        <Button type="submit" class="w-full" :loading="codeForm.processing">
            Confirm
        </Button>
        <div class="flex flex-wrap justify-center gap-x-6 gap-y-2">
            <button
                type="button"
                class="py-1 font-medium text-primary underline underline-offset-4"
                :disabled="emailForm.processing"
                @click="resend"
            >
                Send a new code
            </button>
            <button
                type="button"
                class="py-1 font-medium text-primary underline underline-offset-4"
                @click="router.post(signOut().url)"
            >
                Use a different email
            </button>
        </div>
    </form>

    <div
        class="mt-8 grid gap-2 border-t pt-5 text-center text-muted-foreground"
    >
        <p v-if="mode === 'forgot'">
            Lost access to that email address? Please contact the Human Resource
            Division (HRD).
        </p>
        <p>
            CSC staff?
            <TextLink :href="staffLogin()">Go to the staff login</TextLink>
        </p>
        <p>
            <button
                type="button"
                class="py-1 font-medium text-primary underline underline-offset-4"
                @click="privacy?.open()"
            >
                Data privacy notice
            </button>
        </p>
        <p>
            <TextLink :href="privacyPolicy()">Privacy policy</TextLink> ·
            <TextLink :href="terms()">Terms of service</TextLink>
        </p>
    </div>

    <PrivacyNotice ref="privacy" auto />
</template>
