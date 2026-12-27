<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BadgeCheck,
    CreditCard,
    ClipboardList,
    GraduationCap,
    Users,
} from '@lucide/vue';
import { loginBackground, sealUrl } from '@/lib/seal';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
    /** The participant's login, not the staff's. */
    participant?: boolean;
}>();

const PARTICIPANT = [
    {
        icon: ClipboardList,
        text: 'Register without filling in your details again',
    },
    { icon: CreditCard, text: 'Follow your payment' },
    { icon: BadgeCheck, text: 'View your certificates' },
];
const STAFF = [
    { icon: GraduationCap, text: 'Manage trainings and schedules' },
    { icon: Users, text: 'Track participant registrations' },
    { icon: BadgeCheck, text: 'Issue and verify certificates' },
];
</script>

<template>
    <div
        class="auth-site grid min-h-svh bg-background text-foreground lg:grid-cols-[1fr_1.1fr]"
    >
        <aside
            class="hidden flex-col justify-between gap-9 bg-seal bg-cover bg-center px-11 py-12 text-white lg:flex"
            :style="loginBackground"
        >
            <Link :href="home()" class="flex items-center gap-3 self-start">
                <img
                    :src="sealUrl"
                    alt=""
                    width="46"
                    height="46"
                    class="size-11.5 rounded-[10px] bg-white object-contain p-1"
                />
                <span class="leading-tight">
                    <b class="block text-lg">Civil Service Commission</b>
                    <span class="text-sm text-white/85"
                        >National Capital Region</span
                    >
                </span>
            </Link>

            <div>
                <p class="wide text-5xl leading-[1.15] font-extrabold">
                    Online Training<br />Registration System
                </p>
                <p
                    class="mt-5 max-w-md text-base leading-relaxed text-white/90"
                >
                    {{
                        participant
                            ? 'One account for all your CSC NCR trainings.'
                            : 'The administrative portal for managing CSC NCR trainings, participant registrations, payments, and certificate issuance across field offices.'
                    }}
                </p>
            </div>

            <div>
                <ul class="space-y-3.5 font-semibold">
                    <li
                        v-for="item in participant ? PARTICIPANT : STAFF"
                        :key="item.text"
                        class="flex items-center gap-3"
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/15"
                        >
                            <component
                                :is="item.icon"
                                class="size-4"
                                aria-hidden="true"
                            /> </span
                        >{{ item.text }}
                    </li>
                </ul>
                <p class="mt-9 text-sm text-white/85">
                    &copy; {{ new Date().getFullYear() }} Civil Service
                    Commission &mdash; NCR. All rights reserved.
                </p>
            </div>
        </aside>

        <main class="flex min-w-0 flex-col px-6 py-8 sm:px-12">
            <Link
                :href="home()"
                class="inline-flex items-center gap-1.5 self-start py-1 font-medium text-primary hover:underline"
                ><ArrowLeft class="size-4" aria-hidden="true" />Back to home
                page</Link
            >
            <div class="m-auto w-full max-w-md py-10 *:appear">
                <img
                    :src="sealUrl"
                    alt=""
                    width="56"
                    height="56"
                    class="mb-5 size-14 rounded-full bg-white p-0.5 lg:hidden"
                />
                <h1 class="wide text-3xl leading-tight font-bold">
                    {{ title }}
                </h1>
                <p class="mt-2 mb-8 text-muted-foreground">{{ description }}</p>
                <slot />
            </div>
        </main>
    </div>
</template>
