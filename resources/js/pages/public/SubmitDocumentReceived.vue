<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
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
        eyebrow="Human Resource Division"
        :title="
            submission ? 'Submitted for HRD review' : 'Nothing to show here'
        "
    />
    <div class="mx-auto max-w-3xl px-5 pt-4 pb-16">
        <div class="public-card">
            <template v-if="submission">
                <p class="text-[0.8125rem] tracking-wide text-ink/50 uppercase">
                    {{
                        submission.workflow === 'uploaded'
                            ? 'Signed copy attached'
                            : 'Entry recorded'
                    }}
                </p>

                <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                    The Human Resource Division will review this entry and
                    activate it. Until they do, its verification code will not
                    resolve — so do not circulate the document as verified yet.
                </p>

                <div
                    class="mt-8 flex flex-col gap-8 border-y border-rule py-7 sm:flex-row sm:items-start"
                >
                    <dl class="flex flex-1 flex-col gap-4 text-[0.9375rem]">
                        <div>
                            <dt class="text-[0.8125rem] text-ink/55">
                                Series number
                            </dt>
                            <dd
                                class="mt-0.5 text-[1.0625rem] font-semibold text-ink"
                            >
                                {{ submission.series_label ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[0.8125rem] text-ink/55">
                                Verification code
                            </dt>
                            <dd
                                class="mt-0.5 font-semibold text-ink tabular-nums"
                            >
                                {{ submission.document_code ?? '—' }}
                            </dd>
                        </div>
                        <div v-if="submission.file_name">
                            <dt class="text-[0.8125rem] text-ink/55">
                                Attached file
                            </dt>
                            <dd class="mt-0.5 text-ink/80">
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
                            class="size-40 border border-rule bg-white p-1.5"
                        />
                        <figcaption
                            class="mt-2 max-w-40 text-[0.75rem] leading-snug text-ink/55"
                        >
                            Print this on the document
                        </figcaption>
                    </figure>
                </div>

                <p
                    v-if="submission.file_warning"
                    class="mt-6 border-l-2 border-urgent/50 pl-4 text-[0.9375rem] leading-relaxed text-urgent"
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
                    class="mt-6 text-[0.9375rem] leading-relaxed text-ink/65"
                >
                    No file was attached. Once the document is signed, come back
                    and attach it under “Upload a signed copy” using the series
                    number above.
                </p>

                <p class="mt-8">
                    <Link
                        :href="submitDocument()"
                        class="text-[0.9375rem] text-seal underline underline-offset-4"
                    >
                        Submit another document
                    </Link>
                </p>
            </template>

            <template v-else>
                <p class="mt-4 text-[1.0625rem] leading-relaxed text-ink/75">
                    This page shows a submission once, immediately after it is
                    made.
                </p>
                <p class="mt-6">
                    <Link
                        :href="submitDocument()"
                        class="text-[0.9375rem] text-seal underline underline-offset-4"
                    >
                        Submit a document
                    </Link>
                </p>
            </template>
        </div>
    </div>
</template>
