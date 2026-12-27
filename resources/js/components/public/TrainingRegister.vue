<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { Link } from '@inertiajs/vue3';
import { Check, Laptop, MapPin, Shuffle } from '@lucide/vue';
import SunRays from '@/components/SunRays.vue';
import DateTile from '@/components/DateTile.vue';
import ShareTraining from '@/components/public/ShareTraining.vue';
import SpecialEventLabel from '@/components/public/SpecialEventLabel.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { deadlineText, isNear } from '@/lib/schedule';
import { create as registrationCreate } from '@/routes/registration';
import { create as groupCreate } from '@/routes/my-trainings/group';
import { show } from '@/routes/trainings';
import type { RegisterEntry } from '@/types/otrs';
import { formatCount } from '@/lib/utils';

/**
 * The trainings, soonest first, with the same "Training Details" window before
 * the form that the legacy table has.
 */
const props = defineProps<{
    entries: RegisterEntry[];
    /** The ones this account is already registered for. */
    registeredIds?: number[];
    /** Inside a card that already has its own border. */
    bare?: boolean;
}>();

const isRegistered = (entry: RegisterEntry) =>
    props.registeredIds?.includes(entry.id) ?? false;

/** The training under the mouse or the keyboard focus, for the calendar beside the list. */
defineEmits<{ point: [entry: RegisterEntry | null] }>();

/** The one whose details are open. */
const chosen = defineModel<RegisterEntry | null>('chosen', { default: null });

const isFull = (entry: RegisterEntry) => (entry.slots ?? 0) <= 0;

const modeIcon = (mode: string) =>
    ({ Online: Laptop, 'Face to Face': MapPin })[mode] ?? Shuffle;

const details = (entry: RegisterEntry): [string, string | number | null][] => [
    ['Date', entry.date_range],
    ['Venue', entry.location],
    ['Mode', entry.mode],
    ['Fee', entry.fee_label],
    ['Registration Deadline', entry.deadline_label],
    ['Target Participants', entry.target],
    ['Curriculum', entry.level],
    ['Available Slots', entry.slots && formatCount(entry.slots)],
];
</script>

