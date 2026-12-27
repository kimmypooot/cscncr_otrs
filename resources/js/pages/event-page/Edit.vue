<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ExternalLink, Plus } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import Notice from '@/components/Notice.vue';
import PhotoField from '@/components/landing/PhotoField.vue';
import RowButtons from '@/components/landing/RowButtons.vue';
import TextField from '@/components/landing/TextField.vue';
import TrainingHeader from '@/components/TrainingHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { dashboard } from '@/routes';
import { index as evaluationsIndex } from '@/routes/evaluations';
import { update } from '@/routes/event-page';
import { show } from '@/routes/trainings';
import type { TrainingHeading } from '@/types/otrs';

const props = defineProps<{
    heading: TrainingHeading;
    published: boolean;
    /** "March 2", one for each day of the event. */
    days: string[];
    /** How many Subject Matter Experts are assigned. */
    experts: number;
    page: {
        poster: string | null;
        poster_alt: string;
        programme: { day: number; time: string; title: string }[];
        show_experts: boolean;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});

/** Rows have no id of their own. */
let made = 0;
const row = (values: { day: number; time: string; title: string }) => ({
    ...values,
    key: ++made,
});
const values = () => ({
    src: props.page.poster ?? '',
    file: null as File | null,
    poster_alt: props.page.poster_alt,
    programme: props.page.programme.map(row),
    show_experts: props.page.show_experts,
});

const form = useForm(values());
const error = (path: string) =>
    (form.errors as Record<string, string | undefined>)[path];

/** On the same day as the one before it. */
const add = () =>
    form.programme.push(
        row({ day: form.programme.at(-1)?.day ?? 1, time: '', title: '' }),
    );

function removePoster() {
    form.src = '';
    form.file = null;
    form.poster_alt = '';
}

const save = () =>
    form.post(update(props.heading.id).url, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            Object.assign(form, values());
            form.defaults();
        },
    });

const card = 'grid gap-5 rounded-2xl border bg-card p-5 sm:p-6';
</script>

<template>
    <Head :title="'Event page - ' + heading.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader :heading="heading">
            <Button
                v-if="published"
                class="bg-sun text-deep hover:bg-[#ffd04a]"
                as-child
            >
                <a :href="show(heading.id).url" target="_blank" rel="noopener"
                    ><ExternalLink aria-hidden="true" />View the event page</a
                >
            </Button>
        </TrainingHeader>

        <Notice v-if="!published">
            This event is not on the public site yet. You can prepare its page
            now, and it appears once the training is shown to the public.
        </Notice>

        <form class="grid max-w-4xl gap-6" @submit.prevent="save">
            <section :class="card">
                <div>
                    <h2 class="text-lg font-semibold">Poster</h2>
                    <p class="max-w-[70ch] text-muted-foreground">
                        Optional. It is also the picture shown when the page is
                        shared on Facebook or Messenger.
                    </p>
                </div>
                <PhotoField
                    id="poster"
                    v-model="form.file"
                    :src="form.src"
                    :error="form.errors.file ?? form.errors.src"
                />
                <Button
                    v-if="form.src"
                    type="button"
                    variant="outline"
                    class="justify-self-start"
                    @click="removePoster"
                    >Remove the poster</Button
                >
                <TextField
                    v-if="form.src || form.file"
                    id="poster-alt"
                    v-model="form.poster_alt"
                    label="Description of the poster"
                    hint="Read aloud to people who cannot see it. Include any important words on the poster."
                    :max="300"
                    :rows="2"
                    :error="form.errors.poster_alt"
                />
            </section>

            <section :class="card">
                <div>
                    <h2 class="text-lg font-semibold">Programme</h2>
                    <p class="max-w-[70ch] text-muted-foreground">
                        Optional. The page groups the activities by day, in the
                        order you put them here.
                    </p>
                </div>
                <div
                    v-for="(item, i) in form.programme"
                    :key="item.key"
                    class="grid gap-4 border-t pt-5 sm:grid-cols-[200px_170px] lg:grid-cols-[200px_170px_1fr_auto]"
                >
                    <div class="grid content-start gap-2">
                        <Label :for="`day-${i}`">Day</Label>
                        <NativeSelect
                            :id="`day-${i}`"
                            v-model="item.day"
                            class="w-full"
                        >
                            <option
                                v-for="(date, d) in days"
                                :key="d"
                                :value="d + 1"
                            >
                                Day {{ d + 1 }}, {{ date }}
                            </option>
                        </NativeSelect>
                        <InputError :message="error(`programme.${i}.day`)" />
                    </div>
                    <TextField
                        :id="`time-${i}`"
                        v-model="item.time"
                        class="content-start"
                        label="Time (optional)"
                        :max="40"
                        optional
                        :error="error(`programme.${i}.time`)"
                    />
                    <TextField
                        :id="`title-${i}`"
                        v-model="item.title"
                        class="content-start max-lg:col-span-full"
                        label="Activity"
                        :max="300"
                        :error="error(`programme.${i}.title`)"
                    />
                    <RowButtons
                        v-model="form.programme as unknown[]"
                        class="lg:mt-7"
                        :index="i"
                        :name="`activity ${i + 1}`"
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="justify-self-start"
                    :disabled="form.programme.length >= 100"
                    @click="add"
                    ><Plus aria-hidden="true" />Add an activity</Button
                >
            </section>

            <section :class="card">
                <h2 class="text-lg font-semibold">Subject Matter Experts</h2>
                <div class="flex items-start gap-3">
                    <Checkbox
                        id="show-experts"
                        :model-value="form.show_experts"
                        class="mt-1"
                        @update:model-value="
                            (v) => (form.show_experts = v === true)
                        "
                    />
                    <Label for="show-experts" class="leading-6 font-normal"
                        >Show their names, positions and topics to the
                        public</Label
                    >
                </div>
                <p class="text-muted-foreground">
                    {{
                        experts === 0
                            ? 'None are assigned yet.'
                            : experts === 1
                              ? '1 is assigned.'
                              : `${experts} are assigned.`
                    }}
                    <Link
                        :href="evaluationsIndex(heading.id)"
                        class="font-medium text-primary underline underline-offset-4"
                        >Change them in Evaluations</Link
                    >
                </p>
            </section>

            <div class="flex flex-wrap items-center gap-3">
                <Button :loading="form.processing">Save the event page</Button>
                <p v-if="form.hasErrors" class="text-late" role="alert">
                    Not saved. Please check the messages above.
                </p>
                <p
                    v-else-if="form.isDirty"
                    class="text-sm text-muted-foreground"
                >
                    Not saved yet.
                </p>
            </div>
        </form>
    </div>
</template>
