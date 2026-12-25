<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Banknote,
    CalendarDays,
    CircleCheck,
    FileText,
    Info,
    KeyRound,
    ZoomIn,
} from '@lucide/vue';
import HeroWaves from '@/components/public/HeroWaves.vue';
import SectionTitle from '@/components/public/SectionTitle.vue';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { legacyAsset } from '@/lib/legacy';
import {
    forgot as setPassword,
    index as participantLogin,
    register as participantRegister,
} from '@/routes/my-trainings';
import type { RegisterEntry } from '@/types/otrs';

/**
 * The legacy index.php, section by section and with its text. Its pictures,
 * video and PDF are served by the legacy site, so an update there shows here.
 */
defineProps<{ register: RegisterEntry[] }>();

const guidelines = [
    {
        src: legacyAsset('assets/img/ncr_guidelines1_rd_daisy.jpg'),
        alt: 'CSC NCR Agency-Requested Trainings: the six steps for requesting a training',
    },
    {
        src: legacyAsset('assets/img/ncr_guidelines2.jpg'),
        alt: 'Trainings offered on request to government agencies, with their package rates',
    },
];
const enlarged = ref<(typeof guidelines)[number] | null>(null);

const steps = [
    [
        'Select a Course:',
        'Browse the available trainings in the table above and click "Register".',
    ],
    [
        'Log In:',
        'Log in with your email address, or create your account if you are new.',
    ],
    [
        'Fill Details:',
        'Complete the digital form with your accurate personal and employment details.',
    ],
    [
        'Confirmation:',
        'Submit your registration and wait for the email confirmation containing your training details.',
    ],
];

const mandate = [
    'Promote morale, efficiency, and integrity in the civil service.',
    'Enhance the skills and capabilities of government employees.',
    'Adopt measures to promote responsiveness in public service.',
];

const noticeClass =
    'flex flex-col items-center gap-4 rounded-lg border border-t-4 border-rule bg-white p-6 text-center shadow-sm';
const noticeButton =
    'inline-flex items-center gap-2 rounded-md px-4 py-2 text-[0.875rem] font-medium text-white transition-colors';
</script>

