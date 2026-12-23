<script setup lang="ts">
import { computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Download, FileCheck2 } from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    download as certificateDownload,
    generate as certificatesGenerate,
    store as certificateStore,
} from '@/routes/certificates';

interface EligibleParticipant {
    id: number;
    name: string;
    office: string;
    officeLabel: string;
    dateTraining: string | null;
    hasCertificate: boolean;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

const props = defineProps<{
    training: {
        id: number;
        name: string;
        dateRange: string;
        level: string | null;
    };
    participants: Paginated<EligibleParticipant>;
    hourTypes: string[];
    officeLabel: string;
}>();

/*
 * Hours and level are the only two things a certificate needs that the
 * participant's record does not already hold. The level defaults to the
 * programme's own, so the wording matches what was actually run.
 */
/**
 * `participant` is not a form field, but the server returns errors keyed to it
 * (an ineligible or out-of-office participant), so the error bag must admit it.
 */
type CertificateForm = { hours: string; hour_type: string; participant?: string };

const form = useForm<CertificateForm>({
    hours: '',
    hour_type:
        props.training.level && props.hourTypes.includes(props.training.level)
            ? props.training.level
            : props.hourTypes[0],
});

const issuedCount = computed(
    () => props.participants.data.filter((row) => row.hasCertificate).length,
);

function issueAll() {
    form.post(certificatesGenerate(props.training.id).url, {
        preserveScroll: true,
    });
}

function issueOne(participantId: number) {
    form.post(certificateStore(participantId).url, { preserveScroll: true });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head :title="'Certificates — ' + training.name" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Certificates — {{ training.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ training.dateRange }} · {{ officeLabel }}
                </p>
            </div>
            <p class="text-sm text-muted-foreground tabular-nums">
                {{ participants.total.toLocaleString() }} completed ·
                {{ issuedCount }} issued on this page
            </p>
        </div>

        <!--
            Stated plainly on the page, not only in the code: this list is the
            eligibility rule. Someone marked as not having completed the
            programme never appears here and cannot be issued to.
        -->
        <Alert>
            <FileCheck2 class="size-4" />
            <AlertDescription>
                Only participants recorded as having completed this programme are
                listed. Mark attendance on the roster first — a certificate
                cannot be issued to anyone else.
            </AlertDescription>
        </Alert>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Credited hours</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap items-end gap-4">
                <div class="grid gap-2">
                    <Label for="hours">Training hours</Label>
                    <Input
                        id="hours"
                        v-model="form.hours"
                        type="number"
                        min="1"
                        max="999"
                        class="w-32"
                        placeholder="24"
                    />
                    <p v-if="form.errors.hours" class="text-sm text-destructive">
                        {{ form.errors.hours }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <Label for="hour_type">Level</Label>
                    <Select v-model="form.hour_type">
                        <SelectTrigger id="hour_type" class="w-64">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="type in hourTypes"
                                :key="type"
                                :value="type"
                            >
                                {{ type }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="form.errors.hour_type"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.hour_type }}
                    </p>
                </div>

                <Button
                    :disabled="form.processing || participants.data.length === 0"
                    @click="issueAll"
                >
                    Issue for everyone eligible
                </Button>
            </CardContent>
        </Card>

        <p v-if="form.errors.participant" class="text-sm text-destructive">
            {{ form.errors.participant }}
        </p>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Office</TableHead>
                            <TableHead>Dates</TableHead>
                            <TableHead>Certificate</TableHead>
                            <TableHead class="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty
                            v-if="participants.data.length === 0"
                            :colspan="5"
                        >
                            Nobody on this programme is recorded as having
                            completed it yet.
                        </TableEmpty>
                        <TableRow
                            v-for="row in participants.data"
                            :key="row.id"
                        >
                            <TableCell class="font-medium">
                                {{ row.name }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ row.office || '—' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ row.dateTraining || '—' }}
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        row.hasCertificate
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{
                                        row.hasCertificate
                                            ? 'Issued'
                                            : 'Not issued'
                                    }}
                                </Badge>
                            </TableCell>
                            <TableCell class="space-x-2 text-right">
                                <Button
                                    v-if="row.hasCertificate"
                                    as="a"
                                    variant="outline"
                                    size="sm"
                                    target="_blank"
                                    rel="noopener"
                                    :href="certificateDownload(row.id).url"
                                >
                                    <Download class="size-3.5" />
                                    Download
                                </Button>
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    :disabled="form.processing"
                                    @click="issueOne(row.id)"
                                >
                                    {{ row.hasCertificate ? 'Re-issue' : 'Issue' }}
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div v-if="participants.links.length > 3" class="flex flex-wrap gap-1">
            <Button
                v-for="link in participants.links"
                :key="link.label"
                :variant="link.active ? 'default' : 'outline'"
                size="sm"
                :disabled="!link.url"
                @click="
                    link.url && router.visit(link.url, { preserveScroll: true })
                "
                v-html="link.label"
            />
        </div>
    </div>
</template>
