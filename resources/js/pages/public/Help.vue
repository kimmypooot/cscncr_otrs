<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Mail, Phone } from '@lucide/vue';
import PageBanner from '@/components/public/PageBanner.vue';
import { GOVERNMENT_LINKS, OFFICE } from '@/lib/office';
import { PUBLIC_QUESTIONS } from '@/lib/public-help';
import { home } from '@/routes';
import { privacy, terms } from '@/routes/public';
import {
    forgot,
    index as myTrainings,
    register,
    section,
} from '@/routes/my-trainings';
import { index as agencyRequests } from '@/routes/my-trainings/agency-requests';
import { index as trainings } from '@/routes/trainings';

const PAGES = [
    { label: 'Home', href: home() },
    { label: 'Training schedule', href: trainings() },
    { label: 'Create an account', href: register() },
    { label: 'Set or reset your password', href: forgot() },
    { label: 'My Trainings (log in)', href: myTrainings() },
    { label: 'Certificates (log in)', href: section('certificates') },
    {
        label: 'Request a training for an agency (log in)',
        href: agencyRequests(),
    },
    { label: 'Privacy policy', href: privacy() },
    { label: 'Terms of service', href: terms() },
];

const card = 'scroll-mt-4 rounded-2xl border bg-card p-5 sm:p-7';
const h2 = 'wide text-xl font-semibold';
const link =
    'font-semibold text-primary underline underline-offset-4 wrap-anywhere';
</script>

<template>
    <Head title="Help and contact" />

    <PageBanner title="Help and contact">
        Answers to common questions, and how to reach us.
    </PageBanner>
    <div
        class="relative page-width -mt-14 grid items-start gap-6 pb-20 lg:grid-cols-[1fr_380px]"
    >
        <section id="questions" :class="card">
            <h2 :class="h2">Common questions</h2>
            <div class="mt-2 divide-y">
                <div
                    v-for="{ question, answer } in PUBLIC_QUESTIONS"
                    :key="question"
                    class="py-5 last:pb-0"
                >
                    <h3 class="font-semibold">{{ question }}</h3>
                    <p class="mt-1.5 max-w-[70ch] text-muted-foreground">
                        {{ answer }}
                    </p>
                </div>
            </div>
        </section>

        <div class="grid gap-6">
            <section id="contact" :class="card">
                <h2 :class="h2">Contact us</h2>
                <p class="mt-2">{{ OFFICE.name }}</p>
                <ul class="mt-4 grid gap-3">
                    <li class="flex items-center gap-3">
                        <Mail
                            class="size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <a :href="`mailto:${OFFICE.email}`" :class="link">{{
                            OFFICE.email
                        }}</a>
                    </li>
                    <li class="flex items-center gap-3">
                        <Phone
                            class="size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <a :href="OFFICE.phoneHref" :class="link">{{
                            OFFICE.phone
                        }}</a>
                    </li>
                </ul>
            </section>

            <section id="accessibility" :class="card">
                <h2 :class="h2">Accessibility</h2>
                <ul class="mt-3 list-disc space-y-1.5 pl-5">
                    <li>
                        Press Tab to move through a page, and Enter to open a
                        link or button.
                    </li>
                    <li>
                        "Skip to content" is the first link on every public
                        page.
                    </li>
                    <li>You can enlarge the text with your browser's zoom.</li>
                    <li>
                        The site follows your device's dark mode and reduced
                        motion settings.
                    </li>
                </ul>
                <p class="mt-4">
                    Is something hard to read or use? Email
                    <a :href="`mailto:${OFFICE.email}`" :class="link">{{
                        OFFICE.email
                    }}</a>.
                </p>
            </section>

            <section id="site-map" :class="card">
                <h2 :class="h2">Site map</h2>
                <ul class="mt-3 grid gap-2.5">
                    <li v-for="page in PAGES" :key="page.label">
                        <Link :href="page.href" :class="link">{{
                            page.label
                        }}</Link>
                    </li>
                    <li v-for="item in GOVERNMENT_LINKS" :key="item.label">
                        <a :href="item.href" :class="link">{{ item.label }}</a>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
