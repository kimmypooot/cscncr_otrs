<script setup lang="ts">
import { CalendarDays } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { ChevronLeft, ChevronRight, Plus } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { dashboard } from '@/routes';
import { destroy, index, store, update } from '@/routes/hrd-calendar';
import { index as participantsIndex } from '@/routes/participants';

interface CalendarEvent {
    id: number;
    title: string;
    start: string;
    end: string;
    color: string | null;
}

const props = defineProps<{
    month: string;
    from: string;
    to: string;
    today: string;
    trainings: {
        id: number;
        title: string;
        start: string;
        end: string;
        status: string | null;
    }[];
    events: CalendarEvent[];
    types: Record<string, string>;
}>();

const WEEKDAYS = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];

/** The stored colours, shared with the old OTRS, are too light for white text. */
const SHADES: Record<string, string> = {
    '#4CAF50': '#2e7d32',
    '#2196F3': '#1565c0',
    '#FF9800': '#b35900',
};
const shade = (color: string | null) =>
    SHADES[(color ?? '').toUpperCase()] ?? '#4a5068';

const monthLabel = computed(() =>
    new Date(props.month + '-01T00:00:00Z').toLocaleDateString('en-US', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }),
);

// Dates stay as Y-m-d strings and compare as strings, and stepping is done in
// UTC, so the viewer's own time zone can never shift an entry by a day.
const days = computed(() => {
    const out = [];

    for (
        const d = new Date(props.from + 'T00:00:00Z');
        d.toISOString().slice(0, 10) <= props.to;
        d.setUTCDate(d.getUTCDate() + 1)
    ) {
        const date = d.toISOString().slice(0, 10);

        out.push({
            date,
            number: d.getUTCDate(),
            inMonth: date.startsWith(props.month),
            trainings: props.trainings.filter(
                (t) => t.start <= date && t.end >= date,
            ),
            events: props.events.filter(
                (e) =>
                    e.start.slice(0, 10) <= date && e.end.slice(0, 10) >= date,
            ),
        });
    }

    return out;
});

function go(offset: number) {
    const d = new Date(props.month + '-01T00:00:00Z');
    d.setUTCMonth(d.getUTCMonth() + offset);
    router.get(
        index().url,
        { month: d.toISOString().slice(0, 7) },
        { preserveScroll: true },
    );
}

// ---------------------------------------------------------------- add / edit

const open = ref(false);
const editing = ref<CalendarEvent | null>(null);
const form = useForm({
    title: '',
    start: '',
    end: '',
    color: '',
    recurrence: '',
});

function add(date: string) {
    editing.value = null;
    Object.assign(form, {
        title: '',
        start: date + 'T08:00',
        end: date + 'T17:00',
        color: '',
        recurrence: '',
    });
    form.clearErrors();
    open.value = true;
}

function edit(event: CalendarEvent) {
    editing.value = event;
    Object.assign(form, {
        title: event.title,
        start: event.start,
        end: event.end,
        color: event.color ?? '',
        recurrence: '',
    });
    form.clearErrors();
    open.value = true;
}

const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

function submit() {
    if (editing.value) {
        form.put(update(editing.value.id).url, options);
    } else {
        form.post(store().url, options);
    }
}

function remove(future: boolean) {
    const event = editing.value;

    if (
        event &&
        window.confirm(
            future
                ? `Delete "${event.title}" and every later copy of it?`
                : `Delete "${event.title}"?`,
        )
    ) {
        router.delete(
            destroy(event.id, { query: { future: future ? 1 : 0 } }).url,
            options,
        );
    }
}

const busy = computed(() =>
    days.value.some(
        (day) => day.inMonth && (day.trainings.length || day.events.length),
    ),
);

