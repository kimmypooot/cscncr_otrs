<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Award,
    CalendarDays,
    CircleCheck,
    Clock,
    Plus,
    QrCode,
    ReceiptText,
} from '@lucide/vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { statusVariant } from '@/lib/status';
import {
    index as dashboard,
    offered as offeredTrainings,
    section,
} from '@/routes/my-trainings';
import { create as registrationCreate } from '@/routes/registration';
import { needsProof, type Registration } from '@/types/participant';

const props = defineProps<{
    registrations: Registration[];
    offered: {
        id: number;
        name: string;
        dates: string;
        deadline: string | null;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});

const participant = computed(() => usePage().props.auth.participant);
const upcoming = computed(() => props.registrations.filter((r) => r.upcoming));
const unpaid = computed(() => props.registrations.filter(needsProof));
const checking = computed(() =>
    props.registrations.filter(
        (r) => r.canUpload && r.hasProof && r.status === 'Pending',
    ),
);
const certificates = computed(
    () => props.registrations.filter((r) => r.hasCertificate).length,
);
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <section
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-linear-to-r from-[#0b1c45] to-[#142c66] px-5 py-5 text-white"
        >
            <div class="min-w-0">
                <h1 class="text-2xl font-bold tracking-tight">
                    Welcome, {{ participant?.name }}
                </h1>
                <p class="text-sm wrap-anywhere text-white/80">
                    {{ participant?.email }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button size="sm" variant="secondary" as-child>
                    <Link :href="section('qr-code')"
                        ><QrCode class="size-4" />My QR Code</Link
                    >
                </Button>
                <Button size="sm" variant="secondary" as-child>
                    <Link :href="offeredTrainings()"
                        ><Plus class="size-4" />Register for a Training</Link
                    >
                </Button>
            </div>
        </section>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                label="Upcoming Trainings"
                :value="upcoming.length"
                :icon="CalendarDays"
            />
            <StatCard
                label="Proof of Payment Needed"
                :value="unpaid.length"
                :icon="ReceiptText"
                :tone="unpaid.length ? 'warning' : undefined"
            />
            <StatCard
                label="All Trainings"
                :value="registrations.length"
                :icon="CircleCheck"
                tone="success"
            />
            <StatCard
                label="Certificates"
                :value="certificates"
                :icon="Award"
            />
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <Card class="gap-3 xl:col-span-2">
                <CardHeader><CardTitle>Needs attention</CardTitle></CardHeader>
                <CardContent>
                    <p
                        v-if="!unpaid.length && !checking.length"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing is waiting on you.
                    </p>
                    <ul class="divide-y">
                        <li
                            v-for="r in unpaid"
                            :key="r.id"
                            class="flex flex-wrap items-center gap-3 py-3"
                        >
                            <ReceiptText
                                class="size-5 shrink-0 text-destructive"
                                aria-hidden="true"
                            />
                            <p class="min-w-0 flex-1 basis-48 text-sm">
                                Upload your proof of payment for
                                <strong>{{ r.training }}</strong>, {{ r.dates }}
                            </p>
                            <Button size="sm" variant="outline" as-child>
                                <Link
                                    :href="
                                        section('trainings', {
                                            query: { upload: r.id },
                                        })
                                    "
                                >
                                    Upload<span class="sr-only">
                                        for {{ r.training }}</span
                                    ><ArrowRight class="size-4" />
                                </Link>
                            </Button>
                        </li>
                        <li
                            v-for="r in checking"
                            :key="r.id"
                            class="flex items-center gap-3 py-3"
                        >
                            <Clock
                                class="size-5 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p class="text-sm">
                                Your proof of payment for
                                <strong>{{ r.training }}</strong> was received
                                and is being processed.
                            </p>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card class="gap-3">
                <CardHeader
                    ><CardTitle>Upcoming Trainings</CardTitle></CardHeader
                >
                <CardContent class="flex flex-1 flex-col gap-3">
                    <p
                        v-if="!upcoming.length"
                        class="text-sm text-muted-foreground"
                    >
                        You have no upcoming trainings.
                    </p>
                    <ul class="flex flex-col gap-3">
                        <li
                            v-for="r in upcoming"
                            :key="r.id"
                            class="border-l-4 border-chart-1 pl-3"
                        >
                            <p class="text-sm font-medium">{{ r.training }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ r.dates
                                }}<template v-if="r.mode">
                                    · {{ r.mode }}</template
                                >
                            </p>
                            <Badge
                                class="mt-1"
                                :variant="statusVariant(r.status)"
                                >{{ r.status }}</Badge
                            >
                        </li>
                    </ul>
                    <Link
                        :href="section('trainings')"
                        class="mt-auto text-sm font-medium text-primary hover:underline"
                        >Open My Trainings</Link
                    >
                </CardContent>
            </Card>

            <Card class="gap-3 xl:col-span-3">
                <CardHeader
                    ><CardTitle>Open for Registration</CardTitle></CardHeader
                >
                <CardContent class="flex flex-col gap-3">
                    <p
                        v-if="!offered.length"
                        class="text-sm text-muted-foreground"
                    >
                        No trainings are open for registration right now.
                    </p>
                    <ul class="divide-y">
                        <li
                            v-for="t in offered"
                            :key="t.id"
                            class="flex flex-wrap items-center gap-3 py-3"
                        >
                            <div class="min-w-0 flex-1 basis-48">
                                <p class="text-sm font-medium">{{ t.name }}</p>
                                <p class="text-xs text-muted-foreground">
                                    {{ t.dates
                                    }}<template v-if="t.deadline">
                                        · Registration Deadline:
                                        {{ t.deadline }}</template
                                    >
                                </p>
                            </div>
                            <Button size="sm" as-child>
                                <Link :href="registrationCreate(t.id)"
                                    >Register<span class="sr-only">
                                        for {{ t.name }}</span
                                    ></Link
                                >
                            </Button>
                        </li>
                    </ul>
                    <Link
                        :href="offeredTrainings()"
                        class="text-sm font-medium text-primary hover:underline"
                        >See all CSC NCR Offered Trainings</Link
                    >
                </CardContent>
            </Card>
        </div>
    </div>
</template>
