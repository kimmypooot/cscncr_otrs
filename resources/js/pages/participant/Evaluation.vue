<script setup lang="ts">
import { computed, nextTick } from "vue";
import { Head, useForm } from "@inertiajs/vue3";
import InputError from "@/components/InputError.vue";
import RatingQuestion from "@/components/RatingQuestion.vue";
import Notice from "@/components/Notice.vue";
import PageHeader from "@/components/PageHeader.vue";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { index } from "@/routes/my-trainings";
import { store } from "@/routes/my-trainings/evaluation";

/** One day's evaluation, in the order of the Commission's form. */
interface Speaker {
    id: number;
    name: string;
    title: string | null;
    topic: string | null;
    days: number[];
}
type Rating = Record<string, number | string | null>;

const props = defineProps<{
    participant: { id: number; name: string };
    training: string;
    form: { day: number; date: string; speakers: Speaker[] };
    statements: Record<string, string>;
    questions: Record<string, string>;
    sections: Record<
        string,
        {
            title: string;
            comments: boolean;
            statements: Record<string, string>;
        }
    >;
    barriers: string[];
    saved: {
        answers: Record<string, number | string | string[] | null>;
        ratings: Record<number, Rating>;
    } | null;
}>();

const blank = (): Rating => ({
    ...Object.fromEntries(Object.keys(props.statements).map((k) => [k, null])),
    comments: "",
});
const saved = props.saved?.answers ?? {};
const sectionFields = Object.entries(props.sections).flatMap(([key, s]) => [
    ...Object.keys(s.statements).map((k) => [k, saved[k] ?? null]),
    ...(s.comments
        ? [[`${key}_comments`, saved[`${key}_comments`] ?? ""]]
        : []),
]);
const answers = useForm<{
    ratings: Record<string, Rating>;
    application_barriers: string[];
    [field: string]: number | string | string[] | Record<string, Rating> | null;
}>({
    ratings: Object.fromEntries(
        props.form.speakers.map((s) => [
            s.id,
            { ...blank(), ...props.saved?.ratings[s.id] },
        ]),
    ),
    ...Object.fromEntries(sectionFields),
    ...Object.fromEntries(
        Object.keys(props.questions).map((k) => [k, saved[k] ?? ""]),
    ),
    application_barriers: (saved.application_barriers as string[] | null) ?? [],
});
const error = (path: string) =>
    (answers.errors as Record<string, string | undefined>)[path];
const rated = (key: string | number) => answers[String(key)] as number | null;
const low = computed(() =>
    Object.keys(props.sections.application.statements).some(
        (k) => rated(k) !== null && Number(rated(k)) <= 3,
    ),
);
function toggle(barrier: string, on: boolean) {
    answers.application_barriers = on
        ? [...answers.application_barriers, barrier]
        : answers.application_barriers.filter((b) => b !== barrier);
}

function submit() {
    answers.post(store([props.participant.id, props.form.day]).url, {
        preserveScroll: true,
        onError: async () => {
            await nextTick();
            document
                .querySelector<HTMLElement>(
                    "[data-missing] :is(input, textarea, button)",
                )
                ?.focus();
        },
    });
}
</script>

