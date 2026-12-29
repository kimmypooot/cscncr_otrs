<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import UploadProgress from '@/components/UploadProgress.vue';
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AgencyRequestDetails from '@/components/AgencyRequestDetails.vue';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { offered } from '@/routes/my-trainings';
import {
    cancel,
    confirm,
    document as sendDocument,
    file,
    store,
} from '@/routes/my-trainings/agency-requests';
import type { AgencyRequest } from '@/types/agency-request';

const props = defineProps<{
    requests: AgencyRequest[];
    /** From the profile. */
    agency: string;
    venues: string[];
    /** What to send after the training. */
    kinds: { value: string; label: string }[];
}>();

const ACCEPT = '.pdf,.docx,.xlsx,.pptx,.jpg,.jpeg,.png';
const HINT = 'PDF, DOCX, XLSX, PPTX, JPG or PNG. Max 10 MB.';

const asking = ref(false);
const ask = useForm({
    agency: props.agency,
    title: '',
    start_date: '',
    end_date: '',
    venue: '',
    people: '',
    letter: null as File | null,
});
const sendAsk = () =>
    ask.submit(store(), {
        onSuccess: () => {
            asking.value = false;
            ask.reset();
        },
    });

/** The request a dialog is about, and which dialog. */
const current = ref<AgencyRequest | null>(null);
const step = ref<'confirm' | 'document' | 'cancel'>('confirm');

const agreed = useForm({
    confirmed_start: '',
    confirmed_end: '',
    confirmed_venue: '',
    signed_form: null as File | null,
    status: '',
});
const paper = useForm({
    kind: '',
    amount: '',
    document: null as File | null,
    status: '',
});
const leave = useForm({ reason: '', status: '' });

function open(request: AgencyRequest, what: typeof step.value) {
    agreed.resetAndClearErrors();
    paper.resetAndClearErrors();
    leave.resetAndClearErrors();
    agreed.confirmed_start = request.starts;
    agreed.confirmed_end = request.ends;
    // The signed form names the actual place, which "Face-to-Face" is not.
    agreed.confirmed_venue =
        request.venue === 'Face-to-Face' ? '' : request.venue;
    paper.kind =
        props.kinds.find((kind) => request.missing.includes(kind.label))
            ?.value ?? '';
    step.value = what;
    current.value = request;
}

const done = {
    preserveScroll: true,
    onSuccess: () => (current.value = null),
};

function send() {
    const id = current.value?.id;
    if (!id) return;

    if (step.value === 'confirm') agreed.submit(confirm(id), done);
    else if (step.value === 'document') paper.submit(sendDocument(id), done);
    else leave.submit(cancel(id), done);
}

const variant = (status: AgencyRequest['status']) =>
    status === 'completed'
        ? 'success'
        : status === 'requirements'
          ? 'warning'
          : 'secondary';
</script>

