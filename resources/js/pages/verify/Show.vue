<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import VerifyResult from '@/components/public/VerifyResult.vue';
import { Button } from '@/components/ui/button';
import { about } from '@/routes/verification';
import { Archive, BadgeCheck, Ban, FileText } from '@lucide/vue';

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
                tone: 'good' as const,
                title: 'This document is genuine and active',
                description:
                    'This record was issued by the office named below and is currently valid.',
                alert: null,
            };
        case 'ARCHIVED':
            return {
                icon: Archive,
                tone: 'past' as const,
                title: 'Authentic — archived record',
                description:
                    'This document was genuinely issued by the office below. It is no longer current, but it remains a legitimate past record.',
                alert: null,
            };
        case 'REVOKED':
            return {
                icon: Ban,
                tone: 'bad' as const,
                title: 'This document has been revoked',
                description:
                    'This record was issued by the office below, but has since been invalidated by the issuing office.',
                alert: 'Do not rely on this document. Contact the issuing office if it was presented to you as current.',
            };
        default:
            return {
                icon: FileText,
                tone: 'warn' as const,
                title: 'Document record found',
                description: 'Its status could not be confirmed.',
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
    { label: 'Status', value: props.document.status },
    { label: 'Verification code', value: props.document.document_code ?? '—' },
    {
        label: 'Issued by',
        value: `${props.document.issuing_unit}, ${props.document.issuing_office}`,
    },
]);
</script>

<template>
    <Head title="Document Verification" />

    <PageBanner title="Document verification">
        Compare these details with the document you have.
    </PageBanner>
    <VerifyResult
        :icon="presentation.icon"
        :tone="presentation.tone"
        :title="presentation.title"
        :text="presentation.description"
        :fields="fields"
    >
        <p v-if="presentation.alert" class="font-semibold text-late">
            {{ presentation.alert }}
        </p>
        <p>
            This page confirms only that the record exists and its current
            status. It does not provide the document's contents or file.
        </p>
        <Button size="lg" variant="outline" class="mt-3" as-child
            ><Link :href="about()">Verify another</Link></Button
        >
    </VerifyResult>
</template>
