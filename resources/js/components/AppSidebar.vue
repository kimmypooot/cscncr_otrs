<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarRange,
    Database,
    FileText,
    KeyRound,
    LayoutGrid,
    PhilippinePeso,
    Wallet,
    Wrench,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as documentsIndex } from '@/routes/documents';
import { index as programmesIndex } from '@/routes/programmes';
import { index as collectingOfficersIndex } from '@/routes/collecting-officers';
import { index as backupsIndex } from '@/routes/backups';
import { index as collectionsIndex } from '@/routes/collections';
import { index as calendarIndex } from '@/routes/hrd-calendar';
import { edit as maintenanceEdit } from '@/routes/site-maintenance';
import { index as staffPasswordsIndex } from '@/routes/staff-passwords';
import type { NavItem } from '@/types';

type GatedNavItem = NavItem & { hrdOnly?: boolean };

const allNavItems: GatedNavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Training Programmes',
        hrdOnly: true,
        href: programmesIndex(),
        icon: CalendarDays,
    },
    {
        title: 'HRD Calendar',
        hrdOnly: true,
        href: calendarIndex(),
        icon: CalendarRange,
    },
    {
        title: 'Document Management',
        hrdOnly: true,
        // The generated helper, not '/documents': this app is mounted under a
        // subdirectory, so a literal path resolves against the domain root.
        href: documentsIndex(),
        icon: FileText,
    },
    {
        title: 'Collecting Officers',
        hrdOnly: true,
        href: collectingOfficersIndex(),
        icon: Wallet,
    },
    {
        title: 'Report of Collections',
        hrdOnly: true,
        href: collectionsIndex(),
        icon: PhilippinePeso,
    },
    {
        title: 'Field Office Passwords',
        hrdOnly: true,
        href: staffPasswordsIndex(),
        icon: KeyRound,
    },
    {
        title: 'Database Backups',
        hrdOnly: true,
        href: backupsIndex(),
        icon: Database,
    },
    {
        title: 'Site Maintenance',
        hrdOnly: true,
        href: maintenanceEdit(),
        icon: Wrench,
    },
];

/**
 * Hide HRD-only entries from field-office accounts.
 *
 * Presentation only — the routes themselves are gated by the 'hrd' middleware.
 * Hiding a link is not a permission check.
 */
const page = usePage();
const mainNavItems = computed(() =>
    allNavItems.filter((item) => !item.hrdOnly || page.props.auth?.isHrdAdmin),
);

// Starter-kit placeholders (Laravel's own repo and docs) removed — they are
// not this office's links.
const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