<template>
    <Head title="Online Training Registration System" />

    <section class="public-hero public-home pt-28 text-white lg:pt-32">
        <div
            class="mx-auto grid max-w-6xl items-center gap-8 px-5 lg:grid-cols-[1.6fr_1fr]"
        >
            <div class="order-2 text-center lg:order-1 lg:text-left">
                <h1
                    class="text-[1.75rem] leading-tight font-bold text-white/85 sm:text-[2.5rem] lg:text-[3rem]"
                >
                    Welcome to CSC NCR
                    <span class="block text-white"
                        >ONLINE TRAINING REGISTRATION SYSTEM</span
                    >
                </h1>
                <p
                    class="mt-5 text-[1.0625rem] leading-relaxed text-white/85 sm:text-[1.25rem]"
                >
                    Enhancing user experience by streamlining processes and
                    delivering efficient services for seamless and expedited
                    transactions.
                </p>
                <!-- Navy on the legacy green: its white text was too faint to read easily. -->
                <a
                    href="#trainings"
                    class="mt-8 inline-block rounded-full bg-mint px-7 py-3 font-semibold text-navy transition-colors hover:bg-white focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-seal focus-visible:outline-none"
                >
                    Click here to see the CSC NCR Offered Trainings
                </a>
                <p class="mt-5 text-[1.0625rem] text-white/85">
                    <Link
                        v-if="$page.props.auth.participant"
                        :href="participantLogin()"
                        class="font-semibold text-white underline underline-offset-4"
                        >Open My Dashboard</Link
                    >
                    <template v-else>
                        <Link
                            :href="participantLogin()"
                            class="font-semibold text-white underline underline-offset-4"
                            >Log In</Link
                        >
                        or
                        <Link
                            :href="participantRegister()"
                            class="font-semibold text-white underline underline-offset-4"
                            >Create Your Account</Link
                        >
                    </template>
                </p>
            </div>
            <img
                :src="legacyAsset('assets/img/main-logo.png')"
                alt=""
                width="486"
                height="477"
                class="hero-logo order-1 mx-auto w-44 rounded-full bg-white shadow-xl sm:w-56 lg:order-2 lg:w-80"
            />
        </div>
        <HeroWaves class="mt-12" />
    </section>

    <section id="trainings" class="scroll-mt-16 py-14">
        <div class="mx-auto max-w-6xl px-5">
            <SectionTitle
                eyebrow="Learning and Development"
                title="CSC NCR Offered Trainings"
            />

            <div
                v-if="!$page.props.auth.participant"
                class="mb-5 flex flex-col items-center gap-4 rounded-lg border border-l-4 border-rule border-l-seal bg-white p-5 text-center shadow-sm md:flex-row md:justify-between md:text-left"
            >
                <p>
                    <strong>Registered for a CSC NCR training before?</strong>
                    You don't need to create a new account. Set your password
                    using the same email address.
                </p>
                <Link
                    :class="noticeButton"
                    class="shrink-0 bg-seal hover:bg-seal-ink"
                    :href="setPassword()"
                >
                    <KeyRound class="size-4" aria-hidden="true" /> Set Your
                    Password
                </Link>
            </div>

            <div class="mb-9 grid gap-5 md:grid-cols-3">
                <div :class="noticeClass" class="border-t-[#dc3545]">
                    <p>
                        The CSC NCR
                        <strong
                            >2026 L&amp;D Training Calendar and Letter
                            Invites</strong
                        >:
                    </p>
                    <div class="mt-auto flex flex-wrap justify-center gap-2">
                        <a
                            :class="noticeButton"
                            class="bg-[#c12f3e] hover:bg-[#9d2431]"
                            href="https://drive.google.com/drive/folders/1snos7HsIy5TU5okW_ZU9S09HRZ1F9TdH?usp=drive_link"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <CalendarDays class="size-4" aria-hidden="true" />
                            Training Calendar
                        </a>
                        <a
                            :class="noticeButton"
                            class="bg-[#c12f3e] hover:bg-[#9d2431]"
                            href="/%5BOTRS%5D%20APPROVED-TEMPLATE_Invite-Letter_training.pdf"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <FileText class="size-4" aria-hidden="true" />
                            Letter Invites
                        </a>
                    </div>
                </div>
                <div :class="noticeClass" class="border-t-[#198754]">
                    <p>
                        Already <strong class="text-[#146c43]">Paid</strong> on
                        our offered trainings? Send us your
                        <strong>Proof of Payment</strong> by clicking here:
                    </p>
                    <a
                        :class="noticeButton"
                        class="mt-auto bg-[#157347] hover:bg-[#0f5132]"
                        href="/proof_payment"
                    >
                        <Banknote class="size-4 shrink-0" aria-hidden="true" />
                        Upload your Proof of Payment
                    </a>
                </div>
                <div :class="noticeClass" class="border-t-[#0d6efd]">
                    <p>
                        Download <strong>Agency-Nominated Forms</strong> here:
                    </p>
                    <a
                        :class="noticeButton"
                        class="mt-auto bg-[#0b5ed7] hover:bg-[#0a4db0]"
                        href="https://docs.google.com/document/d/15MgfHCHgafHdfWouA1jJEZ0UpDz9V1qq/edit?usp=sharing&amp;ouid=104951555359252420233&amp;rtpof=true&amp;sd=true"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <FileText class="size-4" aria-hidden="true" />
                        Agency-Nominated Forms
                    </a>
                </div>
            </div>

            <TrainingRegister :entries="register" />
        </div>
    </section>

    <section class="bg-white py-14">
        <div class="mx-auto max-w-6xl px-5">
            <SectionTitle
                eyebrow="Updates"
                title="Agency Announcements & Guidelines"
            />
            <div class="grid gap-6 md:grid-cols-2">
                <button
                    v-for="image in guidelines"
                    :key="image.src"
                    type="button"
                    class="overflow-hidden rounded-lg shadow-md transition hover:-translate-y-1 hover:shadow-xl focus-visible:ring-2 focus-visible:ring-seal focus-visible:outline-none motion-reduce:transform-none"
                    @click="enlarged = image"
                >
                    <img
                        :src="image.src"
                        :alt="image.alt"
                        width="940"
                        height="788"
                        loading="lazy"
                        class="h-auto w-full"
                    />
                </button>
            </div>
            <p
                class="mt-4 flex items-center justify-center gap-1.5 text-[0.875rem] text-ink/65 italic"
            >
                <ZoomIn class="size-4" aria-hidden="true" /> Click images to
                enlarge
            </p>
        </div>
        <Dialog
            :open="enlarged !== null"
            @update:open="(v) => !v && (enlarged = null)"
        >
            <DialogContent
                class="public-site max-h-[92vh] overflow-auto border-rule bg-white p-3 pt-10 text-ink sm:max-w-5xl"
            >
                <DialogTitle class="sr-only">Agency announcement</DialogTitle>
                <DialogDescription class="sr-only">{{
                    enlarged?.alt
                }}</DialogDescription>
                <img
                    v-if="enlarged"
                    :src="enlarged.src"
                    :alt="enlarged.alt"
                    class="h-auto w-full"
                />
            </DialogContent>
        </Dialog>
    </section>

    <section id="user-guide" class="scroll-mt-16 py-14">
        <div class="mx-auto max-w-6xl px-5">
            <SectionTitle eyebrow="User Guide" title="How to Register" />
            <div class="grid items-center gap-10 lg:grid-cols-2">
                <video
                    controls
                    playsinline
                    preload="metadata"
                    class="aspect-video w-full rounded-lg bg-black shadow-md"
                    aria-label="Video tutorial: how to register in the OTRS"
                >
                    <source
                        :src="
                            legacyAsset(
                                'assets/videos/CSCNCR_OTRS_01212026.mp4',
                            )
                        "
                        type="video/mp4"
                    />
                    Your browser does not support the video tag.
                </video>
                <div>
                    <h3
                        class="text-[1.375rem] leading-snug font-semibold text-[#012970]"
                    >
                        Navigating the Online Training Registration System
                        (OTRS)
                    </h3>
                    <p class="mt-3 text-ink/70 italic">
                        Follow this simple guide to secure your slot in our
                        upcoming Learning and Development interventions.
                    </p>
                    <p class="mt-3 leading-relaxed">
                        The OTRS is designed to make your registration
                        experience fast, paperless, and convenient. Watch the
                        video tutorial to see a step-by-step walkthrough of the
                        entire process, from selecting a training course to
                        generating your registration slip.
                    </p>
                    <ol class="mt-5 flex flex-col gap-3">
                        <li
                            v-for="([title, body], i) in steps"
                            :key="title"
                            class="flex gap-3"
                        >
                            <span
                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-seal text-[0.875rem] font-semibold text-white"
                                aria-hidden="true"
                                >{{ i + 1 }}</span
                            >
                            <span><strong>{{ title }}</strong> {{ body }}</span>
                        </li>
                    </ol>
                    <p class="mt-5 flex gap-2 text-[0.875rem] text-ink/70">
                        <Info
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Note: Ensure you have a stable internet connection
                        before starting the registration to avoid data loss.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <section id="about" class="scroll-mt-16 bg-white py-14">
        <div class="mx-auto max-w-6xl px-5">
            <SectionTitle eyebrow="Who We Are" title="About the Agency" />
            <div class="grid items-center gap-10 lg:grid-cols-2">
                <div>
                    <h3 class="text-[1.375rem] font-semibold text-[#012970]">
                        CSC National Capital Region
                    </h3>
                    <p class="mt-3 text-ink/70 italic">
                        Empowering public servants through excellence in human
                        resource administration.
                    </p>
                    <p class="mt-3 leading-relaxed">
                        The Civil Service Commission (CSC) is the central
                        personnel agency of the Philippine government. CSC NCR
                        is committed to delivering efficient and effective
                        personnel administration services to all government
                        agencies within the National Capital Region.
                    </p>
                    <p class="mt-3 leading-relaxed">
                        Through this Online Training Registration System (OTRS)
                        developed by Information Technology Group (ITG) of the
                        Civil Service Commission National Capital Region (CSC
                        NCR), we aim to streamline the registration process for
                        our Learning and Development interventions, ensuring
                        that public servants have easier access to professional
                        growth opportunities.
                    </p>
                    <ul class="mt-5 flex flex-col gap-2.5">
                        <li
                            v-for="item in mandate"
                            :key="item"
                            class="flex gap-2.5"
                        >
                            <CircleCheck
                                class="mt-0.5 size-5 shrink-0 text-seal"
                                aria-hidden="true"
                            />
                            {{ item }}
                        </li>
                    </ul>
                    <a
                        href="#trainings"
                        class="public-button mt-7 inline-flex items-center gap-2 rounded-md px-5 py-2.5 font-medium"
                    >
                        View Our Programs
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </a>
                </div>
                <img
                    :src="legacyAsset('assets/img/cscncr_main_hrd.jpg')"
                    alt="CSC NCR Human Resource Division"
                    loading="lazy"
                    class="h-auto w-full rounded-2xl shadow-md"
                />
            </div>
        </div>
    </section>
</template>
