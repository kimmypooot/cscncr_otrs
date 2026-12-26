<script setup lang="ts">
import { ArrowLeft, FilePlus2, FileUp } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import FileDrop from '@/components/FileDrop.vue';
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

const WAYS = [
    [
        'encode',
        FilePlus2,
        'Encode a document',
        "Record a new document's details. HRD's log assigns the next series number for you.",
    ],
    [
        'upload',
        FileUp,
        'Upload a signed copy',
        'Attach the signed file to a document you already encoded. Nothing to retype.',
    ],
] as const;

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
    'min-h-10 w-full min-w-0 rounded-md border border-input bg-card px-3 py-2 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none';

const labelClass = 'mb-1.5 block text-sm font-medium';
</script>

<template>
    <Head title="Submit a document entry">
        <!-- The page is shared with specific divisions out of band, not
             advertised. Kept out of search results as the legacy page was. -->
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <PageBanner title="Submit a document entry">
        For CSC NCR divisions and field offices recording an outgoing document
        in the HRD control log. Every submission is reviewed by HRD before it
        becomes a verifiable record.
    </PageBanner>

    <div class="page-width py-10">
        <div class="max-w-4xl rounded-2xl border bg-card p-5 sm:p-7">
            <!-- No passphrase configured: say so plainly rather than letting every
             submission fail as an invalid code. -->
            <div v-if="closed">
                <h2 class="text-lg font-semibold">
                    This form is not currently open
                </h2>
                <p class="mt-2 leading-relaxed text-muted-foreground">
                    Document submission is unavailable at the moment. Contact
                    the Human Resource Division, who can record the document for
                    you or reissue the access code for your division.
                </p>
            </div>

            <template v-else>
                <!-- ------------------------------------------------ choose -->
                <div
                    v-if="workflow === 'choose'"
                    class="grid gap-4 sm:grid-cols-2"
                >
                    <button
                        v-for="[key, icon, title, text] in WAYS"
                        :key="key"
                        type="button"
                        class="flex items-start gap-4 rounded-xl border-2 p-5 text-left hover:border-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none"
                        @click="workflow = key"
                    >
                        <component
                            :is="icon"
                            class="size-7 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span
                            ><b class="block">{{ title }}</b
                            ><span class="text-muted-foreground">{{
                                text
                            }}</span></span
                        >
                    </button>
                </div>

                <!-- ------------------------------------------------ encode -->
                <form
                    class="marks-required"
                    v-else-if="workflow === 'encode'"
                    novalidate
                    @submit.prevent="submitEncode"
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="workflow = 'choose'"
                        ><ArrowLeft aria-hidden="true" />Back</Button
                    >

                    <div
                        v-if="encodeForm.hasErrors"
                        class="mt-6 rounded-xl border border-late px-5 py-4"
                        role="alert"
                    >
                        <p class="font-semibold text-late">
                            This entry could not be submitted
                        </p>
                        <ul
                            class="mt-2 flex list-disc flex-col gap-1 pl-5 text-sm text-muted-foreground"
                        >
                            <li
                                v-for="(message, field) in encodeForm.errors"
                                :key="field"
                            >
                                {{ message }}
                            </li>
                        </ul>
                    </div>

                    <fieldset class="mt-7 border-t border-border pt-6">
                        <legend class="text-lg font-semibold">Access</legend>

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
                                class="mt-1 block text-sm text-muted-foreground"
                            >
                                Issued by HRD to your division. Ask your focal
                                person if you do not have it.
                            </span>
                        </label>
                    </fieldset>

                    <fieldset class="mt-9 border-t border-border pt-6">
                        <legend class="text-lg font-semibold">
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
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="ml-2 h-10"
                                        @click="
                                            encodeForm.date_issued = today()
                                        "
                                    >
                                        Today
                                    </Button>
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
                                class="mt-1 block text-right text-sm text-muted-foreground tabular-nums"
                            >
                                {{ encodeForm.subject.length }} / 255
                            </span>
                        </label>

                        <label class="mt-2 block">
                            <span :class="labelClass">
                                Remarks
                                <span class="text-muted-foreground"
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

                    <fieldset class="mt-9 border-t border-border pt-6">
                        <legend class="text-lg font-semibold">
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

                        <div class="mt-4">
                            <label for="signed_copy" :class="labelClass"
                                >Signed copy
                                <span class="text-muted-foreground">
                                    (optional — PDF, JPG or PNG, max
                                    {{ maxFileMb }}MB)
                                </span> </label
                            ><FileDrop
                                id="signed_copy"
                                v-model="encodeForm.document_file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                describedby="signed-copy-hint"
                            />
                            <p
                                id="signed-copy-hint"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                Not signed yet? Leave this empty and attach it
                                later under “Upload a signed copy”.
                            </p>
                        </div>
                    </fieldset>

                    <div
                        class="mt-9 flex items-center gap-4 border-t border-border pt-6"
                    >
                        <Button
                            type="submit"
                            size="lg"
                            :disabled="encodeForm.processing"
                        >
                            {{
                                encodeForm.processing
                                    ? 'Submitting…'
                                    : 'Submit for review'
                            }}
                        </Button>
                        <p class="text-sm text-muted-foreground">
                            HRD reviews every entry before it becomes
                            verifiable.
                        </p>
                    </div>
                </form>

                <!-- ------------------------------------------------ upload -->
                <div v-else>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="workflow = 'choose'"
                        ><ArrowLeft aria-hidden="true" />Back</Button
                    >

                    <form
                        class="marks-required"
                        novalidate
                        @submit.prevent="findEntry"
                    >
                        <fieldset class="mt-7 border-t border-border pt-6">
                            <legend class="text-lg font-semibold">
                                Find your entry
                            </legend>
                            <p
                                class="mt-2 leading-relaxed text-muted-foreground"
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
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            class="ml-2 h-10"
                                            :disabled="lookupForm.processing"
                                        >
                                            {{
                                                lookupForm.processing
                                                    ? 'Finding…'
                                                    : 'Find'
                                            }}
                                        </Button>
                                    </span>
                                </label>
                            </div>

                            <p
                                v-for="(message, field) in lookupForm.errors"
                                :key="field"
                                class="mt-3 text-sm leading-relaxed text-late"
                                role="alert"
                            >
                                {{ message }}
                            </p>
                        </fieldset>
                    </form>

                    <form
                        class="marks-required"
                        v-if="matches.length"
                        novalidate
                        @submit.prevent="submitFile"
                    >
                        <fieldset class="mt-9 border-t border-border pt-6">
                            <legend class="text-lg font-semibold">
                                {{
                                    matches.length > 1
                                        ? 'Which entry?'
                                        : 'Your entry'
                                }}
                            </legend>

                            <p
                                v-if="matches.length > 1"
                                class="mt-2 text-muted-foreground"
                            >
                                That number was used in more than one series
                                year. Choose the one you mean.
                            </p>

                            <div class="mt-4 flex flex-col gap-3">
                                <label
                                    v-for="match in matches"
                                    :key="match.id"
                                    class="flex cursor-pointer gap-3 rounded-xl border-2 px-4 py-3.5"
                                    :class="
                                        selectedId === match.id
                                            ? 'border-primary'
                                            : 'border-border hover:border-primary'
                                    "
                                >
                                    <input
                                        v-model="selectedId"
                                        type="radio"
                                        :value="match.id"
                                        class="mt-1 size-4 shrink-0 accent-primary"
                                    />
                                    <span class="flex flex-col gap-1">
                                        <span
                                            class="text-base font-semibold text-foreground"
                                        >
                                            {{ match.series_label }}
                                        </span>
                                        <span
                                            class="text-sm text-muted-foreground"
                                        >
                                            {{ match.subject }}
                                        </span>
                                        <span
                                            class="text-sm text-muted-foreground"
                                        >
                                            To / For {{ match.to_for }} ,
                                            {{ match.date_issued }}, submitted
                                            by {{ match.submitted_by }}
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div class="mt-5">
                                <label
                                    for="signed_copy_later"
                                    :class="labelClass"
                                    >Signed copy
                                    <span class="text-muted-foreground">
                                        (PDF, JPG or PNG, max {{ maxFileMb }}MB)
                                    </span> </label
                                ><FileDrop
                                    id="signed_copy_later"
                                    v-model="fileForm.document_file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    required
                                />
                            </div>

                            <p
                                v-for="(message, field) in fileForm.errors"
                                :key="field"
                                class="mt-3 text-sm leading-relaxed text-late"
                                role="alert"
                            >
                                {{ message }}
                            </p>

                            <div
                                class="mt-7 flex items-center gap-4 border-t border-border pt-6"
                            >
                                <Button
                                    type="submit"
                                    size="lg"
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
                                </Button>
                                <p class="text-sm text-muted-foreground">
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
