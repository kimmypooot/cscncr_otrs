<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
                    <ShieldAlert class="mx-auto size-12 text-destructive" />
                    <CardTitle class="mt-2">No matching document</CardTitle>
                    <CardDescription>
                        This verification link does not correspond to any issued
                        document.
                    </CardDescription>
                </CardHeader>

                <CardContent
                    class="flex flex-col gap-4 text-sm text-muted-foreground"
                >
                    <p>
                        The link may have been mistyped or truncated when
                        copied. If you scanned a QR code from a printed
                        document, try scanning it again and make sure the whole
                        code is in frame.
                    </p>
                    <p>
                        If the link is correct and complete, this document was
                        not issued by the CSC NCR Human Resource Division.
                        Please contact the office before acting on it.
                    </p>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
