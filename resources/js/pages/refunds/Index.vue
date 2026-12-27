<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import DataPagination from '@/components/DataPagination.vue';
import InputError from '@/components/InputError.vue';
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
import { advance, decline, index } from '@/routes/refunds';

interface Refund {
    id: number;
    name: string;
    email: string | null;
    training: string | null;
    dates: string | null;
    orno: string | null;
    ordate: string | null;
    amount: string;
    reason: string;
    account: { name: string; bank: string; number: string };
    status: string;
    label: string;
    /** Null once it is refunded or declined. */
    next: string | null;
    history: Step[];
}

defineProps<{
    show: string;
    refunds: {
        data: Refund[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

const TABS = [
    { show: '', title: 'Open', none: 'No refund requests are open' },
    { show: 'refunded', title: 'Refunded', none: 'Nothing refunded yet' },
    { show: 'declined', title: 'Declined', none: 'Nothing declined' },
];

const moving = ref<Refund | null>(null);
const declining = ref(false);
const form = useForm({ from: '', amount: '', remark: '', status: '' });

function start(refund: Refund, no = false) {
    form.clearErrors();
    form.from = refund.status;
    form.amount = refund.amount;
    form.remark = '';
    declining.value = no;
    moving.value = refund;
}

function send() {
    if (moving.value === null) return;

    form.submit((declining.value ? decline : advance)(moving.value.id), {
        preserveScroll: true,
        onSuccess: () => (moving.value = null),
    });
}

const facts = (r: Refund) =>
    [
        ['Official receipt', [r.orno, r.ordate].filter(Boolean).join(', ')],
        ['Bank', r.account.bank],
        ['Name on the account', r.account.name],
        ['Account number', r.account.number],
    ].filter(([, value]) => value);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Refunds" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Refunds"
            text="Requests from participants whose paid registration was cancelled. They are emailed each time a request moves."
        />

        <nav aria-label="Refunds to show" class="flex flex-wrap gap-2">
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

        <div v-if="!refunds.data.length" class="rounded-2xl border bg-card">
            <EmptyState
                :kind="show ? 'nothing' : 'done'"
                :title="
                    TABS.find((tab) => tab.show === show)?.none ??
                    'Nothing here'
                "
            />
        </div>

        <article
            v-for="r in refunds.data"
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
                <div class="sm:text-right">
                    <p class="text-2xl font-bold tabular-nums">
                        {{ pesos(r.amount) }}
                    </p>
                    <p
                        class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground sm:justify-end"
                    >
                        Refund no. {{ r.id }}
                        <Badge
                            :variant="
                                r.status === 'refunded'
                                    ? 'success'
                                    : 'secondary'
                            "
                            >{{ r.label }}</Badge
                        >
                    </p>
                </div>
            </div>
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="[label, value] in facts(r)" :key="label">
                    <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                    <dd class="font-medium wrap-anywhere">{{ value }}</dd>
                </div>
            </dl>
            <div>
                <h3 class="text-sm text-muted-foreground">Reason</h3>
                <p class="max-w-[80ch] wrap-anywhere whitespace-pre-line">
                    {{ r.reason }}
                </p>
            </div>
            <details>
                <summary class="cursor-pointer font-medium text-primary">
                    Steps so far
                </summary>
                <StepHistory :steps="r.history" class="mt-3" />
            </details>
            <div v-if="r.next" class="flex flex-wrap gap-2 border-t pt-5">
                <Button
                    :aria-label="`Move refund no. ${r.id} to ${r.next}`"
                    @click="start(r)"
                    >Move to {{ r.next }}</Button
                >
                <Button
                    variant="outline"
                    :aria-label="`Decline refund no. ${r.id}`"
                    @click="start(r, true)"
                    >Decline</Button
                >
            </div>
        </article>

        <DataPagination :meta="refunds" unit="refund" />

        <Dialog
            :open="moving !== null"
            @update:open="(open) => !open && (moving = null)"
        >
            <DialogContent>
                <form
                    v-if="moving"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="send"
                >
                    <DialogHeader>
                        <DialogTitle>{{
                            declining
                                ? 'Decline this refund'
                                : `Move to ${moving.next}`
                        }}</DialogTitle>
                        <DialogDescription>
                            Refund no. {{ moving.id }}, {{ moving.name }},
                            {{ pesos(moving.amount) }}. This cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <div
                        v-if="!declining && moving.status === 'review'"
                        class="grid gap-2"
                    >
                        <Label for="amount">Amount to refund, in pesos</Label>
                        <Input
                            id="amount"
                            v-model="form.amount"
                            inputmode="decimal"
                            aria-describedby="amount-hint"
                        />
                        <p
                            id="amount-hint"
                            class="text-sm text-muted-foreground"
                        >
                            Check it against official receipt {{ moving.orno }}.
                            It cannot be changed later.
                        </p>
                        <InputError :message="form.errors.amount" />
                    </div>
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
                        <Button :disabled="form.processing">{{
                            declining ? 'Decline' : `Move to ${moving.next}`
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
