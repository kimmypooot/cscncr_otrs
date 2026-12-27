<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Copy } from '@lucide/vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import ListCard from '@/components/ListCard.vue';
import Notice from '@/components/Notice.vue';
import TrainingHeader from '@/components/TrainingHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { destroy, store } from '@/routes/scanners';
import type { TrainingHeading } from '@/types/otrs';

interface Scanner {
    id: number;
    label: string | null;
    practice: boolean;
    state: 'active' | 'off' | 'expired';
    by: string | null;
    expires: string;
    lastUsed: string | null;
}

const props = defineProps<{ heading: TrainingHeading; scanners: Scanner[] }>();

const STATES = { active: 'On', off: 'Turned off', expired: 'Expired' };

const form = useForm({ label: '', practice: false });
function create() {
    form.post(store(props.heading.id).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

/** Sent once, right after the link is made: OTRS keeps no copy of the code. */
const page = usePage();
const made = computed(
    () =>
        (
            page.flash as {
                scanner?: {
                    url: string;
                    code: string;
                    practice: boolean;
                    qr: string;
                };
            }
        ).scanner,
);
async function copy() {
    if (!made.value) return;
    try {
        await navigator.clipboard.writeText(
            `Attendance scanner: ${props.heading.name}\n${made.value.url}\nCode: ${made.value.code}`,
        );
        toast.success('Link and code copied.');
    } catch {
        toast.error('Could not copy. Please select the link and copy it.');
    }
}

const turningOff = ref<number | null>(null);
function turnOff(id: number) {
    router.delete(destroy(id).url, {
        preserveScroll: true,
        onFinish: () => (turningOff.value = null),
    });
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head :title="'Scanner - ' + heading.name" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <TrainingHeader :heading="heading" tab="attendance" />

        <p class="max-w-[70ch] text-muted-foreground">
            A scanner link turns any phone into an attendance scanner for this
            training. The phone needs internet once, to save the list. After
            that it works without, and sends the attendance when the internet is
            back. One link can be used on several phones.
        </p>

        <section
            v-if="made"
            class="grid items-center gap-6 rounded-2xl border-2 border-primary bg-card p-5 sm:grid-cols-[auto_1fr] sm:p-6"
            aria-label="New scanner link"
        >
            <div
                class="mx-auto w-44 rounded-lg bg-white p-2 [&_svg]:h-auto [&_svg]:w-full"
                role="img"
                aria-label="QR code that opens the scanner link"
                v-html="made.qr"
            />
            <div class="grid min-w-0 gap-3">
                <h2 class="text-xl font-semibold">
                    {{
                        made.practice
                            ? 'The practice scanner is ready'
                            : 'The scanner is ready'
                    }}
                </h2>
                <p>
                    Scan this with the helper's phone or send them the link,
                    then give them the code.
                </p>
                <p class="wrap-anywhere">{{ made.url }}</p>
                <p>
                    Code
                    <b class="ml-2 text-3xl tracking-[0.2em] tabular-nums">{{
                        made.code
                    }}</b>
                </p>
                <Button class="justify-self-start" @click="copy"
                    ><Copy aria-hidden="true" />Copy link and code</Button
                >
                <Notice tone="warning"
                    >The link and code are shown only now. If you lose them,
                    make a new link and turn this one off.</Notice
                >
            </div>
        </section>

        <form
            class="grid max-w-xl gap-4 rounded-2xl border bg-card p-5 sm:p-6"
            @submit.prevent="create"
        >
            <h2 class="text-xl font-semibold">Set up scanner</h2>
            <div class="grid gap-2">
                <Label for="label">Name (optional)</Label>
                <Input
                    id="label"
                    v-model="form.label"
                    maxlength="60"
                    placeholder="Main door"
                />
                <InputError :message="form.errors.label" />
            </div>
            <div class="flex items-start gap-3">
                <Checkbox
                    id="practice"
                    class="mt-0.5"
                    :model-value="form.practice"
                    @update:model-value="(v) => (form.practice = v === true)"
                />
                <Label for="practice" class="block leading-normal"
                    >For practice
                    <span class="block font-normal text-muted-foreground"
                        >Works on any day and records nothing.</span
                    ></Label
                >
            </div>
            <Button class="justify-self-start" :disabled="form.processing"
                >Create link</Button
            >
        </form>

        <ListCard>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Scanner</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="max-sm:hidden">Last used</TableHead>
                        <TableHead class="max-md:hidden">Works until</TableHead>
                        <TableHead
                            ><span class="sr-only">Action</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="!scanners.length" :colspan="5"
                        ><EmptyState title="No scanner links yet"
                    /></TableEmpty>
                    <TableRow v-for="scanner in scanners" :key="scanner.id">
                        <TableCell class="whitespace-normal">
                            <b class="font-medium">{{
                                scanner.label ?? `Scanner ${scanner.id}`
                            }}</b>
                            <span class="block text-sm text-muted-foreground"
                                >{{ scanner.practice ? 'Practice. ' : ''
                                }}{{ scanner.by }}</span
                            >
                        </TableCell>
                        <TableCell
                            ><Badge
                                :variant="
                                    scanner.state === 'active'
                                        ? 'success'
                                        : 'secondary'
                                "
                                >{{ STATES[scanner.state] }}</Badge
                            ></TableCell
                        >
                        <TableCell class="max-sm:hidden">{{
                            scanner.lastUsed ?? 'Not yet'
                        }}</TableCell>
                        <TableCell class="max-md:hidden">{{
                            scanner.expires
                        }}</TableCell>
                        <TableCell class="text-right">
                            <template v-if="scanner.state === 'active'">
                                <Button
                                    v-if="turningOff !== scanner.id"
                                    size="sm"
                                    variant="outline"
                                    :aria-label="`Turn off ${scanner.label ?? `scanner ${scanner.id}`}`"
                                    @click="turningOff = scanner.id"
                                    >Turn off</Button
                                >
                                <Button
                                    v-else
                                    size="sm"
                                    variant="destructive"
                                    @click="turnOff(scanner.id)"
                                    >Yes, turn off</Button
                                >
                            </template>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </ListCard>
    </div>
</template>
