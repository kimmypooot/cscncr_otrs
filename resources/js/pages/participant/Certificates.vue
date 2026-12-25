<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Award } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { file, index as dashboard, section } from '@/routes/my-trainings';
import type { Registration } from '@/types/participant';

const props = defineProps<{ registrations: Registration[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Certificates', href: section('certificates') },
        ],
    },
});

const rows = computed(() =>
    props.registrations.filter((r) => r.hasCertificate),
);
</script>

<template>
    <Head title="Certificates" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold tracking-tight">Certificates</h1>

        <Card>
            <CardContent>
                <p v-if="!rows.length" class="text-sm text-muted-foreground">
                    You have no certificates here yet. A certificate appears
                    once the Human Resource Division (HRD) issues it.
                </p>
                <ul class="divide-y">
                    <li
                        v-for="r in rows"
                        :key="r.id"
                        class="flex flex-wrap items-center gap-3 py-3"
                    >
                        <Award
                            class="size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1 basis-48">
                            <p class="text-sm font-medium">{{ r.training }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ r.name }} · {{ r.dates }}
                            </p>
                        </div>
                        <Button size="sm" variant="outline" as-child>
                            <a
                                :href="file([r.id, 'certificate']).url"
                                target="_blank"
                                rel="noopener"
                            >
                                View Certificate<span class="sr-only">
                                    for {{ r.training }}</span
                                >
                            </a>
                        </Button>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
