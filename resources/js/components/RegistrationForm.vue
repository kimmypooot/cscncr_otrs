<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Pencil, TriangleAlert } from '@lucide/vue';
import FileDrop from '@/components/FileDrop.vue';
import { Button } from '@/components/ui/button';

/** The registration form, used by the public page and by staff adding someone. */
const props = defineProps<{
    /** Where the form is posted. */
    action: string;
    options: {
        genders: string[];
        civil_statuses: string[];
        sectors: string[];
        position_levels: string[];
        employment_statuses: string[];
        locations: string[];
    };
    /** A field office registers for itself only, so its office is fixed. */
    staff?: boolean;
    /** Starting values, from the participant's account. */
    initial?: Record<string, string | number | null>;
    /** The account's own address, which a registration cannot change. */
    lockedEmail?: string;
    /** Saving Profile Information instead of registering: no consents. */
    profile?: boolean;
    /** The name belongs to the account; HRD corrects it. */
    nameLocked?: boolean;
    /** The first save, which creates the account and asks for the privacy consent. */
    newAccount?: boolean;
    /** Show the saved details to check, with the full form behind a button. */
    summary?: boolean;
    /** Salary grades from minimum up to, not including, assumed attach a document. */
    supervisory?: { minimum: number; assumed: number } | null;
}>();

/** The option texts of the legacy form; the short codes are what is stored. */
const SECTOR_LABELS: Record<string, string> = {
    NGA: 'National Government Agencies (NGA)',
    GOCC: 'Government-Owned and Controlled Corporations (GOCC)',
    SUC: 'State Universities and Colleges (SUC)',
    LWD: 'Local Water Districts (LWD)',
    LGU: 'Local Government Unit (LGU)',
    'Non-Civil Servants': 'Non-Civil Servants (JO, COS)',
    Others: 'Others (Private, Unemployed, Self-Employed)',
};
const OFFICE_LABELS: Record<string, string> = {
    HRD: 'Outside CSC NCR/Others',
    HQ: 'CSC RO-Headquarters',
    CCG: 'CSC FO-Caloocan City Government (CCG)',
    DOH: 'CSC FO-Department of Health (DOH)',
    MANILA: 'CSC FO-Manila',
    OP: 'CSC FO-Office of the President (OP)',
    DOST: 'CSC FO-Department of Science and Technology (DOST)',
    PNP: 'CSC FO-Philippine National Police (PNP)',
    DBP: 'CSC FO-Development Bank of the Philippines (DBP)',
    GSIS: 'CSC FO-Government Service Issuance System (GSIS)',
    MAKATI: 'CSC FO-Makati',
    NIA: 'CSC FO-National Irrigation Administration',
    UP: 'CSC FO-University of the Philippines',
    TESDA: 'CSC FO-Technical Education and Skills Development Authority (TESDA)',
    PCC: 'CSC FO-Parañaque City College (PCC)',
    BFP: 'CSC FO-Bureau of Fire Protection (BFP)',
    DILG: 'CSC FO-Department of Interior and Local Government (DILG)',
    DENR: 'CSC FO-Department of Environment and Natural Resources (DENR)',
    DA: 'CSC FO-Department of Agriculture (DA)',
    BSP: 'CSC FO-Bangko Sentral ng Pilipinas (BSP)',
    DPWH: 'CSC FO-Department of Public Works and Highways (DPWH)',
    HRep: 'CSC FO-House of Representatives (HRep)',
    BIR: 'CSC FO-Bureau of Internal Revenue (BIR)',
    COA: 'CSC FO-Commission on Audit (COA)',
    DND: 'CSC FO-Department of Defense (DND)',
};

const form = useForm({
    fname: '',
    mname: '',
    lname: '',
    email: '',
    gender: '',
    pwd: 'No',
    /** Staff enter the age; participants their date of birth. */
    age: '',
    birthdate: '',
    civilstatus: '',
    mobileno: '',
    salary_grade: '',
    positiontitle: '',
    position_level: '',
    employment_status: '',
    agency_name: '',
    agency_unit: '',
    sector: '',
    location: '',
    civil_servant: 'CS',
    food_restrictions: '',
    agency_address: '',
    home_address: '',
    radioPersonal: '',
    radioCharge: '',
    radioCert: '',
    signature: '',
    supervisory_document: null as File | null,
    ...(props.initial as object),
    ...(props.lockedEmail ? { email: props.lockedEmail } : {}),
});

