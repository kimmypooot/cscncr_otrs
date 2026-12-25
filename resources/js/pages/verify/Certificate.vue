<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { BadgeCheck } from '@lucide/vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';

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
    { label: 'Date issued', value: props.certificate.issued_on },
]);
</script>

<template>
    <Head title="Certificate Verification" />

    <div class="flex min-h-screen flex-col items-center bg-muted/40 px-4 py-10">
        <div class="w-full max-w-xl">
            <div class="mb-6 text-center">
                <p
                    class="text-sm font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Civil Service Commission
                </p>
                <p class="text-sm text-muted-foreground">
                    National Capital Region — Certificate Verification
                </p>
            </div>

            <Card>
                <CardHeader class="items-center text-center">
                    <BadgeCheck
                        class="mx-auto size-12 text-emerald-600 dark:text-emerald-400"
                    />
                    <CardTitle class="mt-2"
                        >This certificate is authentic</CardTitle
                    >
                    <CardDescription>
                        Please check that these details match the certificate in
                        front of you.
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
                    <Separator />
                    <dl class="flex flex-col gap-3">
                        <div v-for="field in fields" :key="field.label">
                            <dt class="text-xs text-muted-foreground">
                                {{ field.label }}
                            </dt>
                            <dd class="text-sm break-words">
                                {{ field.value }}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
