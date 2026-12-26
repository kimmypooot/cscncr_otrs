<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Award, Clock, Eye } from '@lucide/vue';
import CertificatePreview from '@/components/CertificatePreview.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { certificate, file, offered } from '@/routes/my-trainings';
import type { Registration } from '@/types/participant';

const props = defineProps<{ registrations: Registration[] }>();

const rows = computed(() =>
    props.registrations.flatMap((r) => [
        ...r.certificates.map((c) => ({
            ...r,
            key: 'c' + c.id,
            kind: c.label,
            label: c.number ? c.label + ' · ' + c.number : c.label,
            url: certificate(c.id).url,
        })),
        ...(r.earlierCertificate
            ? [
                  {
                      ...r,
                      key: 'r' + r.id,
                      kind: 'Certificate',
                      label: 'Certificate',
                      url: file([r.id, 'earlier-certificate']).url,
                  },
              ]
            : []),
    ]),
);

/** Why the others are not here yet. Cancelled and refused ones never will be. */
const REASONS: Partial<Record<Registration['state'], string>> = {
    pay: 'after your payment is confirmed and you complete the training.',
    checking: 'after your payment is confirmed and you complete the training.',
    contact: 'after your payment is confirmed. Please contact HRD.',
    ready: 'after you complete the training.',
    ended: 'after HRD records that you completed the training.',
    completed: 'once the Human Resource Division (HRD) issues it.',
};
const waiting = computed(() =>
    props.registrations.filter(
        (r) =>
            REASONS[r.state] && !r.certificates.length && !r.earlierCertificate,
    ),
);
</script>

<template>
    <Head title="Certificates" />
    <PageHeader
        title="Certificates"
        text="View or download your certificates any time."
    />

    <div
        v-if="!rows.length"
        class="mt-6 rounded-2xl border bg-card px-6 py-12 text-center"
    >
        <Award
            class="mx-auto size-10 text-primary"
            stroke-width="1.5"
            aria-hidden="true"
        />
        <h2 class="mt-4 font-semibold">No certificates yet</h2>
        <p class="mx-auto mt-1 max-w-[46ch] text-muted-foreground">
            A certificate appears here once the Human Resource Division (HRD)
            issues it.
        </p>
        <Button v-if="!registrations.length" size="lg" class="mt-5" as-child>
            <Link :href="offered()">Find a training</Link>
        </Button>
    </div>
    <template v-else>
        <h2 class="sr-only">Issued certificates</h2>
        <ul class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <li
                v-for="r in rows"
                :key="r.key"
                class="flex flex-col rounded-2xl border bg-card p-4"
            >
                <div class="rounded-xl bg-secondary p-5">
                    <CertificatePreview
                        :kind="r.kind"
                        :name="r.name"
                        :training="r.training"
                    />
                </div>
                <h3 class="mt-4 font-semibold wrap-anywhere">
                    {{ r.training }}
                </h3>
                <p class="text-sm">{{ r.label }}</p>
                <p class="mb-4 text-sm text-muted-foreground">
                    {{ r.name }}, {{ r.dates }}
                </p>
                <Button class="mt-auto w-full" as-child>
                    <a :href="r.url" target="_blank" rel="noopener"
                        ><Eye aria-hidden="true" />View certificate<span
                            class="sr-only"
                            >: {{ r.label }}, {{ r.training }}</span
                        ></a
                    >
                </Button>
            </li>
        </ul>
    </template>

    <template v-if="waiting.length">
        <h2 class="wide mt-10 text-lg font-semibold">Not ready yet</h2>
        <ul class="mt-4 divide-y rounded-2xl border bg-card px-6">
            <li
                v-for="r in waiting"
                :key="r.id"
                class="flex items-start gap-3 py-4"
            >
                <Clock
                    class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="min-w-0">
                    <b class="wrap-anywhere">{{ r.training }}</b>
                    <span class="block text-muted-foreground"
                        >Your certificate will appear here
                        {{ REASONS[r.state] }}</span
                    >
                </p>
            </li>
        </ul>
    </template>
</template>
