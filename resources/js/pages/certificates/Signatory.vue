<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import SignatoryForm from '@/components/SignatoryForm.vue';
import { dashboard } from '@/routes';
import type { Signatory } from '@/types/otrs';

defineProps<{ signatories: Signatory[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Certificate signatories" />

    <div class="grow space-y-8 p-4 sm:p-6">
        <PageHeader
            title="Certificate signatories"
            text="Who signs each certificate, as printed. A combined certificate has both. Certificates already issued do not change."
        />

        <SignatoryForm
            v-for="signatory in signatories"
            :key="signatory.signer"
            :signatory="signatory"
        />
    </div>
</template>
