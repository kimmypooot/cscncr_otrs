<script setup lang="ts">
import { onMounted, ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { legacyAsset } from '@/lib/legacy';

/**
 * The legacy index.php's two notices, word for word: the NPC certificate, then
 * the Data Privacy Notice. Opens by itself once per visit; the footer reopens it.
 */
const props = defineProps<{ auto: boolean }>();

const SEEN = 'otrs-privacy-notice';
const step = ref<'certificate' | 'notice' | null>(null);

const wasSeen = () => {
    try {
        return sessionStorage.getItem(SEEN) !== null;
    } catch {
        return false; // Storage blocked: show it rather than skip it.
    }
};

function agree() {
    step.value = null;

    try {
        sessionStorage.setItem(SEEN, '1');
    } catch {
        // Storage blocked: it will be shown again on the next page load.
    }
}

onMounted(() => {
    if (props.auto && !wasSeen()) step.value = 'certificate';
});

defineExpose({ open: () => (step.value = 'certificate') });

const buttonClass =
    'mx-auto rounded-md bg-seal px-5 py-2.5 text-[0.9375rem] font-medium text-white transition-colors hover:bg-seal-ink focus-visible:ring-2 focus-visible:ring-seal/40 focus-visible:outline-none';
</script>

<template>
    <Dialog :open="step !== null">
        <DialogContent
            class="public-site flex max-h-[92vh] flex-col border-rule bg-white p-5 text-ink sm:max-w-3xl"
            :show-close-button="false"
            @escape-key-down.prevent
            @interact-outside.prevent
        >
            <template v-if="step === 'certificate'">
                <DialogTitle class="sr-only"
                    >NPC DPO/DPS Registration Certificate</DialogTitle
                >
                <DialogDescription class="sr-only"
                    >Select the picture to view the PDF
                    certificate.</DialogDescription
                >
                <a
                    :href="legacyAsset('NPCRegistrationCert_CSC.pdf')"
                    target="_blank"
                    rel="noopener"
                    class="min-h-0 overflow-auto"
                >
                    <img
                        :src="
                            legacyAsset('assets/img/CSC%20Privacy%20Notice.jpg')
                        "
                        alt="NPC DPO/DPS Registration Certificate (opens the PDF)"
                        class="mx-auto h-auto max-w-full"
                    />
                </a>
                <button
                    type="button"
                    :class="buttonClass"
                    @click="step = 'notice'"
                >
                    Proceed
                </button>
            </template>

            <template v-else>
                <DialogTitle
                    class="text-center text-[1.375rem] font-bold text-seal"
                    >DATA PRIVACY NOTICE</DialogTitle
                >
                <DialogDescription class="text-center font-semibold text-ink">
                    (Civil Service Commission National Capital Region)
                </DialogDescription>
                <div
                    class="flex min-h-0 flex-col gap-4 overflow-y-auto pr-3 text-[0.875rem] leading-relaxed [&_h3]:mb-1 [&_h3]:font-bold [&_ul]:mt-2 [&_ul]:flex [&_ul]:list-disc [&_ul]:flex-col [&_ul]:gap-1 [&_ul]:pl-6"
                    tabindex="0"
                >
                    <section>
                        <h3>1. Introduction</h3>
                        <p>
                            The Civil Service Commission (CSC), through the
                            Civil Service Commission National Capital Region -
                            Human Resource Division, is committed to protecting
                            your personal data in accordance with the Data
                            Privacy Act of 2012 and applicable regulations.
                        </p>
                        <p>
                            This Privacy Notice explains how we collect, use,
                            store, and protect your personal data, and informs
                            you of your rights as a data subject.
                        </p>
                    </section>
                    <section>
                        <h3>2. Personal Data We Collect</h3>
                        <p>
                            We may collect the following types of personal data:
                        </p>
                        <ul>
                            <li>
                                <strong>Basic Information:</strong> (e.g., name,
                                address, contact details)
                            </li>
                            <li>
                                <strong>Employment Information:</strong> (e.g.,
                                position, agency, service records)
                            </li>
                            <li>
                                <strong
                                    >Sensitive Personal Information (if
                                    applicable):</strong
                                >
                                (e.g., government-issued IDs, health
                                information, case records)
                            </li>
                            <li><strong>Other Information</strong></li>
                        </ul>
                    </section>
                    <section>
                        <h3>3. Purpose of Processing</h3>
                        <p>
                            Your personal data is processed for the following
                            purposes:
                        </p>
                        <ul>
                            <li>[e.g., Communication and coordination]</li>
                        </ul>
                    </section>
                    <section>
                        <h3>5. Data Sharing and Disclosure</h3>
                        <p>We may share your personal data with:</p>
                        <ul>
                            <li>Other CSC Field Offices</li>
                            <li>
                                All data sharing is done in compliance with
                                applicable laws and regulations.
                            </li>
                        </ul>
                    </section>
                    <section>
                        <h3>6. Data Retention</h3>
                        <p>
                            Your personal data will be retained only for as long
                            as necessary to fulfill the purposes stated above,
                            or as required by applicable laws, rules, and CSC
                            records retention policies.
                        </p>
                        <p>
                            After the retention period, data shall be securely
                            disposed of or anonymized.
                        </p>
                    </section>
                    <section>
                        <h3>8. Security Measures</h3>
                        <p>
                            The CSC implements appropriate organizational,
                            physical, and technical security measures to protect
                            your personal data against unauthorized access,
                            disclosure, alteration, or destruction.
                        </p>
                    </section>
                    <section>
                        <h3>9. Contact Information</h3>
                        <p>
                            For any privacy-related concerns, you may contact:
                        </p>
                        <ul>
                            <li>
                                <strong>Atty. Ariel G. Ronquillo</strong><br />
                                <strong>Data Protection Officer (DPO)</strong
                                ><br />
                                Assistant Commissioner for Legal<br />
                                Civil Service Commission<br />
                                Email: dpo@csc.gov.ph
                            </li>
                        </ul>
                    </section>
                    <section>
                        <h3>10. Updates to this Privacy Notice</h3>
                        <p>
                            This Privacy Notice may be updated from time to
                            time. Any changes will be posted through official
                            CSC channels.
                        </p>
                    </section>
                </div>
                <button type="button" :class="buttonClass" @click="agree">
                    Agree and Proceed
                </button>
            </template>
        </DialogContent>
    </Dialog>
</template>
