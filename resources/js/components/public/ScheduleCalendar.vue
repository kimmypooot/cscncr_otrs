<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ChevronLeft, ChevronRight, Star } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    isOn,
    isOpen,
    monthWeeks,
    shiftDay,
    shiftMonth,
    todayInManila,
} from '@/lib/schedule';
import type { RegisterEntry } from '@/types/otrs';

/** A month of dates with the trainings on them. Choosing a date or a month filters the list. */
const props = defineProps<{
    entries: RegisterEntry[];
    /** The training pointed at in the list. */
    pointed: RegisterEntry | null;
}>();
/** A day (Y-m-d), a month (Y-m) or nothing. */
const picked = defineModel<string>('picked', { required: true });

const WEEKDAYS = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];
const today = todayInManila();

/** Every month from the first training to the last. */
const months = computed(() => {
    const dated = props.entries.filter((e) => e.start_date);
    const first = dated.map((e) => e.start_date!.slice(0, 7)).sort()[0];
    const last = dated
        .map((e) => (e.end_date ?? e.start_date!).slice(0, 7))
        .sort()
        .at(-1);
    const out: string[] = [];

    for (let m = first; m && last && m <= last; m = shiftMonth(m, 1)) {
        out.push(m);
    }

    return out;
});
const busyMonths = computed(() =>
    months.value
        .map((value) => ({
            value,
            count: props.entries.filter((e) => isOn(e, value)).length,
        }))
        .filter((m) => m.count),
);

/** The entries come soonest first, with finished ones last. */
const month = ref(
    props.entries.find((e) => e.start_date)?.start_date?.slice(0, 7) ??
        today.slice(0, 7),
);
watch(picked, (value) => value && (month.value = value.slice(0, 7)));
watch(months, (all) => {
    if (all.length && !all.includes(month.value)) month.value = all[0];
});

const label = (iso: string, options: Intl.DateTimeFormatOptions) =>
    new Date(iso.length === 7 ? `${iso}-01` : iso).toLocaleDateString('en-PH', {
        ...options,
        timeZone: 'UTC',
    });

const weeks = computed(() =>
    monthWeeks(month.value).map((week) =>
        week.map((date) => {
            if (!date) return null;
            const on = props.entries.filter((e) => isOn(e, date));

            return {
                date,
                number: Number(date.slice(8)),
                on,
                open: on.some(isOpen),
                special: on.some((e) => e.special_event),
                // The band that joins the days of one training.
                before: on.some((e) => isOn(e, shiftDay(date, -1))),
                after: on.some((e) => isOn(e, shiftDay(date, 1))),
                pointed: !!props.pointed && isOn(props.pointed, date),
            };
        }),
    ),
);

const toggle = (value: string) =>
    (picked.value = picked.value === value ? '' : value);
</script>