<template>
    <div v-if="entries.length === 0" class="rounded-2xl border bg-card">
        <EmptyState
            title="No trainings are open for registration right now"
            text="Please check back soon, or see the Training Calendar for the upcoming schedule."
        />
    </div>

    <template v-else>
        <ul class="divide-y" :class="bare ? '' : 'rounded-2xl border bg-card'">
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="grid grid-cols-1 items-center gap-x-8 gap-y-4 p-6 transition-colors sm:grid-cols-[120px_1fr]"
                :class="[
                    bare
                        ? 'xl:grid-cols-[120px_1fr_176px]'
                        : 'lg:grid-cols-[120px_1fr_220px_170px]',
                    entry.special_event
                        ? 'bg-accent/50 shadow-[inset_4px_0_0_var(--color-sun)]'
                        : bare
                          ? 'hover:bg-muted/50'
                          : '',
                ]"
                @mouseenter="$emit('point', entry)"
                @mouseleave="$emit('point', null)"
                @focusin="$emit('point', entry)"
                @focusout="$emit('point', null)"
            >
                <DateTile
                    :start="entry.start_date"
                    :end="entry.end_date"
                    :class="bare ? 'self-start xl:row-span-2' : ''"
                />
                <div
                    class="min-w-0"
                    :class="bare ? 'self-start xl:row-span-2' : ''"
                >
                    <SpecialEventLabel
                        v-if="entry.special_event"
                        class="mb-2"
                    />
                    <h3 class="text-base font-semibold wrap-anywhere">
                        <button
                            type="button"
                            class="text-left underline-offset-4 hover:underline"
                            @click="chosen = entry"
                        >
                            {{ entry.name }}
                        </button>
                    </h3>
                    <p
                        class="mt-1 line-clamp-2 max-w-[75ch] text-muted-foreground"
                    >
                        {{ entry.description || entry.level }}
                    </p>
                    <p class="mt-2 flex flex-wrap items-center gap-2">
                        <Badge
                            v-if="entry.mode"
                            variant="secondary"
                            class="rounded-md py-1 text-[13px]"
                            ><component
                                :is="modeIcon(entry.mode)"
                                aria-hidden="true"
                            />{{ entry.mode }}</Badge
                        >
                        <b>{{ entry.fee_label }}</b>
                        <span
                            v-if="entry.location"
                            class="text-muted-foreground"
                            >{{ entry.location }}</span
                        >
                    </p>
                </div>
                <p
                    class="text-[15px] sm:col-start-2"
                    :class="
                        bare
                            ? 'xl:col-start-3 xl:self-end'
                            : 'lg:col-start-auto'
                    "
                >
                    <span
                        class="block font-semibold"
                        :class="isNear(entry) ? 'text-late' : ''"
                        >{{ deadlineText(entry) }}</span
                    >
                    <span
                        v-if="
                            entry.deadline_label &&
                            !entry.registration_closed &&
                            !entry.late_registration
                        "
                        class="block text-sm text-muted-foreground"
                        >Register by {{ entry.deadline_label }}</span
                    >
                    <span
                        v-if="!isFull(entry)"
                        :class="
                            (entry.slots ?? 0) <= 10
                                ? 'font-semibold text-late'
                                : 'text-muted-foreground'
                        "
                        >{{ formatCount(entry.slots ?? 0) }}
                        {{ entry.slots === 1 ? 'slot' : 'slots' }} left</span
                    >
                </p>
                <div
                    class="sm:col-start-2"
                    :class="
                        bare
                            ? 'xl:col-start-3 xl:self-start'
                            : 'lg:col-start-auto'
                    "
                >
                    <p
                        v-if="isRegistered(entry)"
                        class="flex items-center gap-2 font-semibold text-success-foreground dark:text-ok"
                    >
                        <Check class="size-5" aria-hidden="true" />On My
                        Trainings
                    </p>
                    <p
                        v-else-if="entry.registration_closed"
                        class="font-semibold text-muted-foreground"
                    >
                        Closed
                    </p>
                    <template v-else-if="isFull(entry)">
                        <p class="mb-2 font-semibold text-muted-foreground">
                            Full
                        </p>
                        <Button
                            size="lg"
                            variant="outline"
                            class="w-full sm:max-w-44"
                            @click="chosen = entry"
                            >Join waitlist<span class="sr-only">
                                for {{ entry.name }}</span
                            ></Button
                        >
                    </template>
                    <Button
                        v-else
                        size="lg"
                        class="w-full max-sm:max-w-none sm:max-w-44"
                        @click="chosen = entry"
                        >Register<span class="sr-only">
                            for {{ entry.name }}</span
                        ></Button
                    >
                </div>
            </li>
        </ul>

        <Sheet
            :open="chosen !== null"
            @update:open="(v) => !v && (chosen = null)"
        >
            <SheetContent class="w-full gap-0 overflow-y-auto p-0 sm:max-w-lg">
                <template v-if="chosen">
                    <SheetHeader
                        class="relative shrink-0 overflow-hidden bg-seal p-7 text-white"
                    >
                        <SunRays
                            class="absolute -top-16 -right-20 w-72 text-white/10"
                        />
                        <DateTile
                            :start="chosen.start_date"
                            :end="chosen.end_date"
                        />
                        <SpecialEventLabel
                            v-if="chosen.special_event"
                            class="mt-4"
                        />
                        <SheetTitle
                            class="wide mt-4 text-xl font-semibold text-white"
                            >{{ chosen.name }}</SheetTitle
                        >
                        <SheetDescription
                            class="text-base whitespace-pre-line text-white/90"
                            >{{
                                chosen.description || 'Training details'
                            }}</SheetDescription
                        >
                    </SheetHeader>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-5 p-7">
                        <div
                            v-for="[label, value] in details(chosen)"
                            :key="label"
                            :class="
                                label === 'Target Participants'
                                    ? 'col-span-2'
                                    : ''
                            "
                        >
                            <dt class="text-sm text-muted-foreground">
                                {{ label }}
                            </dt>
                            <dd class="font-semibold wrap-anywhere">
                                {{ value || '—' }}
                            </dd>
                        </div>
                    </dl>
                    <SheetFooter class="border-t p-7">
                        <Button
                            v-if="
                                !isRegistered(chosen) &&
                                !chosen.registration_closed
                            "
                            size="lg"
                            as-child
                        >
                            <Link :href="registrationCreate(chosen.id)">{{
                                isFull(chosen)
                                    ? 'Join the waitlist'
                                    : 'Register for this training'
                            }}</Link>
                        </Button>
                        <Button
                            v-if="
                                $page.props.auth.participant &&
                                !isFull(chosen) &&
                                !chosen.registration_closed
                            "
                            size="lg"
                            variant="outline"
                            as-child
                        >
                            <Link :href="groupCreate(chosen.id)"
                                >Reserve slots for a group</Link
                            >
                        </Button>
                        <Button
                            v-if="chosen.special_event"
                            size="lg"
                            variant="outline"
                            as-child
                        >
                            <Link :href="show(chosen.id)"
                                >See the event page</Link
                            >
                        </Button>
                        <p
                            v-if="!$page.props.auth.participant"
                            class="text-center text-sm text-muted-foreground"
                        >
                            You will log in or create an account first.
                        </p>
                        <ShareTraining
                            :id="chosen.id"
                            :key="chosen.id"
                            :name="chosen.name"
                        />
                    </SheetFooter>
                </template>
            </SheetContent>
        </Sheet>
    </template>
</template>
