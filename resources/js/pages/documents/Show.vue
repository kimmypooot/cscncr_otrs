<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import documents from '@/routes/documents';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import { statusVariant } from '@/lib/status';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { Archive, Ban, Download, Paperclip, Pencil } from '@lucide/vue';
import { formatCount } from '@/lib/utils';

interface AuditEntry {
    id: number;
    action: string;
    actor: string | null;
    detail: string | null;
    ip_address: string | null;
    created_at: string | null;
}

/**
 * The detail payload is a loose map because the controller presents a wide
 * allowlist of columns — but `id` is pinned, since every route helper on this
 * page takes it and a widened type silently makes those calls unsound.
 */
interface DocumentDetail {
    id: number;
    [key: string]: string | number | boolean | null;
}

const props = defineProps<{
    document: DocumentDetail;
    auditLog: AuditEntry[];
    verificationStats: {
        total_verifications: number;
        last_verified_at: string | null;
    };
    oneTimeToken?: string | null;
    verifyUrl?: string | null;
}>();

const revokeOpen = ref(false);
const revokeReason = ref('');

/**
 * Lifecycle actions, gated on the CURRENT status. The server re-checks every
 * one of these — this only decides which buttons to render.
 */
const can = computed(() => {
    const status = props.document.effective_status;
    return {
        activate: status === 'DRAFT',
        archive: status === 'ACTIVE',
        revoke: status === 'ACTIVE' || status === 'ARCHIVED',
        restore: status === 'ARCHIVED' || status === 'REVOKED',
        // Only a draft can be deleted: anything that ever reached ACTIVE had a
        // publicly-resolvable token, so its verification history must survive.
        destroy: status === 'DRAFT',
    };
});

type LifecycleAction = 'activate' | 'archive' | 'restore' | 'revoke';

const act = (action: LifecycleAction) => {
    // Helpers carry the /otrs_v2/public mount prefix; literal paths would
    // resolve against the domain root and hit the legacy site.
    router.post(
        documents[action](props.document.id).url,
        {},
        { preserveScroll: true },
    );
};

const submitRevoke = () => {
    router.post(
        documents.revoke(props.document.id).url,
        { revoke_reason: revokeReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                revokeOpen.value = false;
                revokeReason.value = '';
            },
        },
    );
};

const destroyDraft = () => {
    router.delete(documents.destroy(props.document.id).url);
};

const replaceQr = () => {
    router.post(documents.regenerateQr(props.document.id).url);
};

const copyToken = () => {
    if (props.verifyUrl) {
        void navigator.clipboard.writeText(props.verifyUrl);
    }
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Document Management', href: documents.index() },
            { title: 'Document Details', href: '#' },
        ],
    },
});

const formatDateTime = (value: string | null) =>
    value ? new Date(value).toLocaleString() : '—';

/** SEQUENCE_CHANGED → "Sequence changed" */
const actionLabel = (action: string) =>
    action === 'VERIFY_SUCCESS'
        ? 'Verified'
        : action.charAt(0) + action.slice(1).toLowerCase().replaceAll('_', ' ');

