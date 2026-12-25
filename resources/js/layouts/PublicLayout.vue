<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import PrivacyNotice from '@/components/public/PrivacyNotice.vue';
import { legacyAsset } from '@/lib/legacy';
import { ArrowUp, Menu, X } from '@lucide/vue';
import { home, login } from '@/routes';
import { index as myTrainings } from '@/routes/my-trainings';
import { index as trainingsIndex } from '@/routes/trainings';
import { about as verifyAbout } from '@/routes/verification';

/**
 * Shell for the public site, in the look of the legacy index.php: logo and
 * menu over the blue hero, turning solid on scroll, and the navy footer.
 *
 * Internal links use the generated route helpers: this app is mounted under
 * /otrs_v2/public, so a literal "/trainings" would land on the legacy site.
 * Root-absolute links and images belong to the legacy site on purpose.
 */
const page = usePage();
const isHome = computed(() => page.component === 'public/Landing');

const menu = computed(() => [
    { label: 'Home', href: home().url, current: isHome.value },
    {
        label: 'About Us',
        href: isHome.value ? '#about' : home().url + '#about',
    },
    {
        label: 'Trainings',
        href: isHome.value ? '#trainings' : trainingsIndex().url,
        current: page.component === 'public/Trainings',
    },
    {
        label: page.props.auth.participant
            ? 'My Dashboard'
            : 'Participant Login',
        href: myTrainings().url,
    },
    {
        label: 'Verify a Document',
        href: verifyAbout().url,
        current: page.component.startsWith('verify/'),
    },
]);

const open = ref(false);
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

const linkClass = (current?: boolean) => [
    'relative py-2 text-[0.9375rem] font-medium transition-colors hover:text-white',
    'after:absolute after:bottom-0.5 after:left-0 after:h-0.5 after:bg-mint after:transition-all hover:after:w-6',
    current ? 'text-white after:w-6' : 'text-white/80 after:w-0',
];
</script>

<template>
    <div class="public-site flex min-h-screen flex-col bg-wash text-ink">
        <a
            href="#main"
            class="sr-only z-50 rounded-md bg-white px-4 py-2 text-seal focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
            Skip to content
        </a>

        <header
            class="fixed inset-x-0 top-0 z-40 transition-all duration-300"
            :class="scrolled || open ? 'bg-brand shadow-md' : 'bg-transparent'"
            @keydown.esc="open = false"
        >
            <div
                class="mx-auto flex max-w-6xl items-center justify-between px-5 transition-all duration-300"
                :class="scrolled ? 'h-16' : 'h-20'"
            >
                <Link :href="home()">
                    <img
                        :src="legacyAsset('img/csc-navlogo.png')"
                        alt="Civil Service Commission National Capital Region"
                        width="230"
                        height="40"
                        class="h-10 w-auto"
                    />
                </Link>

                <nav
                    class="hidden items-center gap-7 lg:flex"
                    aria-label="Main"
                >
                    <template v-for="item in menu" :key="item.label">
                        <a
                            v-if="item.href.startsWith('#')"
                            :href="item.href"
                            :class="linkClass()"
                            >{{ item.label }}</a
                        >
                        <Link
                            v-else
                            :href="item.href"
                            :class="linkClass(item.current)"
                            :aria-current="item.current ? 'page' : undefined"
                        >
                            {{ item.label }}
                        </Link>
                    </template>
                    <a
                        href="https://www.facebook.com/cscnationalcapitalregion"
                        target="_blank"
                        rel="noopener noreferrer"
                        :class="linkClass()"
                        >FB Page</a
                    >
                </nav>

                <button
                    type="button"
                    class="rounded-md p-2 text-white focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none lg:hidden"
                    :aria-expanded="open"
                    aria-controls="mobile-menu"
                    :aria-label="open ? 'Close menu' : 'Open menu'"
                    @click="open = !open"
                >
                    <component :is="open ? X : Menu" class="size-6" />
                </button>
            </div>

            <nav
                v-if="open"
                id="mobile-menu"
                class="mx-4 mb-4 flex flex-col rounded-lg bg-white py-2 shadow-lg lg:hidden"
                aria-label="Main"
            >
                <template v-for="item in menu" :key="item.label">
                    <component
                        :is="item.href.startsWith('#') ? 'a' : Link"
                        :href="item.href"
                        class="px-5 py-3 text-[0.9375rem] font-medium text-seal hover:bg-wash"
                        @click="open = false"
                    >
                        {{ item.label }}
                    </component>
                </template>
                <a
                    href="https://www.facebook.com/cscnationalcapitalregion"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="px-5 py-3 text-[0.9375rem] font-medium text-seal hover:bg-wash"
                >
                    FB Page
                </a>
            </nav>
        </header>

        <main id="main" class="flex-1">
            <slot />
        </main>

        <footer class="bg-navy text-[0.875rem] text-white">
            <div
                class="mx-auto flex max-w-6xl flex-col items-center gap-5 px-5 py-9 text-center"
            >
                <ul
                    class="flex flex-wrap justify-center gap-x-7 gap-y-2 text-white/85"
                >
                    <li>
                        <Link :href="trainingsIndex()" class="hover:text-mint"
                            >CSC NCR Offered Trainings</Link
                        >
                    </li>
                    <li>
                        <Link :href="myTrainings()" class="hover:text-mint">{{
                            page.props.auth.participant
                                ? 'My Dashboard'
                                : 'Participant Login'
                        }}</Link>
                    </li>
                    <li>
                        <a href="/proof_payment" class="hover:text-mint"
                            >Upload Proof of Payment</a
                        >
                    </li>
                    <li>
                        <Link :href="verifyAbout()" class="hover:text-mint"
                            >Verify a Document</Link
                        >
                    </li>
                    <li>
                        <button
                            type="button"
                            class="hover:text-mint"
                            @click="privacy?.open()"
                        >
                            Data Privacy Notice
                        </button>
                    </li>
                    <li>
                        <Link :href="login()" class="hover:text-mint"
                            >Staff Login</Link
                        >
                    </li>
                </ul>
                <div class="border-t border-white/15 pt-5">
                    <p class="font-semibold">
                        Copyright &copy; {{ new Date().getFullYear() }} &bull;
                        Civil Service Commission National Capital Region
                    </p>
                    <p class="mt-1 text-white/75">
                        Developed by CSC NCR - Information Technology Group
                    </p>
                    <p v-if="visitors !== null" class="mt-1 text-white/75">
                        Visitors: {{ visitors.toLocaleString('en-PH') }}
                    </p>
                </div>
            </div>
        </footer>

        <button
            v-if="scrolled"
            type="button"
            aria-label="Back to top"
            class="fixed right-4 bottom-4 z-30 flex size-11 items-center justify-center rounded-full bg-seal text-white shadow-lg transition-colors hover:bg-brand focus-visible:ring-2 focus-visible:ring-mint focus-visible:outline-none"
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
