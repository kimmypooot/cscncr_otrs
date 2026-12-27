<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import ListCard from '@/components/ListCard.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import DataPagination from '@/components/DataPagination.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import { show, store } from '@/routes/certificate-lists';

const props = defineProps<{
    types: {
        value: string;
        label: string;
        modes: string[];
        notReady: string | null;
    }[];
    modes: string[];
    hourTypes: string[];
    batches: {
        data: {
            id: number;
            label: string;
            training: string;
            dates: string;
            issuedBy: string;
            issuedOn: string | null;
            count: number;
        }[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const form = useForm({
    training_name: '',
    starts_on: '',
    ends_on: '',
    mode: props.modes[0],
    venue: '',
    type: props.types[0].value,
    hours: '',
    hour_type: props.hourTypes[0],
    people: '',
});

/** Shown before issuing: a certificate cannot be withdrawn, and a pasted header row would become one. */
const confirming = ref(false);
const people = computed(() =>
    form.people
        .split(/\r\n|\r|\n/)
        .filter((line) => line.trim())
        .map((line) => line.split(/[\t|]/).map((part) => part.trim())),
);
const names = computed(() => people.value.map((person) => person[0]));

function issue() {
    confirming.value = false;
    form.post(store().url, { preserveScroll: 'errors' });
}

const offered = computed(() =>
    props.types.filter((type) => type.modes.includes(form.mode)),
);

const notReady = computed(
    () =>
        props.types.find((type) => type.value === form.type)?.notReady ?? null,
);

watch(offered, (types) => {
    if (!types.some((type) => type.value === form.type))
        form.type = types[0].value;
});
watch(
    () => form.starts_on,
    (start) => {
        if (!form.ends_on || form.ends_on < start) form.ends_on = start;
    },
);
</script>

<template>
    <Head title="Certificates for non-registrants" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Certificates for non-registrants"
            text="For people who are not registered in OTRS. Copy their names from Excel and paste them here. For a training in OTRS, open its Certificates page instead."
        />

        <Notice>
            OTRS has no payment or attendance record for these people, so please
            check both before you issue. These certificates can be downloaded
            but not emailed.
        </Notice>
        <Notice v-if="notReady" tone="warning">{{ notReady }}</Notice>

        <form
            class="grid items-start gap-6 xl:grid-cols-2"
            @submit.prevent="confirming = true"
        >
            <Card>
                <CardHeader
                    ><CardTitle class="text-base"
                        >1. The training</CardTitle
                    ></CardHeader
                >
                <CardContent class="grid gap-5 sm:grid-cols-2">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="training_name">Training</Label>
                        <Input
                            id="training_name"
                            v-model="form.training_name"
                            maxlength="254"
                            required
                        />
                        <InputError :message="form.errors.training_name" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="starts_on">First day</Label>
                        <Input
                            id="starts_on"
                            v-model="form.starts_on"
                            type="date"
                            required
                        />
                        <InputError :message="form.errors.starts_on" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="ends_on">Last day</Label>
                        <Input
                            id="ends_on"
                            v-model="form.ends_on"
                            type="date"
                            :min="form.starts_on"
                            required
                        />
                        <InputError :message="form.errors.ends_on" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="mode">Mode</Label>
                        <NativeSelect
                            id="mode"
                            v-model="form.mode"
                            class="w-full"
                        >
                            <option v-for="m in modes" :key="m" :value="m">
                                {{ m }}
                            </option>
                        </NativeSelect>
                        <InputError :message="form.errors.mode" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="venue">Venue or platform</Label>
                        <Input
                            id="venue"
                            v-model="form.venue"
                            maxlength="254"
                            required
                        />
                        <InputError :message="form.errors.venue" />
                    </div>
                    <div class="grid content-start gap-2 sm:col-span-2">
                        <Label for="type">Format</Label>
                        <NativeSelect
                            id="type"
                            v-model="form.type"
                            class="w-full"
                        >
                            <option
                                v-for="type in offered"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </option>
                        </NativeSelect>
                        <InputError :message="form.errors.type" />
                    </div>
                    <template v-if="form.type !== 'appearance'">
                        <div class="grid content-start gap-2">
                            <Label for="hours">Training hours</Label>
                            <Input
                                id="hours"
                                v-model="form.hours"
                                type="number"
                                min="1"
                                max="999"
                                required
                            />
                            <InputError :message="form.errors.hours" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="hour_type">Level</Label>
                            <NativeSelect
                                id="hour_type"
                                v-model="form.hour_type"
                                class="w-full"
                            >
                                <option
                                    v-for="type in hourTypes"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ type }}
                                </option>
                            </NativeSelect>
                            <InputError :message="form.errors.hour_type" />
                        </div>
                    </template>
                </CardContent>
            </Card>
            <Card>
                <CardHeader
                    ><CardTitle class="text-base"
                        >2. The people</CardTitle
                    ></CardHeader
                >
                <CardContent class="grid gap-5">
                    <div class="grid gap-2">
                        <Label for="people">Names</Label>
                        <Textarea
                            id="people"
                            v-model="form.people"
                            rows="8"
                            required
                            aria-describedby="people-hint"
                            placeholder="Juan D. Santos | Records Officer II | Department of Health"
                        />
                        <p
                            id="people-hint"
                            class="text-sm text-muted-foreground"
                        >
                            One person on each line, up to 200: name, position
                            and agency. Paste three columns from Excel, or
                            separate them with |. Names are printed as typed, in
                            capital letters.
                        </p>
                        <InputError :message="form.errors.people" />
                    </div>
                    <div v-if="people.length" role="status">
                        <h3 class="mb-2 font-semibold">
                            {{ people.length }}
                            {{ people.length === 1 ? 'person' : 'people' }}
                            found
                        </h3>
                        <ul class="divide-y rounded-lg border px-4">
                            <li
                                v-for="(person, i) in people.slice(0, 5)"
                                :key="i"
                                class="py-2.5"
                            >
                                <b class="font-semibold">{{ person[0] }}</b>
                                <span
                                    class="block text-sm text-muted-foreground"
                                    >{{
                                        person
                                            .slice(1)
                                            .filter(Boolean)
                                            .join(', ') ||
                                        'No position or agency'
                                    }}</span
                                >
                            </li>
                            <li
                                v-if="people.length > 5"
                                class="py-2.5 text-muted-foreground"
                            >
                                and {{ people.length - 5 }} more
                            </li>
                        </ul>
                    </div>
                    <div>
                        <Button
                            type="submit"
                            size="lg"
                            :loading="form.processing"
                            :disabled="!people.length"
                            >Check and issue</Button
                        >
                    </div>
                </CardContent>
            </Card>
        </form>

        <ListCard>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Issued before</TableHead>
                        <TableHead class="max-lg:hidden">Format</TableHead>
                        <TableHead class="max-lg:hidden">Issued by</TableHead>
                        <TableHead class="text-right">People</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody :columns="5">
                    <TableEmpty v-if="!batches.data.length" :colspan="5"
                        ><EmptyState
                            title="Nothing has been issued from a list yet"
                    /></TableEmpty>
                    <TableRow v-for="b in batches.data" :key="b.id">
                        <TableCell>
                            <b class="font-semibold">{{ b.training }}</b>
                            <span class="block text-sm text-muted-foreground">{{
                                b.dates
                            }}</span>
                        </TableCell>
                        <TableCell class="max-lg:hidden">{{
                            b.label
                        }}</TableCell>
                        <TableCell class="max-lg:hidden"
                            >{{ b.issuedBy }}, {{ b.issuedOn }}</TableCell
                        >
                        <TableCell class="text-right tabular-nums">{{
                            b.count
                        }}</TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="show(b.id)"
                                    :aria-label="'Open ' + b.training"
                                    >Open</Link
                                >
                            </Button>
                        </TableCell>
                    </TableRow>
                </ListBody>
            </Table>
            <template v-if="batches.total" #footer
                ><DataPagination :meta="batches" unit="list"
            /></template>
        </ListCard>

        <Dialog v-model:open="confirming">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Issue {{ names.length }} certificate(s)?</DialogTitle
                    >
                    <DialogDescription>
                        Please check these details. Certificates can be
                        corrected later, but not withdrawn.
                    </DialogDescription>
                </DialogHeader>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-muted-foreground">Training</dt>
                    <dd>{{ form.training_name }}</dd>
                    <dt class="text-muted-foreground">Dates</dt>
                    <dd>{{ form.starts_on }} to {{ form.ends_on }}</dd>
                    <dt class="text-muted-foreground">Mode and venue</dt>
                    <dd>{{ form.mode }}, {{ form.venue }}</dd>
                    <dt class="text-muted-foreground">First names</dt>
                    <dd>
                        {{ names.slice(0, 3).join('; ')
                        }}{{ names.length > 3 ? '; …' : '' }}
                    </dd>
                </dl>
                <DialogFooter>
                    <Button variant="outline" @click="confirming = false"
                        >Go Back</Button
                    >
                    <Button @click="issue">Issue Certificates</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
