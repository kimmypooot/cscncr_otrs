<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import TrainingHeader from '@/components/TrainingHeader.vue';
import type { TrainingHeading } from '@/types/otrs';
import ListCard from '@/components/ListCard.vue';
import Notice from '@/components/Notice.vue';
import CertificateActions from '@/components/CertificateActions.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DataPagination from '@/components/DataPagination.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Award, FileCheck2 } from '@lucide/vue';
import { statusVariant } from '@/lib/status';
import { dashboard } from '@/routes';
import {
    download as certificateDownload,
    file as certificateFile,
    generate as certificatesGenerate,
    index as certificatesIndex,
    store as certificateStore,
} from '@/routes/certificates';
import { show as participantShow } from '@/routes/participants';

interface EligibleParticipant {
    id: number;
    name: string;
    office: string;
    officeLabel: string;
    payment: string;
    held: boolean;
    earlier: boolean;
    certificates: { id: number; label: string; number: string | null }[];
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    heading: TrainingHeading;
    training: {
        id: number;
        name: string;
        dateRange: string;
        level: string | null;
    };
    participants: Paginated<EligibleParticipant>;
    filters: { q: string };
    types: { value: string; label: string; notReady: string | null }[];
    venue: string;
    hourTypes: string[];
    unfinishedOutputs: { name: string; days: string }[];
    unfinishedEvaluations: { name: string; days: string }[];
    canIssue: boolean;
    officeLabel: string;
}>();

/*
 * What a certificate needs that the participant's record does not hold. The level defaults to the
 * programme's own, so the wording matches what was actually run.
 */
/**
 * `participant` is not a form field, but the server returns errors keyed to it
 * (an ineligible or out-of-office participant), so the error bag must admit it.
 */
type CertificateForm = {
    type: string;
    venue: string;
    hours: string;
    hour_type: string;
    participant?: string;
};

const form = useForm<CertificateForm>({
    type: props.types[0].value,
    venue: props.venue,
    hours: '',
    hour_type:
        props.training.level && props.hourTypes.includes(props.training.level)
            ? props.training.level
            : props.hourTypes[0],
});

const page = usePage();
const type = computed(() =>
    props.types.find((type) => type.value === form.type),
);
const typeLabel = computed(() => type.value?.label);
/** Each format has its own signatory, so one can be ready before another. */
const notReady = computed(() => type.value?.notReady ?? null);
const pageIds = computed(() =>
    props.participants.data.flatMap((row) => row.certificates.map((c) => c.id)),
);
const selectedIds = ref<number[]>([]);

const search = ref(props.filters.q);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        // Nothing stays selected that the search has hidden.
        selectedIds.value = [];
        router.get(
            certificatesIndex(props.training.id).url,
            { q: search.value || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
});

/** An Appearance waits for no payment. */
const isHeld = (row: EligibleParticipant) =>
    row.held && form.type !== 'appearance';
const holds = (row: EligibleParticipant) =>
    row.certificates.some((c) => c.label === typeLabel.value);

function tick(id: number, on: boolean | 'indeterminate') {
    selectedIds.value = selectedIds.value.filter((other) => other !== id);
    if (on === true) selectedIds.value.push(id);
}

/** Whose button is working. Null is the one for everyone. */
const issuing = ref<number | null>(null);

function issueAll() {
    issuing.value = null;
    form.post(certificatesGenerate(props.training.id).url, {
        preserveScroll: (page) => !Object.keys(page.props.errors).length,
    });
}

