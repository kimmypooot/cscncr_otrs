<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { statusVariant } from '@/lib/status';
import { dashboard } from '@/routes';
import { store } from '@/routes/attendance';

const props = defineProps<{
    participant: {
        id: number;
        code: string;
        name: string;
        agency: string | null;
        officeLabel: string;
        status: string;
        training: string;
    };
    days: { date: string; today: boolean; time: string | null }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const today = computed(() => props.days.find((day) => day.today));
const form = useForm({ present: true });

function mark(present: boolean) {
    form.present = present;
    form.post(store([props.participant.id, props.participant.code]).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Attendance" />

    <div class="mx-auto flex w-full max-w-lg flex-1 flex-col gap-4 p-4">
        <Card>
            <CardHeader>
                <h1 class="text-2xl font-semibold">{{ participant.name }}</h1>
                <p class="text-sm text-muted-foreground">{{ participant.agency }}</p>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <p>{{ participant.training }}</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">
                    Payment Status
                    <Badge :variant="statusVariant(participant.status)">{{ participant.status }}</Badge>
                </p>
                <p class="text-sm text-muted-foreground">{{ participant.officeLabel }}</p>

                <template v-if="today">
                    <div v-if="today.time" class="rounded-md border border-green-600 bg-green-50 px-4 py-3 text-green-900" role="status">
                        <strong>Present today</strong>, recorded at {{ today.time }}.
                    </div>
                    <Button v-else size="lg" class="h-14 text-lg" :disabled="form.processing" @click="mark(true)">
                        Mark as Present
                    </Button>
                    <Button v-if="today.time" variant="outline" size="sm" :disabled="form.processing" @click="mark(false)">
                        Wrong person? Remove today's attendance
                    </Button>
                </template>
                <p v-else class="rounded-md border px-4 py-3 text-sm">This training is not being held today.</p>
                <p v-if="form.errors.present" class="text-sm text-destructive" role="alert">{{ form.errors.present }}</p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader><CardTitle>Attendance</CardTitle></CardHeader>
            <CardContent class="flex flex-col gap-2 text-sm">
                <p v-for="day in days" :key="day.date" class="flex justify-between gap-3">
                    <span>{{ day.date }}</span>
                    <span :class="day.time ? '' : 'text-muted-foreground'">{{ day.time ?? 'Not recorded' }}</span>
                </p>
            </CardContent>
        </Card>
    </div>
</template>
