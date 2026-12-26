<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { BadgeCheck } from '@lucide/vue';
import PageBanner from '@/components/public/PageBanner.vue';
import VerifyResult from '@/components/public/VerifyResult.vue';

/** Public: anyone who scans the QR code sees this, and only what the server sent. */
const props = defineProps<{
    certificate: {
        name: string;
        type: string;
        number: string;
        training: string;
        dates: string;
        issued_on: string;
    };
}>();

const fields = computed(() => [
    { label: 'Issued to', value: props.certificate.name },
    { label: 'Certificate', value: props.certificate.type },
    { label: 'Certificate number', value: props.certificate.number },
    { label: 'Training', value: props.certificate.training },
    { label: 'Training dates', value: props.certificate.dates },
    {
        label: 'Recorded in OTRS on (may be later than the date printed)',
        value: props.certificate.issued_on,
    },
]);
</script>

<template>
    <Head title="Certificate Verification" />

    <PageBanner title="Verify a certificate" />
    <VerifyResult
        :icon="BadgeCheck"
        tone="good"
        title="This certificate is authentic"
        text="Please check that these details match the certificate in front of you."
        :fields="fields"
    >
        <p>
            If any detail does not match what is printed, do not accept it.
            Contact the Human Resource Division.
        </p>
    </VerifyResult>
</template>
