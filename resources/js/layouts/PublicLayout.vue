<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import CountUp from '@/components/CountUp.vue';
import GovernmentStrip from '@/components/public/GovernmentStrip.vue';
import PrivacyNotice from '@/components/public/PrivacyNotice.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { GOVERNMENT_LINKS, OFFICE } from '@/lib/office';
import { sealUrl } from '@/lib/seal';
import { ArrowUp, CalendarDays, Menu, Users } from '@lucide/vue';
import { home } from '@/routes';
import {
    index as myTrainings,
    login as participantLogin,
} from '@/routes/my-trainings';
import {
    help as publicHelp,
    privacy as privacyPolicy,
    terms,
} from '@/routes/public';
import { index as trainingsIndex } from '@/routes/trainings';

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
const menuOpen = ref(false);
const onScroll = () => (scrolled.value = window.scrollY > 100);

const privacy = ref<InstanceType<typeof PrivacyNotice> | null>(null);

onMounted(() => {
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
    { label: 'Help', href: publicHelp(), within: 'public/Help' },
];
const loginLabel = computed(() =>
    page.props.auth.participant ? 'My Trainings' : 'Participant login',
);
const account = computed(() =>
    page.props.auth.participant ? myTrainings() : participantLogin(),
);
const visitorStats = computed(() => [
    {
        label: 'Visitors today',
        value: page.props.visits?.today ?? 0,
        icon: CalendarDays,
    },
    {
        label: 'Total visitors',
        value: page.props.visits?.total ?? 0,
        icon: Users,
    },
]);
const FACEBOOK = 'https://www.facebook.com/cscnationalcapitalregion';
const footLink = 'inline-block py-1 hover:text-white hover:underline';
const footHead = 'mb-2 font-semibold text-white';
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
            <GovernmentStrip />
            <div class="page-width flex items-center gap-x-7 py-5">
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
                    class="flex items-center gap-x-7 max-lg:hidden"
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
                        <Link :href="account">{{ loginLabel }}</Link>
                    </Button>
                </nav>
                <Sheet v-model:open="menuOpen">
                    <SheetTrigger as-child>
                        <Button
                            class="h-11 bg-white text-seal hover:bg-sun hover:text-deep lg:hidden"
                            ><Menu aria-hidden="true" />Menu</Button
                        >
                    </SheetTrigger>
                    <SheetContent class="p-6 pt-14">
                        <SheetTitle>Menu</SheetTitle>
                        <SheetDescription class="sr-only"
                            >Pages of this site</SheetDescription
                        >
                        <nav aria-label="Main" class="grid divide-y">
                            <Link
                                v-for="item in menu"
                                :key="item.label"
                                :href="item.href"
                                class="py-3.5 font-semibold"
                                :aria-current="
                                    page.component.startsWith(item.within)
                                        ? 'page'
                                        : undefined
                                "
                                @click="menuOpen = false"
                                >{{ item.label }}</Link
                            >
                        </nav>
                        <Button size="lg" as-child>
                            <Link :href="account" @click="menuOpen = false"
                                >{{ loginLabel }}</Link
                            >
                        </Button>
                    </SheetContent>
                </Sheet>
            </div>
        </header>

        <main id="main" class="flex-1 *:appear">
            <slot />
        </main>

        <footer class="border-t-3 border-csc-red bg-deep py-12 text-white/85">
            <div class="page-width">
                <div
                    class="grid gap-x-10 gap-y-9 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr]"
                >
                    <div>
                        <p
                            class="flex items-center gap-3 font-semibold text-white"
                        >
                            <img
                                :src="sealUrl"
                                alt=""
                                class="size-11 rounded-full bg-white p-0.5"
                                width="44"
                                height="44"
                            />
                            <span
                                ><span class="block"
                                    >Civil Service Commission</span
                                >
                                <span class="block"
                                    >National Capital Region</span
                                ></span
                            >
                        </p>
                        <p class="mt-4">Human Resource Division</p>
                        <p>
                            <a
                                :href="`mailto:${OFFICE.email}`"
                                :class="footLink"
                                >{{ OFFICE.email }}</a
                            >
                        </p>
                        <p>
                            <a :href="OFFICE.phoneHref" :class="footLink">{{
                                OFFICE.phone
                            }}</a>
                        </p>
                    </div>
                    <div>
                        <h2 :class="footHead">Services</h2>
                        <ul>
                            <li>
                                <Link :href="trainingsIndex()" :class="footLink"
                                    >Training schedule</Link
                                >
                            </li>
                            <li>
                                <Link :href="account" :class="footLink"
                                    >Upload proof of payment</Link
                                >
                            </li>
                        </ul>
                    </div>
                    <div>
                        <h2 :class="footHead">Help and policies</h2>
                        <ul>
                            <li>
                                <Link :href="publicHelp()" :class="footLink"
                                    >Help and contact</Link
                                >
                            </li>
                            <li>
                                <a
                                    :href="publicHelp().url + '#accessibility'"
                                    :class="footLink"
                                    >Accessibility</a
                                >
                            </li>
                            <li>
                                <a
                                    :href="publicHelp().url + '#site-map'"
                                    :class="footLink"
                                    >Site map</a
                                >
                            </li>
                            <li>
                                <Link :href="privacyPolicy()" :class="footLink"
                                    >Privacy policy</Link
                                >
                            </li>
                            <li>
                                <Link :href="terms()" :class="footLink"
                                    >Terms of service</Link
                                >
                            </li>
                            <li>
                                <button
                                    type="button"
                                    :class="footLink"
                                    @click="privacy?.open()"
                                >
                                    Data privacy notice
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div>
                        <h2 :class="footHead">Government</h2>
                        <ul>
                            <li
                                v-for="item in GOVERNMENT_LINKS"
                                :key="item.label"
                            >
                                <a :href="item.href" :class="footLink">{{
                                    item.label
                                }}</a>
                            </li>
                            <li>
                                <Link
                                    :href="home().url + '#about'"
                                    :class="footLink"
                                    >About CSC NCR</Link
                                >
                            </li>
                            <li>
                                <a
                                    :href="FACEBOOK"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    :class="footLink"
                                    >Facebook page</a
                                >
                            </li>
                        </ul>
                    </div>
                </div>
                <div
                    class="mt-9 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-t border-white/15 pt-5 text-sm"
                >
                    <p>
                        Copyright &copy; {{ new Date().getFullYear() }} Civil
                        Service Commission National Capital Region.
                    </p>
                    <ul
                        v-if="page.props.visits"
                        aria-label="Visitors"
                        class="flex flex-wrap gap-2"
                    >
                        <li
                            v-for="stat in visitorStats"
                            :key="stat.label"
                            class="flex items-center gap-2 rounded-full border border-white/15 bg-white/5 py-1 pr-1 pl-3 text-xs"
                        >
                            <component
                                :is="stat.icon"
                                class="size-3.5 text-white"
                                aria-hidden="true"
                            />{{ stat.label }}
                            <b
                                class="rounded-full bg-white px-2 py-0.5 font-semibold text-deep"
                                ><CountUp :value="stat.value"
                            /></b>
                        </li>
                    </ul>
                    <p class="text-xs text-white/70">
                        CSC RO VIII - Information Technology Group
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

        <!-- Not on the verification page, which collects nothing, nor over the policies themselves. -->
        <PrivacyNotice
            ref="privacy"
            :auto="
                page.component.startsWith('public/') &&
                !['public/PrivacyPolicy', 'public/Terms'].includes(
                    page.component,
                )
            "
        />
    </div>
</template>
