<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, RotateCcw, Trash2 } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { create, destroy, edit } from '@/routes/email-templates';

interface TemplateRow {
    key: string;
    name: string;
    subject: string;
    builtIn: boolean;
    /** Null on a built-in email nobody has edited. */
    updatedBy: string | null;
    updatedAt: string | null;
}

defineProps<{ templates: TemplateRow[] }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const open = ref(false);
const removing = ref<TemplateRow | null>(null);

function ask(row: TemplateRow) {
    removing.value = row;
    open.value = true;
}

function confirmRemove() {
    if (removing.value) {
        router.delete(destroy(removing.value.key).url, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head title="Email templates" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Email templates"
            text="The emails staff send to participants from a training's participant list. Every office uses the wording saved here."
        >
            <Button as-child>
                <Link :href="create()">
                    <Plus class="size-4" />
                    Add template
                </Link>
            </Button>
        </PageHeader>

        <Card class="overflow-hidden py-0">
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Email</TableHead>
                            <TableHead>Subject</TableHead>
                            <TableHead>Last changed</TableHead>
                            <TableHead class="text-right">Action</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in templates" :key="row.key">
                            <TableCell class="font-medium whitespace-normal">{{
                                row.name
                            }}</TableCell>
                            <TableCell
                                class="whitespace-normal text-muted-foreground"
                                >{{ row.subject }}</TableCell
                            >
                            <TableCell class="text-muted-foreground">
                                <template v-if="row.updatedAt"
                                    >{{ row.updatedAt }} by
                                    {{ row.updatedBy }}</template
                                >
                                <template v-else>Original wording</template>
                            </TableCell>
                            <TableCell>
                                <div class="flex justify-end gap-1">
                                    <Button variant="ghost" size="sm" as-child>
                                        <Link :href="edit(row.key)">
                                            <Pencil class="size-3.5" />
                                            Edit
                                            <span class="sr-only">{{
                                                row.name
                                            }}</span>
                                        </Link>
                                    </Button>
                                    <Button
                                        v-if="row.updatedAt"
                                        variant="ghost"
                                        size="sm"
                                        @click="ask(row)"
                                    >
                                        <component
                                            :is="
                                                row.builtIn ? RotateCcw : Trash2
                                            "
                                            class="size-3.5"
                                        />
                                        {{ row.builtIn ? 'Restore' : 'Delete' }}
                                        <span class="sr-only">{{
                                            row.name
                                        }}</span>
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <AlertDialog v-model:open="open">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{
                        removing?.builtIn
                            ? 'Restore the original wording?'
                            : 'Delete this template?'
                    }}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {{
                            removing?.builtIn
                                ? `Your changes to ${removing?.name} will be removed.`
                                : `Offices will no longer be able to send ${removing?.name}.`
                        }}
                        Emails already sent are not affected.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction @click="confirmRemove">{{
                        removing?.builtIn ? 'Restore' : 'Delete'
                    }}</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
