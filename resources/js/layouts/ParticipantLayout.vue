<script setup lang="ts">
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Award,
    CircleUserRound,
    GraduationCap,
    LogOut,
    Search,
} from '@lucide/vue';
import NotificationBell from '@/components/NotificationBell.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { sealUrl } from '@/lib/seal';
import {
    index as home,
    offered,
    section,
    signOut,
} from '@/routes/my-trainings';

/** The participant's own pages: four of them, along the top, or the bottom on a phone. */
const page = usePage();
const participant = computed(() => page.props.auth.participant);

const TABS = [
    {
        title: 'My Trainings',
        href: home(),
        icon: GraduationCap,
        pages: ['Trainings', 'RegistrationConfirmed'],
    },
    {
        title: 'Find a Training',
        href: offered(),
        icon: Search,
        pages: ['Offered', 'Register', 'Waitlist', 'Group', 'AgencyRequests'],
    },
    {
        title: 'Certificates',
        href: section('certificates'),
        icon: Award,
        pages: ['Certificates'],
    },
    {
        title: 'My Account',
        href: section('account'),
        icon: CircleUserRound,
        pages: ['Account', 'Profile', 'Password'],
    },
];

const isCurrent = (pages: string[]) =>
    pages.includes(page.component.replace('participant/', ''));

/** No menu until there is a password and a profile: every link would only lead back here. */
const settingUp = computed(
    () => !participant.value?.name || page.props.needsCurrent === false,
);

/** flushAll: the next person on a shared computer must not get this one's cached pages. */
const logOut = () =>
    router.post(signOut().url, {}, { onSuccess: () => router.flushAll() });
</script>

<template>
    <div class="min-h-screen" :class="settingUp ? 'pb-10' : 'pb-28 md:pb-16'">
        <header class="border-b bg-card">
            <div class="page-width flex items-center gap-4 lg:gap-8">
                <Link
                    :href="home()"
                    class="flex min-w-0 items-center gap-3 py-3"
                >
                    <img
                        :src="sealUrl"
                        alt=""
                        width="40"
                        height="40"
                        class="size-10 shrink-0 rounded-full bg-white"
                    />
                    <span class="min-w-0 leading-tight">
                        <b class="block">CSC NCR Trainings</b>
                        <span
                            class="block text-sm wrap-anywhere text-muted-foreground"
                            >{{ participant?.name || participant?.email }}</span
                        >
                    </span>
                </Link>
                <nav
                    v-if="!settingUp"
                    aria-label="Main"
                    class="flex max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-30 max-md:grid max-md:grid-cols-4 max-md:border-t max-md:bg-card md:ml-auto lg:gap-2"
                >
                    <Link
                        v-for="tab in TABS"
                        :key="tab.title"
                        :href="tab.href"
                        class="flex items-center justify-center gap-2 border-primary text-[15px] whitespace-nowrap outline-none focus-visible:ring-3 focus-visible:ring-ring focus-visible:ring-inset max-md:min-h-17 max-md:flex-col max-md:gap-1 max-md:px-1 max-md:text-center max-md:text-xs max-md:leading-tight max-md:whitespace-normal md:border-b-3 md:px-3 md:py-5"
                        :class="
                            isCurrent(tab.pages)
                                ? 'font-semibold text-primary'
                                : 'text-muted-foreground hover:text-foreground md:border-transparent'
                        "
                        :aria-current="
                            isCurrent(tab.pages) ? 'page' : undefined
                        "
                    >
                        <component
                            :is="tab.icon"
                            class="size-5 shrink-0 md:max-lg:hidden"
                            aria-hidden="true"
                        />{{ tab.title }}
                    </Link>
                </nav>
                <NotificationBell
                    v-if="!settingUp && page.props.notifications"
                    :bell="page.props.notifications"
                    class="max-md:ml-auto"
                />
                <Button
                    variant="outline"
                    class="shrink-0"
                    :class="settingUp ? 'ml-auto' : ''"
                    @click="logOut"
                    ><LogOut aria-hidden="true" />Log out</Button
                >
            </div>
        </header>
        <main class="page-width pt-7 *:appear"><slot /></main>
        <Toaster />
    </div>
</template>
