<script setup lang="ts">
import { computed, ref } from 'vue';
import { Search, X } from '@lucide/vue';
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
const months = computed(() => distinct(props.entries.map(monthOf)));
const monthName = (value: string) =>
    new Date(value + '-15T12:00').toLocaleDateString('en-PH', {
        month: 'short',
        year: 'numeric',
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
    'h-10 w-full min-w-0 rounded-md border border-input bg-card px-3 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <section>
        <div
            v-if="entries.length"
            class="mb-5 rounded-2xl border bg-card p-5 sm:p-6"
        >
            <h2 class="wide text-lg font-semibold">Training schedule</h2>
            <div
                class="mt-4 grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-[2fr_1.4fr_1fr_1fr]"
            >
                <label class="block">
                    <span class="mb-1 block text-sm">Search trainings</span>
                    <span class="relative block">
                        <Search
                            class="absolute top-3 left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Name, eligibility or description"
                            :class="selectClass"
                            class="pl-9 placeholder:text-muted-foreground"
                        />
                    </span>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm">Curriculum area</span>
                    <select v-model="level" :class="selectClass">
                        <option value="">All</option>
                        <option v-for="v in levels" :key="v">{{ v }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm">Mode</span>
                    <select v-model="mode" :class="selectClass">
                        <option value="">All</option>
                        <option v-for="v in modes" :key="v">{{ v }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm">Month</span>
                    <select v-model="month" :class="selectClass">
                        <option value="">All</option>
                        <option v-for="v in months" :key="v" :value="v">
                            {{ monthName(v) }}
                        </option>
                    </select>
                </label>
            </div>
            <p
                class="mt-4 flex flex-wrap items-center gap-x-4 text-muted-foreground"
                role="status"
            >
                {{
                    filtering
                        ? `${found.length} of ${entries.length} trainings`
                        : `${entries.length} ${entries.length === 1 ? 'training' : 'trainings'}`
                }}
                <Button
                    v-if="filtering"
                    variant="ghost"
                    size="sm"
                    @click="clear"
                    ><X aria-hidden="true" />Clear filters</Button
                >
            </p>
        </div>

        <!-- No match under filters is a different situation from nothing published. -->
        <div
            v-if="entries.length && !found.length"
            class="rounded-2xl border bg-card px-6 py-12 text-center"
        >
            <p class="text-lg font-semibold">No trainings match</p>
            <p class="mt-1 text-muted-foreground">
                Try another month, mode or curriculum area, or clear the filters
                to see everything.
            </p>
        </div>
        <TrainingRegister v-else v-model:chosen="chosen" :entries="found" />
    </section>
</template>
