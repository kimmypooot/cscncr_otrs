<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import DateTile from '@/components/DateTile.vue';
import PageBanner from '@/components/public/PageBanner.vue';
import ShareTraining from '@/components/public/ShareTraining.vue';
import SpecialEventLabel from '@/components/public/SpecialEventLabel.vue';
import { Button } from '@/components/ui/button';
import { deadlineText, isNear, isOpen } from '@/lib/schedule';
import { paragraphs } from '@/lib/text';
import { create as groupCreate } from '@/routes/my-trainings/group';
import { create as registrationCreate } from '@/routes/registration';
import { index as trainingsIndex } from '@/routes/trainings';
import type { RegisterEntry } from '@/types/otrs';
import { formatCount } from '@/lib/utils';

const props = defineProps<{
    event: RegisterEntry;
    poster: { src: string; alt: string } | null;
    /** Days with nothing on them are left out. */
    programme: {
        day: number;
        label: string;
        items: { time: string; title: string }[];
    }[];
    experts: { name: string; title: string | null; topic: string | null }[];
}>();

const open = computed(() => isOpen(props.event));
const facts = computed(() =>
    [
        ['Venue', props.event.location],
        ['Mode', props.event.mode],
        ['Fee', props.event.fee_label],
        ['Registration deadline', props.event.deadline_label],
        ['Slots left', open.value && formatCount(props.event.slots ?? 0)],
    ].filter(([, value]) => value),
);

const card = 'rounded-2xl border bg-card p-6 sm:p-8';
const h2 = 'wide text-xl font-semibold sm:text-2xl';
</script>

<template>
    <Head :title="event.name" />

    <PageBanner :title="event.name">
        <p class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
            <SpecialEventLabel />
            <span>{{ event.date_range }}</span>
        </p>
    </PageBanner>

    <div
        class="relative page-width -mt-14 grid items-start gap-6 pb-20 lg:grid-cols-[1fr_360px]"
    >
        <!-- First on a phone: when, where and how to register. -->
        <aside
            class="grid gap-6 lg:sticky lg:top-6 lg:order-2"
            :class="card"
            aria-label="Registration"
        >
            <DateTile :start="event.start_date" :end="event.end_date" />
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4">
                <div
                    v-for="[label, value] in facts"
                    :key="String(label)"
                    :class="label === 'Venue' ? 'col-span-2' : ''"
                >
                    <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                    <dd class="font-semibold wrap-anywhere">{{ value }}</dd>
                </div>
            </dl>
            <div class="grid gap-3">
                <p
                    v-if="open"
                    class="font-semibold"
                    :class="isNear(event) ? 'text-late' : ''"
                >
                    {{ deadlineText(event) }}
                </p>
                <p v-else class="font-semibold">
                    {{
                        event.registration_closed
                            ? 'Registration closed'
                            : 'This event is full'
                    }}
                </p>
                <Button v-if="!event.registration_closed" size="lg" as-child>
                    <Link :href="registrationCreate(event.id)">{{
                        open ? 'Register for this event' : 'Join the waitlist'
                    }}</Link>
                </Button>
                <Button
                    v-if="open && $page.props.auth.participant"
                    size="lg"
                    variant="outline"
                    as-child
                >
                    <Link :href="groupCreate(event.id)"
                        >Reserve slots for a group</Link
                    >
                </Button>
                <p
                    v-if="
                        !event.registration_closed &&
                        !$page.props.auth.participant
                    "
                    class="text-center text-sm text-muted-foreground"
                >
                    You will log in or create an account first.
                </p>
                <ShareTraining
                    :id="event.id"
                    :name="event.name"
                    label="Share this event"
                />
            </div>
        </aside>

        <div class="grid min-w-0 gap-6">
            <img
                v-if="poster"
                :src="poster.src"
                :alt="poster.alt"
                class="mx-auto max-h-[75vh] max-w-full rounded-2xl border bg-card object-contain"
            />

            <section v-if="event.description || event.target" :class="card">
                <h2 :class="h2">About this event</h2>
                <div class="mt-4 grid max-w-[70ch] gap-4">
                    <p
                        v-for="(text, i) in paragraphs(event.description ?? '')"
                        :key="i"
                        class="wrap-anywhere whitespace-pre-line"
                    >
                        {{ text }}
                    </p>
                </div>
                <template v-if="event.target">
                    <h3 class="mt-6 font-semibold">Who can join</h3>
                    <p class="mt-1 max-w-[70ch]">{{ event.target }}</p>
                </template>
            </section>

            <section v-if="programme.length" :class="card">
                <h2 :class="h2">Programme</h2>
                <div v-for="day in programme" :key="day.day" class="mt-6">
                    <h3 class="font-semibold text-primary">
                        Day {{ day.day }}, {{ day.label }}
                    </h3>
                    <ul class="mt-2 divide-y border-t">
                        <li
                            v-for="(item, i) in day.items"
                            :key="i"
                            class="grid gap-x-6 py-3 sm:grid-cols-[150px_1fr]"
                        >
                            <span class="text-muted-foreground">{{
                                item.time
                            }}</span>
                            <span class="wrap-anywhere">{{ item.title }}</span>
                        </li>
                    </ul>
                </div>
            </section>

            <section v-if="experts.length" :class="card">
                <h2 :class="h2">Subject Matter Experts</h2>
                <ul class="mt-5 grid gap-x-8 gap-y-5 sm:grid-cols-2">
                    <li v-for="expert in experts" :key="expert.name">
                        <p class="font-semibold">{{ expert.name }}</p>
                        <p v-if="expert.title" class="text-muted-foreground">
                            {{ expert.title }}
                        </p>
                        <p v-if="expert.topic" class="mt-1">
                            {{ expert.topic }}
                        </p>
                    </li>
                </ul>
            </section>

            <p>
                <Link
                    :href="trainingsIndex()"
                    class="font-medium text-primary underline underline-offset-4"
                    >See all trainings</Link
                >
            </p>
        </div>
    </div>
</template>
