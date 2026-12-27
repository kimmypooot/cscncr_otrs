<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { attendanceText, statusVariant } from '@/lib/status';
import { dashboard } from '@/routes';
import { store } from '@/routes/attendance';

interface Entry {
    id: number;
    code: string;
    name: string;
    agency: string | null;
    officeLabel: string;
    status: string;
    training: string;
    days: {
        date: string;
        today: boolean;
        status: string | null;
        time: string | null;
    }[];
}

defineProps<{
    /** Whose code was scanned, when this account may see them. */
    person: string | null;
    /** Usually one. More when they have two trainings today, or share an email address. */
    entries: Entry[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const today = (entry: Entry) => entry.days.find((day) => day.today);
const arrived = (entry: Entry) =>
    ['Present', 'Late'].includes(today(entry)?.status ?? '');

const marking = ref<number | null>(null);
const form = useForm({ present: true });

function mark(entry: Entry, present: boolean) {
    marking.value = entry.id;
    form.present = present;
    form.post(store([entry.id, entry.code]).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Record attendance" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Record attendance"
            text="Scan a participant's QR code with your phone's camera. Their name opens here for you to confirm."
        />

        <div class="mx-auto grid max-w-lg gap-4">
            <Card v-if="!entries.length" class="gap-3 border-destructive">
                <CardHeader>
                    <h2 class="text-xl font-semibold">
                        {{ person ?? 'No training today' }}
                    </h2>
                </CardHeader>
                <CardContent>
                    <p>
                        No face to face training today for this participant{{
                            person ? '' : ' under your office'
                        }}. Attendance cannot be recorded.
                    </p>
                </CardContent>
            </Card>

            <p
                v-if="entries.length > 1"
                class="rounded-md border bg-card px-4 py-3 text-sm"
            >
                This QR code has {{ entries.length }} registrations today.
                Please choose the right name and training.
            </p>

            <Card v-for="entry in entries" :key="entry.id" class="text-center">
                <CardHeader>
                    <p class="text-muted-foreground">
                        Is this the right person?
                    </p>
                    <h2 class="wide mt-1 text-2xl font-bold wrap-anywhere">
                        {{ entry.name }}
                    </h2>
                    <p>{{ entry.agency }}</p>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
                    <p class="font-semibold">{{ entry.training }}</p>
                    <p class="flex flex-wrap items-center justify-center gap-2">
                        Payment
                        <Badge :variant="statusVariant(entry.status)">{{
                            entry.status
                        }}</Badge>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ entry.officeLabel }}
                    </p>

                    <template v-if="today(entry)">
                        <div
                            v-if="arrived(entry)"
                            class="grid justify-items-center gap-2 rounded-xl bg-success p-5 text-success-foreground"
                            role="status"
                        >
                            <CircleCheck class="size-9" aria-hidden="true" />
                            <p>
                                <strong>{{ today(entry)?.status }} today</strong
                                >{{
                                    today(entry)?.time
                                        ? ', recorded at ' + today(entry)?.time
                                        : ''
                                }}
                            </p>
                        </div>
                        <Button
                            v-else
                            size="lg"
                            class="h-14 w-full text-lg"
                            :loading="form.processing && marking === entry.id"
                            :disabled="form.processing"
                            @click="mark(entry, true)"
                            >Mark present</Button
                        >
                        <Button
                            v-if="arrived(entry)"
                            variant="outline"
                            class="h-auto min-h-11 whitespace-normal"
                            :loading="form.processing && marking === entry.id"
                            :disabled="form.processing"
                            @click="mark(entry, false)"
                        >
                            Wrong person? Remove today's attendance
                        </Button>
                    </template>
                    <p v-else class="rounded-md border px-4 py-3 text-sm">
                        This training is not being held today.
                    </p>
                    <p
                        v-if="form.errors.present && marking === entry.id"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ form.errors.present }}
                    </p>

                    <div class="divide-y border-t text-left">
                        <p
                            v-for="day in entry.days"
                            :key="day.date"
                            class="flex justify-between gap-3 py-3"
                        >
                            <span>{{ day.date }}</span>
                            <span
                                :class="
                                    day.status ? '' : 'text-muted-foreground'
                                "
                                >{{ attendanceText(day) }}</span
                            >
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
