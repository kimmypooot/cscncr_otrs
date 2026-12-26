<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { evaluation } from '@/routes/my-trainings';

/** The days whose speakers a participant can evaluate. */
defineProps<{
    registration: number;
    training: string;
    days: { day: number; date: string; open: boolean; done: boolean }[];
}>();
</script>

<template>
    <section class="mt-4 border-t pt-4">
        <h4 class="font-semibold">
            Speaker evaluations<span class="sr-only">: {{ training }}</span>
        </h4>
        <ul class="mt-1 divide-y">
            <li
                v-for="d in days"
                :key="d.day"
                class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3"
            >
                <span class="mr-auto"
                    >Day {{ d.day }},
                    <span class="text-muted-foreground">{{
                        d.date
                    }}</span></span
                >
                <span v-if="!d.open" class="text-sm text-muted-foreground"
                    >Opens on {{ d.date }}</span
                >
                <template v-else>
                    <Badge v-if="d.done" variant="success">Sent</Badge>
                    <Button
                        size="sm"
                        :variant="d.done ? 'outline' : 'default'"
                        as-child
                    >
                        <Link
                            :href="evaluation([registration, d.day])"
                            :aria-label="`${d.done ? 'Change' : 'Evaluate'}, day ${d.day} of ${training}`"
                            >{{ d.done ? 'Change' : 'Evaluate' }}</Link
                        >
                    </Button>
                </template>
            </li>
        </ul>
    </section>
</template>
