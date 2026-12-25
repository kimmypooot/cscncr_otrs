<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import {
    lookup as lookupRoute,
    store as storeRoute,
    upload as uploadRoute,
} from '@/routes/document-submission';

/**
 * Public external document submission intake.
 *
 * Port of the legacy dokumento.php. Two workflows on one page, exactly as the
 * legacy page had them:
 *
 *   ENCODE — type a document's details and let HRD's log assign the next series
 *            number. A signed file may be attached, or added later.
 *   UPLOAD — attach the signed copy to an entry encoded earlier, found by
 *            document type and series number so nothing is retyped.
 *
 * What this form deliberately does NOT offer, because the server does not accept
 * it either: a status (every submission is a draft until HRD activates it) and a
 * series number of the submitter's choosing (always auto-assigned). The absence
 * is the feature — see DocumentSubmissionService.
 *
 * Links and posts go through the generated route helpers rather than literal
 * paths: this app is mounted under /otrs_v2/public, so "/document-submission"
 * would resolve against the domain root and land on the legacy site.
 */
interface PendingMatch {
    id: number;
    document_type: string;
    series_year: number | null;
    sequence_no: number | null;
    series_label: string | null;
    to_for: string;
    subject: string;
    date_issued: string | null;
    submitted_by: string | null;
    remarks: string | null;
}

const props = defineProps<{
    documentTypes: string[];
    divisions: string[];
    closed: boolean;
    maxFileMb: number;
    lookup: {
        document_type: string;
        sequence_no: number;
        matches: PendingMatch[];
    } | null;
}>();

const today = () => new Date().toISOString().slice(0, 10);

/** 'choose' is the landing state, as on the legacy page. */
const workflow = ref<'choose' | 'encode' | 'upload'>(
    props.lookup ? 'upload' : 'choose',
);

// ---------------------------------------------------------------- encode

const encodeForm = useForm({
    access_code: '',
    document_type: '',
    date_issued: today(),
    to_for: '',
    submitted_by: '',
    subject: '',
    remarks: '',
    document_file: null as File | null,
});

const encodeFileName = ref<string | null>(null);

const onEncodeFile = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    encodeForm.document_file = file;
    encodeFileName.value = file?.name ?? null;
};

const submitEncode = () => {
    encodeForm.post(storeRoute().url, { preserveScroll: true });
};

// ---------------------------------------------------------------- upload

const lookupForm = useForm({
    access_code: '',
    document_type: '',
    sequence_no: '',
});

const fileForm = useForm({
    access_code: '',
    document_id: '' as number | string,
    document_type: '',
    sequence_no: '' as number | string,
    document_file: null as File | null,
});

/** Which looked-up entry the submitter means, when a number matched more than one. */
const selectedId = ref<number | null>(null);

watch(
    () => props.lookup,
    (value) => {
        // A fresh lookup result arrives as a prop. One match is the normal case
        // and needs no choosing; more than one happens only when the same number
        // was used in different series years.
        selectedId.value =
            value?.matches.length === 1 ? value.matches[0].id : null;
    },
    { immediate: true },
);

const matches = computed(() => props.lookup?.matches ?? []);

const selectedMatch = computed(
    () => matches.value.find((match) => match.id === selectedId.value) ?? null,
);

const uploadFileName = ref<string | null>(null);

const onUploadFile = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    fileForm.document_file = file;
    uploadFileName.value = file?.name ?? null;
};

const findEntry = () => {
    lookupForm.post(lookupRoute().url, {
        // The page keeps its own state across the redirect-back, so the access
        // code and the chosen type are not wiped by a successful lookup.
        preserveState: true,
        preserveScroll: true,
    });
};

const submitFile = () => {
    const match = selectedMatch.value;

    if (!match) {
        return;
    }

    // Carried back to the server and re-checked there against the locked row:
    // the id alone is not trusted, and neither is the client's description of
    // which entry it belongs to.
    fileForm.access_code = lookupForm.access_code;
    fileForm.document_id = match.id;
    fileForm.document_type = match.document_type;
    fileForm.sequence_no = match.sequence_no ?? '';

    fileForm.post(uploadRoute().url, { preserveScroll: true });
};

// ---------------------------------------------------------------- shared

const fieldClass =
    'w-full border border-rule bg-white px-3 py-2 text-[0.9375rem] text-ink focus:border-seal focus:ring-2 focus:ring-seal/20 focus:outline-none disabled:bg-wash disabled:text-ink/50';

const labelClass = 'mb-1 block text-[0.8125rem] text-ink/65';
</script>

