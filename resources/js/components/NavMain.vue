<script setup lang="ts">
import { nextTick, onMounted, ref, useId, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronDown, Settings2 } from '@lucide/vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

const props = defineProps<{
    label: string;
    items: NavItem[];
    /** Title of the item this page belongs to, when its address does not say. */
    current?: string;
    /** Folded behind its label until opened, or until a page inside it is. */
    collapsible?: boolean;
}>();

const { currentUrl, isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const isActive = (item: NavItem) =>
    props.current
        ? props.current === item.title
        : item.exact
          ? isCurrentUrl(item.href)
          : isCurrentOrParentUrl(item.href);

const id = useId();
const list = ref<HTMLElement | null>(null);
const open = ref(!props.collapsible || props.items.some(isActive));

async function reveal(selector: string) {
    await nextTick();
    list.value?.querySelector(selector)?.scrollIntoView({ block: 'nearest' });
}

async function toggle() {
    open.value = !open.value;
    if (open.value) await reveal('li:last-child');
}

function follow() {
    if (props.items.some(isActive)) open.value = true;
    void reveal('[data-active=true]');
}

onMounted(follow);
watch(currentUrl, follow);
</script>

<template>
    <SidebarGroup class="px-3 py-1.5">
        <SidebarMenu
            v-if="collapsible"
            class="group-data-[collapsible=icon]:hidden"
        >
            <SidebarMenuItem>
                <SidebarMenuButton
                    :aria-expanded="open"
                    :aria-controls="id"
                    @click="toggle"
                >
                    <Settings2 aria-hidden="true" />
                    <span>{{ label }}</span>
                    <ChevronDown
                        aria-hidden="true"
                        class="ml-auto transition-transform motion-reduce:transition-none"
                        :class="open ? 'rotate-180' : ''"
                    />
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
        <SidebarGroupLabel v-else-if="label">{{ label }}</SidebarGroupLabel>
        <div :id="id" ref="list">
            <SidebarMenu
                class="gap-0.5"
                :class="
                    collapsible
                        ? [
                              'pl-3 group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:pl-0',
                              open ? '' : 'hidden',
                          ]
                        : ''
                "
            >
                <SidebarMenuItem
                    v-for="item in items"
                    :key="item.title"
                    class="scroll-my-3"
                >
                    <SidebarMenuButton
                        as-child
                        :is-active="isActive(item)"
                        :class="
                            isActive(item)
                                ? 'shadow-[inset_3px_0_0_var(--color-csc-red)]'
                                : ''
                        "
                        :tooltip="item.title"
                    >
                        <Link
                            :href="item.href"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            <component :is="item.icon" aria-hidden="true" />
                            <span>{{ item.title }}</span>
                            <span
                                v-if="item.waiting"
                                class="ml-auto rounded-full bg-white px-2 text-xs leading-5 font-semibold text-deep tabular-nums group-data-[collapsible=icon]:hidden"
                                >{{ item.waiting
                                }}<span class="sr-only"> waiting</span></span
                            >
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </div>
    </SidebarGroup>
</template>
