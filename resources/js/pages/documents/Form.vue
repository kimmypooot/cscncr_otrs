<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import documents from '@/routes/documents';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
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
import { Textarea } from '@/components/ui/textarea';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { ArrowLeft, Lock } from '@lucide/vue';

interface DocumentForEdit {
    id: number;
    document_type: string;
    series_year: number | null;
    sequence_no: number | null;
    to_for: string;
    subject: string;
    date_issued: string | null;
    remarks: string | null;
    status: string;
}

const props = defineProps<{
    document: DocumentForEdit | null;
    documentTypes: string[];
    nextSequence: Record<string, number>;
}>();

const isEdit = computed(() => props.document !== null);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Document Management', href: documents.index() },
        ],
    },
});

const form = useForm({
    document_type: props.document?.document_type ?? props.documentTypes[0],
    to_for: props.document?.to_for ?? '',
    subject: props.document?.subject ?? '',
    date_issued:
        props.document?.date_issued ?? new Date().toISOString().slice(0, 10),
    remarks: props.document?.remarks ?? '',
    sequence_no: props.document?.sequence_no?.toString() ?? '',
    status: props.document?.status ?? 'ACTIVE',
});

/**
 * On create, the number field shows the next free number for the chosen type as
 * a placeholder, and follows the type when it changes. It is a SUGGESTION: left
 * blank, the server allocates the real number under a row lock. Typing one is
 * allowed so HRD can match the paper logbook or backfill a historical record.
 */
const suggestedSequence = computed(() =>
    isEdit.value ? null : (props.nextSequence[form.document_type] ?? null),
);

const useSuggestion = ref(true);

watch(
    () => form.document_type,
    () => {
        if (!isEdit.value && useSuggestion.value) {
            form.sequence_no = '';
        }
    },
);

const setToday = () => {
    form.date_issued = new Date().toISOString().slice(0, 10);
};

const submit = () => {
    if (isEdit.value) {
        form.put(documents.update(props.document!.id).url, {
            preserveScroll: true,
        });
    } else {
        form.post(documents.store().url, { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Edit Document' : 'New Document'" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Button variant="ghost" size="sm" class="self-start" as-child>
            <Link :href="documents.index()">
                <ArrowLeft class="size-4" />
                Back to Document Management
            </Link>
        </Button>

        <Card class="max-w-3xl">
            <CardHeader>
                <CardTitle>{{
                    isEdit ? 'Edit Document' : 'New Document'
                }}</CardTitle>
                <CardDescription>
                    <template v-if="isEdit">
                        Document type and date are locked — together they
                        determine the numbering series.
                    </template>
                    <template v-else>
                        A verification token and QR code are generated
                        automatically on save. The token is shown once and
                        cannot be retrieved again.
                    </template>
                </CardDescription>
            </CardHeader>

            <CardContent>
                <form class="flex flex-col gap-5" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="document_type">
                            Document Type
                            <Lock
                                v-if="isEdit"
                                class="ml-1 inline size-3 text-muted-foreground"
                            />
                        </Label>
                        <Select v-model="form.document_type" :disabled="isEdit">
                            <SelectTrigger id="document_type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="type in documentTypes"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ type }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="form.errors.document_type"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.document_type }}
                        </p>
                    </div>

                    <div class="grid items-start gap-2 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="date_issued">
                                Date
                                <Lock
                                    v-if="isEdit"
                                    class="ml-1 inline size-3 text-muted-foreground"
                                />
                            </Label>
                            <div class="flex gap-2">
                                <Input
                                    id="date_issued"
                                    v-model="form.date_issued"
                                    type="date"
                                    :disabled="isEdit"
                                />
                                <Button
                                    v-if="!isEdit"
                                    type="button"
                                    variant="outline"
                                    @click="setToday"
                                >
                                    Today
                                </Button>
                            </div>
                            <p
                                v-if="form.errors.date_issued"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.date_issued }}
                            </p>
                        </div>

                        <div class="grid gap-2">
                            <Label for="sequence_no">Sequence No.</Label>
                            <Input
                                id="sequence_no"
                                v-model="form.sequence_no"
                                type="number"
                                min="1"
                                :placeholder="
                                    suggestedSequence
                                        ? `Auto — next is ${suggestedSequence}`
                                        : 'Sequence No.'
                                "
                            />
                            <p class="text-xs text-muted-foreground">
                                <template v-if="isEdit">
                                    Changing this is recorded separately in the
                                    audit trail.
                                </template>
                                <template v-else>
                                    Leave blank to assign the next number
                                    automatically.
                                </template>
                            </p>
                            <p
                                v-if="form.errors.sequence_no"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.sequence_no }}
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="to_for">To / For</Label>
                        <Input
                            id="to_for"
                            v-model="form.to_for"
                            maxlength="255"
                        />
                        <p
                            v-if="form.errors.to_for"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.to_for }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="subject">Subject</Label>
                        <Input
                            id="subject"
                            v-model="form.subject"
                            maxlength="255"
                        />
                        <p
                            v-if="form.errors.subject"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.subject }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="remarks">Remarks (internal only)</Label>
                        <Textarea
                            id="remarks"
                            v-model="form.remarks"
                            rows="3"
                        />
                        <p class="text-xs text-muted-foreground">
                            Never shown on the public verification page.
                        </p>
                        <p
                            v-if="form.errors.remarks"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.remarks }}
                        </p>
                    </div>

                    <div v-if="!isEdit" class="grid gap-2">
                        <Label for="status">Save as</Label>
                        <Select v-model="form.status">
                            <SelectTrigger id="status" class="sm:w-60">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="ACTIVE"
                                    >Active (issue now)</SelectItem
                                >
                                <SelectItem value="DRAFT"
                                    >Draft (not yet publicly
                                    verifiable)</SelectItem
                                >
                            </SelectContent>
                        </Select>
                        <p class="text-xs text-muted-foreground">
                            A draft's QR resolves as "not found" until it is
                            activated.
                        </p>
                    </div>

                    <Alert v-if="form.errors.status" variant="destructive">
                        <AlertDescription>{{
                            form.errors.status
                        }}</AlertDescription>
                    </Alert>

                    <div class="flex gap-2">
                        <Button type="submit" :disabled="form.processing">
                            {{ isEdit ? 'Save Changes' : 'Save Document' }}
                        </Button>
                        <Button variant="outline" as-child>
                            <Link
                                :href="
                                    isEdit
                                        ? documents.show(document!.id)
                                        : documents.index()
                                "
                            >
                                Cancel
                            </Link>
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
