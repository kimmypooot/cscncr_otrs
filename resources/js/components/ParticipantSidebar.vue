<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Award,
    BookOpen,
    CalendarDays,
    KeyRound,
    LayoutGrid,
    LogOut,
    QrCode,
    UserRound,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { sealUrl } from '@/lib/seal';
import {
    index as dashboard,
    offered,
    password,
    profile,
    section,
    signOut,
} from '@/routes/my-trainings';

/** The participant's menu, in the staff dashboard's shell. */
const page = usePage();

const groups = [
    {
        label: 'Overview',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
                exact: true,
            },
        ],
    },
    {
        label: 'Trainings',
        items: [
            {
                title: 'My Trainings',
                href: section('trainings'),
                icon: BookOpen,
            },
            { title: 'My QR Code', href: section('qr-code'), icon: QrCode },
            {
                title: 'Certificates',
                href: section('certificates'),
                icon: Award,
            },
            {
                title: 'CSC NCR Offered Trainings',
                href: offered(),
                icon: CalendarDays,
            },
        ],
    },
    {
        label: 'Account',
        items: [
            { title: 'Profile Information', href: profile(), icon: UserRound },
            { title: 'Change Password', href: password(), icon: KeyRound },
        ],
    },
];

/** flushAll: the next person on a shared computer must not get this one's cached pages. */
const logOut = () =>
    router.post(signOut().url, {}, { onSuccess: () => router.flushAll() });
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()"><AppLogo /></Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                v-for="group in groups"
                :key="group.label"
                v-bind="group"
            />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem
                    v-if="page.props.auth.participant"
                    class="flex items-center gap-2 p-2 group-data-[collapsible=icon]:p-0"
                >
                    <img
                        :src="sealUrl"
                        alt=""
                        width="32"
                        height="32"
                        class="size-8 shrink-0 rounded-full bg-white object-contain"
                    />
                    <div
                        class="min-w-0 text-[0.8125rem] leading-tight group-data-[collapsible=icon]:hidden"
                    >
                        <p class="font-medium wrap-anywhere">
                            {{
                                page.props.auth.participant.name ||
                                'New participant'
                            }}
                        </p>
                        <p class="text-xs wrap-anywhere opacity-75">
                            {{ page.props.auth.participant.email }}
                        </p>
                    </div>
                </SidebarMenuItem>
                <SidebarMenuItem>
                    <SidebarMenuButton tooltip="Log Out" @click="logOut">
                        <LogOut />
                        <span>Log Out</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
</template>
