<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Laptop, MapPin, Search, Shuffle, X } from '@lucide/vue';
import ScheduleCalendar from '@/components/public/ScheduleCalendar.vue';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import { Button } from '@/components/ui/button';
import { isOn } from '@/lib/schedule';
import type { RegisterEntry } from '@/types/otrs';

/** The published trainings: a calendar beside the list, with filters worked out from the rows themselves. */
const props = defineProps<{ entries: RegisterEntry[] }>();
const search = defineModel<string>('search', { default: '' });
const chosen = defineModel<RegisterEntry | null>('chosen', { default: null });

const level = ref('');
const mode = ref('');
const picked = ref('');
const pointed = ref<RegisterEntry | null>(null);

const distinct = (values: (string | null)[]) =>
    [...new Set(values.filter((v): v is string => !!v))].sort();

const levels = computed(() => distinct(props.entries.map((e) => e.level)));
const modes = computed(() => distinct(props.entries.map((e) => e.mode)));
const modeIcon = (value: string) =>
    ({ Online: Laptop, 'Face to Face': MapPin })[value] ?? Shuffle;

/** What the calendar shows: everything but the date filter, so its days agree with the list. */
const matching = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.entries.filter(
        (e) =>
            (!level.value || e.level === level.value) &&
            (!mode.value || e.mode === mode.value) &&
            (!term ||
                [e.name, e.target, e.description].some((field) =>
                    field?.toLowerCase().includes(term),
                )),
    );
});
const found = computed(() =>
    picked.value
        ? matching.value.filter((e) => isOn(e, picked.value))
        : matching.value,
);
const filtering = computed(
    () => !!(search.value || level.value || mode.value || picked.value),
);

const heading = computed(() =>
    picked.value
        ? new Date(
              picked.value.length === 7 ? `${picked.value}-01` : picked.value,
          ).toLocaleDateString('en-PH', {
              month: 'long',
              day: picked.value.length === 7 ? undefined : 'numeric',
              year: 'numeric',
              timeZone: 'UTC',
          })
        : 'All dates',
);

function clear() {
    search.value = level.value = mode.value = picked.value = '';
}

const selectClass =
    'h-10 min-w-0 rounded-md border border-input bg-card px-3 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <section
        v-if="entries.length"
        class="overflow-clip rounded-2xl border bg-card shadow-[0_30px_60px_-30px_#01034f80]"
    >
        <div
            class="flex flex-wrap items-center gap-3 border-b px-5 py-5 sm:px-6"
        >
            <h2 class="wide mr-auto text-2xl font-semibold">
                Training schedule
            </h2>
            <div
                v-if="modes.length > 1"
                class="flex flex-wrap gap-2"
                role="group"
                aria-label="Filter by mode"
            >
                <Button
                    v-for="value in ['', ...modes]"
                    :key="value"
                    size="sm"
                    class="rounded-full"
                    :variant="mode === value ? 'default' : 'outline'"
                    :aria-pressed="mode === value"
                    @click="mode = value"
                    ><component
                        :is="modeIcon(value)"
                        v-if="value"
                        aria-hidden="true"
                    />{{ value || 'All' }}</Button
                >
            </div>
        </div>

        <div class="grid lg:grid-cols-[372px_1fr]">
            <div
                class="border-b bg-muted/50 p-5 sm:p-6 lg:border-r lg:border-b-0"
            >
                <ScheduleCalendar
                    v-model:picked="picked"
                    class="mx-auto max-w-md lg:sticky lg:top-6"
                    :entries="matching"
                    :pointed="pointed"
                />
            </div>

            <div class="min-w-0">
                <div
                    class="flex flex-wrap items-center gap-3 border-b px-5 py-4 sm:px-6"
                >
                    <span class="relative block min-w-52 flex-1">
                        <Search
                            class="absolute top-3 left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            aria-label="Search trainings"
                            placeholder="Name, eligibility or description"
                            :class="selectClass"
                            class="w-full pl-9 placeholder:text-muted-foreground"
                        />
                    </span>
                    <select
                        v-if="levels.length > 1"
                        v-model="level"
                        aria-label="Curriculum area"
                        :class="selectClass"
                        class="max-sm:w-full"
                    >
                        <option value="">All curriculum areas</option>
                        <option v-for="v in levels" :key="v">{{ v }}</option>
                    </select>
                </div>
                <div class="flex min-h-15 items-center gap-3 px-5 pt-3 sm:px-6">
                    <p role="status">
                        <b class="text-lg">{{ heading }}</b>{{ ' ' }}
                        <span class="text-muted-foreground">{{
                            filtering
                                ? `${found.length} of ${entries.length} trainings`
                                : `${entries.length} ${entries.length === 1 ? 'training' : 'trainings'}`
                        }}</span>
                    </p>
                    <Button
                        v-if="filtering"
                        variant="ghost"
                        size="sm"
                        class="ml-auto"
                        @click="clear"
                        ><X aria-hidden="true" />Clear filters</Button
                    >
                </div>

                <!-- No match under filters is a different situation from nothing published. -->
                <EmptyState
                    v-if="!found.length"
                    kind="search"
                    title="No training matches your search"
                    text="Try another date, mode or curriculum area."
                    ><Button variant="outline" @click="clear"
                        >Clear filters</Button
                    ></EmptyState
                >
                <TrainingRegister
                    v-else
                    v-model:chosen="chosen"
                    :entries="found"
                    bare
                    @point="pointed = $event"
                />
            </div>
        </div>
    </section>
    <TrainingRegister v-else :entries="entries" />
</template>
