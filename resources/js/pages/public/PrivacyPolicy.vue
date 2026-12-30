<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PolicyPage from '@/components/public/PolicyPage.vue';
import { OFFICE } from '@/lib/office';
import { terms } from '@/routes/public';
</script>

<template>
    <PolicyPage
        title="Privacy Policy"
        intro="How the Online Training Registration System handles your personal data."
        updated="December 30, 2026"
    >
        <p>
            The Online Training Registration System (OTRS) is run by the Civil
            Service Commission National Capital Region (CSC NCR), Human Resource
            Division (HRD). We process personal data in accordance with the Data
            Privacy Act of 2012 (Republic Act No. 10173), its rules, and the
            issuances of the National Privacy Commission.
        </p>

        <h2>Information we collect</h2>
        <ul>
            <li>
                Your name, email address, mobile number, home address, sex, date
                of birth or age, civil status, and whether you are a person with
                disability.
            </li>
            <li>
                Your work details: agency and its address, office or unit,
                sector, position, position level, employment status and salary
                grade.
            </li>
            <li>Food restrictions and your signature.</li>
            <li>
                What you upload or submit: proof of payment, supporting
                documents, training outputs, evaluations, and withdrawal or
                refund requests.
            </li>
            <li>Your training registrations, attendance and certificates.</li>
            <li>
                Technical information needed to run and protect the site, such
                as your IP address, browser type and cookies.
            </li>
        </ul>

        <h2>Signing in with Google</h2>
        <p>
            You may choose Continue with Google instead of an emailed code or a
            password.
        </p>
        <ul>
            <li>
                <strong>What we access:</strong> the basic sign-in information
                Google provides, namely your email address, whether Google has
                verified it, your name, profile picture and Google account
                identifier.
            </li>
            <li>
                <strong>What we use:</strong> only your email address and its
                verified status, to sign you in and match you to your OTRS
                records.
            </li>
            <li>
                <strong>What we keep:</strong> your email address. Your Google
                name, picture, account identifier and access tokens are not
                saved, and we never receive your Google password.
            </li>
            <li>
                <strong>Sharing:</strong> we do not sell Google user data, use
                it for advertising, or give it to anyone except as needed to run
                this system or as required by law.
            </li>
        </ul>
        <p>
            We cannot read your Gmail, Drive, Calendar or contacts. You can
            remove this site's access at any time in your
            <a href="https://myaccount.google.com/connections"
                >Google Account connections</a
            >. To have your records corrected or deleted, contact us below.
        </p>

        <h2>How we use your information</h2>
        <ul>
            <li>To create your account and register you for trainings.</li>
            <li>To check eligibility, payments, attendance and outputs.</li>
            <li>To issue certificates and let others verify them.</li>
            <li>To send you notices about your trainings.</li>
            <li>To prepare reports and meet government requirements.</li>
            <li>To keep the site secure and count visits.</li>
        </ul>

        <h2>Who we share it with</h2>
        <ul>
            <li>
                CSC offices and authorized personnel involved in your training,
                including those who collect payments.
            </li>
            <li>
                Service providers that host the site, deliver its email or
                deliver documents you ask us to send.
            </li>
            <li>Government authorities, when the law requires it.</li>
            <li>
                Anyone checking one of our certificates or documents, who is
                shown the details needed to confirm it is genuine.
            </li>
        </ul>

        <h2>Cookies</h2>
        <p>
            We use cookies to keep you signed in, protect forms and remember
            display settings. We do not use advertising cookies.
        </p>

        <h2>Storage, retention and security</h2>
        <p>
            We apply organizational, physical and technical measures to protect
            your data against unauthorized access, disclosure, alteration or
            destruction. We keep it only as long as needed for the purposes
            above, or as required by law and CSC records retention policies,
            after which it is securely disposed of or anonymized.
        </p>

        <h2>Your rights</h2>
        <p>
            You have the right to be informed, to access and correct your data,
            to object to its processing, to ask for its erasure or blocking, to
            data portability, to claim damages, and to file a complaint with the
            <a href="https://privacy.gov.ph/">National Privacy Commission</a>.
        </p>

        <h2>Contact us</h2>
        <p>
            {{ OFFICE.name }}:
            <a :href="`mailto:${OFFICE.email}`">{{ OFFICE.email }}</a>,
            {{ OFFICE.phone }}
        </p>
        <p>
            Data Protection Officer: Atty. Ariel G. Ronquillo, Assistant
            Commissioner for Legal, Civil Service Commission,
            <a href="mailto:dpo@csc.gov.ph">dpo@csc.gov.ph</a>
        </p>

        <h2>Changes to this policy</h2>
        <p>
            We post changes on this page and update the date above. See also our
            <Link :href="terms()">Terms of Service</Link>.
        </p>
    </PolicyPage>
</template>
