<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, Copy } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { index } from '@/routes/participants';
import type { TrainingHeading } from '@/types/otrs';

/** The code to share on screen in an online session. */
const props = defineProps<{
    heading: TrainingHeading;
    /** Null when the training is not held today. */
    day: number | null;
    url: string | null;
    qr: string | null;
}>();

// keepAlive: the host is usually looking at Zoom, which leaves this tab in the background.
usePoll(60_000, { only: ['day', 'url', 'qr'] }, { keepAlive: true });

async function copy() {
    try {
        await navigator.clipboard.writeText(props.url ?? '');
        toast.success('Link copied. Paste it in the chat now.');
    } catch {
        toast.error('Could not copy. Please select the link and copy it.');
    }
}
</script>

<template>
    <Head :title="'Check-in code - ' + heading.name" />

    <!-- Always light: a dark page makes the code harder to scan. -->
    <main class="min-h-screen bg-white text-black">
        <div class="flex flex-wrap items-center gap-3 border-b p-4">
            <Button variant="outline" as-child>
                <Link
                    :href="index(heading.id, { query: { tab: 'attendance' } })"
                    ><ArrowLeft aria-hidden="true" />Attendance</Link
                >
            </Button>
            <Button v-if="url" @click="copy"
                ><Copy aria-hidden="true" />Copy link for the chat</Button
            >
        </div>
        <section
            class="mx-auto grid max-w-2xl justify-items-center gap-4 px-6 py-8 text-center"
        >
            <h1 class="text-3xl font-bold text-balance">{{ heading.name }}</h1>
            <template v-if="qr">
                <p class="text-2xl font-semibold">
                    Day {{ day }}: please check in
                </p>
                <div
                    class="w-96 max-w-full [&_svg]:h-auto [&_svg]:w-full"
                    role="img"
                    aria-label="QR code to check in"
                    v-html="qr"
                />
                <p class="text-lg">
                    Scan with your phone's camera, log in with the email address
                    you registered with, then select Check in.
                </p>
                <p class="text-sm wrap-anywhere">{{ url }}</p>
                <p class="text-sm">
                    The code changes every 5 minutes. Keep this page open while
                    people check in.
                </p>
            </template>
            <p v-else class="text-lg">
                This training is not held today. The code appears here on each
                training day.
            </p>
        </section>
        <Toaster />
    </main>
</template>
