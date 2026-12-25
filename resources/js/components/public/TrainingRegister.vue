<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CircleCheck, CircleX, Info } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { create as registrationCreate } from '@/routes/registration';
import type { RegisterEntry } from '@/types/otrs';

/**
 * The legacy training table, with the same columns and the same "Training
 * Details" window before the form. On a phone each training is a card, where
 * the legacy table had to be swiped sideways.
 */
defineProps<{ entries: RegisterEntry[] }>();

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

const buttonClass =
    'inline-flex w-full items-center justify-center gap-1.5 rounded-md px-3 py-2 text-[0.875rem] font-medium';
</script>

<template>
    <div
        v-if="entries.length === 0"
        class="rounded-lg border border-rule bg-white px-6 py-12 text-center shadow-sm"
    >
        <p class="text-[1.125rem] font-semibold text-seal">
            No trainings are open for registration right now
        </p>
        <p
            class="mx-auto mt-2 max-w-[52ch] text-[0.9375rem] leading-relaxed text-ink/70"
        >
            Please check back soon, or see the Training Calendar for the
            upcoming schedule.
        </p>
    </div>

    <template v-else>
        <div
            class="hidden overflow-x-auto rounded-lg border border-rule bg-white shadow-sm lg:block"
        >
            <table class="w-full border-collapse text-[0.9375rem]">
                <thead class="bg-seal text-white">
                    <tr>
                        <th
                            v-for="heading in [
                                '#',
                                'Name of Training',
                                'Date',
                                'Venue',
                                'Mode',
                                'Reg Fee',
                                'Curriculum Area',
                                'Slots',
                                'Action',
                            ]"
                            :key="heading"
                            scope="col"
                            class="px-3 py-3 text-center text-[0.875rem] font-semibold"
                        >
                            {{ heading }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(entry, i) in entries"
                        :key="entry.id"
                        class="border-t border-rule transition-colors"
                        :class="
                            isFull(entry)
                                ? 'bg-red-50'
                                : 'even:bg-wash hover:bg-blue-50'
                        "
                    >
                        <td class="px-3 py-3 text-center tabular-nums">
                            {{ i + 1 }}
                        </td>
                        <td class="px-3 py-3 font-medium">{{ entry.name }}</td>
                        <td class="px-3 py-3">
                            {{ entry.date_range }}
                            <span
                                class="block text-[0.8125rem]"
                                :class="
                                    isNear(entry)
                                        ? 'font-semibold text-urgent'
                                        : 'text-ink/65'
                                "
                            >
                                {{ deadlineText(entry) }}
                            </span>
                        </td>
                        <td class="px-3 py-3">{{ entry.location }}</td>
                        <td class="px-3 py-3 text-center">{{ entry.mode }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">
                            {{ entry.fee_label }}
                        </td>
                        <td class="px-3 py-3">{{ entry.level }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">
                            {{ entry.slots }}
                        </td>
                        <td class="w-36 px-3 py-3">
                            <span
                                v-if="
                                    isFull(entry) || entry.registration_closed
                                "
                                :class="buttonClass"
                                class="bg-slate-200 text-slate-700"
                            >
                                <CircleX class="size-4" aria-hidden="true" />
                                {{ isFull(entry) ? 'Full' : 'Closed' }}
                            </span>
                            <button
                                v-else
                                type="button"
                                :class="buttonClass"
                                class="public-button"
                                @click="chosen = entry"
                            >
                                <CircleCheck
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                Register
                                <span class="sr-only"
                                    >for {{ entry.name }}</span
                                >
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul class="flex flex-col gap-4 lg:hidden">
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="rounded-lg border border-t-4 border-rule border-t-seal bg-white p-5 shadow-sm"
            >
                <h3
                    class="text-[1.0625rem] leading-snug font-semibold text-seal"
                >
                    {{ entry.name }}
                </h3>
                <dl
                    class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-[0.9375rem]"
                >
                    <template
                        v-for="[label, value] in details(entry).slice(0, 4)"
                        :key="label"
                    >
                        <dt class="text-ink/65">{{ label }}</dt>
                        <dd>{{ value }}</dd>
                    </template>
                    <dt class="text-ink/65">Slots</dt>
                    <dd>{{ entry.slots }}</dd>
                </dl>
                <p
                    class="mt-3 text-[0.875rem]"
                    :class="
                        isNear(entry)
                            ? 'font-semibold text-urgent'
                            : 'text-ink/65'
                    "
                >
                    {{ deadlineText(entry) }}
                </p>
                <span
                    v-if="isFull(entry) || entry.registration_closed"
                    :class="buttonClass"
                    class="mt-3 bg-slate-200 text-slate-700"
                >
                    {{ isFull(entry) ? 'Full' : 'Closed' }}
                </span>
                <button
                    v-else
                    type="button"
                    :class="buttonClass"
                    class="public-button mt-3"
                    @click="chosen = entry"
                >
                    <CircleCheck class="size-4" aria-hidden="true" /> Register
                    <span class="sr-only">for {{ entry.name }}</span>
                </button>
            </li>
        </ul>

        <Dialog
            :open="chosen !== null"
            @update:open="(v) => !v && (chosen = null)"
        >
            <DialogContent
                class="public-site flex max-h-[88vh] flex-col gap-0 border-rule bg-white p-0 text-ink sm:max-w-3xl"
            >
                <DialogTitle
                    class="flex items-center gap-2 border-b border-rule bg-wash px-6 py-4 text-[1.0625rem] font-semibold"
                >
                    <Info class="size-5 text-seal" aria-hidden="true" />
                    Training Details
                </DialogTitle>
                <div v-if="chosen" class="overflow-y-auto px-6 py-5">
                    <DialogDescription
                        class="text-[1.125rem] font-semibold text-seal"
                        >{{ chosen.name }}</DialogDescription
                    >
                    <dl class="mt-3 text-[0.9375rem]">
                        <div
                            v-for="[label, value] in details(chosen)"
                            :key="label"
                            class="grid gap-x-4 border-t border-rule py-2.5 sm:grid-cols-[11rem_1fr]"
                        >
                            <dt class="text-ink/65">{{ label }}</dt>
                            <dd class="whitespace-pre-line">
                                {{ value || '—' }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div
                    class="flex flex-wrap justify-end gap-2 border-t border-rule px-6 py-4"
                >
                    <button
                        type="button"
                        class="rounded-md border border-rule px-4 py-2 text-[0.9375rem] hover:bg-wash"
                        @click="chosen = null"
                    >
                        Close
                    </button>
                    <Link
                        v-if="chosen"
                        :href="registrationCreate(chosen.id)"
                        class="public-button inline-flex items-center gap-1.5 rounded-md px-4 py-2 text-[0.9375rem] font-medium"
                    >
                        Proceed to Registration
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </DialogContent>
        </Dialog>
    </template>
</template>
