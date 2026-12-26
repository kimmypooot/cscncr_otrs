<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { qr } from '@/routes/my-trainings';

/** The account's one QR code, the same for every face to face training. */
const open = defineModel<boolean>('open', { required: true });
const page = usePage();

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
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>{{
                    page.props.auth.participant?.name
                }}</DialogTitle>
                <DialogDescription>
                    Show this to the CSC staff at the venue each day to record
                    your attendance. It is the same for all face to face
                    trainings. Please do not share it.
                </DialogDescription>
            </DialogHeader>
            <!-- White in dark mode too: a scanner needs the light background. -->
            <img
                :src="qr().url"
                :alt="`QR code of ${page.props.auth.participant?.name}`"
                class="mx-auto w-64 rounded-xl bg-white p-2"
            />
            <Button variant="outline" @click="download"
                ><Download aria-hidden="true" />Save to my phone</Button
            >
        </DialogContent>
    </Dialog>
</template>