const formatBytes = (bytes: unknown) => {
    const size = Number(bytes);
    if (!size) return '—';
    const units = ['B', 'KB', 'MB'];
    let index = 0;
    let value = size;
    while (value >= 1024 && index < units.length - 1) {
        value /= 1024;
        index += 1;
    }
    return `${value.toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
};

/** Fields shown as a definition list, in the office's own reading order. */
const details = [
    { label: 'Verification code', key: 'document_code', mono: true },
    { label: 'Document type', key: 'document_type' },
    { label: 'Series number', key: 'series_label' },
    { label: 'To / For', key: 'to_for' },
    { label: 'Subject', key: 'subject' },
    { label: 'Date issued', key: 'date_issued' },
    { label: 'Issuing office', key: 'issuing_office' },
    { label: 'Issuing unit', key: 'issuing_unit' },
    { label: 'Submission method', key: 'submission_method' },
    { label: 'Created by', key: 'created_by' },
    { label: 'Updated by', key: 'updated_by' },
];
</script>

<template>
    <Head
        :title="
            String(
                document.series_label ?? document.document_code ?? 'Document',
            )
        "
    />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            :title="String(document.series_label ?? document.document_type)"
            :text="String(document.subject ?? '')"
            :back="{ title: 'Documents', href: documents.index().url }"
        >
            <Button variant="outline" as-child>
                <Link :href="documents.edit(document.id)"
                    ><Pencil aria-hidden="true" />Edit</Link
                >
            </Button>
            <Button v-if="can.activate" @click="act('activate')"
                >Activate</Button
            >
            <Button
                v-if="can.archive"
                variant="outline"
                @click="act('archive')"
            >
                <Archive aria-hidden="true" />Archive
            </Button>
            <Button
                v-if="can.restore"
                variant="outline"
                @click="act('restore')"
            >
                Restore to Active
            </Button>
            <Button
                v-if="can.revoke"
                variant="outline"
                @click="revokeOpen = true"
            >
                <Ban aria-hidden="true" />Revoke
            </Button>

            <AlertDialog v-if="can.destroy">
                <AlertDialogTrigger as-child>
                    <Button variant="destructive">Delete draft</Button>
                </AlertDialogTrigger>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this draft?</AlertDialogTitle>
                        <AlertDialogDescription>
                            It was never activated, so nobody could verify it.
                            Its audit trail is kept.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction @click="destroyDraft"
                            >Delete draft</AlertDialogAction
                        >
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </PageHeader>

        <Alert v-if="oneTimeToken">
            <AlertTitle>Copy this link now. It is shown only once.</AlertTitle>
            <AlertDescription class="flex flex-col gap-2">
                <p>
                    OTRS does not keep this link, so it cannot be shown again.
                    If you lose it, replace the QR code: that makes a new link,
                    and this one stops working.
                </p>
                <code
                    class="block overflow-x-auto rounded bg-muted p-2 font-mono text-xs"
                >
                    {{ verifyUrl }}
                </code>
                <Button
                    variant="outline"
                    size="sm"
                    class="self-start"
                    @click="copyToken"
                >
                    Copy link
                </Button>
            </AlertDescription>
        </Alert>

        <Dialog v-model:open="revokeOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Revoke this document</DialogTitle>
                    <DialogDescription>
                        Anyone who scans its QR code will see that it was
                        revoked. You can restore it later.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="revoke_reason">Reason</Label>
                    <Textarea
                        id="revoke_reason"
                        v-model="revokeReason"
                        rows="3"
                        maxlength="255"
                        placeholder="Why is this document being revoked?"
                    />
                    <p class="text-sm text-muted-foreground">
                        Recorded in the audit trail. Never shown publicly.
                    </p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="revokeOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        variant="destructive"
                        :disabled="revokeReason.trim() === ''"
                        @click="submitRevoke"
                    >
                        Revoke document
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div class="grid items-start gap-6 xl:grid-cols-[1fr_320px]">
            <div class="grid gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="flex flex-wrap items-center gap-2">
                            Details
                            <Badge
                                :variant="
                                    statusVariant(document.effective_status)
                                "
                                class="capitalize"
                                >{{
                                    String(
                                        document.effective_status,
                                    ).toLowerCase()
                                }}</Badge
                            >
                            <Badge v-if="document.is_external" variant="outline"
                                >External submission</Badge
                            >
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                            <div v-for="field in details" :key="field.key">
                                <dt class="text-sm text-muted-foreground">
                                    {{ field.label }}
                                </dt>
                                <dd
                                    :class="[
                                        'font-medium wrap-anywhere',
                                        field.mono ? 'font-mono' : '',
                                    ]"
                                >
                                    {{ document[field.key] ?? '—' }}
                                </dd>
                            </div>
                        </dl>

                        <template v-if="document.remarks">
                            <Separator class="my-4" />
                            <dt class="text-sm text-muted-foreground">
                                Remarks
                            </dt>
                            <dd class="text-sm whitespace-pre-line">
                                {{ document.remarks }}
                            </dd>
                        </template>

                        <template v-if="document.revoke_reason">
                            <Separator class="my-4" />
                            <dt class="text-sm text-muted-foreground">
                                Revocation reason
                            </dt>
                            <dd class="text-sm">
                                {{ document.revoke_reason }}
                            </dd>
                        </template>

                        <template v-if="document.has_file">
                            <Separator class="my-4" />
                            <div class="flex items-center gap-2 text-sm">
                                <Paperclip
                                    class="size-4 text-muted-foreground"
                                />
                                <span>{{ document.file_original_name }}</span>
                                <span class="text-muted-foreground"
                                    >({{
                                        formatBytes(document.file_size)
                                    }})</span
                                >
                                <Button variant="outline" size="sm" as-child>
                                    <a
                                        :href="documents.file(document.id).url"
                                        target="_blank"
                                        rel="noopener"
                                        >Open file</a
                                    >
                                </Button>
                            </div>
                        </template>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>History</CardTitle>
                        <CardDescription
                            >Everything done to this document, and every time
                            someone checked it. Entries cannot be
                            changed.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <EmptyState
                            v-if="!auditLog.length"
                            title="Nothing recorded yet"
                        />
                        <ol v-else class="space-y-4 border-l-2 pl-5">
                            <li v-for="entry in auditLog" :key="entry.id">
                                <b class="font-semibold">{{
                                    actionLabel(entry.action)
                                }}</b>
                                <span
                                    v-if="entry.detail"
                                    class="block wrap-anywhere"
                                    >{{ entry.detail }}</span
                                >
                                <span
                                    class="block text-sm text-muted-foreground"
                                >
                                    {{ formatDateTime(entry.created_at) }},
                                    {{ entry.actor ?? 'public'
                                    }}{{
                                        entry.ip_address
                                            ? ', IP ' + entry.ip_address
                                            : ''
                                    }}
                                </span>
                            </li>
                        </ol>
                    </CardContent>
                </Card>
            </div>

            <div class="grid gap-6">
                <Card v-if="document.qr_url">
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Verification QR code</CardTitle
                        ><CardDescription
                            >Print this on the document.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <img
                            :src="String(document.qr_url)"
                            alt="Document verification QR code"
                            class="w-full rounded-xl bg-white p-4 ring-1 ring-border"
                        />
                        <Button class="mt-4 w-full" as-child>
                            <a :href="String(document.qr_url)" download
                                ><Download aria-hidden="true" />Download QR
                                code</a
                            >
                        </Button>
                        <AlertDialog>
                            <AlertDialogTrigger as-child>
                                <Button variant="outline" class="mt-2 w-full"
                                    >Replace QR code</Button
                                >
                            </AlertDialogTrigger>
                            <AlertDialogContent>
                                <AlertDialogHeader>
                                    <AlertDialogTitle
                                        >Replace this QR code?</AlertDialogTitle
                                    >
                                    <AlertDialogDescription>
                                        Every printed copy of the current QR
                                        code, and its link, will stop working.
                                        Do this only if the current one was lost
                                        or misused.
                                    </AlertDialogDescription>
                                </AlertDialogHeader>
                                <AlertDialogFooter>
                                    <AlertDialogCancel
                                        >Cancel</AlertDialogCancel
                                    >
                                    <AlertDialogAction @click="replaceQr"
                                        >Replace QR code</AlertDialogAction
                                    >
                                </AlertDialogFooter>
                            </AlertDialogContent>
                        </AlertDialog>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardDescription>Public verifications</CardDescription>
                        <CardTitle class="text-3xl tabular-nums">
                            {{
                                formatCount(
                                    verificationStats.total_verifications,
                                )
                            }}
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="text-sm text-muted-foreground">
                        Last verified
                        {{ formatDateTime(verificationStats.last_verified_at) }}
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
