<script setup lang="ts">
import { computed } from 'vue';
import { pesos } from '@/lib/refunds';
import type { AgencyRequest } from '@/types/agency-request';

/** What was asked, what was agreed and every paper so far. Both sides read the same. */
const props = defineProps<{
    request: AgencyRequest;
    /** Where a paper opens; HRD and the agency have their own address. */
    fileUrl: (id: number) => string;
    more?: [label: string, value: string | null][];
}>();

const facts = computed(() =>
    (
        [
            ['Dates asked for', props.request.dates],
            ['Venue asked for', props.request.venue],
            ['Dates agreed', props.request.confirmed?.dates],
            ['Venue agreed', props.request.confirmed?.venue],
            [
                'Estimated Number of Participants',
                props.request.people?.toString(),
            ],
            [
                'Payment',
                props.request.amount ? pesos(props.request.amount) : null,
            ],
            ['Handled by', props.request.handledBy],
            ['Asked on', props.request.asked],
            ...(props.more ?? []),
        ] as [string, string | null | undefined][]
    ).filter(([, value]) => value),
);
</script>

<template>
    <div class="grid gap-5">
        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 xl:grid-cols-4">
            <div v-for="[label, value] in facts" :key="label">
                <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                <dd class="font-medium wrap-anywhere">{{ value }}</dd>
            </div>
        </dl>
        <div v-if="request.requirements">
            <h3 class="text-sm text-muted-foreground">Requirements</h3>
            <p class="max-w-[80ch] wrap-anywhere whitespace-pre-line">
                {{ request.requirements }}
            </p>
        </div>
        <div v-if="request.reason">
            <h3 class="text-sm text-muted-foreground">Reason</h3>
            <p class="max-w-[80ch] wrap-anywhere whitespace-pre-line">
                {{ request.reason }}
            </p>
        </div>
        <div>
            <h3 class="text-sm text-muted-foreground">Documents</h3>
            <ul class="mt-1 divide-y">
                <li
                    v-for="f in request.files"
                    :key="f.id"
                    class="flex flex-wrap items-baseline gap-x-3 py-2"
                >
                    <a
                        :href="fileUrl(f.id)"
                        target="_blank"
                        rel="noopener"
                        class="font-medium text-primary underline"
                        >{{ f.label }}</a
                    >
                    <span
                        class="min-w-0 text-sm wrap-anywhere text-muted-foreground"
                        >{{ f.name }}, {{ f.at }}</span
                    >
                </li>
            </ul>
        </div>
    </div>
</template>
