<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { edit as programmeEdit } from '@/routes/programmes';
import { destroy } from '@/routes/waitlist';
import { formatCount } from '@/lib/utils';

interface Person {
    id: number;
    name: string;
    email: string;
    held: boolean;
    since: string | null;
    until: string | null;
    /** Whoever reserved the slot, for a group. */
    by: string | null;
}

defineProps<{
    trainings: {
        id: number;
        name: string;
        dates: string;
        slots: number | null;
        closed: boolean;
        people: Person[];
    }[];
}>();

const removing = ref<Person | null>(null);
const busy = ref(false);

function remove() {
    if (removing.value === null) return;

    router.delete(destroy(removing.value.id).url, {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => (removing.value = null),
    });
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Waitlist and Groups" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Waitlist and Groups"
            text="People waiting for a slot in a full training, and slots reserved for an agency's group. A held slot is already taken off the free slots."
        />

        <div v-if="!trainings.length" class="rounded-2xl border bg-card">
            <EmptyState
                title="Nobody is waiting and no slots are held"
                text="People who join the waitlist of a full training, or have a slot reserved by their agency, will be listed here."
            />
        </div>

        <section
            v-for="training in trainings"
            :key="training.id"
            class="overflow-hidden rounded-2xl border bg-card"
        >
            <div class="px-6 pt-5 pb-3">
                <h2 class="text-base font-semibold wrap-anywhere">
                    <Link
                        :href="programmeEdit(training.id)"
                        class="hover:underline"
                        >{{ training.name }}</Link
                    >
                </h2>
                <p class="text-muted-foreground">
                    {{ training.dates }}. Free slots:
                    {{ formatCount(training.slots ?? 0) }}.
                    <template v-if="training.closed"
                        >Registration is closed, so no more slots are
                        offered.</template
                    >
                </p>
            </div>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="pl-6">Name</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Joined</TableHead>
                        <TableHead class="pr-6"
                            ><span class="sr-only">Action</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="person in training.people"
                        :key="person.id"
                    >
                        <TableCell class="pl-6 whitespace-normal">
                            <b class="font-medium">{{ person.name }}</b>
                            <span class="block text-muted-foreground">{{
                                person.email
                            }}</span>
                        </TableCell>
                        <TableCell class="whitespace-normal">
                            <Badge
                                :variant="person.held ? 'default' : 'secondary'"
                                >{{
                                    person.held ? 'Slot held' : 'Waiting'
                                }}</Badge
                            >
                            <span
                                v-if="person.held"
                                class="mt-1 block text-muted-foreground"
                                >Until {{ person.until }}</span
                            >
                            <span
                                v-if="person.by"
                                class="block text-muted-foreground"
                                >Reserved by {{ person.by }}</span
                            >
                        </TableCell>
                        <TableCell>{{ person.since }}</TableCell>
                        <TableCell class="pr-6 text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="removing = person"
                                >Remove<span class="sr-only">
                                    {{ person.name }}</span
                                ></Button
                            >
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </section>

        <Dialog
            :open="removing !== null"
            @update:open="(v) => !v && (removing = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Remove {{ removing?.name }}?</DialogTitle>
                    <DialogDescription>{{
                        removing?.held
                            ? 'The slot held for them goes back. They are not emailed.'
                            : 'They lose their place on the waitlist. They are not emailed.'
                    }}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="removing = null"
                        >Go back</Button
                    >
                    <Button
                        variant="destructive"
                        :loading="busy"
                        @click="remove"
                        >Remove</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
