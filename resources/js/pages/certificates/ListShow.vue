<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import ListCard from '@/components/ListCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import CertificateActions from '@/components/CertificateActions.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { index } from '@/routes/certificate-lists';
import { file } from '@/routes/certificates';

const props = defineProps<{
    batch: {
        id: number;
        label: string;
        training: string;
        dates: string;
        issuedBy: string;
        issuedOn: string | null;
    };
    hourTypes: string[];
    modes: string[];
    certificates: {
        id: number;
        label: string;
        number: string | null;
        name: string;
        position: string | null;
        agency: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Home', href: dashboard() },
            { title: 'Certificates from a List', href: index() },
        ],
    },
});

const page = usePage();
const selectedIds = ref<number[]>([]);
const allSelected = computed(
    () => selectedIds.value.length === props.certificates.length,
);

function tick(id: number, on: boolean | 'indeterminate') {
    selectedIds.value = selectedIds.value.filter((other) => other !== id);
    if (on === true) selectedIds.value.push(id);
}
</script>

<template>
    <Head :title="'Issued from a list: ' + batch.training" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            :title="batch.training"
            :text="`${batch.dates}. ${certificates.length} certificates (${batch.label}) issued from a list by ${batch.issuedBy}, ${batch.issuedOn}.`"
            :back="{ title: 'Certificates from a list', href: index().url }"
        />

        <ListCard>
            <template #tools>
                <CertificateActions
                    :selected-ids="selectedIds"
                    can-issue
                    from-list
                    :whole-list="allSelected"
                    :modes="modes"
                    :hour-types="hourTypes"
                    @done="selectedIds = []"
                />
                <InputError :message="page.props.errors.ids" />
            </template>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-10">
                            <Checkbox
                                :model-value="allSelected"
                                aria-label="Select every certificate"
                                @update:model-value="
                                    (v) =>
                                        (selectedIds =
                                            v === true
                                                ? certificates.map((c) => c.id)
                                                : [])
                                "
                            />
                        </TableHead>
                        <TableHead>Name</TableHead>
                        <TableHead class="max-lg:hidden">Position</TableHead>
                        <TableHead class="max-lg:hidden">Agency</TableHead>
                        <TableHead class="text-right">Certificate</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="c in certificates" :key="c.id">
                        <TableCell>
                            <Checkbox
                                :model-value="selectedIds.includes(c.id)"
                                :aria-label="'Select ' + c.name"
                                @update:model-value="(v) => tick(c.id, v)"
                            />
                        </TableCell>
                        <TableCell>
                            <b class="font-semibold">{{ c.name }}</b>
                            <span class="block text-sm text-muted-foreground">{{
                                c.number ?? 'No number'
                            }}</span>
                        </TableCell>
                        <TableCell class="max-lg:hidden">{{
                            c.position ?? '—'
                        }}</TableCell>
                        <TableCell class="max-lg:hidden">{{
                            c.agency ?? '—'
                        }}</TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <a
                                    :href="file(c.id).url"
                                    target="_blank"
                                    rel="noopener"
                                    :aria-label="
                                        'View the certificate of ' + c.name
                                    "
                                    ><Eye aria-hidden="true" />View</a
                                >
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <template #footer>{{ certificates.length }} certificates</template>
        </ListCard>
    </div>
</template>
