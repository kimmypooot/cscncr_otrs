<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    Award,
    Check,
    CircleSlash,
    Clock,
    Info,
    Mail,
    MapPin,
    Maximize2,
    ReceiptText,
    Search,
    Video,
} from '@lucide/vue';
import AddToCalendar from '@/components/AddToCalendar.vue';
import BankDetails from '@/components/BankDetails.vue';
import DateTile from '@/components/DateTile.vue';
import FileDrop from '@/components/FileDrop.vue';
import MyEvaluations from '@/components/MyEvaluations.vue';
import MyMailedReceipt from '@/components/MyMailedReceipt.vue';
import MyOutputs from '@/components/MyOutputs.vue';
import MyQrCode from '@/components/MyQrCode.vue';
import MyRefund from '@/components/MyRefund.vue';
import MySlots from '@/components/MySlots.vue';
import SunRays from '@/components/SunRays.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { longDay, sentence, steps } from '@/lib/registration';
import { attendanceText } from '@/lib/status';
import {
    file,
    offered,
    proof,
    qr as qrImage,
    withdraw,
} from '@/routes/my-trainings';
import {
    type CourierSettings,
    hasQr,
    type Registration,
    type SlotRequest,
} from '@/types/participant';

const props = defineProps<{
    registrations: Registration[];
    /** The one to lead with; the server decides. */
    next: number | null;
    received: number | null;
    upload: number | null;
    /** Null while HRD has not said where to pay the courier fee. */
    courier: CourierSettings | null;
    slots: SlotRequest[];
}>();

const firstName = computed(
    () => usePage().props.auth.participant?.name.split(' ')[0] ?? '',
);

const byDate = (a: Registration, b: Registration) =>
    (a.starts ?? '9999').localeCompare(b.starts ?? '9999');
const dropped = (r: Registration) =>
    r.state === 'cancelled' || r.state === 'not_qualified';
/** Over, but the participant still has something to do or wait for here. */
const unpaid = (r: Registration) =>
    !r.upcoming && (r.state === 'pay' || r.state === 'checking');

const groups = computed(() =>
    [
        {
            title: 'Upcoming trainings',
            rows: props.registrations
                .filter((r) => r.upcoming)
                .sort((a, b) => +dropped(a) - +dropped(b) || byDate(a, b)),
        },
        {
            title: 'Past trainings still to be paid',
            rows: props.registrations.filter(unpaid).sort(byDate),
        },
    ].filter((group) => group.rows.length),
);
const past = computed(() =>
    props.registrations.filter((r) => !r.upcoming && !unpaid(r)),
);

/** Picked by a link or a button on the page; otherwise the page decides. */
const chosen = ref<number | null>(
    props.registrations.find(
        (r) => r.id === props.upload && r.canUpload && r.fee !== 'Free',
    )?.id ?? null,
);

/** What the blue area is about: one registration, or none. */
const focus = computed(
    () =>
        props.registrations.find((r) => r.id === chosen.value) ??
        props.registrations.find((r) => r.id === props.next) ??
        null,
);
const paying = computed(
    () =>
        focus.value !== null &&
        (focus.value.state === 'pay' || focus.value.id === chosen.value),
);

