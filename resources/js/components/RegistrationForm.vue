<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';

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
    lockedOffice?: { code: string | null; label: string } | null;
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
    location: props.lockedOffice?.code ?? '',
    civil_servant: 'CS',
    food_restrictions: '',
    agency_address: '',
    home_address: '',
    radioPersonal: '',
    radioCharge: '',
    radioCert: '',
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

function submit() {
    form.post(props.action, { preserveScroll: true });
}

const fieldClass =
    'w-full border border-rule bg-white px-3 py-2 text-[0.9375rem] text-ink focus:border-seal focus:ring-2 focus:ring-seal/20 focus:outline-none disabled:bg-wash disabled:text-ink/50 read-only:[&:is(input)]:bg-wash';
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <p
            class="mb-7 flex gap-2 rounded-md border border-[#ffe69c] bg-[#fff3cd] px-4 py-3 text-[0.9375rem] text-[#664d03]"
        >
            <TriangleAlert class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            Fields marked with * are required. Please check your inputs
            carefully.
        </p>

        <!-- A single summary, so a keyboard or screen-reader user is not
             made to hunt through the form for what went wrong. -->
        <div
            v-if="form.hasErrors"
            class="mb-7 border border-urgent/40 bg-white px-5 py-4"
            role="alert"
        >
            <p class="text-[0.9375rem] font-semibold text-urgent">
                This form could not be submitted
            </p>
            <ul
                class="mt-2 flex list-disc flex-col gap-1 pl-5 text-[0.875rem] text-ink/75"
            >
                <li v-for="(message, field) in form.errors" :key="field">
                    {{ message }}
                </li>
            </ul>
        </div>

        <fieldset>
            <legend
                class="w-full border-b border-rule pb-2 font-semibold tracking-wide text-seal uppercase"
            >
                Personal Information
            </legend>
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-4">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                        >Age</span
                    >
                    <input
                        v-model="form.age"
                        placeholder="Age"
                        :class="fieldClass"
                        inputmode="numeric"
                        required
                    />
                </label>
                <label v-else class="block sm:col-span-3">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                        class="mt-1 block text-[0.8125rem] text-ink/55"
                        >Age: {{ age }}</span
                    >
                </label>
            </div>
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-5">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                        >Sex</span
                    >
                    <select v-model="form.gender" :class="fieldClass" required>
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                        >PWD?</span
                    >
                    <select v-model="form.pwd" :class="fieldClass" required>
                        <option value="No">No</option>
                        <option value="Yes">Yes</option>
                    </select>
                </label>
                <label class="block sm:col-span-3">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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

        <fieldset class="mt-9">
            <legend
                class="w-full border-b border-rule pb-2 font-semibold tracking-wide text-seal uppercase"
            >
                Employment Details
            </legend>
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-3">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                        >Position Title (Do not abbreviate)</span
                    >
                    <input
                        v-model="form.positiontitle"
                        placeholder="ADMINISTRATIVE OFFICER II"
                        :class="fieldClass"
                        maxlength="254"
                        required
                    />
                </label>
                <label class="block sm:col-span-3">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                    >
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
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-6">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                        >Name of Agency/Organization</span
                    >
                    <input
                        v-model="form.agency_name"
                        placeholder="AGENCY NAME"
                        :class="fieldClass"
                        maxlength="254"
                        required
                    />
                </label>
                <label class="block sm:col-span-6">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-5">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                        >Sector</span
                    >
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                    >
                        CSC Field Office Where Your Agency is Clustered
                    </span>
                    <input
                        v-if="lockedOffice"
                        :value="lockedOffice.label"
                        :class="fieldClass"
                        readonly
                    />
                    <select
                        v-else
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
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-6">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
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
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-6">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                    >
                        Agency Address
                        <span class="text-ink/45">(optional)</span>
                    </span>
                    <input
                        v-model="form.agency_address"
                        :class="fieldClass"
                        maxlength="254"
                    />
                </label>
                <label class="block sm:col-span-6">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                    >
                        Home Address <span class="text-ink/45">(optional)</span>
                    </span>
                    <input
                        v-model="form.home_address"
                        :class="fieldClass"
                        maxlength="254"
                    />
                </label>
            </div>
            <div class="mt-4 grid items-start gap-4 sm:grid-cols-12">
                <label class="block sm:col-span-12">
                    <span
                        class="mb-1 block text-[0.875rem] font-medium text-ink/85"
                    >
                        Food Restrictions
                        <span class="text-ink/45">(optional)</span>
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

        <fieldset
            v-if="!profile || newAccount"
            class="mt-9 rounded-lg bg-wash p-5"
        >
            <legend class="sr-only">Before you register</legend>

            <div class="mt-4 flex flex-col gap-3.5">
                <label class="flex cursor-pointer items-start gap-3">
                    <input
                        type="checkbox"
                        class="mt-1 size-4 shrink-0 accent-[#010483]"
                        true-value="Yes"
                        false-value=""
                        v-model="form.radioPersonal"
                    />
                    <span class="text-[0.9375rem] leading-relaxed text-ink/80">
                        I hereby agree and give consent for the processing of my
                        personal data information, as well as agree to be bound
                        by the Privacy Policy.
                    </span>
                </label>

                <label
                    v-if="!profile"
                    class="flex cursor-pointer items-start gap-3"
                >
                    <input
                        type="checkbox"
                        class="mt-1 size-4 shrink-0 accent-[#010483]"
                        true-value="Yes"
                        false-value=""
                        v-model="form.radioCharge"
                    />
                    <span class="text-[0.9375rem] leading-relaxed text-ink/80">
                        I hereby agree that by registering for this seminar, I
                        will be charged with the amount equivalent to 100% of
                        the registration fee if I fail to attend the training or
                        fail to cancel my registration before the conduct of the
                        said training.
                    </span>
                </label>

                <label
                    v-if="!profile"
                    class="flex cursor-pointer items-start gap-3"
                >
                    <input
                        type="checkbox"
                        class="mt-1 size-4 shrink-0 accent-[#010483]"
                        true-value="Yes"
                        false-value=""
                        v-model="form.radioCert"
                    />
                    <span class="text-[0.9375rem] leading-relaxed text-ink/80">
                        I agree that the Certificate of Completion shall only be
                        issued to me if I pay the registration fee and
                        completely submit all the accomplished Session Journals,
                        Level 1 Evaluation tools, and other activity outputs.
                    </span>
                </label>
            </div>
        </fieldset>

        <div class="mt-9 flex items-center gap-4 border-t border-rule pt-6">
            <button
                type="submit"
                class="rounded-md bg-seal px-5 py-2.5 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60"
                :disabled="form.processing"
            >
                {{
                    form.processing
                        ? profile
                            ? 'Saving…'
                            : 'Registering…'
                        : newAccount
                          ? 'Create Account'
                          : profile
                            ? 'Save Changes'
                            : 'Complete Registration'
                }}
            </button>
            <p class="text-[0.8125rem] text-ink/55">
                <template v-if="!staff && !profile"
                    >You will receive payment instructions by email.</template
                >
                Data information asked will be exclusively used for the purpose
                of training.
            </p>
        </div>
    </form>
</template>
