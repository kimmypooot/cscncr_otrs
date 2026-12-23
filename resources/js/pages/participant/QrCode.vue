<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { file, index as dashboard, section } from '@/routes/my-trainings';
import { hasQr, type Registration } from '@/types/participant';

const props = defineProps<{ registrations: Registration[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }, { title: 'My QR Code', href: section('qr-code') }] },
});

const rows = computed(() => props.registrations.filter(hasQr));
</script>

<template>
    <Head title="My QR Code" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">My QR Code</h1>
            <p class="text-sm text-muted-foreground">
                For face to face trainings. Show it to the CSC staff at the venue to record your attendance each day.
            </p>
        </div>

        <Card v-if="!rows.length">
            <CardContent class="text-sm text-muted-foreground">
                You have no upcoming face to face training. Your QR code appears here once you register for one.
            </CardContent>
        </Card>

        <div class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
            <Card v-for="r in rows" :key="r.id" class="gap-4 text-center">
                <CardHeader>
                    <CardTitle class="leading-snug">{{ r.training }}</CardTitle>
                    <p class="text-sm text-muted-foreground">{{ r.dates }}<template v-if="r.venue"> · {{ r.venue }}</template></p>
                </CardHeader>
                <CardContent class="flex flex-col items-center gap-3">
                    <!-- White in dark mode too: a scanner needs the light background. -->
                    <img :src="file([r.id, 'qr']).url" :alt="`QR code of ${r.name} for ${r.training}`" class="w-full max-w-72 rounded-md bg-white p-2" />
                    <p class="font-semibold">{{ r.name }}</p>
                    <dl class="w-full text-left text-sm">
                        <div v-for="day in r.attendance" :key="day.date" class="flex justify-between gap-3 border-t py-2">
                            <dt>{{ day.date }}</dt>
                            <dd :class="day.time ? 'font-medium' : 'text-muted-foreground'">{{ day.time ? `Present, ${day.time}` : 'Not recorded' }}</dd>
                        </div>
                    </dl>
                    <Button variant="outline" size="sm" as-child>
                        <a :href="file([r.id, 'qr']).url" :download="`QR-Code-${r.id}.svg`"><Download class="size-4" />Download QR Code</a>
                    </Button>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
