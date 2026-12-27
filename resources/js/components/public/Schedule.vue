<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Laptop, MapPin, Search, Shuffle, X } from '@lucide/vue';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import { Button } from '@/components/ui/button';
import type { RegisterEntry } from '@/types/otrs';

/** The published trainings, with a search and filters worked out from the rows themselves. */
const props = defineProps<{ entries: RegisterEntry[] }>();
const search = defineModel<string>('search', { default: '' });
const chosen = defineModel<RegisterEntry | null>('chosen', { default: null });

const level = ref('');
const mode = ref('');
const month = ref('');

const monthOf = (entry: RegisterEntry) => entry.start_date?.slice(0, 7) ?? '';
const distinct = (values: (string | null)[]) =>
    [...new Set(values.filter((v): v is string => !!v))].sort();

const levels = computed(() => distinct(props.entries.map((e) => e.level)));
const modes = computed(() => distinct(props.entries.map((e) => e.mode)));
const modeIcon = (value: string) =>
    ({ Online: Laptop, 'Face to Face': MapPin })[value] ?? Shuffle;

/** Twelve months from the earliest training, with a dot for each training. */
// shortcut: a training over a year after the first has no month button, add a second row if that happens
const months = computed(() => {
    const first = distinct(props.entries.map(monthOf))[0];
    if (!first) return [];
    const [year, month] = first.split('-').map(Number);

    return Array.from({ length: 12 }, (_, i) => {
        const date = new Date(year, month - 1 + i, 15);
        const value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;

        return {
            value,
            count: props.entries.filter((e) => monthOf(e) === value).length,
            short: date.toLocaleDateString('en-PH', { month: 'short' }),
            long: date.toLocaleDateString('en-PH', {
                month: 'long',
                year: 'numeric',
            }),
            year: i === 0 || date.getMonth() === 0 ? date.getFullYear() : null,
        };
    });
});

const found = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.entries.filter(
        (e) =>
            (!level.value || e.level === level.value) &&
            (!mode.value || e.mode === mode.value) &&
            (!month.value || monthOf(e) === month.value) &&
            (!term ||
                [e.name, e.target, e.description].some((field) =>
                    field?.toLowerCase().includes(term),
                )),
    );
});
const filtering = computed(
    () => !!(search.value || level.value || mode.value || month.value),
);

function clear() {
    search.value = level.value = mode.value = month.value = '';
}

const selectClass =
    'h-10 min-w-0 rounded-md border border-input bg-card px-3 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <section
        v-if="entries.length"
        class="overflow-hidden rounded-2xl border bg-card shadow-[0_30px_60px_-30px_#01034f80]"
    >
        <div class="flex flex-wrap items-center gap-3 px-5 pt-6 sm:px-6">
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

        <div
            class="mt-5 grid grid-cols-6 border-y bg-muted/60 sm:grid-cols-12"
            role="group"
            aria-label="Filter by month"
        >
            <button
                v-for="m in months"
                :key="m.value"
                type="button"
                class="flex h-18 flex-col items-center justify-center gap-1 text-[15px] leading-tight outline-none hover:not-disabled:bg-accent focus-visible:ring-3 focus-visible:ring-ring/60 focus-visible:ring-inset disabled:text-muted-foreground/70"
                :class="
                    month === m.value
                        ? 'bg-primary font-semibold text-primary-foreground hover:not-disabled:bg-primary'
                        : ''
                "
                :disabled="!m.count"
                :aria-pressed="month === m.value"
                :aria-label="`${m.long}, ${m.count} ${m.count === 1 ? 'training' : 'trainings'}`"
                @click="month = month === m.value ? '' : m.value"
            >
                {{ m.short }}
                <span v-if="m.year" class="text-xs">{{ m.year }}</span>
                <span class="flex h-1.5 gap-1">
                    <i
                        v-for="dot in Math.min(m.count, 4)"
                        :key="dot"
                        class="size-1.5 rounded-full"
                        :class="month === m.value ? 'bg-sun' : 'bg-primary'"
                    />
                </span>
            </button>
        </div>

        <div
            class="flex flex-wrap items-center gap-3 border-b px-5 py-4 sm:px-6"
        >
            <span class="relative block min-w-52 flex-1 sm:max-w-sm">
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
            <p class="ml-auto text-sm text-muted-foreground" role="status">
                {{
                    filtering
                        ? `${found.length} of ${entries.length} trainings`
                        : `${entries.length} ${entries.length === 1 ? 'training' : 'trainings'}`
                }}
            </p>
            <Button v-if="filtering" variant="ghost" size="sm" @click="clear"
                ><X aria-hidden="true" />Clear filters</Button
            >
        </div>

        <!-- No match under filters is a different situation from nothing published. -->
        <EmptyState
            v-if="!found.length"
            kind="search"
            title="No training matches your search"
            text="Try another month, mode or curriculum area."
            ><Button v-if="filtering" variant="outline" @click="clear"
                >Clear filters</Button
            ></EmptyState
        >
        <TrainingRegister
            v-else
            v-model:chosen="chosen"
            :entries="found"
            bare
        />
    </section>
    <TrainingRegister v-else :entries="entries" />
</template>