function issueOne(participantId: number) {
    issuing.value = participantId;
    form.post(certificateStore(participantId).url, {
        preserveScroll: (page) => !Object.keys(page.props.errors).length,
    });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head :title="'Certificates — ' + training.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader :heading="heading" />

        <p class="flex flex-wrap justify-between gap-x-6">
            <span class="text-muted-foreground"
                >Only people recorded as having completed this training are
                listed.</span
            >
            <span class="tabular-nums"
                >{{ officeLabel }}:
                {{ participants.total.toLocaleString() }} completed</span
            >
        </p>

        <Notice>
            Certificates are on hold until a participant is marked Paid, except
            a Certificate of Appearance or a free training. A promissory note
            does not count as payment.
        </Notice>

        <Notice v-if="notReady" tone="warning">{{ notReady }}</Notice>

        <Notice v-if="unfinishedOutputs.length">
            <details>
                <summary class="cursor-pointer">
                    People on this list with outputs missing or not approved:
                    {{ unfinishedOutputs.length }}. Certificates can still be
                    issued.
                </summary>
                <ul class="mt-2 list-disc pl-5">
                    <li v-for="(p, i) in unfinishedOutputs" :key="i">
                        {{ p.name }}: {{ p.days }}
                    </li>
                </ul>
            </details>
        </Notice>

        <Notice v-if="unfinishedEvaluations.length">
            <details>
                <summary class="cursor-pointer">
                    People on this list who have not evaluated the Subject
                    Matter Experts:
                    {{ unfinishedEvaluations.length }}. Certificates can still
                    be issued.
                </summary>
                <ul class="mt-2 list-disc pl-5">
                    <li v-for="(p, i) in unfinishedEvaluations" :key="i">
                        {{ p.name }}: {{ p.days }}
                    </li>
                </ul>
            </details>
        </Notice>

        <Card v-if="canIssue">
            <CardHeader>
                <CardTitle class="text-base">Issue certificates</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap items-start gap-4">
                <div class="grid gap-2">
                    <Label for="type">Format</Label>
                    <Select v-model="form.type">
                        <SelectTrigger id="type" class="w-72">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="type in types"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.type" />
                </div>

                <div class="grid gap-2">
                    <Label for="venue">Venue or platform</Label>
                    <Input
                        id="venue"
                        v-model="form.venue"
                        maxlength="254"
                        class="w-72"
                    />
                    <InputError :message="form.errors.venue" />
                </div>

                <div v-if="form.type !== 'appearance'" class="grid gap-2">
                    <Label for="hours">Training hours</Label>
                    <Input
                        id="hours"
                        v-model="form.hours"
                        type="number"
                        min="1"
                        max="999"
                        class="w-32"
                        placeholder="24"
                    />
                    <p
                        v-if="form.errors.hours"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.hours }}
                    </p>
                </div>

                <div v-if="form.type !== 'appearance'" class="grid gap-2">
                    <Label for="hour_type">Level</Label>
                    <Select v-model="form.hour_type">
                        <SelectTrigger id="hour_type" class="w-64">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="type in hourTypes"
                                :key="type"
                                :value="type"
                            >
                                {{ type }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="form.errors.hour_type"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.hour_type }}
                    </p>
                </div>

                <Button
                    class="self-end"
                    :loading="form.processing && issuing === null"
                    :disabled="
                        form.processing ||
                        notReady !== null ||
                        participants.data.length === 0
                    "
                    @click="issueAll"
                >
                    <Award aria-hidden="true" />Issue to everyone without one
                </Button>
            </CardContent>
        </Card>

        <InputError :message="form.errors.participant" />

        <ListCard
            v-model:search="search"
            placeholder="Name, email, agency or OR No."
            label="Search participants"
        >
            <template #tools>
                <div class="sm:ml-auto">
                    <CertificateActions
                        :selected-ids="selectedIds"
                        :can-issue="canIssue"
                        :hour-types="hourTypes"
                        @done="selectedIds = []"
                    />
                    <InputError :message="page.props.errors.ids" />
                </div>
            </template>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead class="max-lg:hidden">Payment</TableHead>
                        <TableHead>
                            <span class="flex items-center gap-2">
                                <Checkbox
                                    :disabled="!pageIds.length"
                                    :model-value="
                                        pageIds.length > 0 &&
                                        selectedIds.length === pageIds.length
                                    "
                                    aria-label="Select every certificate on this page"
                                    @update:model-value="
                                        (v) =>
                                            (selectedIds =
                                                v === true ? [...pageIds] : [])
                                    "
                                />
                                Certificate
                            </span>
                        </TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody :columns="4">
                    <TableEmpty
                        v-if="participants.data.length === 0"
                        :colspan="4"
                        ><EmptyState
                            :kind="filters.q ? 'search' : 'nothing'"
                            :title="
                                filters.q
                                    ? 'No one matches that search'
                                    : 'Nobody has completed this training yet'
                            "
                            :text="
                                filters.q
                                    ? undefined
                                    : 'Nobody on this training is recorded as having completed it yet.'
                            "
                            ><Button
                                v-if="filters.q"
                                variant="outline"
                                @click="search = ''"
                                >Clear search</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow v-for="row in participants.data" :key="row.id">
                        <TableCell>
                            <b class="font-semibold">{{ row.name }}</b>
                            <span
                                class="block text-sm text-muted-foreground"
                                :title="row.officeLabel"
                                >{{ row.office || '—' }}</span
                            >
                        </TableCell>
                        <TableCell class="max-lg:hidden">
                            <Badge
                                v-if="row.payment"
                                :variant="statusVariant(row.payment)"
                                >{{ row.payment }}</Badge
                            >
                            <template v-else>—</template>
                        </TableCell>
                        <TableCell>
                            <span
                                v-if="holds(row)"
                                class="flex items-center gap-1.5 font-medium text-ok"
                                ><FileCheck2
                                    class="size-4"
                                    aria-hidden="true"
                                />Issued</span
                            >
                            <span
                                v-else-if="isHeld(row)"
                                class="text-muted-foreground"
                                >On hold until paid</span
                            >
                            <span v-else>{{
                                row.earlier
                                    ? 'Earlier format only'
                                    : 'Ready to issue'
                            }}</span>
                            <ul
                                v-if="row.certificates.length || row.earlier"
                                class="mt-1.5 flex flex-col gap-1.5"
                            >
                                <li
                                    v-for="c in row.certificates"
                                    :key="c.id"
                                    class="flex items-center gap-2"
                                >
                                    <Checkbox
                                        :model-value="
                                            selectedIds.includes(c.id)
                                        "
                                        :aria-label="`Select ${c.label} for ${row.name}`"
                                        @update:model-value="
                                            (v) => tick(c.id, v)
                                        "
                                    />
                                    <a
                                        :href="certificateFile(c.id).url"
                                        target="_blank"
                                        rel="noopener"
                                        class="text-primary underline-offset-4 hover:underline"
                                        >{{ c.label }} {{ c.number }}</a
                                    >
                                </li>
                                <li v-if="row.earlier">
                                    <a
                                        :href="certificateDownload(row.id).url"
                                        target="_blank"
                                        rel="noopener"
                                        class="text-primary underline-offset-4 hover:underline"
                                        >Earlier format</a
                                    >
                                </li>
                            </ul>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                v-if="isHeld(row) && !holds(row)"
                                variant="ghost"
                                size="sm"
                                as-child
                            >
                                <Link
                                    :href="participantShow(row.id)"
                                    :aria-label="
                                        'Check the payment of ' + row.name
                                    "
                                    >Check payment</Link
                                >
                            </Button>
                            <Button
                                v-else-if="canIssue && !holds(row)"
                                size="sm"
                                :loading="form.processing && issuing === row.id"
                                :disabled="form.processing || notReady !== null"
                                :aria-label="'Issue to ' + row.name"
                                @click="issueOne(row.id)"
                                >Issue</Button
                            >
                        </TableCell>
                    </TableRow>
                </ListBody>
            </Table>
            <template v-if="participants.total" #footer
                ><DataPagination :meta="participants" unit="participant"
            /></template>
        </ListCard>
    </div>
</template>