/** Noon, so no time zone can move it to another day. */
const dayLabel = (iso: string) =>
    new Date(`${iso}T12:00:00`).toLocaleDateString('en-PH', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    });

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Calendar of Activities" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Calendar of Activities"
            text="Trainings appear by themselves. Click a day to add an activity. Only HRD sees this."
        >
            <Button
                @click="add(today.startsWith(month) ? today : month + '-01')"
                ><Plus aria-hidden="true" />Add activity</Button
            >
        </PageHeader>

        <!-- A month grid from 768px; below that, only the days with something on them, as a list. -->
        <div class="overflow-hidden rounded-2xl border bg-card">
            <div class="flex flex-wrap items-center gap-3 border-b p-4">
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Previous month"
                    @click="go(-1)"
                    ><ChevronLeft aria-hidden="true"
                /></Button>
                <h2
                    class="min-w-40 text-center text-lg font-semibold"
                    aria-live="polite"
                >
                    {{ monthLabel }}
                </h2>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Next month"
                    @click="go(1)"
                    ><ChevronRight aria-hidden="true"
                /></Button>
                <Button variant="outline" @click="router.get(index().url)"
                    >Today</Button
                >
                <ul class="flex flex-wrap gap-4 text-sm sm:ml-auto">
                    <li
                        v-for="(color, type) in types"
                        :key="type"
                        class="flex items-center gap-1.5"
                    >
                        <span
                            class="size-3 rounded-sm"
                            :style="{ backgroundColor: shade(color) }"
                        ></span
                        >{{ type }}
                    </li>
                </ul>
            </div>
            <EmptyState
                v-if="!busy"
                :icon="CalendarDays"
                class="md:hidden"
                title="Nothing is scheduled this month"
            />
            <div class="md:grid md:grid-cols-7">
                <div
                    v-for="weekday in WEEKDAYS"
                    :key="weekday"
                    class="hidden truncate border-b bg-muted px-3 py-2 text-sm font-semibold md:block"
                >
                    {{ weekday }}
                </div>
                <div
                    v-for="day in days"
                    :key="day.date"
                    class="flex min-w-0 flex-col gap-1.5 border-b p-3 md:min-h-28 md:border-r md:p-1.5"
                    :class="[
                        day.inMonth
                            ? ''
                            : 'bg-muted/40 text-muted-foreground max-md:hidden',
                        day.trainings.length || day.events.length
                            ? ''
                            : 'max-md:hidden',
                    ]"
                >
                    <button
                        type="button"
                        class="self-start rounded-full font-medium hover:bg-accent max-md:px-2 md:size-7 md:text-sm"
                        :class="{
                            'bg-primary text-primary-foreground':
                                day.date === today,
                        }"
                        :aria-label="'Add an activity/event on ' + day.date"
                        @click="add(day.date)"
                    >
                        <span class="max-md:hidden">{{ day.number }}</span>
                        <span class="md:hidden">{{ dayLabel(day.date) }}</span>
                    </button>
                    <Link
                        v-for="training in day.trainings"
                        :key="'t' + training.id"
                        :href="participantsIndex(training.id)"
                        :title="
                            training.title +
                            (training.status
                                ? ' (' + training.status + ')'
                                : '')
                        "
                        class="shrink-0 rounded px-2 py-1.5 leading-tight text-white hover:underline md:text-xs"
                        :style="{ backgroundColor: shade(types.Training) }"
                    >
                        <span class="line-clamp-2">{{ training.title }}</span>
                    </Link>
                    <button
                        v-for="event in day.events"
                        :key="'e' + event.id"
                        type="button"
                        :title="event.title"
                        class="shrink-0 rounded px-2 py-1.5 text-left leading-tight text-white hover:underline md:text-xs"
                        :style="{ backgroundColor: shade(event.color) }"
                        @click="edit(event)"
                    >
                        <span class="line-clamp-2">{{ event.title }}</span>
                    </button>
                </div>
            </div>
        </div>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit Activity/Event' : 'Add Activity/Event'
                    }}</DialogTitle>
                    <DialogDescription>
                        {{
                            editing
                                ? 'Changes apply to this activity/event only.'
                                : 'Visible to HRD only.'
                        }}
                    </DialogDescription>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="title">Name of Activity/Title</Label>
                        <Input
                            id="title"
                            v-model="form.title"
                            maxlength="255"
                            required
                        />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="start">Start Date</Label>
                            <Input
                                id="start"
                                v-model="form.start"
                                type="datetime-local"
                                required
                            />
                            <InputError :message="form.errors.start" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="end">End Date</Label>
                            <Input
                                id="end"
                                v-model="form.end"
                                type="datetime-local"
                                required
                            />
                            <InputError :message="form.errors.end" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="color">Type of Activity</Label>
                        <NativeSelect id="color" v-model="form.color" required>
                            <option value="" disabled>
                                -- Select Type of Activity --
                            </option>
                            <option
                                v-for="(color, type) in types"
                                :key="type"
                                :value="color"
                            >
                                {{ type }}
                            </option>
                        </NativeSelect>
                        <InputError :message="form.errors.color" />
                    </div>
                    <div v-if="!editing" class="grid gap-2">
                        <Label for="recurrence">Recurrence Type</Label>
                        <NativeSelect id="recurrence" v-model="form.recurrence">
                            <option value="">None</option>
                            <option value="monthly">
                                Monthly, for 4 years
                            </option>
                            <option value="quarterly">
                                Quarterly, for 5 years
                            </option>
                            <option value="annually">
                                Annually, for 10 years
                            </option>
                        </NativeSelect>
                    </div>
                    <DialogFooter>
                        <template v-if="editing">
                            <Button
                                type="button"
                                variant="outline"
                                @click="remove(true)"
                            >
                                Delete this and later
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                @click="remove(false)"
                            >
                                Delete
                            </Button>
                        </template>
                        <Button type="submit" :disabled="form.processing">
                            {{ editing ? 'Update' : 'Save' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
