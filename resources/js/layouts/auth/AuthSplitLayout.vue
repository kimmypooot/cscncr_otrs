<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    GraduationCap,
    QrCode,
    ReceiptText,
    Users,
} from '@lucide/vue';
import { sealUrl } from '@/lib/seal';
import { home } from '@/routes';

/** The two panels of the legacy admin/login.php. */
defineProps<{
    title?: string;
    description?: string;
    /** The participant's login, not the staff's. */
    participant?: boolean;
}>();

const participantFeatures = [
    { icon: GraduationCap, text: 'Register for CSC NCR trainings' },
    { icon: ReceiptText, text: 'Upload your proof of payment' },
    { icon: QrCode, text: 'Use one QR code for attendance' },
    { icon: BadgeCheck, text: 'View your certificates' },
];
const staffFeatures = [
    { icon: GraduationCap, text: 'Manage trainings and schedules' },
    { icon: Users, text: 'Track participant registrations' },
    { icon: BadgeCheck, text: 'Issue and verify certificates' },
];
</script>

<template>
    <div class="auth-site flex min-h-svh bg-card text-card-foreground">
        <aside
            class="auth-brand hidden min-w-0 flex-[1.1] flex-col justify-between gap-9 p-11 text-white lg:flex"
        >
            <Link :href="home()" class="flex items-center gap-3 self-start">
                <img
                    :src="sealUrl"
                    alt=""
                    width="46"
                    height="46"
                    class="size-12 rounded-[10px] bg-white object-contain p-1"
                />
                <span class="leading-tight">
                    <strong class="block text-[1.0625rem] font-bold"
                        >Civil Service Commission</strong
                    >
                    <span class="text-xs font-medium text-white/80"
                        >National Capital Region</span
                    >
                </span>
            </Link>

            <div>
                <p
                    class="text-[2.375rem] leading-[1.15] font-extrabold xl:text-[2.875rem]"
                >
                    Online Training<br />Registration System
                </p>
                <p class="mt-4 max-w-[26rem] leading-relaxed text-white/90">
                    <template v-if="participant"
                        >One account for all your CSC NCR trainings.</template
                    >
                    <template v-else>
                        The administrative portal for managing CSC NCR
                        trainings, participant registrations, payments, and
                        certificate issuance across field offices.
                    </template>
                </p>
                <ul
                    class="mt-9 flex flex-col gap-3.5 text-[0.9375rem] font-semibold"
                >
                    <li
                        v-for="feature in participant
                            ? participantFeatures
                            : staffFeatures"
                        :key="feature.text"
                        class="flex items-center gap-3"
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/15"
                        >
                            <component
                                :is="feature.icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </span>
                        {{ feature.text }}
                    </li>
                </ul>
            </div>

            <p class="text-xs text-white/75">
                &copy; {{ new Date().getFullYear() }} Civil Service Commission
                &mdash; NCR. All rights reserved.
            </p>
        </aside>

        <main
            class="flex min-w-0 flex-1 items-center justify-center px-6 py-10 sm:px-11"
        >
            <div class="w-full max-w-[380px]">
                <Link
                    :href="home()"
                    class="mb-7 flex items-center gap-3 lg:hidden"
                >
                    <img
                        :src="sealUrl"
                        alt=""
                        width="44"
                        height="44"
                        class="size-11"
                    />
                    <span class="text-sm leading-tight font-semibold"
                        >Civil Service Commission<br />National Capital
                        Region</span
                    >
                </Link>
                <h1 class="text-[1.75rem] leading-tight font-bold">
                    {{ title }}
                </h1>
                <p class="mt-2 mb-8 text-[0.9375rem] text-muted-foreground">
                    {{ description }}
                </p>
                <slot />
                <p class="mt-8 text-center text-xs text-muted-foreground">
                    CSC NCR &middot; Online Training Registration System
                </p>
            </div>
        </main>
    </div>
</template>
