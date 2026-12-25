<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { statusVariant } from '@/lib/status';
import {
    file,
    index as dashboard,
    offered,
    proof,
    section,
} from '@/routes/my-trainings';
import { hasQr, type Registration } from '@/types/participant';

const props = defineProps<{
    received: number | null;
    upload: number | null;
    registrations: Registration[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'My Trainings', href: section('trainings') },
        ],
    },
});

const sections = computed(() =>
    [
        {
            title: 'Upcoming Trainings',
            empty: 'You have no upcoming trainings.',
            rows: props.registrations.filter((r) => r.upcoming),
        },
        {
            title: 'Previous Trainings',
            empty: '',
            rows: props.registrations.filter((r) => !r.upcoming),
        },
    ].filter((section) => section.rows.length || section.empty),
);

/** Only facts that exist; an online training has no use for a blank OR number. */
const facts = (r: Registration) =>
    [
        ['Participant Name', r.name],
        ['Date of Training', r.dates],
        ['Mode of Training', r.mode],
        ['Venue', r.venue],
        ['OR No.', r.orno],
        ['Date of OR', r.orno ? r.ordate : ''],
        ['Proof of Payment', r.hasProof ? 'Submitted' : 'Not yet submitted'],
        ['Status of Training', r.statusTraining],
    ].filter(([, value]) => value);

/** The registration whose upload form is open; one at a time. */
const uploading = ref<number | null>(
    props.registrations.find((r) => r.id === props.upload && r.canUpload)?.id ??
        null,
);
const form = useForm({ proof_file: null as File | null, consent: false });

function open(id: number) {
    form.reset();
    form.clearErrors();
    uploading.value = id;
}

function submit(id: number) {
    form.post(proof(id).url, {
        preserveScroll: true,
        onSuccess: () => (uploading.value = null),
    });
}

const errorClass = 'mt-1 block text-sm text-destructive';
</script>

<template>
    <Head title="My Trainings" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-semibold tracking-tight">My Trainings</h1>
            <Button size="sm" as-child
                ><Link :href="offered()">Register for a Training</Link></Button
            >
        </div>

        <template v-for="group in sections" :key="group.title">
            <h2 class="mt-2 text-lg font-semibold">{{ group.title }}</h2>
            <p v-if="!group.rows.length" class="text-sm text-muted-foreground">
                {{ group.empty }}
            </p>

            <div class="grid items-start gap-4 xl:grid-cols-2">
                <Card v-for="r in group.rows" :key="r.id" class="gap-4">
                    <CardHeader
                        class="flex flex-row flex-wrap items-start justify-between gap-2"
                    >
                        <CardTitle
                            class="min-w-0 flex-1 basis-48 leading-snug"
                            >{{ r.training }}</CardTitle
                        >
                        <Badge :variant="statusVariant(r.status)">{{
                            r.status
                        }}</Badge>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-4 text-sm">
                        <p
                            v-if="received === r.id"
                            class="rounded-md bg-success px-4 py-3 text-success-foreground"
                            role="status"
                        >
                            Submitted Successfully! Your proof of payment has
                            been received. Our team will process it shortly.
                        </p>

                        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            <div
                                v-for="[label, value] in facts(r)"
                                :key="String(label)"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd>{{ value }}</dd>
                            </div>
                        </dl>

                        <div
                            v-if="r.canUpload"
                            class="rounded-md bg-muted px-4 py-3"
                        >
                            <p class="font-semibold">Payment details</p>
                            <p v-if="r.fee">Registration Fee: {{ r.fee }}</p>
                            <p>Account name: CSC NCR</p>
                            <p>Account number: 0662 1002 18</p>
                            <p>Branch: LBP Quezon Avenue Branch</p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Disregard these details if the training is free
                                of charge.
                            </p>
                        </div>

                        <div v-if="r.attendance">
                            <p class="text-xs text-muted-foreground">
                                Attendance
                            </p>
                            <p v-for="day in r.attendance" :key="day.date">
                                {{ day.date }}:
                                {{
                                    day.time
                                        ? `Present, ${day.time}`
                                        : 'Not recorded'
                                }}
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="r.canUpload && uploading !== r.id"
                                size="sm"
                                @click="open(r.id)"
                            >
                                {{
                                    r.hasProof
                                        ? 'Replace Proof of Payment'
                                        : 'Upload Proof of Payment'
                                }}
                            </Button>
                            <Button
                                v-if="hasQr(r)"
                                size="sm"
                                variant="outline"
                                as-child
                            >
                                <Link :href="section('qr-code')"
                                    >My QR Code</Link
                                >
                            </Button>
                            <Button
                                v-if="r.hasProof"
                                size="sm"
                                variant="outline"
                                as-child
                            >
                                <a
                                    :href="file([r.id, 'proof']).url"
                                    target="_blank"
                                    rel="noopener"
                                    >View Proof of Payment</a
                                >
                            </Button>
                            <Button
                                v-if="r.hasCertificate"
                                size="sm"
                                variant="outline"
                                as-child
                            >
                                <a
                                    :href="file([r.id, 'certificate']).url"
                                    target="_blank"
                                    rel="noopener"
                                    >View Certificate</a
                                >
                            </Button>
                        </div>

                        <form
                            v-if="uploading === r.id"
                            class="flex flex-col gap-4 border-t pt-4"
                            novalidate
                            @submit.prevent="submit(r.id)"
                        >
                            <label class="block">
                                <span class="mb-1 block font-medium"
                                    >Proof of Payment</span
                                >
                                <Input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    required
                                    @change="
                                        form.proof_file =
                                            ($event.target as HTMLInputElement)
                                                .files?.[0] ?? null
                                    "
                                />
                                <span
                                    class="mt-1 block text-xs leading-relaxed text-muted-foreground"
                                >
                                    Must clearly show a confirmed or completed
                                    payment transaction. Screenshots of online
                                    payments and mobile bank transfers are
                                    accepted. Accepted formats: PDF, JPG, PNG.
                                    Max 3MB.
                                </span>
                                <span
                                    v-if="form.errors.proof_file"
                                    :class="errorClass"
                                    role="alert"
                                    >{{ form.errors.proof_file }}</span
                                >
                            </label>
                            <div>
                                <p
                                    class="leading-relaxed text-muted-foreground"
                                >
                                    In compliance with the
                                    <strong>Data Privacy Act of 2012</strong>,
                                    the personal information you provide on this
                                    form will be collected and used strictly for
                                    official communication and processing
                                    purposes related to your training
                                    enrollment.
                                </p>
                                <label class="mt-3 flex items-start gap-2">
                                    <Checkbox
                                        v-model="form.consent"
                                        class="mt-0.5"
                                    />
                                    I consent to the collection and use of my
                                    information as described above.
                                </label>
                                <span
                                    v-if="form.errors.consent"
                                    :class="errorClass"
                                    role="alert"
                                    >{{ form.errors.consent }}</span
                                >
                            </div>
                            <div class="flex gap-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    :disabled="form.processing"
                                >
                                    {{
                                        form.processing
                                            ? 'Uploading, please wait…'
                                            : 'Submit Proof of Payment'
                                    }}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    @click="uploading = null"
                                    >Cancel</Button
                                >
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </template>
    </div>
</template>
