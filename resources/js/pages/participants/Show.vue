<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import EditParticipant from '@/components/EditParticipant.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { statusVariant } from '@/lib/status';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import { FileText, FileX, Trash2, Users } from '@lucide/vue';
import { dashboard } from '@/routes';
import { destroy as destroyProof } from '@/routes/participants/proof';
import {
    destroy as participantDestroy,
    file as participantFile,
    payment as participantPayment,
} from '@/routes/participants';

interface ParticipantDetail {
    id: number;
    name: string;
    email: string;
    agency: string | null;
    office: string;
    officeLabel: string;
    status: string;
    hasPaid: boolean;
    orno: string | null;
    ordate: string | null;
    collecting_officer: string | null;
    statusTraining: string | null;
    training: string;
    dateTraining: string | null;
    mobileno: string | null;
    civilstatus: string | null;
    gender: string | null;
    age: number | null;
    positiontitle: string | null;
    position_level: string | null;
    employment_status: string | null;
    sector: string | null;
    agency_unit: string | null;
    agency_address: string | null;
    home_address: string | null;
    food_restrictions: string | null;
    remarks: string | null;
    timereg: string | null;
    primeHrm: boolean;
    isExclusive: boolean;
}

const props = defineProps<{
    participant: ParticipantDetail;
    duplicates: { emails: string[]; hidden: number };
    files: { slot: string; label: string; available: boolean }[];
    statuses: string[];
    officers: string[];
    attendance: {
        url: string;
        days: { date: string; today: boolean; time: string | null }[];
    } | null;
    record: InstanceType<typeof EditParticipant>['$props']['record'];
    choices: InstanceType<typeof EditParticipant>['$props']['choices'];
    offices: { code: string; label: string }[];
}>();

const payment = useForm({
    status: props.participant.status,
    orno: props.participant.orno ?? '',
    ordate: props.participant.ordate ?? '',
    collecting_officer: props.participant.collecting_officer ?? '',
});

function savePayment() {
    payment.post(participantPayment(props.participant.id).url, {
        preserveScroll: true,
    });
}

/** The office's officers, plus whoever is already recorded, so saving never drops a name. */
const officerChoices = computed(() => {
    const recorded = props.participant.collecting_officer;

    return recorded && !props.officers.includes(recorded)
        ? [recorded, ...props.officers]
        : props.officers;
});

const confirmingProof = ref(false);

function deleteProof() {
    router.delete(destroyProof(props.participant.id).url, {
        preserveScroll: true,
    });
}

const confirmingDelete = ref(false);

function deleteParticipant() {
    router.delete(participantDestroy(props.participant.id).url);
}

/** Rows that are blank are left out rather than shown as empty labels. */
/*
 * Labels are the legacy page's own column names (admin/hrd/participants.php),
 * not paraphrases. "Nature of Appointment" and "Food Restrictions" are the
 * government terms the office actually uses on these fields.
 */
