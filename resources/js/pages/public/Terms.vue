<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PolicyPage from '@/components/public/PolicyPage.vue';
import { OFFICE } from '@/lib/office';
import { privacy } from '@/routes/public';
</script>

<template>
    <PolicyPage
        title="Terms of Service"
        intro="The rules for using the Online Training Registration System."
        updated="December 30, 2026"
    >
        <p>
            The Online Training Registration System (OTRS) is run by the Civil
            Service Commission National Capital Region (CSC NCR), Human Resource
            Division (HRD). By using it, you agree to these terms. How we handle
            your data is set out in our
            <Link :href="privacy()">Privacy Policy</Link>.
        </p>

        <h2>Your account</h2>
        <ul>
            <li>Give true, complete and current information.</li>
            <li>Use your own email address or Google account.</li>
            <li>
                Keep your password, codes and QR code to yourself. Tell HRD if
                someone else has used your account.
            </li>
        </ul>

        <h2>Registration and payment</h2>
        <ul>
            <li>
                A slot for a paid training is confirmed when HRD confirms your
                payment.
            </li>
            <li>
                By registering, you agree to be charged the full registration
                fee if you fail to attend the training or to cancel your
                registration before it is conducted.
            </li>
            <li>
                You may withdraw before the day the training starts. HRD reviews
                withdrawal and refund requests.
            </li>
            <li>HRD may change the schedule or details of a training.</li>
        </ul>

        <h2>Certificates</h2>
        <p>
            A Certificate of Completion is issued only if the registration fee,
            where there is one, is paid and all required session journals,
            evaluations and other outputs are submitted.
        </p>

        <h2>Acceptable use</h2>
        <p>You must not:</p>
        <ul>
            <li>register or sign in as someone else without authority;</li>
            <li>upload false, altered or harmful files;</li>
            <li>alter or forge a certificate or other document;</li>
            <li>
                access data that is not yours, or disrupt or probe the system.
            </li>
        </ul>
        <p>
            HRD may cancel a registration or restrict an account that breaks
            these terms. Unlawful acts may be reported to the proper
            authorities.
        </p>

        <h2>Availability</h2>
        <p>
            We try to keep the system available and accurate, but it may be
            interrupted for maintenance or by events outside our control. To the
            extent the law allows, CSC NCR is not liable for losses caused by
            such interruptions.
        </p>

        <h2>Changes and governing law</h2>
        <p>
            We post changes on this page and update the date above. These terms
            are governed by the laws of the Republic of the Philippines.
        </p>

        <h2>Contact us</h2>
        <p>
            {{ OFFICE.name }}:
            <a :href="`mailto:${OFFICE.email}`">{{ OFFICE.email }}</a>,
            {{ OFFICE.phone }}
        </p>
    </PolicyPage>
</template>