const hero = computed(() => {
    const r = focus.value;

    if (r === null) {
        return props.registrations.length
            ? {
                  label: `Welcome back, ${firstName.value}`,
                  title: 'Find your next training',
                  text: 'Choose a schedule and register. It will then appear on this page.',
              }
            : {
                  label: `Welcome, ${firstName.value}`,
                  title: 'Find your first training',
                  text: 'Choose a schedule and register. Your trainings will then appear on this page.',
              };
    }

    const what = r.dates ? `${r.training}, ${r.dates}` : r.training;

    if (paying.value) {
        return r.hasProof
            ? {
                  label: 'Your receipt',
                  title: 'Replace your receipt',
                  text: `${what}. The new file takes the place of the one you sent.`,
              }
            : {
                  label: 'Your next step',
                  title: 'Pay for your training and upload your receipt',
                  text: r.upcoming
                      ? `${what}. This confirms your slot.`
                      : `${what}. Certificates are released only after payment.`,
              };
    }

    if (r.state === 'contact') {
        return {
            label: 'Your next step',
            title: 'Contact HRD about your payment',
            text: `${what}. ${sentence(r)}`,
        };
    }

    if (r.state === 'checking') {
        return {
            label: 'Nothing to do for now',
            title: "We're checking your payment",
            text: `We received your receipt for ${what}. This page will show when it is confirmed.`,
        };
    }

    return hasQr(r)
        ? {
              label: "You're ready",
              title: `Bring your QR code${r.starts ? ` on ${longDay(r.starts)}` : ''}`,
              text: `${r.training}. Show it to the CSC staff at ${r.venue || 'the venue'} each day. It records your attendance.`,
          }
        : {
              label: "You're ready",
              title: r.training,
              text: `${r.dates ?? ''}. ${sentence(r)}`.replace(/^\. /, ''),
          };
});

const ICONS: Record<Registration['state'], typeof Info> = {
    cancelled: CircleSlash,
    not_qualified: CircleSlash,
    completed: Award,
    ready: Mail,
    ended: Clock,
    checking: Clock,
    pay: ReceiptText,
    contact: Info,
};
const iconOf = (r: Registration) =>
    r.withdrawing
        ? Clock
        : r.state === 'ready' && r.attendance
          ? MapPin
          : ICONS[r.state];

/** Only facts that exist; an online training has no use for a blank OR number. */
const facts = (r: Registration) =>
    [
        ['Participant Name', r.name],
        ['Registration Fee', r.fee],
        ['Payment Status', r.fee === 'Free' ? '' : r.status],
        ['OR No.', r.orno],
        ['Date of OR', r.orno ? r.ordate : ''],
        ['Proof of Payment', r.hasProof ? 'Submitted' : 'Not yet submitted'],
        ['Status of Training', r.statusTraining],
    ].filter(([, value]) => value);

const receivedRow = computed(() =>
    props.registrations.find((r) => r.id === props.received),
);

const form = useForm({ proof_file: null as File | null, consent: false });
const heading = useTemplateRef('heading');
const qr = ref(false);

/** By hand: form.reset() goes back to the last file sent, which belongs to another training. */
function empty() {
    form.proof_file = null;
    form.consent = false;
    form.clearErrors();
    chosen.value = null;
}

async function choose(id: number) {
    empty();
    chosen.value = id;
    await nextTick();
    heading.value?.focus();
    heading.value?.scrollIntoView({ block: 'center' });
}

function submit(id: number) {
    form.post(proof(id).url, { onSuccess: empty });
}

const leaving = ref<Registration | null>(null);
const leave = useForm({ reason: '' });

function askToWithdraw(r: Registration) {
    leave.reason = '';
    leave.clearErrors();
    leaving.value = r;
}

function sendWithdrawal() {
    if (leaving.value === null) return;

    leave.post(withdraw(leaving.value.id).url, {
        preserveScroll: true,
        onSuccess: () => (leaving.value = null),
    });
}

const HOW = [
    ['Choose a training', 'Pick a schedule and register.'],
    ['Pay, if there is a fee', 'Then upload your receipt here.'],
    ['Attend', 'Online, or at the venue with your QR code.'],
    ['Get your certificate', 'Download it from this account.'],
];
const sun = 'bg-sun text-deep hover:bg-[#ffd04a]';
const pane = 'bg-card p-6 text-card-foreground sm:px-8';
const badge =
    'grid size-7 shrink-0 place-items-center rounded-full bg-primary text-sm text-primary-foreground';
</script>

