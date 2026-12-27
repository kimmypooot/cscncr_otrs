<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import DateTile from '@/components/DateTile.vue';
import InputError from '@/components/InputError.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { offered } from '@/routes/my-trainings';
import { destroy, store } from '@/routes/my-trainings/group';
import { formatCount } from '@/lib/utils';

interface Person {
    id: number;
    name: string;
    email: string;
    status: string;
    until: string | null;
}

const props = defineProps<{
    training: {
        id: number;
        name: string;
        start: string | null;
        end: string | null;
        dates: string;
    };
    agency: string;
    /** Slots that can still be reserved. */
    free: number;
    limit: number;
    days: number;
    people: Person[];
}>();

const FIELDS = [
    { key: 'fname', label: 'First name', type: 'text' },
    { key: 'lname', label: 'Last name', type: 'text' },
    { key: 'email', label: 'Email address', type: 'email' },
] as const;

const blank = () => ({ fname: '', lname: '', email: '' });
const form = useForm({ people: [blank()] });
const error = (key: string) => (form.errors as Record<string, string>)[key];

function removeRow(i: number) {
    form.people.splice(i, 1);
    // The messages are numbered by row.
    form.clearErrors();
}

const send = () =>
    form.submit(store(props.training.id), {
        preserveScroll: true,
        onSuccess: () => {
            form.people = [blank()];
        },
    });

const STATUS: Record<string, string> = {
    offered: 'Waiting for them to register',
    registered: 'Registered',
    ended: 'Not registered in time',
    left: 'Released',
};

const releasing = ref<Person | null>(null);
const busy = ref(false);

function release() {
    if (releasing.value === null) return;

    router.delete(destroy(releasing.value.id).url, {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => (releasing.value = null),
    });
}
</script>

<template>
    <Head title="Reserve slots for a group" />
    <PageHeader
        title="Reserve slots for a group"
        :text="agency ? `For ${agency}` : undefined"
        :back="{ title: 'Find a Training', href: offered().url }"
    />

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_320px]">
        <div class="grid min-w-0 gap-6">
            <section
                v-if="people.length"
                class="rounded-2xl border bg-card p-6"
            >
                <h2 class="text-lg font-semibold">Your group</h2>
                <ul class="mt-3 divide-y">
                    <li
                        v-for="person in people"
                        :key="person.id"
                        class="flex flex-wrap items-center gap-x-6 gap-y-2 py-4"
                    >
                        <div class="min-w-0 flex-1 basis-60">
                            <p class="font-semibold wrap-anywhere">
                                {{ person.name }}
                            </p>
                            <p class="wrap-anywhere text-muted-foreground">
                                {{ person.email }}
                            </p>
                        </div>
                        <div>
                            <Badge
                                :variant="
                                    person.status === 'registered'
                                        ? 'default'
                                        : 'secondary'
                                "
                                >{{ STATUS[person.status] }}</Badge
                            >
                            <p
                                v-if="person.status === 'offered'"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Held until {{ person.until }}
                            </p>
                        </div>
                        <Button
                            v-if="person.status === 'offered'"
                            variant="outline"
                            @click="releasing = person"
                            >Release<span class="sr-only">
                                the slot of {{ person.name }}</span
                            ></Button
                        >
                    </li>
                </ul>
            </section>

            <Notice v-if="free === 0"
                >This training has no free slots to reserve right now.</Notice
            >
            <form
                v-else
                class="rounded-2xl border bg-card p-6"
                novalidate
                @submit.prevent="send"
            >
                <h2 class="text-lg font-semibold">Who is attending?</h2>
                <p class="mt-1 max-w-[64ch] text-muted-foreground">
                    Tell each person first that you are giving us their name and
                    email address. Each needs an email address of their own.
                </p>
                <fieldset
                    v-for="(person, i) in form.people"
                    :key="i"
                    class="mt-5 border-t pt-5"
                >
                    <legend class="sr-only">Person {{ i + 1 }}</legend>
                    <div class="flex items-center justify-between gap-4">
                        <span class="font-semibold" aria-hidden="true"
                            >Person {{ i + 1 }}</span
                        >
                        <Button
                            v-if="form.people.length > 1"
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removeRow(i)"
                            ><Trash2 aria-hidden="true" />Remove<span
                                class="sr-only"
                            >
                                person {{ i + 1 }}</span
                            ></Button
                        >
                    </div>
                    <div
                        class="mt-3 grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1.4fr]"
                    >
                        <div
                            v-for="field in FIELDS"
                            :key="field.key"
                            class="grid gap-2"
                            :class="
                                field.key === 'email'
                                    ? 'sm:max-xl:col-span-2'
                                    : ''
                            "
                        >
                            <Label :for="`${field.key}-${i}`">{{
                                field.label
                            }}</Label>
                            <Input
                                :id="`${field.key}-${i}`"
                                v-model="person[field.key]"
                                :type="field.type"
                                maxlength="64"
                                autocomplete="off"
                                :aria-invalid="
                                    !!error(`people.${i}.${field.key}`)
                                "
                                :aria-describedby="`${field.key}-${i}-error`"
                            />
                            <InputError
                                :id="`${field.key}-${i}-error`"
                                :message="error(`people.${i}.${field.key}`)"
                            />
                        </div>
                    </div>
                </fieldset>
                <InputError class="mt-4" :message="error('people')" />
                <div class="mt-6 flex flex-wrap gap-3">
                    <Button size="lg" type="submit" :loading="form.processing"
                        >Reserve
                        {{
                            form.people.length === 1
                                ? '1 slot'
                                : `${form.people.length} slots`
                        }}</Button
                    >
                    <Button
                        v-if="form.people.length < Math.min(limit, free)"
                        size="lg"
                        type="button"
                        variant="outline"
                        @click="form.people.push(blank())"
                        ><Plus aria-hidden="true" />Add another person</Button
                    >
                </div>
            </form>
        </div>

        <aside class="rounded-2xl bg-seal p-6 text-white max-lg:order-first">
            <DateTile :start="training.start" :end="training.end" />
            <h2 class="mt-4 text-lg leading-snug font-semibold wrap-anywhere">
                {{ training.name }}
            </h2>
            <p class="mt-1 text-white/90">{{ training.dates }}</p>
            <p v-if="free" class="mt-1 text-white/90">
                {{ formatCount(free) }} {{ free === 1 ? 'slot' : 'slots' }} left
            </p>
            <h3 class="mt-5 font-semibold">How it works</h3>
            <ol class="mt-2 list-decimal space-y-2 pl-5 text-white/90">
                <li>Enter up to {{ limit }} people.</li>
                <li>We hold a slot for each and email them.</li>
                <li>
                    Each person registers within {{ days }} days, or before
                    registration closes. Slots not used by then are released.
                </li>
                <li>
                    If there is a fee, each person uploads a receipt in their
                    own account.
                </li>
            </ol>
        </aside>
    </div>

    <Dialog
        :open="releasing !== null"
        @update:open="(v) => !v && (releasing = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle
                    >Release the slot of {{ releasing?.name }}?</DialogTitle
                >
                <DialogDescription
                    >Somebody else can then take it. They are not
                    emailed.</DialogDescription
                >
            </DialogHeader>
            <DialogFooter>
                <Button variant="ghost" @click="releasing = null"
                    >Go back</Button
                >
                <Button :loading="busy" @click="release">Release slot</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
