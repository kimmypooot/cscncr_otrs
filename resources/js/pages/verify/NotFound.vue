<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageBanner from '@/components/public/PageBanner.vue';
import VerifyResult from '@/components/public/VerifyResult.vue';
import { Button } from '@/components/ui/button';
import { about } from '@/routes/verification';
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

    <PageBanner title="Document verification">
        We looked for the code you scanned.
    </PageBanner>
    <VerifyResult
        :icon="ShieldAlert"
        tone="warn"
        title="No matching document"
        text="This verification link does not correspond to any issued document."
    >
        <h3 class="font-semibold text-foreground">What to do</h3>
        <ol class="list-decimal space-y-2 pl-5 text-foreground">
            <li>
                Scan the QR code again and make sure the whole code is in frame.
                If you typed or copied the link, check that it is complete.
            </li>
            <li>
                If it is still not found, this document was not issued by the
                CSC NCR Human Resource Division. Please contact the office
                before you act on it.
            </li>
        </ol>
        <Button size="lg" class="mt-3" as-child
            ><Link :href="about()">Try again</Link></Button
        >
    </VerifyResult>
</template>
