<script setup lang="ts">
import { nextTick } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, Plus } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import PhotoField from '@/components/landing/PhotoField.vue';
import RowButtons from '@/components/landing/RowButtons.vue';
import SectionCard from '@/components/landing/SectionCard.vue';
import TextField from '@/components/landing/TextField.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { dashboard, home } from '@/routes';
import { restore, update } from '@/routes/landing-page';
import type { LandingContent, LinkIcon } from '@/types/landing';

type Section = keyof LandingContent;

const props = defineProps<{ content: LandingContent; changed: Section[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});

/** Rows have no id of their own, and a photo must stay with its row when moved. */
let made = 0;
const row = <T extends object>(values: T) => ({ ...values, key: ++made });

const values = {
    hero: () => {
        const { photo, ...words } = props.content.hero;

        return { ...words, src: photo, file: null as File | null };
    },
    steps: () => ({
        ...props.content.steps,
        items: props.content.steps.items.map((item) => ({ ...item })),
    }),
    links: () => ({
        ...props.content.links,
        items: props.content.links.items.map(row),
    }),
    announcements: () => ({
        ...props.content.announcements,
        photos: props.content.announcements.photos.map((photo) =>
            row({ ...photo, file: null as File | null }),
        ),
    }),
    about: () => {
        const { photo, ...words } = props.content.about;

        return { ...words, src: photo, file: null as File | null };
    },
};

const hero = useForm(values.hero());
const steps = useForm(values.steps());
const links = useForm(values.links());
const announcements = useForm(values.announcements());
const about = useForm(values.about());
const forms = { hero, steps, links, announcements, about };

/** What the server kept, the addresses of new photos included. */
async function refresh(section: Section) {
    await nextTick();
    // The five forms differ only in their fields.
    const form = forms[section] as typeof hero;
    Object.assign(form, values[section]());
    form.defaults();
    form.clearErrors();
}

const save = (section: Section) =>
    forms[section].post(update(section).url, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => refresh(section),
    });

const putBack = (section: Section) =>
    router.delete(restore(section).url, {
        preserveScroll: true,
        onSuccess: () => refresh(section),
    });

const card = (section: Section) => ({
    changed: props.changed.includes(section),
    dirty: forms[section].isDirty,
    processing: forms[section].processing,
    failed: forms[section].hasErrors,
    onSave: () => save(section),
    onRestore: () => putBack(section),
});

/** Errors inside a list are named by place, as in "items.2.url". */
const error = (section: Section, field: string) =>
    (forms[section].errors as Record<string, string | undefined>)[field];

const ICONS: Record<LinkIcon, string> = {
    file: 'File',
    form: 'Form',
    calendar: 'Calendar',
    receipt: 'Receipt',
};

const LINK_HINT =
    'Paste the whole address, starting with https://. For a Google Drive file, set it so anyone with the link can view it.';

const addLink = () =>
    links.items.push(row({ icon: 'file', title: '', text: '', url: '' }));
const addPhoto = () =>
    announcements.photos.push(
        row({ src: '', alt: '', file: null as File | null }),
    );
</script>

