<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import EmptyState from '@/components/EmptyState.vue';
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AgencyRequestDetails from '@/components/AgencyRequestDetails.vue';
import DataPagination from '@/components/DataPagination.vue';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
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
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import {
    complete,
    decline,
    file,
    handle,
    index,
    ordTold,
    requirements,
    trainingAdded,
} from '@/routes/agency-requests';
import { create } from '@/routes/programmes';
import type { HrdAgencyRequest } from '@/types/agency-request';

defineProps<{
    show: string;
    requests: {
        data: HrdAgencyRequest[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

const TABS = [
    { show: '', title: 'Waiting for HRD', none: 'Nothing is waiting for you' },
    {
        show: 'agency',
        title: 'Waiting for the agency',
        none: 'Nothing is waiting for an agency',
    },
    { show: 'closed', title: 'Closed', none: 'Nothing is closed yet' },
];

const ACCEPT = '.pdf,.docx,.xlsx,.pptx,.jpg,.jpeg,.png';

type Step =
    | 'handle'
    | 'ord'
    | 'added'
    | 'requirements'
    | 'complete'
    | 'decline';

/** Each move: what its dialog says, what its button says, and where it goes. */
const STEPS: Record<
    Step,
    {
        title: string;
        text: string;
        button: string;
        to: (id: number) => ReturnType<typeof handle>;
    }
> = {
    handle: {
        title: 'Who will handle it?',
        text: 'The agency sees this name.',
        button: 'Save',
        to: handle,
    },
    ord: {
        title: "Told the Regional Director's office",
        text: "Records today as the day the Regional Director's office was told. OTRS does not email them.",
        button: 'Mark as told',
        to: ordTold,
    },
    requirements: {
        title: 'Send the requirements',
        text: 'The agency is emailed, and can then return the signed form.',
        button: 'Send to the agency',
        to: requirements,
    },
    added: {
        title: 'Training added',
        text: 'Use this after you add the training in Manage Trainings. The request then waits for the documents from the agency.',
        button: 'Mark as added',
        to: trainingAdded,
    },
    complete: {
        title: 'Complete this request',
        text: 'Check the payment and the documents first. This cannot be undone.',
        button: 'Payment checked, complete',
        to: complete,
    },
    decline: {
        title: 'Decline this request',
        text: 'The agency is emailed the reason. This cannot be undone.',
        button: 'Decline',
        to: decline,
    },
};

const current = ref<HrdAgencyRequest | null>(null);
const step = ref<Step>('handle');
const form = useForm({
    name: '',
    requirements: '',
    response: null as File | null,
    form: null as File | null,
    reason: '',
    status: '',
});

function open(request: HrdAgencyRequest, what: Step) {
    form.reset();
    form.clearErrors();
    form.name = request.handledBy ?? '';
    step.value = what;
    current.value = request;
}

function send() {
    if (current.value === null) return;

    form.submit(STEPS[step.value].to(current.value.id), {
        preserveScroll: true,
        onSuccess: () => (current.value = null),
    });
}

const isOpen = (r: HrdAgencyRequest) =>
    !['completed', 'declined', 'cancelled'].includes(r.status);

/** The one thing to do next, as a button in the main colour. */
const next = (r: HrdAgencyRequest): [Step, string] | null =>
    r.status === 'pending'
        ? ['handle', 'Take this request']
        : r.status === 'review'
          ? ['requirements', 'Send the requirements']
          : r.status !== 'confirmed'
            ? null
            : !r.missing.length
              ? ['complete', 'Check and complete']
              : !r.trainingAdded
                ? ['added', 'Mark training as added']
                : null;

const hint = (r: HrdAgencyRequest) =>
    r.status === 'pending'
        ? 'New request. Read the letter, then take it.'
        : r.status === 'review'
          ? 'Send the response letter and the requirements.'
          : r.status === 'requirements'
            ? 'Waiting for the signed confirmation form.'
            : r.status !== 'confirmed'
              ? null
              : !r.missing.length
                ? 'All documents are here. Check the payment.'
                : !r.trainingAdded
                  ? 'The agency confirmed. Add the training in Manage Trainings.'
                  : `Waiting for: ${r.missing.join(', ')}.`;

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Training requests" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Training requests"
            text="Agencies asking for a training for their own people. They ask from Find a Training in their account."
        />

        <nav aria-label="Requests to show" class="flex flex-wrap gap-2">
            <Button
                v-for="tab in TABS"
                :key="tab.show"
                :variant="tab.show === show ? 'default' : 'outline'"
                as-child
            >
                <Link
                    :href="index({ query: tab.show ? { show: tab.show } : {} })"
                    :aria-current="tab.show === show ? 'page' : undefined"
                    >{{ tab.title }}</Link
                >
            </Button>
        </nav>

        <div v-if="!requests.data.length" class="rounded-2xl border bg-card">
            <EmptyState
                :kind="show ? 'nothing' : 'done'"
                :title="
                    TABS.find((tab) => tab.show === show)?.none ??
                    'Nothing here'
                "
            />
        </div>

        <article
            v-for="r in requests.data"
            :key="r.id"
            class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold wrap-anywhere">
                        {{ r.title }}
                    </h2>
                    <p class="wrap-anywhere">{{ r.agency }}</p>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ r.name }}, {{ r.email }}
                    </p>
                </div>
                <p
                    class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                >
                    Request no. {{ r.id }}
                    <Badge
                        :variant="
                            r.status === 'completed' ? 'success' : 'secondary'
                        "
                        >{{ r.label }}</Badge
                    >
                </p>
            </div>
            <p v-if="hint(r)" class="font-medium">
                {{ hint(r) }}
                <Link
                    v-if="
                        r.status === 'confirmed' &&
                        !r.trainingAdded &&
                        r.missing.length
                    "
                    :href="create()"
                    class="text-primary underline"
                    >Add a training</Link
                >
            </p>
            <AgencyRequestDetails
                :request="r"
                :file-url="(id) => file(id).url"
                :more="[['Regional Director\'s office told', r.ordTold]]"
            />
            <div v-if="isOpen(r)" class="flex flex-wrap gap-2 border-t pt-5">
                <Button v-if="next(r)" @click="open(r, next(r)![0])"
                    >{{ next(r)![1]
                    }}<span class="sr-only">, no. {{ r.id }}</span></Button
                >
                <Button
                    v-if="!r.ordTold"
                    variant="outline"
                    @click="open(r, 'ord')"
                    >Regional Director's office told<span class="sr-only"
                        >, no. {{ r.id }}</span
                    ></Button
                >
                <Button
                    v-if="r.handledBy"
                    variant="outline"
                    @click="open(r, 'handle')"
                    >Change handler<span class="sr-only"
                        >, no. {{ r.id }}</span
                    ></Button
                >
                <Button variant="outline" @click="open(r, 'decline')"
                    >Decline<span class="sr-only"
                        >, no. {{ r.id }}</span
                    ></Button
                >
            </div>
        </article>

        <DataPagination :meta="requests" unit="request" />

        <Dialog
            :open="current !== null"
            @update:open="(value) => !value && (current = null)"
        >
            <DialogContent class="max-h-[90dvh] overflow-y-auto">
                <form
                    v-if="current"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="send"
                >
                    <DialogHeader>
                        <DialogTitle>{{ STEPS[step].title }}</DialogTitle>
                        <DialogDescription>
                            Request no. {{ current.id }}, {{ current.agency }}.
                            {{ STEPS[step].text }}
                        </DialogDescription>
                    </DialogHeader>
                    <div v-if="step === 'handle'" class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input id="name" v-model="form.name" maxlength="160" />
                        <InputError :message="form.errors.name" />
                    </div>
                    <template v-if="step === 'requirements'">
                        <div class="grid gap-2">
                            <Label for="requirements"
                                >What the agency needs to do or send</Label
                            >
                            <Textarea
                                id="requirements"
                                v-model="form.requirements"
                                maxlength="5000"
                                rows="6"
                            />
                            <InputError :message="form.errors.requirements" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="response">Response letter</Label>
                            <FileDrop
                                id="response"
                                v-model="form.response"
                                :accept="ACCEPT"
                                describedby="file-hint"
                            />
                            <InputError :message="form.errors.response" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="blank"
                                >Confirmation form to sign (optional)</Label
                            >
                            <FileDrop
                                id="blank"
                                v-model="form.form"
                                :accept="ACCEPT"
                                describedby="file-hint"
                            />
                            <InputError :message="form.errors.form" />
                            <UploadProgress
                                :progress="
                                    form.response || form.form
                                        ? form.progress
                                        : null
                                "
                            />
                        </div>
                        <p id="file-hint" class="text-sm text-muted-foreground">
                            Each file: PDF, DOCX, XLSX, PPTX, JPG or PNG. Max 10
                            MB.
                        </p>
                    </template>
                    <div v-if="step === 'decline'" class="grid gap-2">
                        <Label for="reason">Reason</Label>
                        <Textarea
                            id="reason"
                            v-model="form.reason"
                            maxlength="1000"
                            rows="3"
                        />
                        <InputError :message="form.errors.reason" />
                    </div>
                    <InputError :message="form.errors.status" />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="current = null"
                            >Cancel</Button
                        >
                        <Button :loading="form.processing">{{
                            STEPS[step].button
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
