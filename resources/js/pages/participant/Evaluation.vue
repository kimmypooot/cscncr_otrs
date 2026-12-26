<script setup lang="ts">
import { nextTick } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { SCALE } from '@/lib/ratings';
import { index } from '@/routes/my-trainings';
import { store } from '@/routes/my-trainings/evaluation';

/** One day's evaluation: every speaker who finished that day, then the session. */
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
    saved: {
        answers: Record<string, string | null>;
        ratings: Record<number, Rating>;
    } | null;
}>();

const blank = (): Rating => ({
    ...Object.fromEntries(Object.keys(props.statements).map((k) => [k, null])),
    comments: '',
});
const answers = useForm<{
    ratings: Record<string, Rating>;
    [question: string]: string | Record<string, Rating>;
}>({
    ratings: Object.fromEntries(
        props.form.speakers.map((s) => [
            s.id,
            { ...blank(), ...props.saved?.ratings[s.id] },
        ]),
    ),
    ...Object.fromEntries(
        Object.keys(props.questions).map((k) => [
            k,
            props.saved?.answers[k] ?? '',
        ]),
    ),
});
const error = (path: string) =>
    (answers.errors as Record<string, string | undefined>)[path];

function submit() {
    answers.post(store([props.participant.id, props.form.day]).url, {
        preserveScroll: true,
        onError: async () => {
            await nextTick();
            document
                .querySelector<HTMLElement>('[data-missing] input')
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

        <section
            v-for="speaker in form.speakers"
            :key="speaker.id"
            class="grid gap-6 rounded-2xl border bg-card p-5 sm:p-6"
        >
            <div>
                <h2 class="text-lg font-semibold">{{ speaker.name }}</h2>
                <p class="text-muted-foreground">
                    {{
                        [speaker.title, speaker.topic]
                            .filter(Boolean)
                            .join('. ')
                    }}
                </p>
                <p v-if="speaker.days.length > 1" class="mt-1 text-sm">
                    Please rate days {{ speaker.days[0] }} to
                    {{ speaker.days[speaker.days.length - 1] }} together.
                </p>
            </div>

            <fieldset
                v-for="(statement, key) in statements"
                :key="key"
                :data-missing="
                    error(`ratings.${speaker.id}.${key}`) ? '' : undefined
                "
            >
                <legend class="mb-2 font-medium">{{ statement }}</legend>
                <div class="grid gap-1.5 sm:grid-cols-5">
                    <label
                        v-for="option in SCALE"
                        :key="option.value"
                        class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-sm hover:bg-accent has-checked:border-primary has-checked:bg-accent has-checked:font-medium has-focus-visible:ring-3 has-focus-visible:ring-ring sm:flex-col sm:justify-center sm:text-center"
                    >
                        <input
                            v-model="answers.ratings[speaker.id][key]"
                            type="radio"
                            class="size-4 shrink-0 accent-primary"
                            :name="`${speaker.id}-${key}`"
                            :value="option.value"
                            :aria-describedby="
                                error(`ratings.${speaker.id}.${key}`)
                                    ? `${speaker.id}-${key}-error`
                                    : undefined
                            "
                        />{{ option.label }}
                    </label>
                </div>
                <InputError
                    :id="`${speaker.id}-${key}-error`"
                    class="mt-1.5"
                    :message="error(`ratings.${speaker.id}.${key}`)"
                />
            </fieldset>

            <div class="grid gap-2">
                <Label :for="`comments-${speaker.id}`"
                    >Comments about {{ speaker.name }} (optional)</Label
                >
                <Textarea
                    :id="`comments-${speaker.id}`"
                    :model-value="
                        String(answers.ratings[speaker.id].comments ?? '')
                    "
                    maxlength="2000"
                    rows="3"
                    @update:model-value="
                        (v) =>
                            (answers.ratings[speaker.id].comments = String(v))
                    "
                />
            </div>
        </section>

        <section class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6">
            <h2 class="text-lg font-semibold">About the session (optional)</h2>
            <div
                v-for="(question, key) in questions"
                :key="key"
                class="grid gap-2"
            >
                <Label :for="key" class="leading-normal">{{ question }}</Label>
                <Textarea
                    :id="key"
                    :model-value="String(answers[key] ?? '')"
                    maxlength="2000"
                    rows="3"
                    @update:model-value="(v) => (answers[key] = String(v))"
                />
            </div>
        </section>

        <p v-if="answers.hasErrors" class="text-destructive" role="alert">
            Please answer the statements marked above.
        </p>
        <Button size="lg" class="self-start" :disabled="answers.processing"
            >Send evaluation</Button
        >
    </form>
</template>
