<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronDown, Search } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import Swimlane from '@/components/Swimlane.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { flows } from '@/lib/help-flows';
import { topics } from '@/lib/help-topics';
import { dashboard } from '@/routes';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});

const isHrd = usePage().props.auth?.isHrdAdmin;
const allowed = (item: { hrdOnly?: boolean }) => isHrd || !item.hrdOnly;

const myFlows = flows.filter(allowed);
const myTopics = topics.filter(allowed).map((topic) => ({
    ...topic,
    guides: topic.guides.filter(allowed),
    notes: [...(topic.notes ?? []), ...(isHrd ? (topic.hrdNotes ?? []) : [])],
}));

const query = ref('');
/** Every word has to appear somewhere in the item's own text. */
const matches = (item: object) => {
    const text = JSON.stringify(item).toLowerCase();

    return query.value
        .toLowerCase()
        .split(/\s+/)
        .every((word) => text.includes(word));
};

const shownFlows = computed(() => myFlows.filter(matches));
const chosen = ref(myFlows[0].id);
const flow = computed(
    () =>
        shownFlows.value.find((f) => f.id === chosen.value) ??
        shownFlows.value[0],
);

const groups = computed(() =>
    [...new Set(myTopics.map((topic) => topic.group))]
        .map((title) => ({
            title,
            topics: myTopics.filter((t) => t.group === title && matches(t)),
        }))
        .filter((group) => group.topics.length),
);
</script>

<template>
    <Head title="Help" />

    <div class="grow space-y-8 p-4 sm:p-6">
        <PageHeader
            title="Help"
            :text="
                isHrd
                    ? 'How to use OTRS, step by step. Field offices see only the parts they can use.'
                    : 'How to use OTRS, step by step, for field offices.'
            "
        />

        <div class="relative max-w-xl">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                v-model.trim="query"
                type="search"
                class="pl-9"
                placeholder="What do you need help with?"
                aria-label="Search the help page"
            />
        </div>

        <div
            v-if="!flow && !groups.length"
            role="status"
            class="rounded-2xl border bg-card"
        >
            <EmptyState
                kind="search"
                title="Nothing matches"
                text="Try another word, such as payment or certificate."
                ><Button variant="outline" @click="query = ''"
                    >Clear search</Button
                ></EmptyState
            >
        </div>

        <section v-if="flow" aria-labelledby="flows" class="space-y-4">
            <h2 id="flows" class="text-xl font-bold">Process flowcharts</h2>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="item in shownFlows"
                    :key="item.id"
                    :variant="item.id === flow.id ? 'default' : 'outline'"
                    :aria-pressed="item.id === flow.id"
                    @click="chosen = item.id"
                    >{{ item.title }}</Button
                >
            </div>
            <div class="rounded-xl border bg-card p-4 sm:p-6">
                <h3 class="text-lg font-semibold">{{ flow.title }}</h3>
                <p class="mt-1 mb-5 text-muted-foreground">{{ flow.text }}</p>
                <Swimlane :key="flow.id" :flow="flow" />
            </div>
        </section>

        <section v-for="group in groups" :key="group.title" class="space-y-3">
            <h2 class="text-xl font-bold">{{ group.title }}</h2>
            <div class="divide-y rounded-xl border bg-card">
                <details
                    v-for="topic in group.topics"
                    :key="topic.title"
                    :open="query !== ''"
                    class="group"
                >
                    <summary
                        class="flex cursor-pointer list-none items-center gap-4 px-4 py-4 sm:px-6"
                    >
                        <span class="min-w-0 grow">
                            <b class="block font-semibold">{{ topic.title }}</b>
                            <span class="text-muted-foreground">{{
                                topic.text
                            }}</span>
                        </span>
                        <ChevronDown
                            class="size-5 shrink-0 group-open:rotate-180"
                            aria-hidden="true"
                        />
                    </summary>
                    <div class="space-y-6 px-4 pb-6 sm:px-6">
                        <div v-for="guide in topic.guides" :key="guide.title">
                            <h3 class="font-semibold">{{ guide.title }}</h3>
                            <ol
                                class="mt-2 max-w-[75ch] list-decimal space-y-1.5 pl-6"
                            >
                                <li v-for="step in guide.steps" :key="step">
                                    {{ step }}
                                </li>
                            </ol>
                        </div>
                        <div v-if="topic.notes.length">
                            <h3 class="font-semibold">Good to know</h3>
                            <ul
                                class="mt-2 max-w-[75ch] list-disc space-y-1.5 pl-6"
                            >
                                <li v-for="note in topic.notes" :key="note">
                                    {{ note }}
                                </li>
                            </ul>
                        </div>
                        <Button v-if="topic.href" variant="outline" as-child>
                            <Link :href="topic.href"
                                >Open {{ topic.title }}</Link
                            >
                        </Button>
                    </div>
                </details>
            </div>
        </section>
    </div>
</template>
