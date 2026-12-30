<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import { Plus, QrCode, Trash2 } from "@lucide/vue";
import InputError from "@/components/InputError.vue";
import Notice from "@/components/Notice.vue";
import RatingSummary from "@/components/RatingSummary.vue";
import TrainingHeader from "@/components/TrainingHeader.vue";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { rating, type RatingSummary as Summary } from "@/lib/ratings";
import { dashboard } from "@/routes";
import { assign, codes } from "@/routes/evaluations";
import { index as speakersIndex, show as speakerShow } from "@/routes/speakers";
import type { TrainingHeading } from "@/types/otrs";
import { formatCount } from "@/lib/utils";

const props = defineProps<{
    heading: TrainingHeading;
    days: { day: number; label: string }[];
    assigned: { speaker_id: number; topic: string | null; days: number[] }[];
    speakers: { id: number; name: string; title: string | null }[];
    statements: Record<string, string>;
    results: {
        days: { day: number; asked: number; answered: number }[];
        speakers: (Summary & {
            id: number;
            name: string;
            topic: string | null;
        })[];
        sections: (Summary & {
            title: string;
            statements: Record<string, string>;
        })[];
        barriers: { barrier: string; count: number }[];
        answers: {
            question: string;
            answers: { day: number; text: string }[];
        }[];
    };
}>();

const form = useForm<{
    speakers: { speaker_id: string; topic: string; days: number[] }[];
}>({
    speakers: props.assigned.map((row) => ({
        speaker_id: String(row.speaker_id),
        topic: row.topic ?? "",
        days: row.days,
    })),
});
const error = (path: string) =>
    (form.errors as Record<string, string | undefined>)[path];

const add = () =>
    form.speakers.push({
        speaker_id: "",
        topic: "",
        days: props.days.map((d) => d.day),
    });
function toggle(row: { days: number[] }, day: number, on: boolean) {
    row.days = on ? [...row.days, day] : row.days.filter((d) => d !== day);
}
const save = () =>
    form.put(assign(props.heading.id).url, {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    });

defineOptions({
    layout: { breadcrumbs: [{ title: "Home", href: dashboard() }] },
});
</script>

