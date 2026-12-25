<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Verify a document" />

    <PageBanner title="Verify a Document" eyebrow="Human Resource Division" />
    <div class="mx-auto max-w-3xl px-5 pt-4 pb-16">
        <div class="public-card">
            <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                Orders and memoranda issued by the Human Resource Division carry
                a QR code. Scanning it opens this office's own record of that
                document, so you can confirm the copy in front of you is
                genuine.
            </p>

            <div class="mt-9 border-y border-rule py-6">
                <h2 class="text-[1.125rem] font-semibold text-ink">
                    What the code tells you
                </h2>
                <ul
                    class="mt-3 flex flex-col gap-2.5 text-[0.9375rem] leading-relaxed text-ink/75"
                >
                    <li>
                        Its series number, document type, subject and the office
                        it was issued to.
                    </li>
                    <li>The date it was issued.</li>
                    <li>
                        Whether it is still current, or has since been archived
                        or revoked.
                    </li>
                </ul>
            </div>

            <p class="mt-7 text-[0.9375rem] leading-relaxed text-ink/65">
                There is nothing to type here. The code is unique to each
                document and is read from the printed page. If a document you
                have received carries no QR code, or the code does not resolve,
                contact the Human Resource Division before relying on it.
            </p>
        </div>
    </div>
</template>