/**
 * Private-sector and other non-civil-servant registrants have no salary grade.
 * Choosing that sector sets the stored value to N/A and fixes the two fields
 * that only apply to government posts, which is what the legacy form does
 * through a dialog.
 */
const isCivilServant = computed(
    () => form.sector !== 'Non-Civil Servants' && form.sector !== 'Others',
);

const onSectorChange = () => {
    if (isCivilServant.value) {
        form.civil_servant = 'CS';
        if (form.salary_grade === 'N/A') form.salary_grade = '';
    } else {
        form.civil_servant = 'Non-CS';
        form.salary_grade = 'N/A';
        form.position_level = 'Others';
    }
};

/** Kept as 'YYYY-MM-DD' text, so a time zone can never move the day. */
const today = new Date();
const yearsAgo = (years: number) =>
    [
        today.getFullYear() - years,
        String(today.getMonth() + 1).padStart(2, '0'),
        String(today.getDate()).padStart(2, '0'),
    ].join('-');
const age = computed(() => {
    const born = String(form.birthdate);
    if (!/^[12]\d{3}-/.test(born) || born > yearsAgo(0)) return null;
    return (
        today.getFullYear() -
        Number(born.slice(0, 4)) -
        (born.slice(5) > yearsAgo(0).slice(5) ? 1 : 0)
    );
});

const grade = computed(() =>
    /^\d+$/.test(String(form.salary_grade)) ? Number(form.salary_grade) : null,
);
const tooLow = computed(
    () =>
        !!props.supervisory &&
        grade.value !== null &&
        grade.value < props.supervisory.minimum,
);
const needsDocument = computed(
    () =>
        !!props.supervisory &&
        grade.value !== null &&
        !tooLow.value &&
        grade.value < props.supervisory.assumed,
);
watch(needsDocument, (needed) => {
    if (!needed) form.supervisory_document = null;
});

const editing = ref(!props.summary);
const fields = useTemplateRef('fields');

/** What a participant can check at a glance; the button opens the rest. */
const saved = computed(() => [
    ['Name', [form.fname, form.mname, form.lname].filter(Boolean).join(' ')],
    ['Email', form.email],
    ['Mobile number', form.mobileno],
    ['Agency', form.agency_name],
    ['Position', form.positiontitle],
    ['CSC field office', OFFICE_LABELS[form.location] ?? form.location],
]);

async function edit() {
    editing.value = true;
    await nextTick();
    fields.value
        ?.querySelector<HTMLElement>('input:not([readonly]), select')
        ?.focus();
}

function submit() {
    form.post(props.action, {
        preserveScroll: true,
        // A mistake in a hidden field has to be seen to be corrected.
        onError: (errors) => {
            if (
                Object.keys(errors).some(
                    (key) =>
                        !key.startsWith('radio') &&
                        !['supervisory_document', 'signature'].includes(key),
                )
            ) {
                editing.value = true;
            }
        },
    });
}

const fieldClass =
    'w-full rounded-md border border-input bg-card px-3 py-2 focus:border-ring focus:ring-3 focus:ring-ring/30 focus:outline-none disabled:bg-muted disabled:text-muted-foreground read-only:[&:is(input)]:bg-muted';
</script>

