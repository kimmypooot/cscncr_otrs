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
    PenLine,
    ScrollText,
    PhilippinePeso,
    Users,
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
import { manage as manageParticipants } from '@/routes/participants';
import { index as programmesIndex } from '@/routes/programmes';
import { index as collectingOfficersIndex } from '@/routes/collecting-officers';
import { index as backupsIndex } from '@/routes/backups';
import { index as collectionsIndex } from '@/routes/collections';
import { index as certificateListsIndex } from '@/routes/certificate-lists';
import { edit as signatoryEdit } from '@/routes/certificate-signatory';
import { index as calendarIndex } from '@/routes/hrd-calendar';
import { edit as maintenanceEdit } from '@/routes/site-maintenance';
import { index as staffPasswordsIndex } from '@/routes/staff-passwords';
import type { NavItem } from '@/types';

type GatedNavItem = NavItem & { group: string; hrdOnly?: boolean };

const allNavItems: GatedNavItem[] = [
    {
        title: 'Dashboard',
        group: 'Overview',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Manage Trainings',
        group: 'Manage',
        hrdOnly: true,
        href: programmesIndex(),
        icon: CalendarDays,
    },
    {
        title: 'Manage Participants',
        group: 'Manage',
        hrdOnly: true,
        href: manageParticipants(),
        icon: Users,
    },
    {
        title: 'HRD Calendar of Activities',
        group: 'Overview',
        hrdOnly: true,
        href: calendarIndex(),
        icon: CalendarRange,
    },
    {
        title: 'Document Management',
        group: 'Manage',
        hrdOnly: true,
        // The generated helper, not '/documents': this app is mounted under a
        // subdirectory, so a literal path resolves against the domain root.
        href: documentsIndex(),
        icon: FileText,
    },
    {
        title: 'Manage Collecting Officer',
        group: 'Manage',
        hrdOnly: true,
        href: collectingOfficersIndex(),
        icon: Wallet,
    },
    {
        title: 'Certificates from a List',
        group: 'Manage',
        hrdOnly: true,
        href: certificateListsIndex(),
        icon: ScrollText,
    },
    {
        title: 'Certificate Signatory',
        group: 'Manage',
        hrdOnly: true,
        href: signatoryEdit(),
        icon: PenLine,
    },
    {
        title: 'Report of Collections',
        group: 'Reports',
        hrdOnly: true,
        href: collectionsIndex(),
        icon: PhilippinePeso,
    },
    {
        title: 'Manage User Accounts',
        group: 'System',
        hrdOnly: true,
        href: staffPasswordsIndex(),
        icon: KeyRound,
    },
    {
        title: 'Backup Database',
        group: 'System',
        hrdOnly: true,
        href: backupsIndex(),
        icon: Database,
    },
    {
        title: 'System Maintenance',
        group: 'System',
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
const navGroups = computed(() =>
    ['Overview', 'Manage', 'Reports', 'System']
        .map((label) => ({
            label,
            items: allNavItems.filter(
                (item) =>
                    item.group === label &&
                    (!item.hrdOnly || page.props.auth?.isHrdAdmin),
            ),
        }))
        .filter((group) => group.items.length > 0),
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
            <NavMain
                v-for="group in navGroups"
                :key="group.label"
                v-bind="group"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