<template>
    <Head title="Landing page" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Landing page"
            text="The words and photos on the public home page. Each section is saved on its own, and changes show at once."
        >
            <Button variant="outline" as-child>
                <a :href="home().url" target="_blank" rel="noopener"
                    ><ExternalLink aria-hidden="true" />View landing page</a
                >
            </Button>
        </PageHeader>

        <div class="max-w-4xl space-y-6">
            <SectionCard
                title="Top of the page"
                text="The first thing visitors see. The photo is shown under a blue and red tint."
                v-bind="card('hero')"
            >
                <TextField
                    id="hero-welcome"
                    v-model="hero.welcome"
                    label="Small line above the title"
                    :max="120"
                    :error="hero.errors.welcome"
                />
                <TextField
                    id="hero-title"
                    v-model="hero.title"
                    label="Title"
                    :max="120"
                    :error="hero.errors.title"
                />
                <TextField
                    id="hero-text"
                    v-model="hero.text"
                    label="Text"
                    :max="400"
                    :rows="2"
                    :error="hero.errors.text"
                />
                <PhotoField
                    id="hero-photo"
                    v-model="hero.file"
                    :src="hero.src"
                    :error="hero.errors.file ?? hero.errors.src"
                />
            </SectionCard>

            <SectionCard
                title="Steps and video"
                text="The four steps from registering to the certificate, and the words beside the video."
                v-bind="card('steps')"
            >
                <TextField
                    id="steps-heading"
                    v-model="steps.heading"
                    label="Heading"
                    :max="120"
                    :error="steps.errors.heading"
                />
                <TextField
                    id="steps-text"
                    v-model="steps.text"
                    label="Text"
                    :max="400"
                    :error="steps.errors.text"
                />
                <fieldset
                    v-for="(step, i) in steps.items"
                    :key="i"
                    class="grid gap-4 rounded-lg border p-4"
                >
                    <legend class="px-1 font-semibold">Step {{ i + 1 }}</legend>
                    <TextField
                        :id="`step-${i}-title`"
                        v-model="step.title"
                        label="Title"
                        :max="120"
                        :error="error('steps', `items.${i}.title`)"
                    />
                    <TextField
                        :id="`step-${i}-text`"
                        v-model="step.text"
                        label="Text"
                        :max="400"
                        :rows="2"
                        :error="error('steps', `items.${i}.text`)"
                    />
                </fieldset>
                <TextField
                    id="video-heading"
                    v-model="steps.video_heading"
                    label="Heading beside the video"
                    :max="120"
                    :error="steps.errors.video_heading"
                />
                <TextField
                    id="video-text"
                    v-model="steps.video_text"
                    label="Text beside the video"
                    hint="Leave an empty line between paragraphs."
                    :max="3000"
                    :rows="5"
                    :error="steps.errors.video_text"
                />
            </SectionCard>

            <SectionCard
                title="Forms and guides"
                text="The list of links, such as the training calendar and the letter invites."
                v-bind="card('links')"
            >
                <TextField
                    id="links-heading"
                    v-model="links.heading"
                    label="Heading"
                    :max="120"
                    :error="links.errors.heading"
                />
                <fieldset
                    v-for="(link, i) in links.items"
                    :key="link.key"
                    class="grid gap-4 rounded-lg border p-4"
                >
                    <legend class="sr-only">Link {{ i + 1 }}</legend>
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div class="grid gap-2">
                            <Label :for="`link-${link.key}-icon`">Icon</Label>
                            <NativeSelect
                                :id="`link-${link.key}-icon`"
                                v-model="link.icon"
                            >
                                <option
                                    v-for="(label, icon) in ICONS"
                                    :key="icon"
                                    :value="icon"
                                >
                                    {{ label }}
                                </option>
                            </NativeSelect>
                        </div>
                        <RowButtons
                            v-model="links.items"
                            :index="i"
                            :name="link.title || `link ${i + 1}`"
                        />
                    </div>
                    <TextField
                        :id="`link-${link.key}-title`"
                        v-model="link.title"
                        label="Title"
                        :max="120"
                        :error="error('links', `items.${i}.title`)"
                    />
                    <TextField
                        :id="`link-${link.key}-text`"
                        v-model="link.text"
                        label="Text (optional)"
                        optional
                        :max="400"
                        :error="error('links', `items.${i}.text`)"
                    />
                    <TextField
                        :id="`link-${link.key}-url`"
                        v-model="link.url"
                        label="Link"
                        :hint="LINK_HINT"
                        :max="1000"
                        :error="error('links', `items.${i}.url`)"
                    />
                </fieldset>
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="links.items.length >= 12"
                        @click="addLink"
                        ><Plus aria-hidden="true" />Add a link</Button
                    >
                </div>
            </SectionCard>

            <SectionCard
                title="Announcements"
                text="Pictures visitors can select to enlarge. With no pictures, this section is hidden."
                v-bind="card('announcements')"
            >
                <TextField
                    id="announcements-heading"
                    v-model="announcements.heading"
                    label="Heading"
                    :max="120"
                    :error="announcements.errors.heading"
                />
                <TextField
                    id="announcements-text"
                    v-model="announcements.text"
                    label="Text"
                    hint="How to enlarge a picture and whom to email are added after this."
                    :max="400"
                    :rows="2"
                    :error="announcements.errors.text"
                />
                <fieldset
                    v-for="(photo, i) in announcements.photos"
                    :key="photo.key"
                    class="grid gap-4 rounded-lg border p-4"
                >
                    <legend class="sr-only">Picture {{ i + 1 }}</legend>
                    <div class="flex items-center justify-between gap-3">
                        <b>Picture {{ i + 1 }}</b>
                        <RowButtons
                            v-model="announcements.photos"
                            :index="i"
                            :name="`picture ${i + 1}`"
                        />
                    </div>
                    <PhotoField
                        :id="`photo-${photo.key}`"
                        v-model="photo.file"
                        :src="photo.src"
                        :error="
                            error('announcements', `photos.${i}.file`) ??
                            error('announcements', `photos.${i}.src`)
                        "
                    />
                    <TextField
                        :id="`photo-${photo.key}-alt`"
                        v-model="photo.alt"
                        label="Description"
                        hint="What the picture says, for people who cannot see it."
                        :max="300"
                        :rows="2"
                        :error="error('announcements', `photos.${i}.alt`)"
                    />
                </fieldset>
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="announcements.photos.length >= 8"
                        @click="addPhoto"
                        ><Plus aria-hidden="true" />Add a picture</Button
                    >
                </div>
            </SectionCard>

            <SectionCard
                title="About CSC NCR"
                text="The last section, with one photo."
                v-bind="card('about')"
            >
                <TextField
                    id="about-heading"
                    v-model="about.heading"
                    label="Heading"
                    :max="120"
                    :error="about.errors.heading"
                />
                <TextField
                    id="about-text"
                    v-model="about.text"
                    label="Text"
                    hint="Leave an empty line between paragraphs."
                    :max="3000"
                    :rows="9"
                    :error="about.errors.text"
                />
                <TextField
                    id="about-points"
                    v-model="about.points"
                    label="Points with a check mark (optional)"
                    hint="One on each line."
                    optional
                    :max="2000"
                    :rows="4"
                    :error="about.errors.points"
                />
                <PhotoField
                    id="about-photo"
                    v-model="about.file"
                    :src="about.src"
                    :error="about.errors.file ?? about.errors.src"
                />
                <TextField
                    id="about-alt"
                    v-model="about.alt"
                    label="Description of the photo"
                    hint="For people who cannot see it."
                    :max="300"
                    :error="about.errors.alt"
                />
            </SectionCard>
        </div>
    </div>
</template>
