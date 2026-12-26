<script setup lang="ts">
import { computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import PageHeader from '@/components/PageHeader.vue';
import TrainingHeader from '@/components/TrainingHeader.vue';
import type { TrainingHeading } from '@/types/otrs';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import SuggestionCombobox from '@/components/SuggestionCombobox.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { Lock, TriangleAlert } from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    index as programmesIndex,
    store as programmeStore,
    update as programmeUpdate,
} from '@/routes/programmes';

interface ProgrammeForEdit {
    id: number;
    name: string;
    location: string | null;
    start_date: string | null;
    end_date: string | null;
    deadline: string | null;
    mode: string | null;
    link: string;
    level: string | null;
    pillar: string;
    status_trng: string | null;
    slots: number | null;
    fee: string;
    target: string | null;
    description: string | null;
    special_event: boolean;
    allow_late_registration: boolean;
    is_published: boolean;
}

const props = defineProps<{
    /** Not sent for a new training. */
    heading?: TrainingHeading;
    programme: ProgrammeForEdit | null;
    /** Registrations linked to this programme by name. Freezes the name at 1. */
    registrations: number;
    nameSuggestions: string[];
    /** `pillars` is empty until its database column exists. */
    vocabulary: {
        modes: string[];
        levels: string[];
        pillars: string[];
        cycles: string[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const isEdit = computed(() => props.programme !== null);
const online = computed(() => form.mode !== 'Face to Face');

/**
 * The name is the ONLY link a registration has to its programme — `participants`
 * has no training_id, it copies the name at registration time. Renaming a
 * programme that has registrations would detach every one of them, so the server
 * refuses it and the field is locked here to say so before anyone types.
 */
const nameLocked = computed(() => isEdit.value && props.registrations > 0);

const ONLINE_LOCATION = 'via Zoom Platform';

const form = useForm({
    name: props.programme?.name ?? '',
    // A new training starts on the first mode, Online.
    location: props.programme?.location ?? ONLINE_LOCATION,
    start_date: props.programme?.start_date ?? '',
    end_date: props.programme?.end_date ?? '',
    deadline: props.programme?.deadline ?? '',
    mode: props.programme?.mode ?? props.vocabulary.modes[0],
    link: props.programme?.link ?? '',
    level: props.programme?.level ?? props.vocabulary.levels[0],
    pillar: props.programme?.pillar ?? '',
    status_trng: props.programme?.status_trng ?? props.vocabulary.cycles[0],
    slots: props.programme?.slots?.toString() ?? '',
    fee: props.programme?.fee ?? '',
    target: props.programme?.target ?? '',
    description: props.programme?.description ?? '',
    special_event: props.programme?.special_event ?? false,
    allow_late_registration: props.programme?.allow_late_registration ?? false,
});

// Only on a change of mode, so opening an older training leaves its location alone.
watch(
    () => form.mode,
    (mode) => {
        if (mode === 'Online') {
            form.location = ONLINE_LOCATION;
        } else if (form.location === ONLINE_LOCATION) {
            form.location = '';
        }
    },
);

/** The office's rule: registration closes one week before the training starts. */
function weekBefore(date: string): string {
    const day = new Date(`${date}T00:00:00Z`);

    if (Number.isNaN(day.getTime())) return '';

    day.setUTCDate(day.getUTCDate() - 7);

    return day.toISOString().slice(0, 10);
}

// Follows the start date until someone sets a different deadline by hand.
watch(
    () => form.start_date,
    (start, previous) => {
        if (form.deadline === '' || form.deadline === weekBefore(previous)) {
            form.deadline = weekBefore(start);
        }
    },
);

const deadlinePassed = computed(
    () =>
        form.deadline !== '' &&
        form.deadline <
            new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' }),
);

function submit() {
    if (props.programme !== null) {
        form.put(programmeUpdate(props.programme.id).url, {
            preserveScroll: true,
        });

        return;
    }

    form.post(programmeStore().url, { preserveScroll: true });
}
</script>

<template>
    <Head :title="isEdit ? 'Edit Training' : 'Add Training'" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader v-if="heading" :heading="heading" />
        <PageHeader
            v-else
            title="Add training"
            text="A new training is saved hidden. Nobody sees it on the website until you select Show in Manage Trainings."
            :back="{
                title: 'Manage Trainings',
                href: programmesIndex().url,
            }"
        />

        <p v-if="isEdit" class="text-muted-foreground">
            {{
                programme?.is_published
                    ? 'This training is shown to the public, so changes appear on the website as soon as you save.'
                    : 'This training is hidden. Saving changes does not show it to the public.'
            }}
        </p>

        <!--
            Stated here, not just in the audit log: a reschedule leaves every
            existing registration holding the dates it was taken under, because
            those rows are the record of what each person signed up for.
        -->
        <Alert v-if="isEdit && registrations > 0">
            <TriangleAlert class="size-4" />
            <AlertTitle>
                {{ registrations.toLocaleString() }} registration(s) are linked
                to this training</AlertTitle
            >
            <AlertDescription>
                They are matched by training name, so the name is locked.
                Changing the dates here does not change the dates stored on
                those registrations — they keep what they were registered under.
            </AlertDescription>
        </Alert>

        <form class="grid gap-6" @submit.prevent="submit">
            <div class="grid items-start gap-6 xl:grid-cols-2">
                <Card
                    ><CardHeader
                        ><CardTitle class="text-base"
                            >What and when</CardTitle
                        ></CardHeader
                    ><CardContent class="grid gap-5 *:min-w-0 sm:grid-cols-2">
                        <div class="grid content-start gap-2 sm:col-span-2">
                            <Label for="name">
                                Name of Training
                                <Lock
                                    v-if="nameLocked"
                                    class="ml-1 inline size-3 text-muted-foreground"
                                />
                            </Label>
                            <!--
                                    Suggestions, not a closed list: 16 of the 90 existing
                                    trainings carry a name that is not in otrs_list_trainings,
                                    so enforcing that table would make them uneditable.
                                -->
                            <SuggestionCombobox
                                id="name"
                                v-model="form.name"
                                :options="nameSuggestions"
                                :disabled="nameLocked"
                                :invalid="!!form.errors.name"
                                empty-text="Not on the list. The name will be saved as typed."
                                required
                            />
                            <p
                                v-if="nameLocked"
                                class="text-sm text-muted-foreground"
                            >
                                Renaming would detach the registrations already
                                made under this name. Create a new training for
                                a renamed course.
                            </p>
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="start_date">Start Date</Label>
                            <Input
                                id="start_date"
                                v-model="form.start_date"
                                type="date"
                                required
                            />
                            <InputError :message="form.errors.start_date" />
                        </div>

                        <div class="grid content-start gap-2">
                            <Label for="end_date">End Date</Label>
                            <Input
                                id="end_date"
                                v-model="form.end_date"
                                type="date"
                                required
                            />
                            <InputError :message="form.errors.end_date" />
                        </div>

                        <div class="grid content-start gap-2">
                            <Label for="mode">Mode of Training</Label>
                            <Select v-model="form.mode">
                                <SelectTrigger id="mode"
                                    ><SelectValue
                                /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="mode in vocabulary.modes"
                                        :key="mode"
                                        :value="mode"
                                    >
                                        {{ mode }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.mode" />
                        </div>

                        <div class="grid content-start gap-2">
                            <Label for="location">Venue or platform</Label>
                            <Input
                                id="location"
                                v-model="form.location"
                                required
                            />
                            <InputError :message="form.errors.location" />
                        </div>
                        <div
                            v-if="online"
                            class="grid content-start gap-2 sm:col-span-2"
                        >
                            <Label for="link">Online link (optional)</Label>
                            <Input
                                id="link"
                                v-model="form.link"
                                type="url"
                                maxlength="254"
                                placeholder="Paste the online link here..."
                                aria-describedby="link-hint"
                            />
                            <p
                                id="link-hint"
                                class="text-sm text-muted-foreground"
                            >
                                Shown in My Trainings only to participants who
                                are Paid or on a Promissory Note, or to everyone
                                registered if the training is free. You can add
                                it later.
                            </p>
                            <InputError :message="form.errors.link" />
                        </div>
                        <div class="grid content-start gap-2 sm:col-span-2">
                            <Label for="description">Description</Label>
                            <Textarea
                                id="description"
                                v-model="form.description"
                                rows="5"
                                required
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="flex items-center gap-2 sm:col-span-2">
                            <Checkbox
                                id="special_event"
                                :model-value="form.special_event"
                                @update:model-value="
                                    (v) => (form.special_event = v === true)
                                "
                            />
                            <Label for="special_event" class="font-normal">
                                Mark as a special event on the website
                            </Label>
                        </div>
                    </CardContent></Card
                >
                <div class="grid gap-6">
                    <Card
                        ><CardHeader
                            ><CardTitle class="text-base"
                                >Registration</CardTitle
                            ></CardHeader
                        ><CardContent
                            class="grid gap-5 *:min-w-0 sm:grid-cols-2"
                        >
                            <div class="grid content-start gap-2 sm:col-span-2">
                                <Label for="deadline"
                                    >Registration Deadline</Label
                                >
                                <Input
                                    id="deadline"
                                    v-model="form.deadline"
                                    type="date"
                                    required
                                />
                                <p class="text-sm text-muted-foreground">
                                    One week before the Start Date, unless you
                                    change it.
                                </p>
                                <InputError :message="form.errors.deadline" />
                                <div class="mt-1 flex items-start gap-2">
                                    <Checkbox
                                        id="allow_late_registration"
                                        class="mt-0.5"
                                        :model-value="
                                            form.allow_late_registration
                                        "
                                        @update:model-value="
                                            (v) =>
                                                (form.allow_late_registration =
                                                    v === true)
                                        "
                                    />
                                    <div class="grid gap-1">
                                        <Label
                                            for="allow_late_registration"
                                            class="font-normal"
                                        >
                                            Allow registration after the
                                            deadline
                                        </Label>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            For management approval.
                                            Registration then stays open until
                                            the Start Date, while slots remain.
                                        </p>
                                    </div>
                                </div>
                                <p
                                    v-if="
                                        deadlinePassed &&
                                        !form.allow_late_registration
                                    "
                                    class="text-sm font-medium text-destructive"
                                >
                                    This deadline has already passed, so
                                    registration is closed.
                                </p>
                            </div>
                            <div class="grid content-start gap-2">
                                <Label for="slots">Slots</Label>
                                <Input
                                    id="slots"
                                    v-model="form.slots"
                                    type="number"
                                    min="1"
                                    required
                                />
                                <InputError :message="form.errors.slots" />
                            </div>

                            <div class="grid content-start gap-2">
                                <Label for="fee">Registration Fee (₱)</Label>
                                <Input
                                    id="fee"
                                    v-model="form.fee"
                                    type="number"
                                    min="0"
                                    step="1"
                                    required
                                />
                                <p class="text-sm text-muted-foreground">
                                    0 for no fee.
                                </p>
                                <InputError :message="form.errors.fee" />
                            </div>

                            <div class="grid content-start gap-2 sm:col-span-2">
                                <Label for="status_trng"
                                    >Status of the Training</Label
                                >
                                <Select v-model="form.status_trng">
                                    <SelectTrigger id="status_trng"
                                        ><SelectValue
                                    /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="cycle in vocabulary.cycles"
                                            :key="cycle"
                                            :value="cycle"
                                        >
                                            {{ cycle }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <!--
                                    Worth spelling out on the form itself: this label is shown
                                    ON a published training and publishes nothing by itself.
                                -->
                                <p class="text-sm text-muted-foreground">
                                    Where the training is in its own cycle. This
                                    does not control whether the public can see
                                    it.
                                </p>
                                <InputError
                                    :message="form.errors.status_trng"
                                />
                            </div> </CardContent
                    ></Card>
                    <Card
                        ><CardHeader
                            ><CardTitle class="text-base"
                                >Who it is for</CardTitle
                            ></CardHeader
                        ><CardContent
                            class="grid gap-5 *:min-w-0 sm:grid-cols-2"
                        >
                            <div class="grid content-start gap-2">
                                <Label for="level">Curriculum Area</Label>
                                <Select v-model="form.level">
                                    <SelectTrigger id="level"
                                        ><SelectValue
                                    /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="level in vocabulary.levels"
                                            :key="level"
                                            :value="level"
                                        >
                                            {{ level }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.level" />
                            </div>

                            <div
                                v-if="vocabulary.pillars.length > 0"
                                class="grid content-start gap-2"
                            >
                                <Label for="pillar">Training Pillar</Label>
                                <Select v-model="form.pillar">
                                    <SelectTrigger id="pillar"
                                        ><SelectValue
                                            placeholder="Select a training pillar"
                                    /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="pillar in vocabulary.pillars"
                                            :key="pillar"
                                            :value="pillar"
                                        >
                                            {{ pillar }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.pillar" />
                            </div>

                            <div class="grid content-start gap-2 sm:col-span-2">
                                <Label for="target">Target Participants</Label>
                                <Textarea
                                    id="target"
                                    v-model="form.target"
                                    rows="3"
                                    required
                                />
                                <InputError :message="form.errors.target" />
                            </div> </CardContent
                    ></Card>
                </div>
            </div>
            <div class="flex flex-wrap gap-3">
                <Button type="submit" size="lg" :disabled="form.processing">{{
                    isEdit ? 'Save changes' : 'Add training'
                }}</Button>
                <Button variant="outline" size="lg" as-child
                    ><Link :href="programmesIndex()">Cancel</Link></Button
                >
            </div>
        </form>
    </div>
</template>