<template>
    <Head title="Training requests" />
    <PageHeader
        title="Training requests"
        text="Ask CSC NCR to hold a training for your agency's own people."
        :back="{ title: 'Find a Training', href: offered().url }"
    >
        <Button @click="asking = true">Request a training</Button>
    </PageHeader>

    <div class="mt-6 grid gap-6">
        <div v-if="!requests.length" class="rounded-2xl border bg-card">
            <EmptyState
                title="You have not asked for a training yet"
                text="Have your agency's letter of request ready before you start."
                ><Button @click="asking = true"
                    >Request a training</Button
                ></EmptyState
            >
        </div>
        <article
            v-for="r in requests"
            :key="r.id"
            class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold wrap-anywhere">
                        {{ r.title }}
                    </h2>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ r.agency }}
                    </p>
                </div>
                <p
                    class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                >
                    Request no. {{ r.id }}
                    <Badge :variant="variant(r.status)">{{ r.label }}</Badge>
                </p>
            </div>
            <div>
                <p>{{ r.message }}</p>
                <p v-if="r.missing.length" class="mt-1">
                    Still needed after the training: {{ r.missing.join(', ') }}.
                </p>
                <p v-else-if="r.status === 'confirmed'" class="mt-1">
                    We have all your documents. HRD will check them.
                </p>
            </div>
            <AgencyRequestDetails
                :request="r"
                :file-url="(id) => file(id).url"
            />
            <div
                v-if="
                    ['pending', 'review', 'requirements', 'confirmed'].includes(
                        r.status,
                    )
                "
                class="flex flex-wrap gap-2 border-t pt-5"
            >
                <Button
                    v-if="r.status === 'requirements'"
                    @click="open(r, 'confirm')"
                    >Return the signed form<span class="sr-only"
                        >: {{ r.title }}</span
                    ></Button
                >
                <Button
                    v-if="r.status === 'confirmed'"
                    :variant="r.missing.length ? 'default' : 'outline'"
                    @click="open(r, 'document')"
                    >Send a document<span class="sr-only"
                        >: {{ r.title }}</span
                    ></Button
                >
                <Button v-else variant="outline" @click="open(r, 'cancel')"
                    >Cancel request<span class="sr-only"
                        >: {{ r.title }}</span
                    ></Button
                >
            </div>
        </article>
    </div>

    <Dialog v-model:open="asking">
        <DialogContent class="max-h-[90dvh] overflow-y-auto">
            <form class="grid gap-4" novalidate @submit.prevent="sendAsk">
                <DialogHeader>
                    <DialogTitle>Request a training</DialogTitle>
                    <DialogDescription>
                        HRD will reply by email and on this page.
                    </DialogDescription>
                </DialogHeader>
                <p
                    class="rounded-lg bg-warning px-4 py-3 text-sm text-warning-foreground"
                >
                    Note: Subject to the availability of the Resource Person and
                    the training programs offered by CSC NCR.
                </p>
                <div class="grid gap-2">
                    <Label for="agency">Agency</Label>
                    <Input id="agency" v-model="ask.agency" maxlength="255" />
                    <InputError :message="ask.errors.agency" />
                </div>
                <div class="grid gap-2">
                    <Label for="title">Training you want</Label>
                    <Input id="title" v-model="ask.title" maxlength="255" />
                    <InputError :message="ask.errors.title" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="start">First day</Label>
                        <Input
                            id="start"
                            v-model="ask.start_date"
                            type="date"
                        />
                        <InputError :message="ask.errors.start_date" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="end">Last day</Label>
                        <Input
                            id="end"
                            v-model="ask.end_date"
                            type="date"
                            :min="ask.start_date"
                        />
                        <InputError :message="ask.errors.end_date" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="venue">Venue</Label>
                    <NativeSelect id="venue" v-model="ask.venue">
                        <option value="">Select</option>
                        <option v-for="v in venues" :key="v" :value="v">
                            {{ v }}
                        </option>
                    </NativeSelect>
                    <InputError :message="ask.errors.venue" />
                </div>
                <div class="grid gap-2">
                    <Label for="people">Estimated Number of Participants</Label>
                    <Input
                        id="people"
                        v-model="ask.people"
                        inputmode="numeric"
                    />
                    <InputError :message="ask.errors.people" />
                </div>
                <div class="grid gap-2">
                    <Label for="letter">Letter of request</Label>
                    <FileDrop
                        id="letter"
                        v-model="ask.letter"
                        :accept="ACCEPT"
                        describedby="letter-hint"
                    />
                    <p id="letter-hint" class="text-sm text-muted-foreground">
                        Signed by the head of your agency. {{ HINT }}
                    </p>
                    <InputError :message="ask.errors.letter" />
                    <UploadProgress
                        :progress="ask.letter ? ask.progress : null"
                    />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="asking = false"
                        >Cancel</Button
                    >
                    <Button :loading="ask.processing">Send request</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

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
                    <DialogTitle>{{
                        {
                            confirm: 'Return the signed form',
                            document: 'Send a document',
                            cancel: 'Cancel this request?',
                        }[step]
                    }}</DialogTitle>
                    <DialogDescription>
                        {{ current.title }}.
                        {{
                            {
                                confirm:
                                    'Enter the dates and venue as agreed. You cannot cancel here after this.',
                                document:
                                    'Send them one at a time, as you get them. A newer one is kept beside the earlier.',
                                cancel: 'This cannot be undone. You can send a new request later.',
                            }[step]
                        }}
                    </DialogDescription>
                </DialogHeader>
                <template v-if="step === 'confirm'">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="agreed-start">First day</Label>
                            <Input
                                id="agreed-start"
                                v-model="agreed.confirmed_start"
                                type="date"
                            />
                            <InputError
                                :message="agreed.errors.confirmed_start"
                            />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="agreed-end">Last day</Label>
                            <Input
                                id="agreed-end"
                                v-model="agreed.confirmed_end"
                                type="date"
                                :min="agreed.confirmed_start"
                            />
                            <InputError
                                :message="agreed.errors.confirmed_end"
                            />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="agreed-venue">Venue</Label>
                        <Input
                            id="agreed-venue"
                            v-model="agreed.confirmed_venue"
                            maxlength="255"
                        />
                        <InputError :message="agreed.errors.confirmed_venue" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="signed">Signed confirmation form</Label>
                        <FileDrop
                            id="signed"
                            v-model="agreed.signed_form"
                            :accept="ACCEPT"
                            describedby="signed-hint"
                        />
                        <p
                            id="signed-hint"
                            class="text-sm text-muted-foreground"
                        >
                            {{ HINT }}
                        </p>
                        <InputError
                            :message="
                                agreed.errors.signed_form ??
                                agreed.errors.status
                            "
                        />
                        <UploadProgress
                            :progress="
                                agreed.signed_form ? agreed.progress : null
                            "
                        />
                    </div>
                </template>
                <template v-else-if="step === 'document'">
                    <div class="grid gap-2">
                        <Label for="kind">Document</Label>
                        <NativeSelect id="kind" v-model="paper.kind">
                            <option value="">Select</option>
                            <option
                                v-for="kind in kinds"
                                :key="kind.value"
                                :value="kind.value"
                            >
                                {{ kind.label
                                }}{{
                                    kind.value === 'people' ? ' (optional)' : ''
                                }}
                            </option>
                        </NativeSelect>
                        <InputError :message="paper.errors.kind" />
                    </div>
                    <div v-if="paper.kind === 'payment'" class="grid gap-2">
                        <Label for="amount">Amount paid, in pesos</Label>
                        <Input
                            id="amount"
                            v-model="paper.amount"
                            inputmode="decimal"
                        />
                        <InputError :message="paper.errors.amount" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="document">File</Label>
                        <FileDrop
                            id="document"
                            v-model="paper.document"
                            :accept="ACCEPT"
                            describedby="document-hint"
                        />
                        <p
                            id="document-hint"
                            class="text-sm text-muted-foreground"
                        >
                            {{ HINT }}
                        </p>
                        <InputError
                            :message="
                                paper.errors.document ?? paper.errors.status
                            "
                        />
                        <UploadProgress
                            :progress="paper.document ? paper.progress : null"
                        />
                    </div>
                </template>
                <div v-else class="grid gap-2">
                    <Label for="reason">Why are you cancelling?</Label>
                    <Textarea
                        id="reason"
                        v-model="leave.reason"
                        maxlength="1000"
                        rows="3"
                    />
                    <InputError
                        :message="leave.errors.reason ?? leave.errors.status"
                    />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="current = null"
                        >{{ step === 'cancel' ? 'Keep it' : 'Cancel' }}</Button
                    >
                    <Button
                        :loading="
                            agreed.processing ||
                            paper.processing ||
                            leave.processing
                        "
                        >{{
                            {
                                confirm: 'Confirm the training',
                                document: 'Send document',
                                cancel: 'Cancel request',
                            }[step]
                        }}</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