<template>
    <form class="marks-required grid gap-6" novalidate @submit.prevent="submit">
        <p
            v-if="editing"
            class="flex gap-2 rounded-lg bg-warning px-4 py-3 text-warning-foreground"
        >
            <TriangleAlert class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            Fields marked with * are required. Please check your inputs
            carefully.
        </p>

        <!-- A single summary, so a keyboard or screen-reader user is not
             made to hunt through the form for what went wrong. -->
        <div
            v-if="form.hasErrors"
            class="rounded-lg border border-late bg-card px-5 py-4"
            role="alert"
        >
            <p class="font-semibold text-late">
                This form could not be submitted
            </p>
            <ul class="mt-2 flex list-disc flex-col gap-1 pl-5">
                <li v-for="(message, field) in form.errors" :key="field">
                    {{ message }}
                </li>
            </ul>
        </div>

        <section v-if="!editing" class="rounded-2xl border bg-card p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Check your details</h2>
            <p class="mt-1 text-muted-foreground">
                We use the information saved in your account.
            </p>
            <dl class="mt-5 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div v-for="[label, value] in saved" :key="String(label)">
                    <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                    <dd class="font-medium wrap-anywhere">
                        {{ value || '—' }}
                    </dd>
                </div>
            </dl>
            <Button type="button" variant="outline" class="mt-5" @click="edit"
                ><Pencil aria-hidden="true" />Change my details</Button
            >
        </section>

        <div v-else ref="fields" class="grid gap-6">
            <section class="rounded-2xl border bg-card p-5 sm:p-6">
                <fieldset>
                    <legend class="text-base font-semibold">
                        {{ staff ? 'About the person' : 'About you' }}
                    </legend>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-4">
                            <span class="mb-1 block font-medium"
                                >First Name</span
                            >
                            <input
                                v-model="form.fname"
                                placeholder="Enter First Name"
                                :class="fieldClass"
                                maxlength="64"
                                required
                                :readonly="nameLocked"
                            />
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="mb-1 block font-medium"
                                >Middle Initial</span
                            >
                            <input
                                v-model="form.mname"
                                placeholder="MI"
                                :class="fieldClass"
                                maxlength="64"
                                :readonly="nameLocked"
                            />
                        </label>
                        <label
                            class="block"
                            :class="staff ? 'sm:col-span-4' : 'sm:col-span-3'"
                        >
                            <span class="mb-1 block font-medium"
                                >Last Name</span
                            >
                            <input
                                v-model="form.lname"
                                placeholder="Enter Last Name"
                                :class="fieldClass"
                                maxlength="64"
                                required
                                :readonly="nameLocked"
                            />
                        </label>
                        <!-- Staff often know only the age; a participant's is worked out from the date of birth. -->
                        <label v-if="staff" class="block sm:col-span-2">
                            <span class="mb-1 block font-medium">Age</span>
                            <input
                                v-model="form.age"
                                placeholder="Age"
                                :class="fieldClass"
                                inputmode="numeric"
                                required
                            />
                        </label>
                        <label v-else class="block sm:col-span-3">
                            <span class="mb-1 block font-medium"
                                >Date of Birth</span
                            >
                            <input
                                v-model="form.birthdate"
                                type="date"
                                :min="yearsAgo(99)"
                                :max="yearsAgo(18)"
                                autocomplete="bday"
                                :class="fieldClass"
                                required
                            />
                            <span
                                v-if="age !== null"
                                class="mt-1 block text-sm text-muted-foreground"
                                >Age: {{ age }}</span
                            >
                        </label>
                    </div>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-5">
                            <span class="mb-1 block font-medium"
                                >Email Address</span
                            >
                            <input
                                v-model="form.email"
                                placeholder="yourname@email.com"
                                type="email"
                                :class="fieldClass"
                                maxlength="64"
                                required
                                :readonly="!!lockedEmail"
                            />
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="mb-1 block font-medium">Sex</span>
                            <select
                                v-model="form.gender"
                                :class="fieldClass"
                                required
                            >
                                <option value="" disabled>Select</option>
                                <option
                                    v-for="g in options.genders"
                                    :key="g"
                                    :value="g"
                                >
                                    {{ g }}
                                </option>
                            </select>
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="mb-1 block font-medium">PWD?</span>
                            <select
                                v-model="form.pwd"
                                :class="fieldClass"
                                required
                            >
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </label>
                        <label class="block sm:col-span-3">
                            <span class="mb-1 block font-medium"
                                >Civil Status</span
                            >
                            <select
                                v-model="form.civilstatus"
                                :class="fieldClass"
                                required
                            >
                                <option value="" disabled>Select</option>
                                <option
                                    v-for="c in options.civil_statuses"
                                    :key="c"
                                    :value="c"
                                >
                                    {{ c }}
                                </option>
                            </select>
                        </label>
                    </div>
                </fieldset>
            </section>

            <section class="rounded-2xl border bg-card p-5 sm:p-6">
                <fieldset>
                    <legend class="text-base font-semibold">
                        {{ staff ? 'Work' : 'Your work' }}
                    </legend>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-3">
                            <span class="mb-1 block font-medium"
                                >Mobile Number</span
                            >
                            <input
                                v-model="form.mobileno"
                                :class="fieldClass"
                                inputmode="numeric"
                                maxlength="11"
                                placeholder="09XXXXXXXXX"
                                required
                            />
                        </label>
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium">
                                Position Title (Do not abbreviate)
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                >
                            </span>
                            <input
                                v-model="form.positiontitle"
                                placeholder="ADMINISTRATIVE OFFICER II"
                                :class="fieldClass"
                                maxlength="254"
                            />
                        </label>
                        <label class="block sm:col-span-3">
                            <span class="mb-1 block font-medium">
                                Salary Grade
                            </span>
                            <input
                                v-model="form.salary_grade"
                                :class="fieldClass"
                                :disabled="!isCivilServant"
                                inputmode="numeric"
                                maxlength="12"
                                placeholder="1–33"
                                :required="!staff"
                            />
                        </label>
                    </div>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium">
                                Name of Agency/Organization
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                >
                            </span>
                            <input
                                v-model="form.agency_name"
                                placeholder="AGENCY NAME"
                                :class="fieldClass"
                                maxlength="254"
                            />
                        </label>
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium"
                                >Agency Unit/Division</span
                            >
                            <input
                                v-model="form.agency_unit"
                                placeholder="UNIT / DIVISION"
                                :class="fieldClass"
                                maxlength="254"
                            />
                        </label>
                    </div>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-5">
                            <span class="mb-1 block font-medium">Sector</span>
                            <select
                                v-model="form.sector"
                                :class="fieldClass"
                                required
                                @change="onSectorChange"
                            >
                                <option value="" disabled>Select</option>
                                <option
                                    v-for="s in options.sectors"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ SECTOR_LABELS[s] ?? s }}
                                </option>
                            </select>
                        </label>
                        <label class="block sm:col-span-7">
                            <span class="mb-1 block font-medium">
                                CSC Field Office Where Your Agency is Clustered
                            </span>
                            <select
                                v-model="form.location"
                                :class="fieldClass"
                                required
                            >
                                <option value="" disabled>Select</option>
                                <option
                                    v-for="l in options.locations"
                                    :key="l"
                                    :value="l"
                                >
                                    {{ OFFICE_LABELS[l] ?? l }}
                                </option>
                            </select>
                        </label>
                    </div>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium"
                                >Position Level</span
                            >
                            <select
                                v-model="form.position_level"
                                :class="fieldClass"
                                :disabled="!isCivilServant"
                                :required="!staff"
                            >
                                <option value="" disabled>Select</option>
                                <option
                                    v-for="p in options.position_levels"
                                    :key="p"
                                    :value="p"
                                >
                                    {{ p }}
                                </option>
                            </select>
                        </label>
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium"
                                >Employment Status</span
                            >
                            <select
                                v-model="form.employment_status"
                                :class="fieldClass"
                                :required="!staff"
                            >
                                <option value="" disabled>Select</option>
                                <option
                                    v-for="e in options.employment_statuses"
                                    :key="e"
                                    :value="e"
                                >
                                    {{ e }}
                                </option>
                            </select>
                        </label>
                    </div>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium">
                                Agency Address
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                >
                            </span>
                            <input
                                v-model="form.agency_address"
                                :class="fieldClass"
                                maxlength="254"
                            />
                        </label>
                        <label class="block sm:col-span-6">
                            <span class="mb-1 block font-medium">
                                Home Address
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                >
                            </span>
                            <input
                                v-model="form.home_address"
                                :class="fieldClass"
                                maxlength="254"
                            />
                        </label>
                    </div>
                    <div class="mt-5 grid items-start gap-5 sm:grid-cols-12">
                        <label class="block sm:col-span-12">
                            <span class="mb-1 block font-medium">
                                Food Restrictions
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                >
                            </span>
                            <input
                                v-model="form.food_restrictions"
                                placeholder="E.g., No Pork, Halal, Seafood Allergy"
                                :class="fieldClass"
                                maxlength="254"
                            />
                        </label>
                    </div>
                </fieldset>
            </section>
        </div>

        <p
            v-if="tooLow"
            class="rounded-lg bg-warning px-4 py-3 text-warning-foreground"
            role="alert"
        >
            This course is for Salary Grade {{ supervisory!.minimum }} and
            above. If your salary grade above is wrong, please correct it.
        </p>
        <section
            v-if="needsDocument"
            class="rounded-2xl border bg-card p-5 sm:p-6"
        >
            <h2 class="text-base font-semibold">Supporting document</h2>
            <p id="supervisory-help" class="mt-1 mb-3 text-muted-foreground">
                This course is for people who supervise staff. For your salary
                grade, please attach a designation, memorandum or office order
                showing that staff report to you. PDF, JPG or PNG, up to 3MB.
            </p>
            <label for="supervisory_document" class="mb-1 block font-medium"
                >Your document</label
            >
            <FileDrop
                id="supervisory_document"
                v-model="form.supervisory_document"
                accept=".pdf,.jpg,.jpeg,.png"
                describedby="supervisory-help"
                required
            />
            <UploadProgress
                :progress="form.supervisory_document ? form.progress : null"
            />
        </section>

        <section
            v-if="!profile || newAccount"
            class="rounded-2xl border bg-card p-5 sm:p-6"
        >
            <fieldset>
                <legend class="text-base font-semibold">Read and agree</legend>

                <div class="mt-4 flex flex-col gap-3.5">
                    <label class="flex cursor-pointer items-start gap-3">
                        <input
                            type="checkbox"
                            class="mt-1 size-5 shrink-0 accent-primary"
                            true-value="Yes"
                            false-value=""
                            v-model="form.radioPersonal"
                        />
                        <span class="leading-relaxed">
                            I hereby agree and give consent for the processing
                            of my personal data information, as well as agree to
                            be bound by the Privacy Policy.
                        </span>
                    </label>

                    <label
                        v-if="!profile"
                        class="flex cursor-pointer items-start gap-3"
                    >
                        <input
                            type="checkbox"
                            class="mt-1 size-5 shrink-0 accent-primary"
                            true-value="Yes"
                            false-value=""
                            v-model="form.radioCharge"
                        />
                        <span class="leading-relaxed">
                            I hereby agree that by registering for this seminar,
                            I will be charged with the amount equivalent to 100%
                            of the registration fee if I fail to attend the
                            training or fail to cancel my registration before
                            the conduct of the said training.
                        </span>
                    </label>

                    <label
                        v-if="!profile"
                        class="flex cursor-pointer items-start gap-3"
                    >
                        <input
                            type="checkbox"
                            class="mt-1 size-5 shrink-0 accent-primary"
                            true-value="Yes"
                            false-value=""
                            v-model="form.radioCert"
                        />
                        <span class="leading-relaxed">
                            I agree that the Certificate of Completion shall
                            only be issued to me if I pay the registration fee
                            and completely submit all the accomplished Session
                            Journals, Level 1 Evaluation tools, and other
                            activity outputs.
                        </span>
                    </label>
                </div>

                <div v-if="!profile && !staff" class="mt-5 border-t pt-5">
                    <p id="signature-statement" class="leading-relaxed">
                        By signing below, I affirm that I have read, understood,
                        and agreed to all the documents I have selected above.
                    </p>
                    <label class="mt-3 block sm:max-w-md">
                        <span class="mb-1 block font-medium">Full Name</span>
                        <input
                            v-model="form.signature"
                            placeholder="ENTER YOUR FULL NAME"
                            aria-describedby="signature-statement"
                            :class="fieldClass"
                            maxlength="254"
                            required
                        />
                    </label>
                </div>
            </fieldset>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <Button type="submit" size="lg" :loading="form.processing">
                {{
                    newAccount
                        ? 'Create account'
                        : profile
                          ? 'Save changes'
                          : staff
                            ? 'Add participant'
                            : 'Complete registration'
                }}
            </Button>
            <slot />
            <p class="basis-full text-sm text-muted-foreground">
                <template v-if="!staff && !profile"
                    >You will receive payment instructions by email.</template
                >
                Data information asked will be exclusively used for the purpose
                of training.
            </p>
        </div>
    </form>
</template>
