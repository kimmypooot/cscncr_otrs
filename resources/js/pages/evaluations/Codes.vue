<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/evaluations';
import type { TrainingHeading } from '@/types/otrs';

/** One sheet for each day: print it, or show it on the projector. */
defineProps<{
    heading: TrainingHeading;
    codes: {
        day: number;
        label: string;
        speakers: string[];
        url: string;
        qr: string;
    }[];
}>();
const print = () => window.print();
</script>

<template>
    <Head :title="'Evaluation codes - ' + heading.name" />

    <!-- Always light: it is paper. -->
    <main class="min-h-screen bg-white text-black">
        <div
            class="flex flex-wrap items-center gap-3 border-b p-4 print:hidden"
        >
            <Button variant="outline" as-child>
                <Link :href="index(heading.id)"
                    ><ArrowLeft aria-hidden="true" />Evaluations</Link
                >
            </Button>
            <Button @click="print"
                ><Printer aria-hidden="true" />Print
                {{ codes.length === 1 ? 'this code' : 'all codes' }}</Button
            >
        </div>
        <section
            v-for="code in codes"
            :key="code.day"
            class="mx-auto grid max-w-2xl justify-items-center gap-4 border-b px-6 py-12 text-center not-last:break-after-page print:border-0"
        >
            <p class="text-xl">Day {{ code.day }}, {{ code.label }}</p>
            <h1 class="text-3xl font-bold text-balance">{{ heading.name }}</h1>
            <p class="text-2xl font-semibold">
                Please evaluate our Subject Matter Experts
            </p>
            <p>{{ code.speakers.join(', ') }}</p>
            <div
                class="w-80 max-w-full [&_svg]:h-auto [&_svg]:w-full"
                role="img"
                :aria-label="`QR code for day ${code.day}`"
                v-html="code.qr"
            />
            <p class="text-lg">
                Scan with your phone's camera, then log in with the email
                address you registered with.
            </p>
            <p class="text-sm wrap-anywhere">{{ code.url }}</p>
        </section>
    </main>
</template>