<template>
    <Head title="My Trainings" />
    <h1 class="sr-only">My Trainings</h1>

    <div class="grid grid-cols-1 gap-8">
        <p
            v-if="receivedRow"
            class="flex items-start gap-3 rounded-lg bg-success p-4 text-success-foreground"
            role="status"
        >
            <Check class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            Submitted successfully! We received your proof of payment for
            {{ receivedRow.training }}. Our team will process it shortly.
        </p>

        <MySlots v-if="slots.length" :slots="slots" />

        <section
            class="relative isolate overflow-hidden rounded-2xl bg-seal text-white"
        >
            <SunRays
                class="absolute -right-24 -bottom-56 -z-10 w-[420px] text-white/6"
            />
            <div
                class="flex flex-wrap items-center gap-x-8 gap-y-5 p-6 sm:px-8"
            >
                <div class="min-w-0 flex-1 basis-80">
                    <p class="font-semibold text-sun">{{ hero.label }}</p>
                    <h2
                        ref="heading"
                        tabindex="-1"
                        class="wide mt-1 text-xl font-semibold wrap-anywhere outline-none"
                    >
                        {{ hero.title }}
                    </h2>
                    <p class="mt-2 max-w-[64ch] text-white/90">
                        {{ hero.text }}
                    </p>
                </div>
                <Button v-if="!focus" size="lg" :class="sun" as-child>
                    <Link :href="offered()"
                        ><Search aria-hidden="true" />Find a training</Link
                    >
                </Button>
                <div
                    v-else-if="
                        !paying && hasQr(focus) && focus.state === 'ready'
                    "
                    class="flex items-center gap-4"
                >
                    <img
                        :src="qrImage().url"
                        alt=""
                        class="w-22 rounded-lg bg-white p-1 max-sm:hidden"
                    />
                    <Button size="lg" :class="sun" @click="qr = true"
                        ><Maximize2 aria-hidden="true" />Show QR code</Button
                    >
                </div>
                <div
                    v-else-if="!paying && focus.joinLink"
                    class="flex max-w-full flex-wrap items-center gap-x-4 gap-y-2"
                >
                    <Button size="lg" :class="sun" as-child>
                        <a :href="focus.joinLink" target="_blank" rel="noopener"
                            ><Video aria-hidden="true" />Join online</a
                        >
                    </Button>
                    <a
                        :href="focus.joinLink"
                        target="_blank"
                        rel="noopener"
                        class="max-w-xs text-sm wrap-anywhere underline"
                        >{{ focus.joinLink }}</a
                    >
                </div>
            </div>

            <div
                v-if="focus && paying"
                class="grid gap-px border-t border-white/20 bg-white/20 lg:grid-cols-2"
            >
                <div :class="pane">
                    <h3 class="flex items-center gap-3 font-semibold">
                        <span :class="badge">1</span>Pay the fee
                    </h3>
                    <BankDetails :fee="focus.fee" class="mt-4" />
                </div>
                <form
                    :class="pane"
                    novalidate
                    @submit.prevent="submit(focus.id)"
                >
                    <h3 class="flex items-center gap-3 font-semibold">
                        <span :class="badge">2</span>
                        <label for="proof_file">{{
                            focus.hasProof
                                ? 'Upload the new receipt'
                                : 'Upload your receipt'
                        }}</label>
                    </h3>
                    <FileDrop
                        id="proof_file"
                        v-model="form.proof_file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        describedby="proof-hint"
                        required
                        class="mt-4"
                    />
                    <p
                        id="proof-hint"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        Must clearly show a confirmed or completed payment
                        transaction. Screenshots of online payments and mobile
                        bank transfers are accepted. Accepted formats: PDF, JPG,
                        PNG. Max 3MB.
                    </p>
                    <p
                        v-if="form.errors.proof_file"
                        class="mt-1 text-sm text-late"
                        role="alert"
                    >
                        {{ form.errors.proof_file }}
                    </p>
                    <UploadProgress
                        :progress="form.proof_file ? form.progress : null"
                    />
                    <p class="mt-4 text-sm text-muted-foreground">
                        In compliance with the
                        <strong>Data Privacy Act of 2012</strong>, the personal
                        information you provide on this form will be collected
                        and used strictly for official communication and
                        processing purposes related to your training enrollment.
                    </p>
                    <label for="consent" class="mt-3 flex items-start gap-3">
                        <Checkbox
                            id="consent"
                            v-model="form.consent"
                            class="mt-1"
                        />
                        I consent to the collection and use of my information as
                        described above.
                    </label>
                    <p
                        v-if="form.errors.consent"
                        class="mt-1 text-sm text-late"
                        role="alert"
                    >
                        {{ form.errors.consent }}
                    </p>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            size="lg"
                            :loading="form.processing"
                            >Send receipt</Button
                        >
                        <Button
                            v-if="focus.id === chosen"
                            type="button"
                            size="lg"
                            variant="ghost"
                            @click="empty"
                            >Cancel</Button
                        >
                    </div>
                </form>
            </div>
        </section>

        <section v-if="!registrations.length">
            <h2 class="wide text-lg font-semibold">How it works</h2>
            <ol class="mt-5 grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="([title, text], i) in HOW"
                    :key="title"
                    class="flex gap-4"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-full bg-primary font-semibold text-primary-foreground"
                        >{{ i + 1 }}</span
                    >
                    <div>
                        <h3 class="font-semibold">{{ title }}</h3>
                        <p class="text-muted-foreground">{{ text }}</p>
                    </div>
                </li>
            </ol>
        </section>

        <section v-for="group in groups" :key="group.title">
            <h2 class="wide text-lg font-semibold">{{ group.title }}</h2>
            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                <article
                    v-for="r in group.rows"
                    :key="r.id"
                    class="flex flex-col rounded-2xl border bg-card p-6"
                >
                    <div class="flex flex-wrap gap-x-7 gap-y-4">
                        <DateTile
                            :start="r.starts"
                            :end="r.ends"
                            class="shrink-0"
                        />
                        <div class="min-w-0 flex-1 basis-56">
                            <h3 class="text-base font-semibold wrap-anywhere">
                                {{ r.training }}
                            </h3>
                            <p class="mt-1 text-muted-foreground">
                                {{ r.venue || r.dates }}
                            </p>
                            <p class="mt-2 flex flex-wrap gap-2">
                                <Badge v-if="r.mode" variant="secondary">{{
                                    r.mode
                                }}</Badge>
                            </p>
                        </div>
                    </div>

                    <ol v-if="steps(r)" class="mt-6 grid grid-cols-4">
                        <li
                            v-for="(name, i) in steps(r)!.names"
                            :key="name"
                            class="relative pr-1 text-xs sm:text-sm"
                            :aria-current="
                                i === steps(r)!.at ? 'step' : undefined
                            "
                        >
                            <span
                                v-if="i < 3"
                                class="absolute top-3 left-0 h-1 w-full"
                                :class="
                                    i < steps(r)!.at ? 'bg-ok' : 'bg-border'
                                "
                            />
                            <span
                                class="relative grid size-7 place-items-center rounded-full border-3 text-white"
                                :class="
                                    i < steps(r)!.at
                                        ? 'border-ok bg-ok'
                                        : i === steps(r)!.at
                                          ? 'border-primary bg-card ring-4 ring-primary/15'
                                          : 'border-border bg-card'
                                "
                            >
                                <Check
                                    v-if="i < steps(r)!.at"
                                    class="size-4"
                                    stroke-width="3"
                                    aria-hidden="true"
                                />
                                <i
                                    v-else-if="i === steps(r)!.at"
                                    class="size-2.5 rounded-full bg-primary"
                                />
                            </span>
                            <span
                                class="mt-2 block leading-tight"
                                :class="
                                    i === steps(r)!.at
                                        ? 'font-semibold'
                                        : i > steps(r)!.at
                                          ? 'text-muted-foreground'
                                          : ''
                                "
                                >{{ name
                                }}<span class="sr-only">{{
                                    i < steps(r)!.at
                                        ? ', done'
                                        : i === steps(r)!.at
                                          ? ', now'
                                          : ', later'
                                }}</span></span
                            >
                        </li>
                    </ol>

                    <p
                        class="mt-6 flex items-start gap-3 rounded-lg p-4 text-[15px]"
                        :class="
                            r.state === 'pay'
                                ? 'bg-warning text-warning-foreground'
                                : 'bg-secondary'
                        "
                    >
                        <component
                            :is="iconOf(r)"
                            class="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />{{ sentence(r) }}
                    </p>

                    <div
                        v-if="r.joinLink"
                        class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2"
                    >
                        <Button as-child>
                            <a :href="r.joinLink" target="_blank" rel="noopener"
                                ><Video aria-hidden="true" />Join online<span
                                    class="sr-only"
                                    >: {{ r.training }}</span
                                ></a
                            >
                        </Button>
                        <a
                            :href="r.joinLink"
                            target="_blank"
                            rel="noopener"
                            class="min-w-0 flex-1 basis-52 text-sm wrap-anywhere text-primary underline"
                            >{{ r.joinLink }}</a
                        >
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2 empty:hidden">
                        <Button
                            v-if="
                                r.state === 'pay' &&
                                !r.withdrawing &&
                                focus?.id !== r.id
                            "
                            @click="choose(r.id)"
                            >Pay for this training</Button
                        >
                        <Button
                            v-if="
                                r.state === 'checking' &&
                                r.canUpload &&
                                chosen !== r.id
                            "
                            variant="outline"
                            @click="choose(r.id)"
                            >Replace receipt</Button
                        >
                        <Button v-if="r.hasProof" variant="outline" as-child>
                            <a
                                :href="file([r.id, 'proof']).url"
                                target="_blank"
                                rel="noopener"
                                >View receipt</a
                            >
                        </Button>
                        <Button
                            v-if="hasQr(r) && r.state === 'ready'"
                            variant="outline"
                            @click="qr = true"
                            >Show QR code</Button
                        >
                        <AddToCalendar
                            v-if="r.googleCalendar"
                            :registration="r.id"
                            :training="r.training"
                            :google="r.googleCalendar"
                        />
                        <Button v-if="r.hasCertificate" as-child>
                            <a
                                :href="file([r.id, 'certificate']).url"
                                target="_blank"
                                rel="noopener"
                                >View certificate</a
                            >
                        </Button>
                        <Button
                            v-if="r.canWithdraw"
                            variant="ghost"
                            :aria-label="'Withdraw from ' + r.training"
                            @click="askToWithdraw(r)"
                            >Withdraw</Button
                        >
                    </div>

                    <MyOutputs
                        v-if="r.outputs"
                        :registration="r.id"
                        :training="r.training"
                        :days="r.outputs"
                    />
                    <MyEvaluations
                        v-if="r.evaluations.length"
                        :registration="r.id"
                        :training="r.training"
                        :days="r.evaluations"
                    />
                    <MyRefund
                        v-if="r.refund || r.canRefund"
                        class="basis-full"
                        :registration="r"
                    />
                    <MyMailedReceipt
                        v-if="r.mailedReceipt || (courier && r.canMailReceipt)"
                        class="basis-full"
                        :registration="r"
                        :courier="courier"
                    />

                    <details class="mt-4 border-t pt-3">
                        <summary
                            class="cursor-pointer py-1.5 font-medium text-primary"
                        >
                            Payment and attendance details<span class="sr-only"
                                >: {{ r.training }}</span
                            >
                        </summary>
                        <dl class="mt-2 grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            <div
                                v-for="[label, value] in facts(r)"
                                :key="String(label)"
                            >
                                <dt class="text-sm text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd class="wrap-anywhere">{{ value }}</dd>
                            </div>
                            <div v-for="day in r.attendance" :key="day.date">
                                <dt class="text-sm text-muted-foreground">
                                    Attendance, {{ day.date }}
                                </dt>
                                <dd>
                                    {{ attendanceText(day) }}
                                </dd>
                            </div>
                        </dl>
                        <BankDetails
                            v-if="r.state === 'checking'"
                            class="mt-4 rounded-lg bg-muted p-4"
                        />
                    </details>
                </article>
            </div>
        </section>

        <section v-if="past.length">
            <h2 class="wide text-lg font-semibold">Past trainings</h2>
            <ul class="mt-4 divide-y rounded-2xl border bg-card px-6">
                <li
                    v-for="r in past"
                    :key="r.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-3 py-4"
                >
                    <div class="min-w-0 flex-1 basis-52">
                        <h3 class="font-semibold wrap-anywhere">
                            {{ r.training }}
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            {{ r.dates }}
                        </p>
                        <p v-if="r.state !== 'completed'" class="mt-1 text-sm">
                            {{ sentence(r) }}
                        </p>
                        <details class="mt-1 text-sm">
                            <summary
                                class="cursor-pointer py-1 text-muted-foreground"
                            >
                                Details<span class="sr-only"
                                    >: {{ r.training }}</span
                                >
                            </summary>
                            <dl
                                class="mt-1 grid gap-x-6 gap-y-2 sm:grid-cols-2"
                            >
                                <div
                                    v-for="[label, value] in [
                                        ...facts(r),
                                        ...(r.attendance ?? []).map((day) => [
                                            `Attendance, ${day.date}`,
                                            attendanceText(day),
                                        ]),
                                    ]"
                                    :key="String(label)"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="wrap-anywhere">{{ value }}</dd>
                                </div>
                            </dl>
                        </details>
                    </div>
                    <Button v-if="r.hasProof" variant="outline" as-child>
                        <a
                            :href="file([r.id, 'proof']).url"
                            target="_blank"
                            rel="noopener"
                            >View receipt</a
                        >
                    </Button>
                    <Button v-if="r.hasCertificate" variant="outline" as-child>
                        <a
                            :href="file([r.id, 'certificate']).url"
                            target="_blank"
                            rel="noopener"
                            ><Award aria-hidden="true" />View certificate</a
                        >
                    </Button>
                    <MyOutputs
                        v-if="r.outputs"
                        class="basis-full"
                        :registration="r.id"
                        :training="r.training"
                        :days="r.outputs"
                    />
                    <MyEvaluations
                        v-if="r.evaluations.length"
                        :registration="r.id"
                        :training="r.training"
                        :days="r.evaluations"
                    />
                    <MyRefund
                        v-if="r.refund || r.canRefund"
                        class="basis-full"
                        :registration="r"
                    />
                    <MyMailedReceipt
                        v-if="r.mailedReceipt || (courier && r.canMailReceipt)"
                        class="basis-full"
                        :registration="r"
                        :courier="courier"
                    />
                </li>
            </ul>
        </section>
    </div>
    <MyQrCode v-model:open="qr" />
    <Dialog
        :open="leaving !== null"
        @update:open="(open) => !open && (leaving = null)"
    >
        <DialogContent>
            <form class="space-y-4" @submit.prevent="sendWithdrawal">
                <DialogHeader>
                    <DialogTitle>Ask to withdraw</DialogTitle>
                    <DialogDescription>
                        {{ leaving?.training }}. Your slot is kept until the
                        office replies by email. If your payment was confirmed,
                        you can then ask for a refund here.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-1.5">
                    <Label for="reason">Why do you want to withdraw?</Label>
                    <Textarea
                        id="reason"
                        v-model="leave.reason"
                        maxlength="500"
                        rows="4"
                        required
                    />
                    <p
                        v-if="leave.errors.reason"
                        class="text-sm text-late"
                        role="alert"
                    >
                        {{ leave.errors.reason }}
                    </p>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="leaving = null"
                        >Keep my slot</Button
                    >
                    <Button type="submit" :loading="leave.processing"
                        >Send request</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
