<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { QrCode } from '@lucide/vue';
import PageBanner from '@/components/public/PageBanner.vue';
</script>

<template>
    <Head title="Verify a document" />

    <PageBanner title="Verify a document">
        Check that a certificate or document really came from CSC NCR.
    </PageBanner>
    <div class="relative page-width -mt-14 pb-20">
        <div
            class="grid max-w-4xl gap-8 rounded-2xl border bg-card p-5 sm:grid-cols-[180px_1fr] sm:p-7"
        >
            <div
                class="grid h-44 place-items-center rounded-xl bg-secondary text-primary"
            >
                <QrCode class="size-24" stroke-width="1.2" aria-hidden="true" />
            </div>
            <div>
                <h2 class="text-xl font-semibold">Scan the QR code</h2>
                <ol class="mt-3 list-decimal space-y-2 pl-5">
                    <li>Open your phone's camera.</li>
                    <li>
                        Point it at the QR code printed on the certificate or
                        document.
                    </li>
                    <li>
                        Open the link that appears, then compare the details
                        with the copy in front of you.
                    </li>
                </ol>
                <p class="mt-4 text-muted-foreground">
                    There is nothing to type here. The code is unique to each
                    document or certificate.
                </p>
            </div>
            <div class="grid gap-6 border-t pt-6 sm:col-span-2 sm:grid-cols-2">
                <div>
                    <h3 class="font-semibold">On a training certificate</h3>
                    <p class="mt-1 text-muted-foreground">
                        Whose certificate it is, its number, the training and
                        its dates.
                    </p>
                </div>
                <div>
                    <h3 class="font-semibold">On an order or memorandum</h3>
                    <p class="mt-1 text-muted-foreground">
                        Its series number, type, subject, the office it was
                        issued to and the date, and whether it is still current,
                        archived or revoked.
                    </p>
                </div>
            </div>
            <p class="border-t pt-6 sm:col-span-2">
                No QR code, or the code does not open? Contact the Human
                Resource Division before relying on the document.
            </p>
        </div>
    </div>
</template>
