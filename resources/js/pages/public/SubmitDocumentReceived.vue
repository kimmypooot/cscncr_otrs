<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/vue3';
import { create as submitDocument } from '@/routes/document-submission';

/**
 * The receipt for an external document submission.
 *
 * Rendered from flashed session data only — the controller never looks a
 * submission up — so a reload or a shared link shows nothing about any
 * document.
 *
 * What it shows, and why it stops there: the series number and control number
 * the submitter needs to write on the paper copy, and the QR to print on it.
 * Never the raw verification token as text, never the audit trail. The QR does
 * encode the token, which is unavoidable — printing it on the document is the
 * entire point of generating one — but the token resolves to nothing until HRD
 * activates the entry.
 */
defineProps<{
    submission: {
        workflow: 'encoded' | 'uploaded';
        document_code: string | null;
        series_label: string | null;
        qr_url: string | null;
        file_name: string | null;
        file_warning: string | null;
    } | null;
}>();
</script>

<template>
    <Head title="Submission received">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <PageBanner
        :title="
            submission ? 'Submitted for HRD review' : 'Nothing to show here'
        "
    />
    <div class="relative page-width -mt-14 pb-20">
        <div class="max-w-4xl rounded-2xl border bg-card p-5 sm:p-7">
            <template v-if="submission">
                <p class="font-semibold">
                    {{
                        submission.workflow === 'uploaded'
                            ? 'Signed copy attached'
                            : 'Entry recorded'
                    }}
                </p>

                <p class="mt-4 text-base leading-relaxed text-muted-foreground">
                    The Human Resource Division will review this entry and
                    activate it. Until they do, its verification code will not
                    resolve — so do not circulate the document as verified yet.
                </p>

                <div
                    class="mt-8 flex flex-col gap-8 border-y border-border py-7 sm:flex-row sm:items-start"
                >
                    <dl class="flex flex-1 flex-col gap-4">
                        <div>
                            <dt class="text-sm text-muted-foreground">
                                Series number
                            </dt>
                            <dd
                                class="mt-0.5 text-base font-semibold text-foreground"
                            >
                                {{ submission.series_label ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-muted-foreground">
                                Verification code
                            </dt>
                            <dd
                                class="mt-0.5 font-semibold text-foreground tabular-nums"
                            >
                                {{ submission.document_code ?? '—' }}
                            </dd>
                        </div>
                        <div v-if="submission.file_name">
                            <dt class="text-sm text-muted-foreground">
                                Attached file
                            </dt>
                            <dd class="mt-0.5 text-foreground">
                                {{ submission.file_name }}
                            </dd>
                        </div>
                    </dl>

                    <figure
                        v-if="submission.qr_url"
                        class="shrink-0 text-center"
                    >
                        <img
                            :src="submission.qr_url"
                            alt="Verification QR code for this document"
                            class="size-40 rounded-lg border bg-white p-1.5"
                        />
                        <figcaption
                            class="mt-2 max-w-40 text-sm leading-snug text-muted-foreground"
                        >
                            Print this on the document
                        </figcaption>
                    </figure>
                </div>

                <p
                    v-if="submission.file_warning"
                    class="mt-6 border-l-2 border-late pl-4 leading-relaxed text-late"
                    role="alert"
                >
                    The entry was recorded, but the file could not be stored:
                    {{ submission.file_warning }}
                    Attach it again under “Upload a signed copy” — there is no
                    need to encode the document a second time.
                </p>

                <p
                    v-else-if="
                        submission.workflow === 'encoded' &&
                        !submission.file_name
                    "
                    class="mt-6 leading-relaxed text-muted-foreground"
                >
                    No file was attached. Once the document is signed, come back
                    and attach it under “Upload a signed copy” using the series
                    number above.
                </p>

                <Button size="lg" variant="outline" class="mt-6" as-child
                    ><Link :href="submitDocument()"
                        >Submit another document</Link
                    ></Button
                >
            </template>

            <template v-else>
                <p class="mt-4 text-base leading-relaxed text-muted-foreground">
                    This page shows a submission once, immediately after it is
                    made.
                </p>
                <Button size="lg" variant="outline" class="mt-6" as-child
                    ><Link :href="submitDocument()"
                        >Submit a document</Link
                    ></Button
                >
            </template>
        </div>
    </div>
</template>
