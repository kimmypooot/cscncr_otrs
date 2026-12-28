<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Award,
    BadgeCheck,
    Building2,
    CalendarDays,
    ChartColumn,
    CircleQuestionMark,
    Database,
    Eye,
    FileCheck,
    FileText,
    GraduationCap,
    History,
    Images,
    KeyRound,
    ListOrdered,
    House,
    Mail,
    MailCheck,
    Merge,
    Mic,
    PackageCheck,
    PenLine,
    PhilippinePeso,
    ScanLine,
    Star,
    Trash2,
    TrendingUp,
    Undo2,
    Users,
    UserStar,
    Wallet,
    Wrench,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import StaffSearch from '@/components/StaffSearch.vue';
import SunRays from '@/components/SunRays.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { activityLog, dashboard, help } from '@/routes';
import {
    attendance as chooseForAttendance,
    certificates as chooseForCertificates,
    evaluations as chooseForEvaluations,
    outputs as chooseForOutputs,
} from '@/routes/choose';
import { index as documentsIndex } from '@/routes/documents';
import { manage as manageParticipants } from '@/routes/participants';
import { index as programmesIndex } from '@/routes/programmes';
import { index as collectingOfficersIndex } from '@/routes/collecting-officers';
import { index as backupsIndex } from '@/routes/backups';
import { index as collectionsIndex } from '@/routes/collections';
import { index as certificateListsIndex } from '@/routes/certificate-lists';
import { edit as signatoryEdit } from '@/routes/certificate-signatory';
import { index as duplicateAccountsIndex } from '@/routes/duplicate-accounts';
import { index as testRecordsIndex } from '@/routes/test-records';
import { index as emailLogIndex } from '@/routes/email-log';
import { index as emailTemplatesIndex } from '@/routes/email-templates';
import { index as demandIndex } from '@/routes/demand';
import { index as calendarIndex } from '@/routes/hrd-calendar';
import { index as agencyRequestsIndex } from '@/routes/agency-requests';
import { edit as landingPageEdit } from '@/routes/landing-page';
import { index as mailedReceiptsIndex } from '@/routes/mailed-receipts';
import { edit as maintenanceEdit } from '@/routes/site-maintenance';
import { index as staffPasswordsIndex } from '@/routes/staff-passwords';
import { index as visitorsIndex } from '@/routes/visitors';
import { index as waitlistIndex } from '@/routes/waitlist';
import { index as reportsIndex } from '@/routes/reports';
import { index as refundsIndex } from '@/routes/refunds';
import { index as speakersIndex } from '@/routes/speakers';
import { index as supervisoryIndex } from '@/routes/supervisory';
import type { NavItem } from '@/types';

type GatedNavItem = NavItem & { group: string; hrdOnly?: boolean };

/** Pages reached from a menu item without sharing its address. */
const WITHIN: [prefix: string, title: string][] = [
    ['programmes/', 'Manage Trainings'],
    ['training-names/', 'Manage Trainings'],
    ['participants/Index', 'Manage Trainings'],
    ['participants/Create', 'Manage Trainings'],
    ['scanners/Index', 'Attendance Scanner'],
    ['outputs/Index', 'Participant Outputs'],
    ['evaluations/Index', 'SME Evaluations'],
    ['certificates/Index', 'Issue Certificates'],
    ['participants/', 'All Participants'],
    ['email-templates/', 'Email Templates'],
    ['certificates/List', 'For Non-Registrants'],
];

