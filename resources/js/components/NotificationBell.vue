<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { index, section } from '@/routes/my-trainings';
import { read } from '@/routes/my-trainings/notifications';
import type { ParticipantBell } from '@/types/notifications';

/** What the office did about this participant's trainings. Opening it marks them as read. */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ bell: ParticipantBell }>();

const open = ref(false);
/** Still marked New while the list is open, although already saved as read. */
const fresh = ref<number[]>([]);

const label = computed(() =>
    props.bell.unread
        ? `Notifications, ${props.bell.unread} new`
        : 'Notifications',
);

function toggle(value: boolean) {
    open.value = value;
    if (!value || !props.bell.unread) return;

    fresh.value = props.bell.items.filter((n) => n.unread).map((n) => n.id);
    router.post(
        read().url,
        { upto: props.bell.items[0].id },
        {
            only: ['notifications'],
            preserveScroll: true,
            preserveState: true,
            showProgress: false,
        },
    );
}

function close() {
    open.value = false;
    fresh.value = [];
}
</script>

<template>
    <Popover
        :open="open"
        @update:open="(value) => (value ? toggle(true) : close())"
    >
        <PopoverTrigger as-child>
            <Button
                variant="outline"
                size="icon"
                class="relative shrink-0"
                v-bind="$attrs"
                :aria-label="label"
            >
                <Bell aria-hidden="true" />
                <span
                    v-if="bell.unread"
                    class="absolute -top-2 -right-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-csc-red px-1 text-xs font-semibold text-white"
                    aria-hidden="true"
                    >{{ bell.unread > 99 ? '99+' : bell.unread }}</span
                >
            </Button>
        </PopoverTrigger>
        <PopoverContent
            align="end"
            :collision-padding="12"
            class="w-96 p-0"
            aria-label="Notifications"
        >
            <h2 class="border-b px-4 py-3 font-semibold">Notifications</h2>
            <p
                v-if="!bell.items.length"
                class="px-4 py-6 text-muted-foreground"
            >
                Nothing yet. News about your trainings will appear here.
            </p>
            <ul v-else class="max-h-[60vh] divide-y overflow-y-auto">
                <li v-for="n in bell.items" :key="n.id">
                    <Link
                        :href="
                            n.page === 'certificates'
                                ? section('certificates')
                                : index()
                        "
                        class="block px-4 py-3 outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring focus-visible:ring-inset"
                        @click="close"
                    >
                        <span class="flex items-start justify-between gap-3">
                            <b class="font-semibold">{{ n.title }}</b>
                            <span
                                v-if="n.unread || fresh.includes(n.id)"
                                class="shrink-0 rounded bg-csc-red px-1.5 text-xs leading-5 font-semibold text-white"
                                >New</span
                            >
                        </span>
                        <span class="block text-sm wrap-anywhere">{{
                            n.training
                        }}</span>
                        <span
                            class="mt-1 block text-sm wrap-anywhere whitespace-pre-line text-muted-foreground"
                            >{{ n.text }}</span
                        >
                        <span
                            class="mt-1 block text-xs text-muted-foreground"
                            >{{ n.when }}</span
                        >
                    </Link>
                </li>
            </ul>
        </PopoverContent>
    </Popover>
</template>
