<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { index as participantsIndex } from '@/routes/participants';

interface Programme {
    id: number;
    name: string;
    dateRange: string;
    status: string | null;
    published: boolean;
    slots: number | null;
    registered: number;
}

defineProps<{
    scope: { label: string; isHrdAdmin: boolean };
    totals: { registered: number; paid: number; pending: number };
    programmes: Programme[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Training registrations</h1>
            <p class="text-sm text-muted-foreground">{{ scope.label }}</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <Card>
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm font-medium text-muted-foreground">Registered</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold tabular-nums">{{ totals.registered.toLocaleString() }}</p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm font-medium text-muted-foreground">Paid</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold tabular-nums">{{ totals.paid.toLocaleString() }}</p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm font-medium text-muted-foreground">Awaiting payment</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold tabular-nums">{{ totals.pending.toLocaleString() }}</p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Programmes</CardTitle>
            </CardHeader>
            <CardContent>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Programme</TableHead>
                            <TableHead>Dates</TableHead>
                            <TableHead>Cycle</TableHead>
                            <TableHead class="text-right">Registered</TableHead>
                            <TableHead class="text-right">Slots left</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="programmes.length === 0" :colspan="5">
                            No registrations yet for this office.
                        </TableEmpty>
                        <TableRow v-for="programme in programmes" :key="programme.id">
                            <TableCell>
                                <Link
                                    :href="participantsIndex(programme.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ programme.name }}
                                </Link>
                                <Badge v-if="!programme.published" variant="outline" class="ml-2">
                                    Not published
                                </Badge>
                            </TableCell>
                            <TableCell class="text-muted-foreground">{{ programme.dateRange }}</TableCell>
                            <TableCell class="text-muted-foreground">{{ programme.status ?? '—' }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ programme.registered }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ programme.slots ?? '—' }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