const allNavItems: GatedNavItem[] = [
    {
        title: 'Home',
        group: '',
        href: dashboard(),
        icon: House,
    },
    {
        title: 'Calendar',
        group: '',
        hrdOnly: true,
        href: calendarIndex(),
        icon: CalendarDays,
    },
    {
        title: 'Help',
        group: '',
        href: help(),
        icon: CircleQuestionMark,
    },
    {
        title: 'Manage Trainings',
        group: 'Trainings',
        hrdOnly: true,
        href: programmesIndex(),
        icon: GraduationCap,
    },
    {
        title: 'All Participants',
        group: 'Trainings',
        hrdOnly: true,
        href: manageParticipants(),
        icon: Users,
    },
    {
        title: 'Waitlist and Groups',
        group: 'Trainings',
        hrdOnly: true,
        href: waitlistIndex(),
        icon: ListOrdered,
    },
    {
        title: 'Attendance Scanner',
        group: 'Trainings',
        href: chooseForAttendance(),
        icon: ScanLine,
    },
    {
        title: 'Participant Outputs',
        group: 'Trainings',
        href: chooseForOutputs(),
        icon: FileCheck,
    },
    {
        title: 'SME Evaluations',
        group: 'Trainings',
        hrdOnly: true,
        href: chooseForEvaluations(),
        icon: Star,
    },
    {
        title: 'Subject Matter Experts',
        group: 'Trainings',
        hrdOnly: true,
        href: speakersIndex(),
        icon: Mic,
    },
    {
        title: 'Supervisory Courses',
        group: 'Trainings',
        hrdOnly: true,
        href: supervisoryIndex(),
        icon: UserStar,
    },
    {
        title: 'Training Requests',
        group: 'Trainings',
        hrdOnly: true,
        href: agencyRequestsIndex(),
        icon: Building2,
    },
    {
        title: 'Issue Certificates',
        group: 'Certificates',
        hrdOnly: true,
        href: chooseForCertificates(),
        icon: BadgeCheck,
    },
    {
        title: 'For Non-Registrants',
        group: 'Certificates',
        hrdOnly: true,
        href: certificateListsIndex(),
        icon: Award,
    },
    {
        title: 'Signatories',
        group: 'Certificates',
        hrdOnly: true,
        href: signatoryEdit(),
        icon: PenLine,
    },
    {
        title: 'Sent Emails',
        group: 'Emails',
        href: emailLogIndex(),
        icon: MailCheck,
    },
    {
        title: 'Email Templates',
        group: 'Emails',
        hrdOnly: true,
        href: emailTemplatesIndex(),
        icon: Mail,
    },
    {
        title: 'Documents',
        group: 'Records and Reports',
        hrdOnly: true,
        // The generated helper, not '/documents': this app is mounted under a
        // subdirectory, so a literal path resolves against the domain root.
        href: documentsIndex(),
        icon: FileText,
    },
    {
        title: 'Reports',
        group: 'Records and Reports',
        hrdOnly: true,
        href: reportsIndex(),
        icon: ChartColumn,
    },
    {
        title: 'Demand Report',
        group: 'Records and Reports',
        hrdOnly: true,
        href: demandIndex(),
        icon: TrendingUp,
    },
    {
        title: 'Collections',
        group: 'Records and Reports',
        hrdOnly: true,
        href: collectionsIndex(),
        icon: PhilippinePeso,
    },
    {
        title: 'Refunds',
        group: 'Records and Reports',
        hrdOnly: true,
        href: refundsIndex(),
        icon: Undo2,
    },
    {
        title: 'Mailed Receipts',
        group: 'Records and Reports',
        hrdOnly: true,
        href: mailedReceiptsIndex(),
        icon: PackageCheck,
    },
    {
        title: 'Visitors',
        group: 'Records and Reports',
        hrdOnly: true,
        href: visitorsIndex(),
        icon: Eye,
    },
    {
        title: 'Collecting Officers',
        group: 'Records and Reports',
        hrdOnly: true,
        href: collectingOfficersIndex(),
        icon: Wallet,
    },
    {
        title: 'Office Passwords',
        group: 'System',
        hrdOnly: true,
        href: staffPasswordsIndex(),
        icon: KeyRound,
    },
    {
        // Temporary: see DuplicateAccountService.
        title: 'Duplicate Accounts',
        group: 'System',
        hrdOnly: true,
        href: duplicateAccountsIndex(),
        icon: Merge,
    },
    {
        // Temporary: see TestRecordService.
        title: 'Test Records',
        group: 'System',
        hrdOnly: true,
        href: testRecordsIndex(),
        icon: Trash2,
    },
    {
        title: 'Activity Log',
        group: 'System',
        hrdOnly: true,
        href: activityLog(),
        icon: History,
    },
    {
        title: 'Backup',
        group: 'System',
        hrdOnly: true,
        href: backupsIndex(),
        icon: Database,
    },
    {
        title: 'Landing Page',
        group: 'System',
        hrdOnly: true,
        href: landingPageEdit(),
        icon: Images,
    },
    {
        title: 'Site Settings',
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
const allowed = (item: GatedNavItem) =>
    (!item.hrdOnly || page.props.auth?.isHrdAdmin) &&
    (item.title !== 'Mailed Receipts' || page.props.courierShown);
/** Home stands for a link this account does not have. */
const current = computed(() => {
    const title = WITHIN.find(([prefix]) =>
        page.component.startsWith(prefix),
    )?.[1];

    return title && !allNavItems.some((i) => i.title === title && allowed(i))
        ? 'Home'
        : title;
});

/** Requests nobody has looked at yet, beside the link. */
const waiting = computed<Record<string, number>>(() => ({
    Refunds: page.props.refundsWaiting,
    'Mailed Receipts': page.props.mailedReceiptsWaiting,
    'Training Requests': page.props.agencyRequestsWaiting,
}));

const navGroups = computed(() =>
    ['', 'Trainings', 'Certificates', 'Emails', 'Records and Reports', 'System']
        .map((label) => ({
            label,
            items: allNavItems
                .filter((item) => item.group === label && allowed(item))
                .map((item) => ({
                    ...item,
                    waiting: waiting.value[item.title],
                })),
        }))
        .filter((group) => group.items.length > 0),
);
</script>

<template>
    <Sidebar collapsible="icon">
        <SunRays
            class="pointer-events-none absolute -bottom-36 -left-28 w-96 text-white/4 group-data-[collapsible=icon]:hidden"
        />
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem
                    class="flex items-center group-data-[collapsible=icon]:flex-col"
                >
                    <SidebarMenuButton size="lg" class="pr-0" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                    <SidebarTrigger
                        class="shrink-0 text-white/80 hover:bg-white/10 hover:text-white max-md:hidden"
                    />
                </SidebarMenuItem>
            </SidebarMenu>
            <!-- Phones have it in the top bar. -->
            <StaffSearch
                class="mx-1 mt-1 group-data-[collapsible=icon]:hidden max-md:hidden"
            />
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                v-for="group in navGroups"
                :key="group.label"
                v-bind="group"
                :current="current"
                :collapsible="group.label === 'System'"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
