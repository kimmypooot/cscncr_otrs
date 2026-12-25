<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Archive, BadgeCheck, Ban } from '@lucide/vue';

/**
 * Public authenticity result. Anyone holding the printed document can reach
 * this by scanning its QR, so it shows only what the server chose to send —
 * never remarks, actors, or audit history.
 */
const props = defineProps<{
    document: {
        document_code: string | null;
        document_type: string;
        series_label: string | null;
        subject: string;
        to_for: string;
        date_issued: string | null;
        status: string;
        issuing_office: string;
        issuing_unit: string;
    };
}>();

/**
 * ARCHIVED and REVOKED both resolve rather than 404.
 *
 * An archived document is a genuine past record and should still be
 * confirmable as genuine. A revoked one shows an explicit notice because
 * returning "not found" would make revocation indistinguishable from a token
 * that never existed — the exact ambiguity someone presenting a revoked
 * document benefits from.
 */
const presentation = computed(() => {
    switch (props.document.status) {
        case 'ACTIVE':
            return {
                icon: BadgeCheck,
                badge: 'default' as const,
                tone: 'text-emerald-600 dark:text-emerald-400',
                title: 'This document is authentic',
                description:
                    'This record was issued by the office named below and is currently valid.',
                alert: null,
            };
        case 'ARCHIVED':
            return {
                icon: Archive,
                badge: 'outline' as const,
                tone: 'text-muted-foreground',
                title: 'Authentic — archived record',
                description:
                    'This document was genuinely issued by the office below. It is no longer current, but it remains a legitimate past record.',
                alert: null,
            };
        case 'REVOKED':
            return {
                icon: Ban,
                badge: 'destructive' as const,
                tone: 'text-destructive',
                title: 'This document has been revoked',
                description:
                    'This record was issued by the office below, but has since been invalidated by the issuing office.',
                alert: 'Do not rely on this document. Contact the issuing office if it was presented to you as current.',
            };
        default:
            return {
                icon: BadgeCheck,
                badge: 'secondary' as const,
                tone: 'text-muted-foreground',
                title: 'Document record found',
                description: '',
                alert: null,
            };
    }
});

const formatDate = (value: string | null) =>
    value
        ? new Date(value).toLocaleDateString(undefined, {
              year: 'numeric',
              month: 'long',
              day: 'numeric',
          })
        : '—';

const fields = computed(() => [
    {
        label: 'Series number',
        value: props.document.series_label ?? props.document.document_type,
    },
    { label: 'Document type', value: props.document.document_type },
    { label: 'Subject', value: props.document.subject },
    { label: 'To / For', value: props.document.to_for },
    { label: 'Date issued', value: formatDate(props.document.date_issued) },
]);
</script>

<template>
    <Head title="Document Verification" />

    <div class="flex min-h-screen flex-col items-center bg-muted/40 px-4 py-10">
        <div class="w-full max-w-xl">
            <div class="mb-6 text-center">
                <p
                    class="text-sm font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Civil Service Commission
                </p>
                <p class="text-sm text-muted-foreground">
                    National Capital Region — Document Authenticity Verification
                </p>
            </div>

            <Card>
                <CardHeader class="items-center text-center">
                    <component
                        :is="presentation.icon"
                        :class="['mx-auto size-12', presentation.tone]"
                    />
                    <CardTitle class="mt-2">{{ presentation.title }}</CardTitle>
                    <CardDescription>{{
                        presentation.description
                    }}</CardDescription>
                </CardHeader>

                <CardContent class="flex flex-col gap-4">
                    <Alert v-if="presentation.alert" variant="destructive">
                        <AlertTitle>Revoked</AlertTitle>
                        <AlertDescription>{{
                            presentation.alert
                        }}</AlertDescription>
                    </Alert>

                    <div class="flex justify-center">
                        <Badge :variant="presentation.badge">{{
                            document.status
                        }}</Badge>
                    </div>

                    <Separator />

                    <dl class="flex flex-col gap-3">
                        <div v-for="field in fields" :key="field.label">
                            <dt class="text-xs text-muted-foreground">
                                {{ field.label }}
                            </dt>
                            <dd class="text-sm">{{ field.value }}</dd>
                        </div>
                    </dl>

                    <Separator />

                    <div class="text-center">
                        <dt class="text-xs text-muted-foreground">
                            Verification code
                        </dt>
                        <dd class="font-mono text-sm">
                            {{ document.document_code ?? '—' }}
                        </dd>
                    </div>

                    <p class="text-center text-xs text-muted-foreground">
                        Issued by {{ document.issuing_unit }},
                        {{ document.issuing_office }}.
                    </p>
                </CardContent>
            </Card>

            <p class="mt-6 text-center text-xs text-muted-foreground">
                This page confirms only that the record exists and its current
                status. It does not provide the document's contents or file.
            </p>
        </div>
    </div>
</template>
