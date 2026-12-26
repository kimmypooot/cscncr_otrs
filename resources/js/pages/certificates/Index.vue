<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import TrainingHeader from '@/components/TrainingHeader.vue';
import type { TrainingHeading } from '@/types/otrs';
import CertificateActions from '@/components/CertificateActions.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { FileCheck2 } from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    download as certificateDownload,
    file as certificateFile,
    generate as certificatesGenerate,
    store as certificateStore,
} from '@/routes/certificates';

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
    types: { value: string; label: string }[];
    venue: string;
    hourTypes: string[];
    unfinishedOutputs: { name: string; days: string }[];
    canIssue: boolean;
    notReady: string | null;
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
const typeLabel = computed(
    () => props.types.find((type) => type.value === form.type)?.label,
);
const pageIds = computed(() =>
    props.participants.data.flatMap((row) => row.certificates.map((c) => c.id)),
);
const selectedIds = ref<number[]>([]);

/** An Appearance waits for no payment. */
const isHeld = (row: EligibleParticipant) =>
    row.held && form.type !== 'appearance';
const holds = (row: EligibleParticipant) =>
    row.certificates.some((c) => c.label === typeLabel.value);

function tick(id: number, on: boolean | 'indeterminate') {
    selectedIds.value = selectedIds.value.filter((other) => other !== id);
    if (on === true) selectedIds.value.push(id);
}

function issueAll() {
    form.post(certificatesGenerate(props.training.id).url, {
        preserveScroll: (page) => !Object.keys(page.props.errors).length,
    });
}

function issueOne(participantId: number) {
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

        <Alert>
            <FileCheck2 class="size-4" />
            <AlertDescription>
                Certificates are on hold until a participant is marked Paid,
                except a Certificate of Appearance or a free training. A
                promissory note does not count as payment.
            </AlertDescription>
        </Alert>

        <Alert v-if="notReady">
            <AlertDescription>{{ notReady }}</AlertDescription>
        </Alert>

        <Alert v-if="unfinishedOutputs.length">
            <AlertDescription>
                <details>
                    <summary class="cursor-pointer">
                        People on this list with outputs missing or not
                        approved: {{ unfinishedOutputs.length }}. Certificates
                        can still be issued.
                    </summary>
                    <ul class="mt-2 list-disc pl-5">
                        <li v-for="(p, i) in unfinishedOutputs" :key="i">
                            {{ p.name }}: {{ p.days }}
                        </li>
                    </ul>
                </details>
            </AlertDescription>
        </Alert>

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
                    :disabled="
                        form.processing ||
                        notReady !== null ||
                        participants.data.length === 0
                    "
                    @click="issueAll"
                >
                    Issue to everyone without one
                </Button>
            </CardContent>
        </Card>

        <InputError :message="form.errors.participant" />

        <CertificateActions
            :selected-ids="selectedIds"
            :can-issue="canIssue"
            :hour-types="hourTypes"
            @done="selectedIds = []"
        />
        <InputError :message="page.props.errors.ids" />

        <Card class="overflow-hidden py-0">
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Office</TableHead>
                            <TableHead>Payment</TableHead>
                            <TableHead>
                                <span class="flex items-center gap-2">
                                    <Checkbox
                                        :disabled="!pageIds.length"
                                        :model-value="
                                            pageIds.length > 0 &&
                                            selectedIds.length ===
                                                pageIds.length
                                        "
                                        aria-label="Select every certificate on this page"
                                        @update:model-value="
                                            (v) =>
                                                (selectedIds =
                                                    v === true
                                                        ? [...pageIds]
                                                        : [])
                                        "
                                    />
                                    Certificates
                                </span>
                            </TableHead>
                            <TableHead>Status</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty
                            v-if="participants.data.length === 0"
                            :colspan="5"
                        >
                            Nobody on this training is recorded as having
                            completed it yet.
                        </TableEmpty>
                        <TableRow
                            v-for="row in participants.data"
                            :key="row.id"
                        >
                            <TableCell class="font-medium">
                                {{ row.name }}
                            </TableCell>
                            <TableCell
                                class="text-muted-foreground"
                                :title="row.officeLabel"
                            >
                                {{ row.office || '—' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ row.payment || '—' }}
                            </TableCell>
                            <TableCell>
                                <ul class="flex flex-col gap-1.5">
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
                                            :href="
                                                certificateDownload(row.id).url
                                            "
                                            target="_blank"
                                            rel="noopener"
                                            class="text-primary underline-offset-4 hover:underline"
                                            >Earlier format</a
                                        >
                                    </li>
                                    <li
                                        v-if="
                                            !row.certificates.length &&
                                            !row.earlier
                                        "
                                        class="text-muted-foreground"
                                    >
                                        Not issued
                                    </li>
                                </ul>
                            </TableCell>
                            <TableCell>
                                <Badge v-if="holds(row)" variant="success"
                                    >Issued</Badge
                                >
                                <Badge v-else-if="isHeld(row)" variant="warning"
                                    >On hold until paid</Badge
                                >
                                <span
                                    v-else
                                    class="flex flex-wrap items-center gap-2"
                                >
                                    <Badge variant="outline">{{
                                        row.earlier
                                            ? 'Earlier format only'
                                            : 'Ready to issue'
                                    }}</Badge>
                                    <Button
                                        v-if="canIssue"
                                        size="sm"
                                        :disabled="
                                            form.processing || notReady !== null
                                        "
                                        @click="issueOne(row.id)"
                                    >
                                        Issue<span class="sr-only">
                                            to {{ row.name }}</span
                                        >
                                    </Button>
                                </span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <DataPagination :meta="participants" unit="participant" />
    </div>
</template>
