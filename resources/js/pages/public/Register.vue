<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { index as trainingsIndex } from '@/routes/trainings';
import { store as registrationStore } from '@/routes/registration';

const props = defineProps<{
    training: {
        id: number;
        name: string;
        date_range: string;
        deadline_label: string | null;
        days_until_deadline: number | null;
        registration_closed: boolean;
        fee_label: string;
        mode: string | null;
        location: string | null;
        level: string | null;
        target: string | null;
        slots: number | null;
    };
    options: {
        genders: string[];
        civil_statuses: string[];
        sectors: string[];
        position_levels: string[];
        employment_statuses: string[];
        locations: string[];
    };
}>();

const form = useForm({
    fname: '',
    mname: '',
    lname: '',
    email: '',
    gender: '',
    pwd: 'No',
    age: '',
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
});

/**
 * Private-sector and other non-civil-servant registrants have no salary grade.
 * Choosing that sector sets the stored value to N/A and fixes the two fields
 * that only apply to government posts, which is what the legacy form does
 * through a dialog.
 */
const isCivilServant = computed(() => form.sector !== 'Non-Civil Servants' && form.sector !== 'Others');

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

const submit = () => {
    // The generated helper, not a literal path: this app is mounted under
    // /otrs_v2/public, so posting to "/trainings/<id>/register" would hit the
    // legacy site at the domain root and 404.
    form.post(registrationStore(props.training.id).url, { preserveScroll: true });
};

const fieldClass =
    'w-full border border-rule bg-white px-3 py-2 text-[0.9375rem] text-ink focus:border-seal focus:ring-2 focus:ring-seal/20 focus:outline-none disabled:bg-wash disabled:text-ink/50';
</script>

