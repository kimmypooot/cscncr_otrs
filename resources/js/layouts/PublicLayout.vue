<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import PrivacyNotice from '@/components/public/PrivacyNotice.vue';
import { Button } from '@/components/ui/button';
import { sealUrl } from '@/lib/seal';
import { ArrowUp } from '@lucide/vue';
import { home, login } from '@/routes';
import { index as myTrainings } from '@/routes/my-trainings';
import { index as trainingsIndex } from '@/routes/trainings';
import { about as verifyAbout } from '@/routes/verification';

/**
 * Shell for the public site, logo and menu over the blue top of every
 * page, and the navy footer.
 *
 * Internal links use the generated route helpers: this app is mounted under
 * /otrs_v2/public, so a literal "/trainings" would land on the legacy site.
 * Root-absolute links and images belong to the legacy site on purpose.
 */
const page = usePage();
const scrolled = ref(false);
const onScroll = () => (scrolled.value = window.scrollY > 100);

const privacy = ref<InstanceType<typeof PrivacyNotice> | null>(null);

/** The legacy counter, which counts each browser session once. Hidden when it cannot be read. */
const visitors = ref<number | null>(null);

onMounted(() => {
    fetch('/visitor_counter.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    })
        .then((response) => response.json())
        .then((data) => (visitors.value = data.success ? data.total : null))
        .catch(() => {});

    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));

const toTop = () =>
    window.scrollTo({
        top: 0,
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
    });

const menu = [
    { label: 'Trainings', href: trainingsIndex(), within: 'public/Trainings' },
    { label: 'Verify a document', href: verifyAbout(), within: 'verify/' },
];
const FACEBOOK = 'https://www.facebook.com/cscnationalcapitalregion';
const footLink = 'py-1 hover:text-white hover:underline';
</script>

<template>
    <div
        class="public-site flex min-h-screen flex-col bg-background text-foreground"
    >
        <a
            href="#main"
            class="sr-only z-50 rounded-md bg-white px-4 py-2 text-seal focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
            Skip to content
        </a>

        <header class="absolute inset-x-0 top-0 z-20 text-white">
            <div
                class="page-width flex flex-wrap items-center gap-x-7 gap-y-3 py-5"
            >
                <Link :href="home()" class="mr-auto flex items-center gap-3">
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
                <nav
                    aria-label="Main"
                    class="flex flex-wrap items-center gap-x-7 gap-y-2"
                >
                    <Link
                        v-for="item in menu"
                        :key="item.label"
                        :href="item.href"
                        class="py-1 text-[15px] decoration-sun decoration-2 underline-offset-8 hover:underline"
                        :class="
                            page.component.startsWith(item.within)
                                ? 'font-semibold underline'
                                : ''
                        "
                        :aria-current="
                            page.component.startsWith(item.within)
                                ? 'page'
                                : undefined
                        "
                        >{{ item.label }}</Link
                    >
                    <Button
                        class="bg-white text-seal hover:bg-sun hover:text-deep"
                        as-child
                    >
                        <Link :href="myTrainings()">{{
                            page.props.auth.participant
                                ? 'My Trainings'
                                : 'Participant login'
                        }}</Link>
                    </Button>
                </nav>
            </div>
        </header>

        <main id="main" class="flex-1 *:appear">
            <slot />
        </main>

        <footer class="bg-deep py-10 text-white/85">
            <div class="page-width">
                <div class="flex flex-wrap items-center gap-x-8 gap-y-3">
                    <p class="flex items-center gap-3 font-semibold text-white">
                        <img
                            :src="sealUrl"
                            alt=""
                            class="size-9 rounded-full bg-white p-0.5"
                            width="36"
                            height="36"
                        />
                        Civil Service Commission NCR
                    </p>
                    <div class="flex flex-wrap gap-x-7 gap-y-2 md:ml-auto">
                        <Link :href="home().url + '#about'" :class="footLink"
                            >About CSC NCR</Link
                        >
                        <a href="/proof_payment" :class="footLink"
                            >Upload proof of payment</a
                        >
                        <button
                            type="button"
                            :class="footLink"
                            @click="privacy?.open()"
                        >
                            Data privacy notice
                        </button>
                        <a
                            :href="FACEBOOK"
                            target="_blank"
                            rel="noopener noreferrer"
                            :class="footLink"
                            >Facebook page</a
                        >
                        <Link :href="login()" :class="footLink"
                            >Staff login</Link
                        >
                    </div>
                </div>
                <div class="mt-6 border-t border-white/15 pt-5 text-sm">
                    <p>
                        Copyright &copy; {{ new Date().getFullYear() }} Civil
                        Service Commission National Capital Region. Developed by
                        CSC NCR - Information Technology Group.
                    </p>
                    <p v-if="visitors !== null" class="mt-1">
                        Visitors: {{ visitors.toLocaleString('en-PH') }}
                    </p>
                </div>
            </div>
        </footer>

        <button
            v-if="scrolled"
            type="button"
            aria-label="Back to top"
            class="fixed right-4 bottom-4 z-30 flex size-11 items-center justify-center rounded-full bg-seal text-white shadow-lg transition-colors hover:bg-deep focus-visible:ring-3 focus-visible:ring-sun focus-visible:outline-none"
            @click="toTop"
        >
            <ArrowUp class="size-5" />
        </button>

        <!-- Not on the document verification page, which collects nothing. -->
        <PrivacyNotice
            ref="privacy"
            :auto="page.component.startsWith('public/')"
        />
    </div>
</template>