const details = computed(
    () =>
        [
            ['Name of Training', props.participant.training],
            [
                'Registration Type',
                props.participant.isExclusive ? 'Exclusive' : 'Normal',
            ],
            ['PRIME-HRM 20%', props.participant.primeHrm ? 'Yes' : 'No'],
            ['Date of Training', props.participant.dateTraining],
            ['CSC Field Office', props.participant.officeLabel],
            ['Email Address', props.participant.email],
            ['Contact No.', props.participant.mobileno],
            ['Agency/Office', props.participant.agency],
            ['Agency Unit/Division', props.participant.agency_unit],
            ['Position Title', props.participant.positiontitle],
            ['Position Level', props.participant.position_level],
            ['Nature of Appointment', props.participant.employment_status],
            ['Sector', props.participant.sector],
            ['Gender', props.participant.gender],
            [
                'Age',
                props.participant.age ? String(props.participant.age) : null,
            ],
            ['Civil Status', props.participant.civilstatus],
            ['Agency Address', props.participant.agency_address],
            ['Home Address', props.participant.home_address],
            ['Food Restrictions', props.participant.food_restrictions],
            ['Remarks', props.participant.remarks],
            ['Reg Date & Time', props.participant.timereg],
        ].filter(
            ([, value]) =>
                value !== null && value !== '' && value !== undefined,
        ) as [string, string][],
);

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head :title="participant.name" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ participant.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ participant.training }}
                    <Badge
                        class="ml-2"
                        :variant="statusVariant(participant.status)"
                    >
                        {{ participant.status }}
                    </Badge>
                </p>
            </div>
            <div class="flex gap-2">
                <EditParticipant
                    :id="participant.id"
                    :record="record"
                    :choices="choices"
                    :offices="offices"
                />
                <Button
                    variant="outline"
                    size="sm"
                    @click="confirmingDelete = true"
                >
                    <Trash2 class="size-4" />
                    Delete Participant
                </Button>
            </div>
        </div>

        <Alert v-if="duplicates.emails.length || duplicates.hidden">
            <Users class="size-4" />
            <AlertTitle>Possible duplicate account</AlertTitle>
            <AlertDescription>
                <p>
                    Another account has the same first name, last name and
                    birthdate. It may be the same person using a different email
                    address, or two different people.
                </p>
                <p v-if="duplicates.emails.length" class="break-all">
                    {{ duplicates.emails.join(', ') }}
                </p>
                <p v-if="duplicates.hidden">
                    {{ duplicates.hidden }} account(s) are not handled by your
                    office. Please contact HRD to check.
                </p>
            </AlertDescription>
        </Alert>

        <div class="grid gap-5 lg:grid-cols-3">
            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>Participant Details</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div v-for="[label, value] in details" :key="label">
                            <dt
                                class="text-xs tracking-wide text-muted-foreground uppercase"
                            >
                                {{ label }}
                            </dt>
                            <dd class="text-sm">{{ value }}</dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <div class="flex flex-col gap-5">
                <Card>
                    <CardHeader>
                        <CardTitle>Payment</CardTitle>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-3">
                        <div class="grid gap-1.5">
                            <Label for="status">Payment Status</Label>
                            <Select v-model="payment.status">
                                <SelectTrigger id="status">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="s in statuses"
                                        :key="s"
                                        :value="s"
                                    >
                                        {{ s }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="payment.errors.status"
                                class="text-sm text-destructive"
                            >
                                {{ payment.errors.status }}
                            </p>
                        </div>

                        <div class="grid gap-1.5">
                            <Label for="orno">OR No.</Label>
                            <Input
                                id="orno"
                                v-model="payment.orno"
                                maxlength="12"
                            />
                            <p
                                v-if="payment.errors.orno"
                                class="text-sm text-destructive"
                            >
                                {{ payment.errors.orno }}
                            </p>
                        </div>

                        <div class="grid gap-1.5">
                            <Label for="ordate">Date of OR</Label>
                            <Input
                                id="ordate"
                                v-model="payment.ordate"
                                type="date"
                            />
                        </div>

                        <div class="grid gap-1.5">
                            <Label for="collecting_officer"
                                >Collecting Officer</Label
                            >
                            <NativeSelect
                                id="collecting_officer"
                                v-model="payment.collecting_officer"
                                class="w-full"
                            >
                                <NativeSelectOption value=""
                                    >Select</NativeSelectOption
                                >
                                <NativeSelectOption
                                    v-for="name in officerChoices"
                                    :key="name"
                                    :value="name"
                                >
                                    {{ name }}
                                </NativeSelectOption>
                            </NativeSelect>
                        </div>

                        <Button
                            :disabled="payment.processing"
                            @click="savePayment"
                        >
                            Save Changes
                        </Button>
                    </CardContent>
                </Card>

                <Card v-if="attendance">
                    <CardHeader>
                        <CardTitle>Attendance</CardTitle>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-2 text-sm">
                        <p
                            v-for="day in attendance.days"
                            :key="day.date"
                            class="flex justify-between gap-3"
                        >
                            <span>{{ day.date }}</span>
                            <span
                                :class="day.time ? '' : 'text-muted-foreground'"
                                >{{ day.time ?? 'Not recorded' }}</span
                            >
                        </p>
                        <Button
                            v-if="attendance.days.some((day) => day.today)"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <a :href="attendance.url">Record Attendance</a>
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Uploaded files</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p
                            v-if="files.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            Nothing uploaded yet.
                        </p>
                        <ul v-else class="flex flex-col gap-2">
                            <li
                                v-for="item in files"
                                :key="item.slot"
                                class="flex items-center justify-between gap-2"
                            >
                                <a
                                    v-if="item.available"
                                    :href="
                                        participantFile({
                                            participant: participant.id,
                                            slot: item.slot,
                                        }).url
                                    "
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-2 text-sm underline-offset-4 hover:underline"
                                >
                                    <FileText class="size-4" />
                                    {{ item.label }}
                                </a>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-2 text-sm text-muted-foreground"
                                    title="Recorded in the database, but the file is no longer on disk"
                                >
                                    <FileX class="size-4" />
                                    {{ item.label }} — missing
                                </span>
                                <Button
                                    v-if="item.slot === 'proof'"
                                    variant="ghost"
                                    size="sm"
                                    aria-label="Delete Proof of Payment"
                                    title="Delete Proof of Payment"
                                    @click="confirmingProof = true"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </li>
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </div>

        <AlertDialog v-model:open="confirmingDelete">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete Participant</AlertDialogTitle>
                    <AlertDialogDescription>
                        Are you sure you want to delete this participant?
                        {{ participant.name }} will be removed from
                        {{ participant.training }}.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="deleteParticipant"
                        >Delete</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog v-model:open="confirmingProof">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete Proof of Payment</AlertDialogTitle>
                    <AlertDialogDescription>
                        {{ participant.name }} will need to upload it again. The
                        payment status is not changed.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="deleteProof"
                        >Yes, delete it!</AlertDialogAction
                    >
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