<template>
    <Head :title="`Register — ${training.name}`" />

    <div class="mx-auto max-w-3xl px-5 py-12">
        <Link :href="trainingsIndex()" class="text-[0.875rem] text-seal underline underline-offset-4">
            Back to the register
        </Link>

        <h1 class="mt-4 font-serif text-[1.875rem] leading-tight font-600 text-ink">
            {{ training.name }}
        </h1>

        <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-[0.875rem] text-ink/65">
            <div><dt class="sr-only">Dates</dt><dd class="tabular-nums">{{ training.date_range }}</dd></div>
            <div v-if="training.mode"><dt class="sr-only">Mode</dt><dd>{{ training.mode }}</dd></div>
            <div><dt class="sr-only">Fee</dt><dd class="tabular-nums">{{ training.fee_label }}</dd></div>
            <div v-if="training.deadline_label">
                <dt class="sr-only">Closing date</dt>
                <dd
                    class="tabular-nums"
                    :class="
                        training.days_until_deadline !== null && training.days_until_deadline <= 14
                            ? 'font-600 text-urgent'
                            : ''
                    "
                >
                    Closes {{ training.deadline_label }}
                </dd>
            </div>
        </dl>

        <div
            v-if="training.registration_closed"
            class="mt-7 border border-urgent/30 bg-white px-5 py-4"
        >
            <p class="font-serif text-[1.0625rem] text-ink">Registration has closed</p>
            <p class="mt-1.5 text-[0.9375rem] text-ink/70">
                The closing date for this training has passed. The Human Resource
                Division can tell you when the next run is scheduled.
            </p>
        </div>

        <form v-else class="mt-9" novalidate @submit.prevent="submit">
            <!-- A single summary, so a keyboard or screen-reader user is not
                 made to hunt through the form for what went wrong. -->
            <div
                v-if="form.hasErrors"
                class="mb-7 border border-urgent/40 bg-white px-5 py-4"
                role="alert"
            >
                <p class="font-600 text-[0.9375rem] text-urgent">
                    This form could not be submitted
                </p>
                <ul class="mt-2 flex list-disc flex-col gap-1 pl-5 text-[0.875rem] text-ink/75">
                    <li v-for="(message, field) in form.errors" :key="field">{{ message }}</li>
                </ul>
            </div>

            <fieldset class="border-t border-rule pt-6">
                <legend class="font-serif text-[1.125rem] font-600 text-ink">Personal Information</legend>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-3">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">First Name</span>
                        <input v-model="form.fname" :class="fieldClass" maxlength="64" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Middle Initial</span>
                        <input v-model="form.mname" :class="fieldClass" maxlength="64" />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Last Name</span>
                        <input v-model="form.lname" :class="fieldClass" maxlength="64" required />
                    </label>
                </div>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Email Address</span>
                        <input v-model="form.email" type="email" :class="fieldClass" maxlength="64" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Mobile Number</span>
                        <input
                            v-model="form.mobileno"
                            :class="fieldClass"
                            inputmode="numeric"
                            maxlength="11"
                            placeholder="09XXXXXXXXX"
                            required
                        />
                    </label>
                </div>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-4">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Sex</span>
                        <select v-model="form.gender" :class="fieldClass" required>
                            <option value="" disabled>Select</option>
                            <option v-for="g in options.genders" :key="g" :value="g">{{ g }}</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Age</span>
                        <input v-model="form.age" :class="fieldClass" inputmode="numeric" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Civil Status</span>
                        <select v-model="form.civilstatus" :class="fieldClass" required>
                            <option value="" disabled>Select</option>
                            <option v-for="c in options.civil_statuses" :key="c" :value="c">{{ c }}</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">PWD?</span>
                        <select v-model="form.pwd" :class="fieldClass" required>
                            <option value="No">No</option>
                            <option value="Yes">Yes</option>
                        </select>
                    </label>
                </div>
            </fieldset>

            <fieldset class="mt-9 border-t border-rule pt-6">
                <legend class="font-serif text-[1.125rem] font-600 text-ink">Employment Details</legend>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Name of Agency/Organization</span>
                        <input v-model="form.agency_name" :class="fieldClass" maxlength="254" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Agency Unit/Division</span>
                        <input v-model="form.agency_unit" :class="fieldClass" maxlength="254" />
                    </label>
                </div>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Position Title (Do not abbreviate)</span>
                        <input v-model="form.positiontitle" :class="fieldClass" maxlength="254" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Sector</span>
                        <select v-model="form.sector" :class="fieldClass" required @change="onSectorChange">
                            <option value="" disabled>Select</option>
                            <option v-for="s in options.sectors" :key="s" :value="s">{{ s }}</option>
                        </select>
                    </label>
                </div>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-3">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Position Level</span>
                        <select
                            v-model="form.position_level"
                            :class="fieldClass"
                            :disabled="!isCivilServant"
                            required
                        >
                            <option value="" disabled>Select</option>
                            <option v-for="p in options.position_levels" :key="p" :value="p">{{ p }}</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">Employment Status</span>
                        <select v-model="form.employment_status" :class="fieldClass" required>
                            <option value="" disabled>Select</option>
                            <option v-for="e in options.employment_statuses" :key="e" :value="e">{{ e }}</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">
                            Salary Grade
                        </span>
                        <input
                            v-model="form.salary_grade"
                            :class="fieldClass"
                            :disabled="!isCivilServant"
                            inputmode="numeric"
                            maxlength="12"
                            placeholder="1–33"
                            required
                        />
                    </label>
                </div>

                <label class="mt-4 block">
                    <span class="mb-1 block text-[0.8125rem] text-ink/65">
                        CSC Field Office Where Your Agency is Clustered
                    </span>
                    <select v-model="form.location" :class="fieldClass" required>
                        <option value="" disabled>Select</option>
                        <option v-for="l in options.locations" :key="l" :value="l">{{ l }}</option>
                    </select>
                </label>

                <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">
                            Agency Address <span class="text-ink/45">(optional)</span>
                        </span>
                        <input v-model="form.agency_address" :class="fieldClass" maxlength="254" />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[0.8125rem] text-ink/65">
                            Home Address <span class="text-ink/45">(optional)</span>
                        </span>
                        <input v-model="form.home_address" :class="fieldClass" maxlength="254" />
                    </label>
                </div>
            </fieldset>

            <fieldset class="mt-9 border-t border-rule pt-6">
                <legend class="font-serif text-[1.125rem] font-600 text-ink">
                    Food Restrictions
                </legend>

                <label class="mt-4 block">
                    <span class="mb-1 block text-[0.8125rem] text-ink/65">
                        Food Restrictions <span class="text-ink/45">(optional)</span>
                    </span>
                    <input v-model="form.food_restrictions" :class="fieldClass" maxlength="254" />
                </label>
            </fieldset>

            <fieldset class="mt-9 border-t border-rule pt-6">
                <legend class="font-serif text-[1.125rem] font-600 text-ink">Before you register</legend>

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
                            I hereby agree and give consent for the processing of my personal data
                            information, as well as agree to be bound by the Privacy Policy.
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3">
                        <input
                            type="checkbox"
                            class="mt-1 size-4 shrink-0 accent-[#010483]"
                            true-value="Yes"
                            false-value=""
                            v-model="form.radioCharge"
                        />
                        <span class="text-[0.9375rem] leading-relaxed text-ink/80">
                            I hereby agree that by registering for this seminar, I will be charged with
                            the amount equivalent to 100% of the registration fee if I fail to attend
                            the training or fail to cancel my registration before the conduct of the
                            said training.
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3">
                        <input
                            type="checkbox"
                            class="mt-1 size-4 shrink-0 accent-[#010483]"
                            true-value="Yes"
                            false-value=""
                            v-model="form.radioCert"
                        />
                        <span class="text-[0.9375rem] leading-relaxed text-ink/80">
                            I agree that the Certificate of Completion shall only be issued to me if I
                            pay the registration fee and completely submit all the accomplished Session
                            Journals, Level 1 Evaluation tools, and other activity outputs.
                        </span>
                    </label>
                </div>
            </fieldset>

            <div class="mt-9 flex items-center gap-4 border-t border-rule pt-6">
                <button
                    type="submit"
                    class="bg-seal px-5 py-2.5 text-[0.9375rem] text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none disabled:opacity-60"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Registering…' : 'Complete Registration' }}
                </button>
                <p class="text-[0.8125rem] text-ink/55">
                    You will receive payment instructions by email. Data information asked will be
                    exclusively used for the purpose of training.
                </p>
            </div>
        </form>
    </div>
</template>
