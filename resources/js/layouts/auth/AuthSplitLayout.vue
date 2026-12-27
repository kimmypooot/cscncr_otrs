<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Check } from '@lucide/vue';
import SunRays from '@/components/SunRays.vue';
import { sealUrl } from '@/lib/seal';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
    /** The participant's login, not the staff's. */
    participant?: boolean;
}>();

const PARTICIPANT = [
    'Register without filling in your details again',
    'Follow your payment',
    'View your certificates',
];
const STAFF = [
    'Publish trainings and accept registrations',
    'Check payments and record attendance',
    'Issue and verify certificates',
];
</script>

<template>
    <div
        class="auth-site grid min-h-svh bg-background text-foreground lg:grid-cols-[1fr_1.1fr]"
    >
        <aside
            class="relative isolate hidden overflow-hidden bg-seal p-12 text-white lg:flex lg:flex-col"
        >
            <SunRays
                class="absolute -bottom-52 -left-44 -z-10 w-[720px] text-white/6"
            />
            <Link :href="home()" class="flex items-center gap-3 self-start">
                <img
                    :src="sealUrl"
                    alt=""
                    width="44"
                    height="44"
                    class="size-11 rounded-full bg-white p-0.5"
                />
                <span class="leading-tight">
                    <b class="block">CSC National Capital Region</b>
                    <span class="text-sm text-white/85"
                        >Online Training Registration System</span
                    >
                </span>
            </Link>
            <div class="my-auto max-w-md">
                <p class="wide text-3xl font-bold">
                    {{
                        participant
                            ? 'One account for all your CSC NCR trainings.'
                            : 'Manage trainings from registration to certificate.'
                    }}
                </p>
                <ul class="mt-7 space-y-3.5 text-base">
                    <li
                        v-for="item in participant ? PARTICIPANT : STAFF"
                        :key="item"
                        class="flex gap-3"
                    >
                        <Check
                            class="mt-1 size-5 shrink-0 text-sun"
                            aria-hidden="true"
                        />{{ item }}
                    </li>
                </ul>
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
