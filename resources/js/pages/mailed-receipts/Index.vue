<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import DataPagination from '@/components/DataPagination.vue';
import InputError from '@/components/InputError.vue';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/PageHeader.vue';
import StepHistory from '@/components/StepHistory.vue';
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
import { pesos, type Step } from '@/lib/refunds';
import { dashboard } from '@/routes';
import {
    advance,
    decline,
    index,
    proof,
    settings as saveSettings,
} from '@/routes/mailed-receipts';
import type { CourierSettings } from '@/types/participant';

interface Receipt {
    id: number;
    name: string;
    email: string | null;
    training: string | null;
    dates: string | null;
    orno: string | null;
    ordate: string | null;
    address: string;
    mobile: string;
    fee: string;
    hasProof: boolean;
    courier: string | null;
    tracking: string | null;
    status: string;
    label: string;
    /** Null once it is delivered, declined or cancelled. */
    next: string | null;
    history: Step[];
}

const props = defineProps<{
    show: string;
    settings: CourierSettings;
    /** Whether participants can ask now. */
    taking: boolean;
    enabled: boolean;
    receipts: {
        data: Receipt[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

const TABS = [
    { show: '', title: 'Open', none: 'No requests are open' },
    { show: 'delivered', title: 'Delivered', none: 'Nothing delivered yet' },
    {
        show: 'closed',
        title: 'Declined or cancelled',
        none: 'Nothing declined or cancelled',
    },
];

const moving = ref<Receipt | null>(null);
const declining = ref(false);
const form = useForm({
    from: '',
    courier: '',
    tracking_number: '',
    remark: '',
    status: '',
});

function start(receipt: Receipt, no = false) {
    form.reset();
    form.clearErrors();
    form.from = receipt.status;
    declining.value = no;
    moving.value = receipt;
}

function send() {
    if (moving.value === null) return;

    form.submit((declining.value ? decline : advance)(moving.value.id), {
        preserveScroll: true,
        onSuccess: () => (moving.value = null),
    });
}

const editing = ref(false);
const payment = useForm({ ...props.settings });

function edit() {
    payment.clearErrors();
    Object.assign(payment, props.settings);
    editing.value = true;
}

const save = () =>
    payment.submit(saveSettings(), {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
    });

const facts = (r: Receipt) =>
    [
        ['Official receipt', [r.orno, r.ordate].filter(Boolean).join(', ')],
        ['Mobile number', r.mobile],
        ['Courier', r.courier],
        ['Tracking number', r.tracking],
    ].filter(([, value]) => value);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Mailed receipts" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Mailed receipts"
            text="Requests from paid participants to have their official receipt sent by courier. They are emailed each time a request moves."
        >
            <Button variant="outline" @click="edit"
                >Courier fee settings</Button
            >
        </PageHeader>

        <Notice v-if="!enabled" tone="warning">
            Courier delivery is turned off in Site settings, so participants
            cannot ask. Requests already made can still be finished.
        </Notice>
        <Notice v-else-if="!taking" tone="warning">
            Participants cannot ask yet. Select Courier fee settings and enter
            the GCash number, account name and courier fee.
        </Notice>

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

        <div v-if="!receipts.data.length" class="rounded-2xl border bg-card">
            <EmptyState
                :kind="show ? 'nothing' : 'done'"
                :title="
                    TABS.find((tab) => tab.show === show)?.none ??
                    'Nothing here'
                "
            />
        </div>

        <article
            v-for="r in receipts.data"
            :key="r.id"
            class="grid gap-5 rounded-2xl border bg-card p-5 sm:p-6"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold wrap-anywhere">
                        {{ r.name }}
                    </h2>
                    <p class="wrap-anywhere text-muted-foreground">
                        {{ r.email }}
                    </p>
                    <p v-if="r.training" class="mt-1">
                        {{ r.training }}, {{ r.dates }}
                    </p>
                </div>
                <p
                    class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                >
                    Request no. {{ r.id }}
                    <Badge
                        :variant="
                            r.status === 'delivered' ? 'success' : 'secondary'
                        "
                        >{{ r.label }}</Badge
                    >
                </p>
            </div>
            <div>
                <h3 class="text-sm text-muted-foreground">Delivery address</h3>
                <p
                    class="max-w-[80ch] font-medium wrap-anywhere whitespace-pre-line"
                >
                    {{ r.address }}
                </p>
            </div>
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="[label, value] in facts(r)" :key="String(label)">
                    <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                    <dd class="font-medium wrap-anywhere">{{ value }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-muted-foreground">Courier fee</dt>
                    <dd class="font-medium">
                        {{ pesos(r.fee) }}
                        <a
                            v-if="r.hasProof"
                            :href="proof(r.id).url"
                            target="_blank"
                            rel="noopener"
                            class="ml-2 text-primary underline"
                            :aria-label="`View proof of payment, request no. ${r.id}`"
                            >View proof</a
                        >
                        <span v-else class="ml-2 text-muted-foreground"
                            >The proof is missing</span
                        >
                    </dd>
                </div>
            </dl>
            <details>
                <summary class="cursor-pointer font-medium text-primary">
                    Steps so far
                </summary>
                <StepHistory :steps="r.history" class="mt-3" />
            </details>
            <div v-if="r.next" class="flex flex-wrap gap-2 border-t pt-5">
                <Button
                    :aria-label="`Move request no. ${r.id} to ${r.next}`"
                    @click="start(r)"
                    >Move to {{ r.next }}</Button
                >
                <Button
                    variant="outline"
                    :aria-label="`Decline request no. ${r.id}`"
                    @click="start(r, true)"
                    >Decline</Button
                >
            </div>
        </article>

        <DataPagination :meta="receipts" unit="request" />

        <Dialog
            :open="moving !== null"
            @update:open="(open) => !open && (moving = null)"
        >
            <DialogContent class="max-h-[90dvh] overflow-y-auto">
                <form
                    v-if="moving"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="send"
                >
                    <DialogHeader>
                        <DialogTitle>{{
                            declining
                                ? 'Decline this request'
                                : `Move to ${moving.next}`
                        }}</DialogTitle>
                        <DialogDescription>
                            Request no. {{ moving.id }}, {{ moving.name }}. This
                            cannot be undone.
                            <template v-if="declining"
                                >If the courier fee was paid, say how it will be
                                returned.</template
                            >
                            <template v-else-if="moving.status === 'checking'"
                                >Check that {{ pesos(moving.fee) }} arrived in
                                the GCash account first.</template
                            >
                        </DialogDescription>
                    </DialogHeader>
                    <template v-if="!declining && moving.status === 'ready'">
                        <div class="grid gap-2">
                            <Label for="courier">Courier</Label>
                            <Input
                                id="courier"
                                v-model="form.courier"
                                maxlength="100"
                            />
                            <InputError :message="form.errors.courier" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="tracking">Tracking number</Label>
                            <Input
                                id="tracking"
                                v-model="form.tracking_number"
                                maxlength="100"
                                autocomplete="off"
                                aria-describedby="tracking-hint"
                            />
                            <p
                                id="tracking-hint"
                                class="text-sm text-muted-foreground"
                            >
                                The participant sees it. It cannot be changed
                                later.
                            </p>
                            <InputError
                                :message="form.errors.tracking_number"
                            />
                        </div>
                    </template>
                    <div class="grid gap-2">
                        <Label for="remark">{{
                            declining ? 'Reason' : 'Remark (optional)'
                        }}</Label>
                        <Textarea
                            id="remark"
                            v-model="form.remark"
                            maxlength="500"
                            rows="3"
                            aria-describedby="remark-hint"
                        />
                        <p
                            id="remark-hint"
                            class="text-sm text-muted-foreground"
                        >
                            Emailed to the participant.
                        </p>
                        <InputError
                            :message="form.errors.remark ?? form.errors.status"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="moving = null"
                            >Cancel</Button
                        >
                        <Button :loading="form.processing">{{
                            declining ? 'Decline' : `Move to ${moving.next}`
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="editing">
            <DialogContent class="max-h-[90dvh] overflow-y-auto">
                <form class="grid gap-4" novalidate @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>Courier fee settings</DialogTitle>
                        <DialogDescription>
                            Participants see these when they ask for their
                            receipt to be mailed. To stop taking new requests,
                            empty the first three.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-2">
                        <Label for="gcash">GCash number</Label>
                        <Input
                            id="gcash"
                            v-model="payment.gcash_number"
                            type="tel"
                            maxlength="20"
                            autocomplete="off"
                        />
                        <InputError :message="payment.errors.gcash_number" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="account">Name on the account</Label>
                        <Input
                            id="account"
                            v-model="payment.account_name"
                            maxlength="160"
                            autocomplete="off"
                        />
                        <InputError :message="payment.errors.account_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="fee">Courier fee, in pesos</Label>
                        <Input
                            id="fee"
                            v-model="payment.courier_fee"
                            inputmode="decimal"
                        />
                        <InputError :message="payment.errors.courier_fee" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="instructions"
                            >Instructions (optional)</Label
                        >
                        <Textarea
                            id="instructions"
                            v-model="payment.instructions"
                            maxlength="500"
                            rows="3"
                        />
                        <InputError :message="payment.errors.instructions" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="editing = false"
                            >Cancel</Button
                        >
                        <Button :loading="payment.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
