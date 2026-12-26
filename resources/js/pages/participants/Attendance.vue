<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { statusVariant } from '@/lib/status';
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
    days: { date: string; today: boolean; time: string | null }[];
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

const marking = ref<number | null>(null);
const form = useForm({ present: true });

function mark(entry: Entry, present: boolean) {
    marking.value = entry.id;
    form.present = present;
    form.post(store([entry.id, entry.code]).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Attendance" />

    <div class="mx-auto flex w-full max-w-lg grow flex-col gap-4 p-4 sm:p-6">
        <PageHeader title="Attendance" />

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
            This QR code has {{ entries.length }} registrations today. Please
            choose the right name and training.
        </p>

        <Card v-for="entry in entries" :key="entry.id">
            <CardHeader>
                <h2 class="wide text-2xl font-semibold wrap-anywhere">
                    {{ entry.name }}
                </h2>
                <p class="text-sm text-muted-foreground">{{ entry.agency }}</p>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <p class="font-medium">{{ entry.training }}</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">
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
                        v-if="today(entry)?.time"
                        class="flex items-center gap-3 rounded-xl bg-success px-4 py-4 text-success-foreground"
                        role="status"
                    >
                        <CircleCheck
                            class="size-7 shrink-0"
                            aria-hidden="true"
                        />
                        <p>
                            <strong>Present today</strong>, recorded at
                            {{ today(entry)?.time }}
                        </p>
                    </div>
                    <Button
                        v-else
                        size="lg"
                        class="h-16 w-full text-xl"
                        :disabled="form.processing"
                        @click="mark(entry, true)"
                        >Mark present</Button
                    >
                    <Button
                        v-if="today(entry)?.time"
                        variant="outline"
                        class="h-auto min-h-11 whitespace-normal"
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

                <div class="flex flex-col gap-2 border-t pt-4 text-sm">
                    <p
                        v-for="day in entry.days"
                        :key="day.date"
                        class="flex justify-between gap-3"
                    >
                        <span>{{ day.date }}</span>
                        <span
                            :class="day.time ? '' : 'text-muted-foreground'"
                            >{{ day.time ?? 'Not recorded' }}</span
                        >
                    </p>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
