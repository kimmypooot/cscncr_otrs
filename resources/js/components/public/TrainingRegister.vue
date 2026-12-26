<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Check } from '@lucide/vue';
import DateMark from '@/components/DateMark.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { create as registrationCreate } from '@/routes/registration';
import type { RegisterEntry } from '@/types/otrs';

/**
 * The trainings, soonest first, with the same "Training Details" window before
 * the form that the legacy table has.
 */
const props = defineProps<{
    entries: RegisterEntry[];
    /** The ones this account is already registered for. */
    registeredIds?: number[];
}>();

const isRegistered = (entry: RegisterEntry) =>
    props.registeredIds?.includes(entry.id) ?? false;

const chosen = ref<RegisterEntry | null>(null);

const isFull = (entry: RegisterEntry) => (entry.slots ?? 0) <= 0;

/** Red only inside the last fortnight: if every date shouted, none would. */
const isNear = (entry: RegisterEntry) =>
    entry.days_until_deadline !== null && entry.days_until_deadline <= 14;

function deadlineText(entry: RegisterEntry): string {
    const days = entry.days_until_deadline;

    if (entry.registration_closed) return 'Registration closed';
    if (entry.late_registration) return 'Late registration accepted';
    if (days === null) return '';
    if (days === 0) return 'Registration closes today';
    if (days === 1) return 'Registration closes tomorrow';

    return days <= 14
        ? `Registration closes in ${days} days`
        : `Register until ${entry.deadline_label}`;
}

const details = (entry: RegisterEntry): [string, string | number | null][] => [
    ['Date', entry.date_range],
    ['Venue', entry.location],
    ['Mode', entry.mode],
    ['Fee', entry.fee_label],
    ['Registration Deadline', entry.deadline_label],
    ['Target Participants', entry.target],
    ['Curriculum', entry.level],
    ['Available Slots', entry.slots],
    ['Description', entry.description],
];
</script>

<template>
    <div
        v-if="entries.length === 0"
        class="rounded-2xl border bg-card px-6 py-12 text-center"
    >
        <p class="text-lg font-semibold">
            No trainings are open for registration right now
        </p>
        <p class="mx-auto mt-2 max-w-[52ch] text-muted-foreground">
            Please check back soon, or see the Training Calendar for the
            upcoming schedule.
        </p>
    </div>

    <template v-else>
        <ul class="divide-y rounded-2xl border bg-card">
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="grid grid-cols-1 items-center gap-x-8 gap-y-4 p-6 sm:grid-cols-[150px_1fr] lg:grid-cols-[150px_1fr_220px_170px]"
            >
                <DateMark
                    :start="entry.start_date"
                    :end="entry.end_date"
                    class="text-primary"
                />
                <div class="min-w-0">
                    <h3 class="text-base font-semibold wrap-anywhere">
                        {{ entry.name }}
                    </h3>
                    <p class="mt-1 text-muted-foreground">
                        {{
                            [entry.location, entry.level]
                                .filter(Boolean)
                                .join(', ')
                        }}
                    </p>
                    <p class="mt-2 flex flex-wrap items-center gap-2">
                        <Badge v-if="entry.mode" variant="secondary">{{
                            entry.mode
                        }}</Badge>
                        <b>{{ entry.fee_label }}</b>
                    </p>
                </div>
                <p class="text-[15px] sm:col-start-2 lg:col-start-auto">
                    <span
                        class="block"
                        :class="isNear(entry) ? 'font-semibold text-late' : ''"
                        >{{ deadlineText(entry) }}</span
                    >
                    <span v-if="!isFull(entry)" class="text-muted-foreground"
                        >{{ entry.slots }}
                        {{ entry.slots === 1 ? 'slot' : 'slots' }} left</span
                    >
                </p>
                <div class="sm:col-start-2 lg:col-start-auto">
                    <p
                        v-if="isRegistered(entry)"
                        class="flex items-center gap-2 font-semibold text-success-foreground dark:text-ok"
                    >
                        <Check class="size-5" aria-hidden="true" />You're
                        registered
                    </p>
                    <p
                        v-else-if="isFull(entry) || entry.registration_closed"
                        class="font-semibold text-muted-foreground"
                    >
                        {{ isFull(entry) ? 'Full' : 'Closed' }}
                    </p>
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

        <Dialog
            :open="chosen !== null"
            @update:open="(v) => !v && (chosen = null)"
        >
            <DialogContent
                class="flex max-h-[88vh] flex-col gap-0 p-0 sm:max-w-3xl"
            >
                <DialogTitle class="border-b px-6 py-4 text-lg font-semibold"
                    >Training Details</DialogTitle
                >
                <div v-if="chosen" class="overflow-y-auto px-6 py-5">
                    <DialogDescription
                        class="text-lg font-semibold text-primary"
                        >{{ chosen.name }}</DialogDescription
                    >
                    <dl class="mt-3">
                        <div
                            v-for="[label, value] in details(chosen)"
                            :key="label"
                            class="grid gap-x-4 border-t py-2.5 sm:grid-cols-[11rem_1fr]"
                        >
                            <dt class="text-muted-foreground">{{ label }}</dt>
                            <dd class="whitespace-pre-line">
                                {{ value || '—' }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div
                    class="flex flex-wrap justify-end gap-2 border-t px-6 py-4"
                >
                    <Button variant="outline" size="lg" @click="chosen = null"
                        >Close</Button
                    >
                    <Button v-if="chosen" size="lg" as-child>
                        <Link :href="registrationCreate(chosen.id)"
                            >Proceed to Registration<ArrowRight
                                aria-hidden="true"
                        /></Link>
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    </template>
</template>
