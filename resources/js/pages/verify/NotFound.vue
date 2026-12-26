<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import VerifyResult from '@/components/public/VerifyResult.vue';
import { ShieldAlert } from '@lucide/vue';

/**
 * Shown when a token does not resolve to an issued document — unrecognised,
 * or a DRAFT that was never actually issued.
 *
 * The wording deliberately does not distinguish those two cases. A DRAFT
 * reading differently from "no such token" would confirm to someone probing
 * that a document exists and is merely unissued.
 *
 * A REVOKED document does NOT land here; it gets the explicit revoked notice
 * on the result page instead.
 */
</script>

<template>
    <Head title="Document Not Verified" />

    <PageBanner title="Verify a document" />
    <VerifyResult
        :icon="ShieldAlert"
        tone="warn"
        title="No matching document"
        text="This verification link does not correspond to any issued document."
    >
        <p>
            The link may have been mistyped or truncated when copied. If you
            scanned a QR code from a printed document, try scanning it again and
            make sure the whole code is in frame.
        </p>
        <p>
            If the link is correct and complete, this document was not issued by
            the CSC NCR Human Resource Division. Please contact the office
            before acting on it.
        </p>
    </VerifyResult>
</template>
