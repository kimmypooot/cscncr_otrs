<script setup lang="ts">
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut, Settings } from '@lucide/vue';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { logout } from '@/routes';
import { edit } from '@/routes/appearance';

const page = usePage();

/** HRD, DOH and so on: the full office name does not fit beside Log out. */
const office = computed(() => String(page.props.auth.user.type).toUpperCase());
</script>

<template>
    <SidebarMenu class="flex-row group-data-[collapsible=icon]:flex-col">
        <SidebarMenuItem class="min-w-0 flex-1">
            <SidebarMenuButton
                as-child
                tooltip="My settings"
                class="h-auto gap-2 px-2 py-1.5"
            >
                <Link :href="edit()">
                    <Settings aria-hidden="true" />
                    <span class="text-sm leading-tight whitespace-nowrap">
                        <b class="block truncate">{{ office }}</b>
                        My settings
                    </span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
        <SidebarMenuItem class="shrink-0">
            <!-- flushAll: the next person on a shared computer must not get this one's cached pages. -->
            <SidebarMenuButton
                as-child
                tooltip="Log out"
                class="h-full gap-2 bg-sidebar-accent"
            >
                <Link
                    :href="logout()"
                    as="button"
                    data-test="logout-button"
                    @click="router.flushAll()"
                >
                    <LogOut aria-hidden="true" />
                    <span>Log out</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
