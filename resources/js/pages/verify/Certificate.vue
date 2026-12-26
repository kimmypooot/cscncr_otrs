<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { BadgeCheck } from '@lucide/vue';
import Notice from '@/components/Notice.vue';
import PageBanner from '@/components/public/PageBanner.vue';
import VerifyResult from '@/components/public/VerifyResult.vue';
import { Button } from '@/components/ui/button';
import { about } from '@/routes/verification';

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
        label: 'Recorded in OTRS on',
        value:
            props.certificate.issued_on +
            ' (may be later than the date printed)',
    },
]);
</script>

<template>
    <Head title="Certificate Verification" />

    <PageBanner title="Certificate verification">
        Compare these details with the certificate you have.
    </PageBanner>
    <VerifyResult
        :icon="BadgeCheck"
        tone="good"
        title="This certificate is genuine"
        text="It was issued by CSC NCR."
        :fields="fields"
    >
        <Notice tone="warning">
            If any detail does not match what is printed, do not accept it.
            Please contact the Human Resource Division (HRD).
        </Notice>
        <Button
            size="lg"
            variant="outline"
            class="mt-3 text-foreground"
            as-child
            ><Link :href="about()">Verify another</Link></Button
        >
    </VerifyResult>
</template>
