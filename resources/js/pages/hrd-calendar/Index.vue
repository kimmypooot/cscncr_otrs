<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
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

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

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

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="HRD Calendar of Activities" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    HRD Calendar of Activities {{ monthLabel }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    Trainings appear automatically.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    aria-label="Previous month"
                    @click="go(-1)"
                >
                    <ChevronLeft class="size-4" />
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    @click="router.get(index().url)"
                    >Today</Button
                >
                <Button
                    variant="outline"
                    size="sm"
                    aria-label="Next month"
                    @click="go(1)"
                >
                    <ChevronRight class="size-4" />
                </Button>
                <Button
                    size="sm"
                    @click="
                        add(today.startsWith(month) ? today : month + '-01')
                    "
                >
                    <Plus class="size-4" />
                    Add Activity/Event
                </Button>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <div class="grid min-w-[56rem] grid-cols-7">
                <div
                    v-for="weekday in WEEKDAYS"
                    :key="weekday"
                    class="border-b bg-muted px-2 py-1.5 text-xs font-medium text-muted-foreground"
                >
                    {{ weekday }}
                </div>
                <div
                    v-for="day in days"
                    :key="day.date"
                    class="flex min-h-28 min-w-0 flex-col gap-1 border-r border-b p-1.5"
                    :class="{
                        'bg-muted/40 text-muted-foreground': !day.inMonth,
                    }"
                >
                    <button
                        type="button"
                        class="size-6 rounded-full text-xs hover:bg-accent"
                        :class="{
                            'bg-primary text-primary-foreground':
                                day.date === today,
                        }"
                        :aria-label="'Add an activity/event on ' + day.date"
                        @click="add(day.date)"
                    >
                        {{ day.number }}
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
                        class="line-clamp-2 rounded-sm border-l-4 bg-muted px-1.5 py-0.5 text-xs text-foreground hover:underline"
                        :style="{ borderLeftColor: types.Training }"
                    >
                        {{ training.title }}
                    </Link>
                    <button
                        v-for="event in day.events"
                        :key="'e' + event.id"
                        type="button"
                        :title="event.title"
                        class="line-clamp-2 rounded-sm border-l-4 bg-muted px-1.5 py-0.5 text-left text-xs text-foreground hover:underline"
                        :style="{ borderLeftColor: event.color ?? undefined }"
                        @click="edit(event)"
                    >
                        {{ event.title }}
                    </button>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-4 text-xs text-muted-foreground">
            <span
                v-for="(color, type) in types"
                :key="type"
                class="flex items-center gap-1.5"
            >
                <span
                    class="size-3 rounded-sm"
                    :style="{ backgroundColor: color }"
                ></span>
                {{ type }}
            </span>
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
