<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import DataPagination from '@/components/DataPagination.vue';
import InputError from '@/components/InputError.vue';
import TrainingHeader from '@/components/TrainingHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { OUTPUT_BADGES, type OutputDay } from '@/lib/outputs';
import { dashboard } from '@/routes';
import { collect, decide, index } from '@/routes/outputs';
import type { TrainingHeading } from '@/types/otrs';
import { formatCount } from '@/lib/utils';

type StaffDay = OutputDay & { url: string | null };
interface Person {
    id: number;
    name: string;
    office: string;
    days: StaffDay[];
}

const props = defineProps<{
    heading: TrainingHeading;
    collecting: boolean;
    canSwitch: boolean;
    toReview: boolean;
    counts: { all: number; review: number };
    officeLabel: string;
    people: {
        data: Person[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

const LABELS = {
    missing: 'Missing',
    review: 'To review',
    approved: 'Approved',
    returned: 'Returned',
};
const VERBS = {
    missing: '',
    review: 'Review',
    approved: 'See approved',
    returned: 'See returned',
};
const days = computed(() => props.people.data[0]?.days ?? []);
const switching = ref(false);

function toggle() {
    router.post(
        collect(props.heading.id).url,
        { collecting: !props.collecting },
        {
            preserveScroll: true,
            onStart: () => (switching.value = true),
            onFinish: () => (switching.value = false),
        },
    );
}

const open = ref(false);
/** Kept as it was when opened, so a decision is about the file that was looked at. */
const chosen = ref<{ person: Person; day: StaffDay } | null>(null);
const form = useForm<{
    approve: boolean;
    file: string;
    remark: string;
    output?: string;
}>({ approve: true, file: '', remark: '' });

function review(person: Person, day: StaffDay) {
    chosen.value = { person, day };
    form.clearErrors();
    form.file = day.file ?? '';
    form.remark = day.remark ?? '';
    open.value = true;
}

function send(approve: boolean) {
    if (!chosen.value) return;
    form.approve = approve;
    form.post(decide([chosen.value.person.id, chosen.value.day.day]).url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head :title="'Outputs — ' + heading.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader :heading="heading" />

        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <p class="mr-auto max-w-[70ch] text-muted-foreground">
                {{
                    collecting
                        ? 'Participants who are Paid or on a Promissory Note upload one file for each day in My Trainings. On a free training, Pending ones do too.'
                        : 'Outputs are not collected for this training. Files already sent are kept.'
                }}
            </p>
            <Button
                v-if="canSwitch"
                :variant="collecting ? 'outline' : 'default'"
                :loading="switching"
                @click="toggle"
                >{{
                    collecting ? 'Stop collecting' : 'Collect outputs'
                }}</Button
            >
        </div>

        <template v-if="collecting">
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    :variant="toReview ? 'outline' : 'default'"
                    as-child
                >
                    <Link
                        :href="index(heading.id)"
                        :aria-current="toReview ? undefined : 'page'"
                        >All {{ formatCount(counts.all) }}</Link
                    >
                </Button>
                <Button
                    size="sm"
                    :variant="toReview ? 'default' : 'outline'"
                    as-child
                >
                    <Link
                        :href="index(heading.id, { query: { review: 1 } })"
                        :aria-current="toReview ? 'page' : undefined"
                        >To review {{ formatCount(counts.review) }}</Link
                    >
                </Button>
                <span class="ml-auto text-muted-foreground">{{
                    officeLabel
                }}</span>
            </div>

            <Card class="overflow-hidden py-0">
                <CardContent class="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Participant</TableHead>
                                <TableHead>Office</TableHead>
                                <TableHead v-for="d in days" :key="d.day"
                                    >Day {{ d.day }}, {{ d.date }}</TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <ListBody :columns="2">
                            <TableEmpty v-if="!people.data.length" :colspan="2"
                                ><EmptyState
                                    :kind="toReview ? 'done' : 'nothing'"
                                    :title="
                                        toReview
                                            ? 'Nothing is waiting for review'
                                            : 'No participants to collect outputs from yet'
                                    "
                            /></TableEmpty>
                            <TableRow
                                v-for="person in people.data"
                                :key="person.id"
                            >
                                <TableCell class="font-medium">{{
                                    person.name
                                }}</TableCell>
                                <TableCell class="text-muted-foreground">{{
                                    person.office
                                }}</TableCell>
                                <TableCell
                                    v-for="d in person.days"
                                    :key="d.day"
                                >
                                    <span
                                        v-if="d.state === 'missing'"
                                        class="text-muted-foreground"
                                        >{{
                                            d.open ? LABELS.missing : 'Not yet'
                                        }}</span
                                    >
                                    <button
                                        v-else
                                        type="button"
                                        class="cursor-pointer rounded-full focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                                        :aria-label="`${VERBS[d.state]} Day ${d.day} output of ${person.name}`"
                                        @click="review(person, d)"
                                    >
                                        <Badge
                                            :variant="OUTPUT_BADGES[d.state]"
                                            class="underline-offset-2 hover:underline"
                                            >{{ LABELS[d.state] }}</Badge
                                        >
                                    </button>
                                </TableCell>
                            </TableRow>
                        </ListBody>
                    </Table>
                </CardContent>
            </Card>

            <DataPagination :meta="people" unit="participant" />
        </template>
    </div>

    <Dialog :open="open" @update:open="(v) => !form.processing && (open = v)">
        <DialogContent v-if="chosen">
            <DialogHeader>
                <DialogTitle
                    >Day {{ chosen.day.day }} output,
                    {{ chosen.person.name }}</DialogTitle
                >
                <DialogDescription>
                    {{ LABELS[chosen.day.state] }}. Open the file, then approve
                    it or return it with a remark.
                </DialogDescription>
            </DialogHeader>
            <p class="wrap-anywhere">
                <a
                    v-if="chosen.day.url"
                    :href="chosen.day.url"
                    target="_blank"
                    rel="noopener"
                    class="font-medium text-primary underline underline-offset-4"
                    >{{ chosen.day.name }}</a
                >
                <template v-else
                    >{{ chosen.day.name }} is no longer on the server.</template
                >
            </p>
            <div class="grid gap-2">
                <Label for="remark"
                    >Remark, if you return it. The participant is emailed
                    this.</Label
                >
                <Textarea
                    id="remark"
                    v-model="form.remark"
                    rows="4"
                    maxlength="1000"
                />
                <InputError :message="form.errors.remark" />
                <InputError :message="form.errors.output" />
            </div>
            <DialogFooter>
                <Button
                    variant="outline"
                    :loading="form.processing && !form.approve"
                    :disabled="form.processing"
                    @click="send(false)"
                    >Return</Button
                >
                <Button
                    :loading="form.processing && form.approve"
                    :disabled="form.processing"
                    @click="send(true)"
                    >Approve</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