<template>
    <Head title="Submit a document entry">
        <!-- The page is shared with specific divisions out of band, not
             advertised. Kept out of search results as the legacy page was. -->
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <PageBanner
        title="Submit a document entry"
        eyebrow="Human Resource Division"
    >
        For CSC NCR divisions and field offices recording an outgoing document
        in the HRD control log. Every submission is reviewed by HRD before it
        becomes a verifiable record.
    </PageBanner>

    <div class="mx-auto max-w-3xl px-5 pt-4 pb-16">
        <div class="public-card">
            <!-- No passphrase configured: say so plainly rather than letting every
             submission fail as an invalid code. -->
            <div v-if="closed" class="mt-9 border-y border-rule py-7">
                <h2 class="text-[1.125rem] font-semibold text-ink">
                    This form is not currently open
                </h2>
                <p class="mt-2 text-[0.9375rem] leading-relaxed text-ink/75">
                    Document submission is unavailable at the moment. Contact
                    the Human Resource Division, who can record the document for
                    you or reissue the access code for your division.
                </p>
            </div>

            <template v-else>
                <!-- ------------------------------------------------ choose -->
                <div
                    v-if="workflow === 'choose'"
                    class="mt-9 grid gap-4 sm:grid-cols-2"
                >
                    <button
                        type="button"
                        class="flex h-full flex-col items-start gap-2 border border-rule bg-white px-5 py-5 text-left transition-colors hover:border-seal focus-visible:border-seal focus-visible:outline-none"
                        @click="workflow = 'encode'"
                    >
                        <span class="text-[1.0625rem] font-semibold text-ink">
                            Encode a document
                        </span>
                        <span
                            class="flex-1 text-[0.875rem] leading-relaxed text-ink/70"
                        >
                            Record a new document's details. HRD's log assigns
                            the next series number for you.
                        </span>
                        <span class="text-[0.8125rem] font-semibold text-seal"
                            >Start →</span
                        >
                    </button>

                    <button
                        type="button"
                        class="flex h-full flex-col items-start gap-2 border border-rule bg-white px-5 py-5 text-left transition-colors hover:border-seal focus-visible:border-seal focus-visible:outline-none"
                        @click="workflow = 'upload'"
                    >
                        <span class="text-[1.0625rem] font-semibold text-ink">
                            Upload a signed copy
                        </span>
                        <span
                            class="flex-1 text-[0.875rem] leading-relaxed text-ink/70"
                        >
                            Attach the signed file to a document you already
                            encoded. Nothing to retype.
                        </span>
                        <span class="text-[0.8125rem] font-semibold text-seal"
                            >Start →</span
                        >
                    </button>
                </div>

                <!-- ------------------------------------------------ encode -->
                <form
                    v-else-if="workflow === 'encode'"
                    class="mt-9"
                    novalidate
                    @submit.prevent="submitEncode"
                >
                    <button
                        type="button"
                        class="text-[0.875rem] text-seal underline underline-offset-4"
                        @click="workflow = 'choose'"
                    >
                        ← Back
                    </button>

                    <div
                        v-if="encodeForm.hasErrors"
                        class="mt-6 border border-urgent/40 bg-white px-5 py-4"
                        role="alert"
                    >
                        <p class="text-[0.9375rem] font-semibold text-urgent">
                            This entry could not be submitted
                        </p>
                        <ul
                            class="mt-2 flex list-disc flex-col gap-1 pl-5 text-[0.875rem] text-ink/75"
                        >
                            <li
                                v-for="(message, field) in encodeForm.errors"
                                :key="field"
                            >
                                {{ message }}
                            </li>
                        </ul>
                    </div>

                    <fieldset class="mt-7 border-t border-rule pt-6">
                        <legend class="text-[1.125rem] font-semibold text-ink">
                            Access
                        </legend>

                        <label class="mt-4 block">
                            <span :class="labelClass">Access code</span>
                            <input
                                v-model="encodeForm.access_code"
                                :class="fieldClass"
                                maxlength="64"
                                autocomplete="off"
                                spellcheck="false"
                                required
                            />
                            <span
                                class="mt-1 block text-[0.8125rem] text-ink/55"
                            >
                                Issued by HRD to your division. Ask your focal
                                person if you do not have it.
                            </span>
                        </label>
                    </fieldset>

                    <fieldset class="mt-9 border-t border-rule pt-6">
                        <legend class="text-[1.125rem] font-semibold text-ink">
                            The document
                        </legend>

                        <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
                            <label class="block">
                                <span :class="labelClass">Document type</span>
                                <select
                                    v-model="encodeForm.document_type"
                                    :class="fieldClass"
                                    required
                                >
                                    <option value="" disabled>
                                        Select type
                                    </option>
                                    <option
                                        v-for="type in documentTypes"
                                        :key="type"
                                        :value="type"
                                    >
                                        {{ type }}
                                    </option>
                                </select>
                            </label>

                            <label class="block">
                                <span :class="labelClass"
                                    >Date on the document</span
                                >
                                <span class="flex">
                                    <input
                                        v-model="encodeForm.date_issued"
                                        type="date"
                                        :class="fieldClass"
                                        required
                                    />
                                    <button
                                        type="button"
                                        class="ml-2 shrink-0 border border-rule bg-white px-3 text-[0.875rem] text-ink/70 hover:border-seal hover:text-seal"
                                        @click="
                                            encodeForm.date_issued = today()
                                        "
                                    >
                                        Today
                                    </button>
                                </span>
                            </label>
                        </div>

                        <label class="mt-4 block">
                            <span :class="labelClass">To / For</span>
                            <input
                                v-model="encodeForm.to_for"
                                :class="fieldClass"
                                maxlength="255"
                                placeholder="Recipient or addressee"
                                required
                            />
                        </label>

                        <label class="mt-4 block">
                            <span :class="labelClass">Subject</span>
                            <textarea
                                v-model="encodeForm.subject"
                                :class="fieldClass"
                                rows="2"
                                maxlength="255"
                                required
                            ></textarea>
                            <span
                                class="mt-1 block text-right text-[0.75rem] text-ink/45 tabular-nums"
                            >
                                {{ encodeForm.subject.length }} / 255
                            </span>
                        </label>

                        <label class="mt-2 block">
                            <span :class="labelClass">
                                Remarks
                                <span class="text-ink/45"
                                    >(optional, internal)</span
                                >
                            </span>
                            <textarea
                                v-model="encodeForm.remarks"
                                :class="fieldClass"
                                rows="2"
                                maxlength="1000"
                            ></textarea>
                        </label>
                    </fieldset>

                    <fieldset class="mt-9 border-t border-rule pt-6">
                        <legend class="text-[1.125rem] font-semibold text-ink">
                            Submitted by
                        </legend>

                        <label class="mt-4 block">
                            <!-- A closed list, not free text: with no sign-in there is
                             no actor to derive, and this is what HRD sees as the
                             entry's origin. -->
                            <span :class="labelClass"
                                >Division or field office</span
                            >
                            <select
                                v-model="encodeForm.submitted_by"
                                :class="fieldClass"
                                required
                            >
                                <option value="" disabled>
                                    Select division
                                </option>
                                <option
                                    v-for="division in divisions"
                                    :key="division"
                                    :value="division"
                                >
                                    {{ division }}
                                </option>
                            </select>
                        </label>

                        <label class="mt-4 block">
                            <span :class="labelClass">
                                Signed copy
                                <span class="text-ink/45">
                                    (optional — PDF, JPG or PNG, max
                                    {{ maxFileMb }}MB)
                                </span>
                            </span>
                            <input
                                type="file"
                                :class="fieldClass"
                                accept=".pdf,.jpg,.jpeg,.png"
                                @change="onEncodeFile"
                            />
                            <span
                                v-if="encodeFileName"
                                class="mt-1 block text-[0.8125rem] text-ink/65"
                            >
                                {{ encodeFileName }}
                            </span>
                            <span
                                v-else
                                class="mt-1 block text-[0.8125rem] text-ink/55"
                            >
                                Not signed yet? Leave this empty and attach it
                                later under “Upload a signed copy”.
                            </span>
                        </label>
                    </fieldset>

                    <div
                        class="mt-9 flex items-center gap-4 border-t border-rule pt-6"
                    >
                        <button
                            type="submit"
                            class="rounded-md bg-seal px-5 py-2.5 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60"
                            :disabled="encodeForm.processing"
                        >
                            {{
                                encodeForm.processing
                                    ? 'Submitting…'
                                    : 'Submit for review'
                            }}
                        </button>
                        <p class="text-[0.8125rem] text-ink/55">
                            HRD reviews every entry before it becomes
                            verifiable.
                        </p>
                    </div>
                </form>

                <!-- ------------------------------------------------ upload -->
                <div v-else class="mt-9">
                    <button
                        type="button"
                        class="text-[0.875rem] text-seal underline underline-offset-4"
                        @click="workflow = 'choose'"
                    >
                        ← Back
                    </button>

                    <form novalidate @submit.prevent="findEntry">
                        <fieldset class="mt-7 border-t border-rule pt-6">
                            <legend
                                class="text-[1.125rem] font-semibold text-ink"
                            >
                                Find your entry
                            </legend>
                            <p
                                class="mt-2 text-[0.9375rem] leading-relaxed text-ink/70"
                            >
                                Only entries still waiting on a file can be
                                found here. If HRD has already activated the
                                document, ask them to attach the file for you.
                            </p>

                            <label class="mt-4 block">
                                <span :class="labelClass">Access code</span>
                                <input
                                    v-model="lookupForm.access_code"
                                    :class="fieldClass"
                                    maxlength="64"
                                    autocomplete="off"
                                    spellcheck="false"
                                    required
                                />
                            </label>

                            <div
                                class="mt-4 grid items-start gap-4 sm:grid-cols-2"
                            >
                                <label class="block">
                                    <span :class="labelClass"
                                        >Document type</span
                                    >
                                    <select
                                        v-model="lookupForm.document_type"
                                        :class="fieldClass"
                                        required
                                    >
                                        <option value="" disabled>
                                            Select type
                                        </option>
                                        <option
                                            v-for="type in documentTypes"
                                            :key="type"
                                            :value="type"
                                        >
                                            {{ type }}
                                        </option>
                                    </select>
                                </label>

                                <label class="block">
                                    <span :class="labelClass"
                                        >Series number</span
                                    >
                                    <span class="flex">
                                        <input
                                            v-model="lookupForm.sequence_no"
                                            :class="fieldClass"
                                            inputmode="numeric"
                                            placeholder="e.g. 431"
                                            required
                                        />
                                        <button
                                            type="submit"
                                            class="ml-2 shrink-0 border border-rule bg-white px-3 text-[0.875rem] text-ink/70 hover:border-seal hover:text-seal disabled:opacity-60"
                                            :disabled="lookupForm.processing"
                                        >
                                            {{
                                                lookupForm.processing
                                                    ? 'Finding…'
                                                    : 'Find'
                                            }}
                                        </button>
                                    </span>
                                </label>
                            </div>

                            <p
                                v-for="(message, field) in lookupForm.errors"
                                :key="field"
                                class="mt-3 text-[0.875rem] leading-relaxed text-urgent"
                                role="alert"
                            >
                                {{ message }}
                            </p>
                        </fieldset>
                    </form>

                    <form
                        v-if="matches.length"
                        novalidate
                        @submit.prevent="submitFile"
                    >
                        <fieldset class="mt-9 border-t border-rule pt-6">
                            <legend
                                class="text-[1.125rem] font-semibold text-ink"
                            >
                                {{
                                    matches.length > 1
                                        ? 'Which entry?'
                                        : 'Your entry'
                                }}
                            </legend>

                            <p
                                v-if="matches.length > 1"
                                class="mt-2 text-[0.9375rem] text-ink/70"
                            >
                                That number was used in more than one series
                                year. Choose the one you mean.
                            </p>

                            <div class="mt-4 flex flex-col gap-3">
                                <label
                                    v-for="match in matches"
                                    :key="match.id"
                                    class="flex cursor-pointer gap-3 border bg-white px-4 py-3.5"
                                    :class="
                                        selectedId === match.id
                                            ? 'border-seal'
                                            : 'border-rule hover:border-seal/40'
                                    "
                                >
                                    <input
                                        v-model="selectedId"
                                        type="radio"
                                        :value="match.id"
                                        class="mt-1 size-4 shrink-0 accent-[#010483]"
                                    />
                                    <span class="flex flex-col gap-1">
                                        <span
                                            class="text-[1rem] font-semibold text-ink"
                                        >
                                            {{ match.series_label }}
                                        </span>
                                        <span
                                            class="text-[0.875rem] text-ink/75"
                                        >
                                            {{ match.subject }}
                                        </span>
                                        <span
                                            class="text-[0.8125rem] text-ink/55"
                                        >
                                            To / For {{ match.to_for }} ·
                                            {{ match.date_issued }} · submitted
                                            by {{ match.submitted_by }}
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <label class="mt-5 block">
                                <span :class="labelClass">
                                    Signed copy
                                    <span class="text-ink/45">
                                        (PDF, JPG or PNG, max {{ maxFileMb }}MB)
                                    </span>
                                </span>
                                <input
                                    type="file"
                                    :class="fieldClass"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    required
                                    @change="onUploadFile"
                                />
                                <span
                                    v-if="uploadFileName"
                                    class="mt-1 block text-[0.8125rem] text-ink/65"
                                >
                                    {{ uploadFileName }}
                                </span>
                            </label>

                            <p
                                v-for="(message, field) in fileForm.errors"
                                :key="field"
                                class="mt-3 text-[0.875rem] leading-relaxed text-urgent"
                                role="alert"
                            >
                                {{ message }}
                            </p>

                            <div
                                class="mt-7 flex items-center gap-4 border-t border-rule pt-6"
                            >
                                <button
                                    type="submit"
                                    class="rounded-md bg-seal px-5 py-2.5 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60"
                                    :disabled="
                                        fileForm.processing ||
                                        !selectedMatch ||
                                        !fileForm.document_file
                                    "
                                >
                                    {{
                                        fileForm.processing
                                            ? 'Uploading…'
                                            : 'Attach signed copy'
                                    }}
                                </button>
                                <p class="text-[0.8125rem] text-ink/55">
                                    The entry stays a draft until HRD activates
                                    it.
                                </p>
                            </div>
                        </fieldset>
                    </form>
                </div>
            </template>
        </div>
    </div>
</template>