<template>
    <div>
        <div class="flex items-center gap-2">
            <h3 class="mr-auto text-xl leading-tight" aria-live="polite">
                <b class="wide">{{ label(month, { month: 'long' }) }}</b
                >{{ ' ' }}
                <span class="text-muted-foreground">{{
                    month.slice(0, 4)
                }}</span>
            </h3>
            <Button
                variant="outline"
                size="icon"
                class="rounded-full"
                aria-label="Previous month"
                :disabled="month <= months[0]"
                @click="month = shiftMonth(month, -1)"
                ><ChevronLeft aria-hidden="true"
            /></Button>
            <Button
                variant="outline"
                size="icon"
                class="rounded-full"
                aria-label="Next month"
                :disabled="month >= months[months.length - 1]"
                @click="month = shiftMonth(month, 1)"
                ><ChevronRight aria-hidden="true"
            /></Button>
        </div>

        <table class="mt-4 w-full table-fixed text-center">
            <caption class="sr-only">
                Training dates in
                {{ label(month, { month: 'long', year: 'numeric' }) }}
            </caption>
            <thead>
                <tr>
                    <th
                        v-for="day in WEEKDAYS"
                        :key="day"
                        scope="col"
                        class="pb-2 text-[13px] font-medium text-muted-foreground"
                    >
                        <abbr :title="day" class="no-underline">{{
                            day.slice(0, 3)
                        }}</abbr>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(week, w) in weeks" :key="w">
                    <td v-for="(day, d) in week" :key="d" class="px-0 py-0.5">
                        <div
                            v-if="day"
                            class="grid h-11 place-items-center"
                            :class="[
                                day.before || day.after ? 'bg-accent' : '',
                                day.before && d > 0 ? '' : 'rounded-l-full',
                                day.after && d < 6 ? '' : 'rounded-r-full',
                            ]"
                        >
                            <button
                                v-if="day.on.length"
                                type="button"
                                class="relative grid aspect-square w-full max-w-11 place-items-center rounded-full font-semibold transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-card"
                                :class="[
                                    picked === day.date
                                        ? 'bg-sun text-deep'
                                        : day.open
                                          ? 'bg-primary text-primary-foreground hover:bg-sun hover:text-deep'
                                          : 'border-2 border-primary bg-card text-primary hover:bg-accent',
                                    day.pointed
                                        ? 'ring-3 ring-sun ring-offset-1 ring-offset-card'
                                        : '',
                                ]"
                                :aria-pressed="picked === day.date"
                                :aria-current="
                                    day.date === today ? 'date' : undefined
                                "
                                :aria-label="`${label(day.date, { month: 'long', day: 'numeric', year: 'numeric' })}: ${day.on.map((e) => (e.special_event ? `${e.name} (special event)` : e.name)).join(', ')}`"
                                @click="toggle(day.date)"
                            >
                                {{ day.number }}
                                <Star
                                    v-if="day.special"
                                    class="absolute -top-0.5 -right-0.5 size-4 fill-sun text-deep"
                                    aria-hidden="true"
                                />
                                <span
                                    v-if="day.on.length > 1"
                                    class="absolute bottom-1.5 flex gap-0.5"
                                    aria-hidden="true"
                                    ><i
                                        v-for="dot in Math.min(
                                            day.on.length,
                                            3,
                                        )"
                                        :key="dot"
                                        class="size-1 rounded-full bg-current"
                                /></span>
                            </button>
                            <span
                                v-else
                                class="grid size-9 place-items-center rounded-full text-muted-foreground"
                                :class="
                                    day.date === today
                                        ? 'font-semibold text-foreground ring-2 ring-input'
                                        : ''
                                "
                                :aria-current="
                                    day.date === today ? 'date' : undefined
                                "
                                >{{ day.number }}</span
                            >
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>

        <ul
            class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground"
        >
            <li class="flex items-center gap-2">
                <i class="size-3 rounded-full bg-primary" />Open
            </li>
            <li class="flex items-center gap-2">
                <i class="size-3 rounded-full border-2 border-primary" />Closed
                or full
            </li>
            <li
                v-if="entries.some((e) => e.special_event)"
                class="flex items-center gap-1.5"
            >
                <Star
                    class="size-4 fill-sun text-deep"
                    aria-hidden="true"
                />Special event
            </li>
        </ul>

        <div
            v-if="busyMonths.length > 1"
            class="mt-5 border-t pt-5"
            role="group"
            aria-label="Filter by month"
        >
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="m in busyMonths"
                    :key="m.value"
                    size="sm"
                    class="rounded-full"
                    :variant="picked === m.value ? 'default' : 'outline'"
                    :aria-pressed="picked === m.value"
                    :aria-label="`${label(m.value, { month: 'long', year: 'numeric' })}, ${m.count} ${m.count === 1 ? 'training' : 'trainings'}`"
                    @click="toggle(m.value)"
                    >{{ label(m.value, { month: 'short', year: 'numeric' }) }}
                    <span class="opacity-80">{{ m.count }}</span></Button
                >
            </div>
        </div>
    </div>
</template>