<template>
    <Head :title="`Evaluate day ${form.day}`" />

    <form
        class="flex max-w-3xl flex-col gap-5"
        novalidate
        @submit.prevent="submit"
    >
        <PageHeader
            :title="`Evaluate day ${form.day}`"
            :text="`${training}, ${form.date}`"
            :back="{ title: 'My Trainings', href: index().url }"
        />
        <p>
            Answering as <b class="font-semibold">{{ participant.name }}</b>.
            Only HRD reads your answers, and your name is not shown beside them.
        </p>
        <Notice v-if="saved">
            You have already sent this evaluation. Sending it again replaces
            your earlier answers.
        </Notice>

        <template v-for="(section, id) in sections" :key="id">
            <!-- Facilitation sits before Administration on the form. -->
            <template v-if="id === 'administration'">
                <section
                    v-for="speaker in form.speakers"
                    :key="speaker.id"
                    class="grid gap-6 rounded-2xl border bg-card p-5 sm:p-6"
                >
                    <div>
                        <h2 class="text-lg font-semibold">
                            Facilitation: {{ speaker.name }}
                        </h2>
                        <p class="text-muted-foreground">
                            {{
                                [speaker.title, speaker.topic]
                                    .filter(Boolean)
                                    .join(". ")
                            }}
                        </p>
                        <p v-if="speaker.days.length > 1" class="mt-1 text-sm">
                            Please rate days {{ speaker.days[0] }} to
                            {{ speaker.days[speaker.days.length - 1] }}
                            together.
                        </p>
                    </div>

                    <RatingQuestion
                        v-for="(statement, key) in statements"
                        :key="key"
                        :model-value="
                            answers.ratings[speaker.id][key] as number | null
                        "
                        :name="`${speaker.id}-${key}`"
                        :statement="statement"
                        :error="error(`ratings.${speaker.id}.${key}`)"
                        @update:model-value="
                            (v) =>
                                (answers.ratings[speaker.id][key] = v ?? null)
                        "
                    />

                    <div
                        class="grid gap-2"
                        :data-missing="
                            error(`ratings.${speaker.id}.comments`)
                                ? ''
                                : undefined
                        "
                    >
                        <Label :for="`comments-${speaker.id}`"
                            >Comments on the facilitation of
                            {{ speaker.name }}</Label
                        >
                        <Textarea
                            :id="`comments-${speaker.id}`"
                            :model-value="
                                String(
                                    answers.ratings[speaker.id].comments ?? '',
                                )
                            "
                            maxlength="2000"
                            rows="3"
                            required
                            @update:model-value="
                                (v) =>
                                    (answers.ratings[speaker.id].comments =
                                        String(v))
                            "
                        />
                        <InputError
                            :message="error(`ratings.${speaker.id}.comments`)"
                        />
                    </div>
                </section>
            </template>

            <section class="grid gap-6 rounded-2xl border bg-card p-5 sm:p-6">
                <h2 class="text-lg font-semibold">{{ section.title }}</h2>
                <RatingQuestion
                    v-for="(statement, key) in section.statements"
                    :key="key"
                    :model-value="rated(key)"
                    :name="String(key)"
                    :statement="statement"
                    :error="error(String(key))"
                    @update:model-value="(v) => (answers[key] = v ?? null)"
                />

                <fieldset
                    v-if="id === 'application' && low"
                    :data-missing="
                        error('application_barriers') ? '' : undefined
                    "
                >
                    <legend class="mb-2 font-medium">
                        Since you rated 3 or lower, please choose all that
                        apply.
                    </legend>
                    <div
                        v-for="(barrier, i) in barriers"
                        :key="barrier"
                        class="flex min-h-11 items-center gap-2.5"
                    >
                        <Checkbox
                            :id="`barrier-${i}`"
                            :model-value="
                                answers.application_barriers.includes(barrier)
                            "
                            @update:model-value="
                                (v) => toggle(barrier, v === true)
                            "
                        />
                        <Label :for="`barrier-${i}`" class="font-normal">{{
                            barrier
                        }}</Label>
                    </div>
                    <InputError :message="error('application_barriers')" />
                </fieldset>

                <div
                    v-if="section.comments"
                    class="grid gap-2"
                    :data-missing="error(`${id}_comments`) ? '' : undefined"
                >
                    <Label :for="`${id}_comments`"
                        >Comments on {{ section.title }}</Label
                    >
                    <Textarea
                        :id="`${id}_comments`"
                        :model-value="String(answers[`${id}_comments`] ?? '')"
                        maxlength="2000"
                        rows="3"
                        required
                        @update:model-value="
                            (v) => (answers[`${id}_comments`] = String(v))
                        "
                    />
                    <InputError :message="error(`${id}_comments`)" />
                </div>
            </section>
        </template>

        <section class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6">
            <h2 class="text-lg font-semibold">About the session</h2>
            <div
                v-for="(question, key) in questions"
                :key="key"
                class="grid gap-2"
                :data-missing="error(String(key)) ? '' : undefined"
            >
                <Label :for="String(key)" class="leading-normal">{{
                    question
                }}</Label>
                <Textarea
                    :id="String(key)"
                    :model-value="String(answers[key] ?? '')"
                    maxlength="2000"
                    rows="3"
                    required
                    @update:model-value="(v) => (answers[key] = String(v))"
                />
                <InputError :message="error(String(key))" />
            </div>
        </section>

        <p v-if="answers.hasErrors" class="text-destructive" role="alert">
            Please answer the items marked above.
        </p>
        <Button size="lg" class="self-start" :loading="answers.processing"
            >Send evaluation</Button
        >
    </form>
</template>
