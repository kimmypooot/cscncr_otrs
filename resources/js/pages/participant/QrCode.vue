<script setup lang="ts">
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as dashboard, qr, section } from '@/routes/my-trainings';
import { hasQr, type Registration } from '@/types/participant';

const props = defineProps<{ registrations: Registration[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'My QR Code', href: section('qr-code') },
        ],
    },
});

const participant = computed(() => usePage().props.auth.participant);
const rows = computed(() => props.registrations.filter(hasQr));

/** As a PNG: phones save that to the photo gallery, which an SVG never reaches. */
async function download() {
    const image = new Image();
    image.src = qr().url;
    await image.decode();

    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1000;
    const context = canvas.getContext('2d')!;
    context.fillStyle = '#fff';
    context.fillRect(0, 0, 1000, 1000);
    context.imageSmoothingEnabled = false;
    context.drawImage(image, 0, 0, 1000, 1000);

    const link = document.createElement('a');
    link.href = canvas.toDataURL('image/png');
    link.download = 'My-CSC-NCR-QR-Code.png';
    link.click();
}
</script>

<template>
    <Head title="My QR Code" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">My QR Code</h1>
            <p class="text-sm text-muted-foreground">
                This is your permanent QR code for all face to face trainings.
                Show it to the CSC staff at the venue each day to record your
                attendance.
            </p>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <Card>
                <CardContent
                    class="flex flex-col items-center gap-3 text-center"
                >
                    <!-- White in dark mode too: a scanner needs the light background. -->
                    <img
                        :src="qr().url"
                        :alt="`QR code of ${participant?.name}`"
                        class="w-full max-w-80 rounded-md bg-white p-2"
                    />
                    <p class="text-lg font-semibold">{{ participant?.name }}</p>
                    <Button variant="outline" @click="download"
                        ><Download class="size-4" />Download QR Code</Button
                    >
                    <p class="text-sm text-muted-foreground">
                        You may save it on your phone or print it. Please do not
                        share it.
                    </p>
                </CardContent>
            </Card>

            <Card class="gap-4">
                <CardHeader
                    ><CardTitle
                        >Attendance in upcoming face to face
                        trainings</CardTitle
                    ></CardHeader
                >
                <CardContent class="flex flex-col gap-5 text-sm">
                    <p v-if="!rows.length" class="text-muted-foreground">
                        You have no upcoming face to face training.
                    </p>
                    <div v-for="r in rows" :key="r.id">
                        <p class="font-medium">{{ r.training }}</p>
                        <p v-if="r.venue" class="text-xs text-muted-foreground">
                            {{ r.venue }}
                        </p>
                        <dl class="mt-2">
                            <div
                                v-for="day in r.attendance"
                                :key="day.date"
                                class="flex justify-between gap-3 border-t py-2"
                            >
                                <dt>{{ day.date }}</dt>
                                <dd
                                    :class="
                                        day.time
                                            ? 'font-medium'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{
                                        day.time
                                            ? `Present, ${day.time}`
                                            : 'Not recorded'
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
