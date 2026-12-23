<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { ArrowLeft, Globe, Lock, TriangleAlert } from '@lucide/vue';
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
    level: string | null;
    status_trng: string | null;
    slots: number | null;
    fee: string;
    target: string | null;
    description: string | null;
    special_event: boolean;
    is_published: boolean;
}

const props = defineProps<{
    programme: ProgrammeForEdit | null;
    /** Registrations linked to this programme by name. Freezes the name at 1. */
    registrations: number;
    nameSuggestions: string[];
    vocabulary: { modes: string[]; levels: string[]; cycles: string[] };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const isEdit = computed(() => props.programme !== null);

/**
 * The name is the ONLY link a registration has to its programme — `participants`
 * has no training_id, it copies the name at registration time. Renaming a
 * programme that has registrations would detach every one of them, so the server
 * refuses it and the field is locked here to say so before anyone types.
 */
const nameLocked = computed(() => isEdit.value && props.registrations > 0);

const form = useForm({
    name: props.programme?.name ?? '',
    location: props.programme?.location ?? '',
    start_date: props.programme?.start_date ?? '',
    end_date: props.programme?.end_date ?? '',
    deadline: props.programme?.deadline ?? '',
    mode: props.programme?.mode ?? props.vocabulary.modes[0],
    level: props.programme?.level ?? props.vocabulary.levels[0],
    status_trng: props.programme?.status_trng ?? props.vocabulary.cycles[0],
    slots: props.programme?.slots?.toString() ?? '',
    fee: props.programme?.fee ?? '',
    target: props.programme?.target ?? '',
    description: props.programme?.description ?? '',
    special_event: props.programme?.special_event ?? false,
});

function submit() {
    if (props.programme !== null) {
        form.put(programmeUpdate(props.programme.id).url, { preserveScroll: true });

        return;
    }

    form.post(programmeStore().url, { preserveScroll: true });
}
</script>

<template>
    <Head :title="isEdit ? 'Edit Training' : 'Add Training'" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Button variant="ghost" size="sm" class="self-start" as-child>
            <Link :href="programmesIndex()">
                <ArrowLeft class="size-4" />
                Back to Manage Trainings
            </Link>
        </Button>

        <Card class="max-w-6xl">
            <CardHeader>
                <CardTitle class="flex items-center gap-2">
                    {{ isEdit ? 'Edit Training' : 'Add Training' }}
                    <Badge v-if="programme?.is_published" class="ml-1">
                        <Globe class="size-3" />
                        Displayed to the public
                    </Badge>
                </CardTitle>
                <CardDescription>
                    <template v-if="isEdit">
                        Saving changes does not publish or withdraw anything — the public
                        register is controlled from the training list.
                    </template>
                    <template v-else>
                        A new training is saved unpublished. Nothing appears on the public
                        register until you publish it from the training list.
                    </template>
                </CardDescription>
            </CardHeader>

            <CardContent>
                <!--
                    Stated here, not just in the audit log: a reschedule leaves every
                    existing registration holding the dates it was taken under, because
                    those rows are the record of what each person signed up for.
                -->
                <Alert v-if="isEdit && registrations > 0" class="mb-5">
                    <TriangleAlert class="size-4" />
                    <AlertTitle>
                        {{ registrations.toLocaleString() }} registration(s) are linked to
                        this training
                    </AlertTitle>
                    <AlertDescription>
                        They are matched by training name, so the name is locked. Changing
                        the dates here does not change the dates stored on those
                        registrations — they keep what they were registered under.
                    </AlertDescription>
                </Alert>

                <form class="flex flex-col gap-5" @submit.prevent="submit">
                    <!-- Same two columns and order as the legacy Edit Training window. -->
                    <div class="grid items-start gap-x-8 gap-y-5 lg:grid-cols-2">
                        <div class="flex flex-col gap-5">
                            <div class="grid gap-2">
                                <Label for="name">
                                    Name of Training
                                    <Lock v-if="nameLocked" class="ml-1 inline size-3 text-muted-foreground" />
                                </Label>
                                <Input
                                    id="name"
                                    v-model="form.name"
                                    list="programme-name-suggestions"
                                    :disabled="nameLocked"
                                    required
                                />
                                <!--
                                    Suggestions, not a closed list: 16 of the 90 existing
                                    trainings carry a name that is not in otrs_list_trainings,
                                    so enforcing that table would make them uneditable.
                                -->
                                <datalist id="programme-name-suggestions">
                                    <option v-for="name in nameSuggestions" :key="name" :value="name" />
                                </datalist>
                                <p v-if="nameLocked" class="text-xs text-muted-foreground">
                                    Renaming would detach the registrations already made under this
                                    name. Create a new training for a renamed course.
                                </p>
                                <InputError :message="form.errors.name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="location">Location</Label>
                                <Input id="location" v-model="form.location" required />
                                <InputError :message="form.errors.location" />
                            </div>
                            <div class="grid items-start gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="start_date">Start Date</Label>
                                    <Input id="start_date" v-model="form.start_date" type="date" required />
                                    <InputError :message="form.errors.start_date" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="end_date">End Date</Label>
                                    <Input id="end_date" v-model="form.end_date" type="date" required />
                                    <InputError :message="form.errors.end_date" />
                                </div>
                            </div>
                            <div class="grid items-start gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="mode">Mode of Training</Label>
                                    <Select v-model="form.mode">
                                        <SelectTrigger id="mode"><SelectValue /></SelectTrigger>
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
                                <div class="grid gap-2">
                                    <Label for="fee">Registration Fee (₱)</Label>
                                    <Input id="fee" v-model="form.fee" type="number" min="0" step="1" required />
                                    <p class="text-xs text-muted-foreground">0 for no fee.</p>
                                    <InputError :message="form.errors.fee" />
                                </div>
                            </div>
                            <div class="grid gap-2">
                                <Label for="status_trng">Status of the Training</Label>
                                <Select v-model="form.status_trng">
                                    <SelectTrigger id="status_trng"><SelectValue /></SelectTrigger>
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
                                <p class="text-xs text-muted-foreground">
                                    Where the training is in its own cycle. This does not
                                    control whether the public can see it.
                                </p>
                                <InputError :message="form.errors.status_trng" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="deadline">Registration Deadline</Label>
                                <Input id="deadline" v-model="form.deadline" type="date" required />
                                <InputError :message="form.errors.deadline" />
                            </div>
                        </div>
                        <div class="flex flex-col gap-5">
                            <div class="grid gap-2">
                                <Label for="target">Target Participants</Label>
                                <Textarea id="target" v-model="form.target" rows="5" required />
                                <InputError :message="form.errors.target" />
                            </div>
                            <div class="grid items-start gap-4 sm:grid-cols-[3fr_1fr]">
                                <div class="grid gap-2">
                                    <Label for="level">Curriculum Area</Label>
                                    <Select v-model="form.level">
                                        <SelectTrigger id="level"><SelectValue /></SelectTrigger>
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
                                <div class="grid gap-2">
                                    <Label for="slots">Slots</Label>
                                    <Input id="slots" v-model="form.slots" type="number" min="1" required />
                                    <InputError :message="form.errors.slots" />
                                </div>
                            </div>
                            <div class="grid gap-2">
                                <Label for="description">Description</Label>
                                <Textarea id="description" v-model="form.description" rows="8" required />
                                <InputError :message="form.errors.description" />
                            </div>
                            <div class="flex items-center gap-2">
                                <Checkbox
                                    id="special_event"
                                    :model-value="form.special_event"
                                    @update:model-value="(v) => (form.special_event = v === true)"
                                />
                                <Label for="special_event" class="font-normal">
                                    Flag as a special event on the public register
                                </Label>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2">
                        <Button variant="outline" as-child>
                            <Link :href="programmesIndex()">Cancel</Link>
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{ isEdit ? 'Save Changes' : 'Add Training' }}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
