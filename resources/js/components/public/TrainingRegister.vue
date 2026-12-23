<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { create as registrationCreate } from '@/routes/registration';
import type { RegisterEntry } from '@/types/otrs';

const props = withDefaults(
    defineProps<{
        entries: RegisterEntry[];
        /** Show at most this many. Omit for all of them. */
        limit?: number | null;
    }>(),
    { limit: null },
);

const visible = computed(() =>
    props.limit === null ? props.entries : props.entries.slice(0, props.limit),
);

/**
 * The deadline is the only thing on this page that gets the urgent red, and
 * only inside the last fortnight. Everything further out is stated plainly —
 * if every date shouted, none of them would.
 */
const deadlineIsNear = (entry: RegisterEntry) =>
    entry.days_until_deadline !== null && entry.days_until_deadline <= 14;

const deadlineText = (entry: RegisterEntry) => {
    if (entry.registration_closed) {
        return 'Registration closed';
    }

    if (entry.days_until_deadline === null) {
        return entry.deadline_label ?? 'No closing date';
    }

    if (entry.days_until_deadline === 0) {
        return 'Closes today';
    }

    if (entry.days_until_deadline === 1) {
        return 'Closes tomorrow';
    }

    if (entry.days_until_deadline <= 14) {
        return `Closes in ${entry.days_until_deadline} days`;
    }

    return `Closes ${entry.deadline_label}`;
};
</script>

<template>
    <!--
        Empty is a real, ordinary state here: the division runs programmes in
        cycles, and between them nothing is open. So this says what is true and
        what to do about it, rather than apologising or showing a shrug icon.
    -->
    <div
        v-if="entries.length === 0"
        class="border border-rule bg-white px-6 py-10 text-center"
    >
        <p class="font-serif text-[1.125rem] text-ink">
            No programmes are open for registration right now
        </p>
        <p class="mx-auto mt-2.5 max-w-[52ch] text-[0.9375rem] leading-relaxed text-ink/65">
            The division publishes each batch as it opens. If you are waiting on a
            specific course, the Human Resource Division can tell you when the next
            run is scheduled.
        </p>
    </div>

    <ul v-else class="divide-y divide-rule border-y border-rule">
        <li v-for="entry in visible" :key="entry.id" class="py-5 first:pt-4 last:pb-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-baseline sm:justify-between">
                <div class="min-w-0">
                    <h3 class="font-serif text-[1.0625rem] leading-snug font-600 text-ink">
                        {{ entry.name }}
                    </h3>

                    <!--
                        Programme facts read as a line of record, each labelled by
                        position rather than by a caps header above it.
                    -->
                    <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-[0.875rem] text-ink/65">
                        <div class="flex gap-1.5">
                            <dt class="sr-only">Dates</dt>
                            <dd class="tabular-nums">{{ entry.date_range }}</dd>
                        </div>
                        <div v-if="entry.mode" class="flex gap-1.5">
                            <dt class="sr-only">Mode</dt>
                            <dd>{{ entry.mode }}</dd>
                        </div>
                        <div v-if="entry.level" class="flex gap-1.5">
                            <dt class="sr-only">Track</dt>
                            <dd>{{ entry.level }}</dd>
                        </div>
                        <div class="flex gap-1.5">
                            <dt class="sr-only">Fee</dt>
                            <dd class="tabular-nums">{{ entry.fee_label }}</dd>
                        </div>
                        <div v-if="entry.slots" class="flex gap-1.5">
                            <dt class="sr-only">Slots</dt>
                            <dd class="tabular-nums">{{ entry.slots }} slots</dd>
                        </div>
                    </dl>

                    <p
                        v-if="entry.target"
                        class="mt-2 max-w-[70ch] text-[0.875rem] leading-relaxed text-ink/55"
                    >
                        For {{ entry.target }}
                    </p>
                </div>

                <div class="shrink-0 sm:text-right">
                    <p
                        class="text-[0.875rem] tabular-nums"
                        :class="
                            entry.registration_closed
                                ? 'text-ink/45'
                                : deadlineIsNear(entry)
                                  ? 'font-600 text-urgent'
                                  : 'text-ink/70'
                        "
                    >
                        {{ deadlineText(entry) }}
                    </p>
                    <p v-if="entry.cycle" class="mt-1 text-[0.8125rem] text-ink/50">
                        {{ entry.cycle }}
                    </p>

                    <!-- The action that makes the register useful rather than
                         merely informative. Absent once the closing date has
                         passed, so it never promises something the server will
                         refuse. -->
                    <p v-if="!entry.registration_closed" class="mt-2.5">
                        <Link
                            :href="registrationCreate(entry.id)"
                            class="inline-block border border-seal px-3 py-1.5 text-[0.875rem] text-seal transition-colors hover:bg-seal hover:text-white focus-visible:ring-2 focus-visible:ring-seal/30 focus-visible:outline-none"
                        >
                            Register
                        </Link>
                    </p>
                </div>
            </div>
        </li>
    </ul>
</template>