<template>
    <Head :title="'Evaluations - ' + heading.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader :heading="heading">
            <Button
                v-if="results.days.length"
                class="bg-sun text-deep hover:bg-[#ffd04a]"
                as-child
            >
                <Link :href="codes(heading.id)"
                    ><QrCode aria-hidden="true" />Show or print the QR
                    codes</Link
                >
            </Button>
        </TrainingHeader>

        <form
            class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
            @submit.prevent="save"
        >
            <div>
                <h2 class="text-lg font-semibold">
                    Subject Matter Experts of this training
                </h2>
                <p class="max-w-[70ch] text-muted-foreground">
                    Tick the days each one speaks. Someone who speaks on days in
                    a row is evaluated once, on the last of them.
                </p>
            </div>

            <Notice v-if="!speakers.length">
                There are no Subject Matter Experts on the list yet.
                <Link
                    :href="speakersIndex()"
                    class="font-semibold underline underline-offset-4"
                    >Add Subject Matter Experts</Link
                >
            </Notice>

            <div
                v-for="(row, i) in form.speakers"
                :key="i"
                class="grid gap-4 border-t pt-5 lg:grid-cols-[1fr_1fr_auto_auto] lg:items-start"
            >
                <div class="grid gap-2">
                    <Label :for="`speaker-${i}`">Subject Matter Expert</Label>
                    <NativeSelect
                        :id="`speaker-${i}`"
                        v-model="row.speaker_id"
                        class="w-full"
                    >
                        <option value="" disabled>
                            Choose a Subject Matter Expert
                        </option>
                        <option
                            v-for="s in speakers"
                            :key="s.id"
                            :value="String(s.id)"
                        >
                            {{ s.name }}
                        </option>
                    </NativeSelect>
                    <InputError :message="error(`speakers.${i}.speaker_id`)" />
                </div>
                <div class="grid gap-2">
                    <Label :for="`topic-${i}`">Topic (optional)</Label>
                    <Input
                        :id="`topic-${i}`"
                        v-model="row.topic"
                        maxlength="255"
                    />
                </div>
                <fieldset>
                    <legend class="mb-2 text-sm leading-none font-medium">
                        Speaks on
                    </legend>
                    <div
                        class="flex min-h-10 flex-wrap items-center gap-x-4 gap-y-2"
                    >
                        <div
                            v-for="d in days"
                            :key="d.day"
                            class="flex items-center gap-2"
                        >
                            <Checkbox
                                :id="`day-${i}-${d.day}`"
                                :model-value="row.days.includes(d.day)"
                                @update:model-value="
                                    (v) => toggle(row, d.day, v === true)
                                "
                            />
                            <Label
                                :for="`day-${i}-${d.day}`"
                                class="font-normal"
                                >Day {{ d.day }}, {{ d.label }}</Label
                            >
                        </div>
                    </div>
                    <InputError :message="error(`speakers.${i}.days`)" />
                </fieldset>
                <Button
                    type="button"
                    variant="outline"
                    class="justify-self-start lg:mt-7"
                    :aria-label="`Remove Subject Matter Expert ${i + 1}`"
                    @click="form.speakers.splice(i, 1)"
                    ><Trash2 aria-hidden="true" />Remove</Button
                >
            </div>

            <div class="flex flex-wrap items-center gap-3 border-t pt-5">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!speakers.length"
                    @click="add"
                    ><Plus aria-hidden="true" />Add a Subject Matter
                    Expert</Button
                >
                <Button :loading="form.processing" :disabled="!form.isDirty"
                    >Save Subject Matter Experts</Button
                >
                <p v-if="form.isDirty" class="text-sm text-muted-foreground">
                    Not saved yet.
                </p>
            </div>
        </form>

        <template v-if="results.days.length || results.speakers.length">
            <section aria-labelledby="answered">
                <h2 id="answered" class="mb-3 text-lg font-semibold">
                    How many have answered
                </h2>
                <dl class="flex flex-wrap gap-3">
                    <div
                        v-for="d in results.days"
                        :key="d.day"
                        class="flex min-w-36 flex-col-reverse rounded-2xl border bg-card px-5 py-4"
                    >
                        <dt class="text-sm text-muted-foreground">
                            Day {{ d.day }}
                        </dt>
                        <dd class="text-2xl font-bold tabular-nums">
                            {{ d.answered
                            }}<span
                                class="text-base font-normal text-muted-foreground"
                            >
                                of {{ d.asked }}</span
                            >
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                v-for="section in results.sections.filter((s) => s.count)"
                :key="section.title"
                class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <h2 class="text-lg font-semibold">{{ section.title }}</h2>
                    <p class="text-right">
                        <b class="text-2xl font-bold tabular-nums">{{
                            rating(section.average)
                        }}</b>
                        out of 5<span
                            class="block text-sm text-muted-foreground"
                            >{{ formatCount(section.count) }}
                            {{
                                section.count === 1 ? "answer" : "answers"
                            }}</span
                        >
                    </p>
                </div>
                <RatingSummary
                    :statements="section.statements"
                    :summary="section"
                />
            </section>

            <section
                v-if="results.barriers.some((b) => b.count)"
                class="grid gap-3 rounded-2xl border bg-card p-5 sm:p-6"
            >
                <h2 class="text-lg font-semibold">
                    Why learnings may not be applied
                </h2>
                <dl class="grid gap-2">
                    <div
                        v-for="b in results.barriers"
                        :key="b.barrier"
                        class="flex items-baseline justify-between gap-4"
                    >
                        <dt>{{ b.barrier }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatCount(b.count) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                v-for="speaker in results.speakers"
                :key="speaker.id"
                class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">
                            <Link
                                :href="speakerShow(speaker.id)"
                                class="text-primary underline-offset-4 hover:underline"
                                >{{ speaker.name }}</Link
                            >
                        </h2>
                        <p class="text-muted-foreground">{{ speaker.topic }}</p>
                    </div>
                    <p v-if="!speaker.count" class="text-muted-foreground">
                        No answers yet
                    </p>
                    <p v-else class="text-right">
                        <b class="text-2xl font-bold tabular-nums">{{
                            rating(speaker.average)
                        }}</b>
                        out of 5<span
                            class="block text-sm text-muted-foreground"
                            >{{ formatCount(speaker.count) }}
                            {{
                                speaker.count === 1 ? "answer" : "answers"
                            }}</span
                        >
                    </p>
                </div>
                <RatingSummary
                    v-if="speaker.count"
                    :statements="statements"
                    :summary="speaker"
                />
            </section>

            <section
                v-if="results.answers.some((q) => q.answers.length)"
                class="grid gap-3 rounded-2xl border bg-card p-5 sm:p-6"
            >
                <h2 class="text-lg font-semibold">About the sessions</h2>
                <template v-for="q in results.answers" :key="q.question">
                    <details v-if="q.answers.length">
                        <summary
                            class="cursor-pointer font-medium text-primary"
                        >
                            {{ q.question }} ({{ q.answers.length }})
                        </summary>
                        <ul class="mt-2 list-disc space-y-1.5 pl-5">
                            <li
                                v-for="(a, i) in q.answers"
                                :key="i"
                                class="wrap-anywhere whitespace-pre-line"
                            >
                                <span class="text-muted-foreground"
                                    >Day {{ a.day }}:</span
                                >
                                {{ a.text }}
                            </li>
                        </ul>
                    </details>
                </template>
            </section>
        </template>
    </div>
</template>
