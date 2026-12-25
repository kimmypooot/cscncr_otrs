<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import TrainingRegister from '@/components/public/TrainingRegister.vue';
import type { RegisterEntry } from '@/types/otrs';

const props = defineProps<{
    register: RegisterEntry[];
    filters: { levels: string[]; modes: string[]; cycles: string[] };
}>();

const search = ref('');
const level = ref<string | null>(null);
const mode = ref<string | null>(null);

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.register.filter((entry) => {
        if (level.value && entry.level !== level.value) return false;
        if (mode.value && entry.mode !== mode.value) return false;

        if (!term) return true;

        return [entry.name, entry.target, entry.description]
            .filter(Boolean)
            .some((field) => String(field).toLowerCase().includes(term));
    });
});

const hasFilters = computed(() =>
    Boolean(search.value || level.value || mode.value),
);

const clearFilters = () => {
    search.value = '';
    level.value = null;
    mode.value = null;
};

/** Counts come from the loaded rows, so each control agrees with what it reveals. */
const countFor = (key: 'level' | 'mode', value: string) =>
    props.register.filter((entry) => entry[key] === value).length;

/**
 * Templates auto-unwrap refs, so a handler cannot take the ref as an argument —
 * it receives the current string instead. The facet is named instead, and the
 * ref is looked up here.
 */
const facets = { level, mode } as const;

const toggle = (facet: keyof typeof facets, value: string) => {
    const target = facets[facet];
    target.value = target.value === value ? null : value;
};
</script>

<template>
    <Head title="CSC NCR Offered Trainings" />

    <PageBanner
        title="CSC NCR Offered Trainings"
        eyebrow="Learning and Development"
    />

    <div class="mx-auto max-w-6xl px-5 pt-4 pb-16">
        <div class="rounded-lg border border-rule bg-white p-5 shadow-sm">
            <label class="block">
                <span class="sr-only">Search trainings</span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search by name, eligibility or description"
                    class="w-full rounded-md border border-rule bg-white px-3.5 py-2.5 text-[0.9375rem] text-ink placeholder:text-ink/40 focus:border-seal focus:ring-2 focus:ring-seal/20 focus:outline-none"
                />
            </label>

            <div
                class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:gap-8"
            >
                <fieldset v-if="filters.levels.length" class="min-w-0">
                    <legend class="mb-1.5 text-[0.8125rem] text-ink/50">
                        Curriculum Area
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="value in filters.levels"
                            :key="value"
                            type="button"
                            :aria-pressed="level === value"
                            class="rounded-full border px-3 py-1 text-[0.8125rem] transition-colors focus-visible:ring-2 focus-visible:ring-seal/30 focus-visible:outline-none"
                            :class="
                                level === value
                                    ? 'border-seal bg-seal text-white'
                                    : 'border-rule bg-white text-ink/75 hover:border-seal/40'
                            "
                            @click="toggle('level', value)"
                        >
                            {{ value }}
                            <span class="tabular-nums opacity-60">{{
                                countFor('level', value)
                            }}</span>
                        </button>
                    </div>
                </fieldset>

                <fieldset v-if="filters.modes.length" class="min-w-0">
                    <legend class="mb-1.5 text-[0.8125rem] text-ink/50">
                        Mode
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="value in filters.modes"
                            :key="value"
                            type="button"
                            :aria-pressed="mode === value"
                            class="rounded-full border px-3 py-1 text-[0.8125rem] transition-colors focus-visible:ring-2 focus-visible:ring-seal/30 focus-visible:outline-none"
                            :class="
                                mode === value
                                    ? 'border-seal bg-seal text-white'
                                    : 'border-rule bg-white text-ink/75 hover:border-seal/40'
                            "
                            @click="toggle('mode', value)"
                        >
                            {{ value }}
                            <span class="tabular-nums opacity-60">{{
                                countFor('mode', value)
                            }}</span>
                        </button>
                    </div>
                </fieldset>
            </div>
        </div>

        <div class="mt-6 flex items-baseline justify-between gap-4">
            <p class="text-[0.875rem] text-ink/60 tabular-nums">
                <template v-if="register.length === 0"
                    >Nothing published</template
                >
                <template v-else-if="hasFilters">
                    {{ filtered.length }} of {{ register.length }} trainings
                </template>
                <template v-else>
                    {{ register.length }}
                    {{ register.length === 1 ? 'training' : 'trainings' }}
                </template>
            </p>
            <button
                v-if="hasFilters"
                type="button"
                class="text-[0.875rem] text-seal underline underline-offset-4 hover:text-seal-ink"
                @click="clearFilters"
            >
                Clear filters
            </button>
        </div>

        <div class="mt-3">
            <!-- No match under filters is a different situation from nothing published. -->
            <div
                v-if="register.length > 0 && filtered.length === 0"
                class="rounded-lg border border-rule bg-white px-6 py-10 text-center"
            >
                <p class="text-[1.125rem] text-ink">No trainings match</p>
                <p class="mt-2 text-[0.9375rem] text-ink/65">
                    Try a different curriculum area or mode, or clear the
                    filters to see everything.
                </p>
            </div>

            <TrainingRegister v-else :entries="filtered" />
        </div>
    </div>
</template>
