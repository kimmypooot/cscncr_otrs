<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { BadgeCheck } from '@lucide/vue';
import PageBanner from '@/components/public/PageBanner.vue';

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

    <PageBanner
        title="Verify a Certificate"
        eyebrow="Human Resource Division"
    />
    <div class="mx-auto max-w-3xl px-5 pt-4 pb-16">
        <div class="public-card">
            <div class="flex items-center gap-3">
                <BadgeCheck
                    class="size-10 shrink-0 text-emerald-600"
                    aria-hidden="true"
                />
                <div>
                    <h2 class="text-[1.125rem] font-semibold text-ink">
                        This certificate is authentic
                    </h2>
                    <p class="text-[0.9375rem] text-ink/75">
                        Please check that these details match the certificate in
                        front of you.
                    </p>
                </div>
            </div>

            <dl class="mt-6 flex flex-col gap-4 border-t border-rule pt-6">
                <div v-for="field in fields" :key="field.label">
                    <dt class="text-sm text-ink/65">{{ field.label }}</dt>
                    <dd class="text-[1.0625rem] break-words text-ink">
                        {{ field.value }}
                    </dd>
                </div>
            </dl>
        </div>
    </div>
</template>
