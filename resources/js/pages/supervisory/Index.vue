<script setup lang="ts">
import ListBody from '@/components/ListBody.vue';
import EmptyState from '@/components/EmptyState.vue';
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ListChecks } from '@lucide/vue';
import { toast } from 'vue-sonner';
import DataPagination from '@/components/DataPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import { show } from '@/routes/participants';
import { index, update } from '@/routes/supervisory';

const props = defineProps<{
    people: InstanceType<typeof DataPagination>['$props']['meta'] & {
        data: {
            id: number;
            name: string;
            agency: string;
            office: string;
            runs: { id: number; training: string; dates: string }[];
        }[];
    };
    filters: { q: string; year: number | null };
    years: number[];
    courses: { name: string; marked: boolean }[];
    rule: { minimum: number; assumed: number } | null;
}>();

const filters = reactive({
    q: props.filters.q,
    year: props.filters.year === null ? '' : String(props.filters.year),
});
const apply = () =>
    router.get(
        index().url,
        Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true },
    );

const choosing = ref(false);
const search = ref('');
const marked = computed(() => props.courses.filter((c) => c.marked).length);
const found = computed(() =>
    props.courses.filter((c) =>
        c.name.toLowerCase().includes(search.value.trim().toLowerCase()),
    ),
);
const mark = (name: string, supervisory: boolean) =>
    router.put(
        update().url,
        { name, supervisory },
        {
            preserveState: true,
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    Object.values(errors)[0] ?? 'The course was not saved.',
                ),
        },
    );

defineOptions({
    layout: { breadcrumbs: [{ title: 'Home', href: dashboard() }] },
});
</script>

<template>
    <Head title="Supervisory courses" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            title="Supervisory courses"
            text="Who has attended a supervisory course, and which ones. Attended means marked present on at least one day, or marked Completed."
        >
            <Button variant="outline" @click="choosing = true">
                <ListChecks aria-hidden="true" />Choose the courses ({{
                    marked
                }})
            </Button>
        </PageHeader>

        <p class="rounded-xl border bg-card px-5 py-4">
            <template v-if="rule">
                At registration, Salary Grade {{ rule.minimum }} and above is
                accepted. Below {{ rule.assumed }}, a supporting document is
                required.
            </template>
            <template v-else>
                The salary grade rule is switched off on the server.
            </template>
        </p>

        <form
            class="flex flex-wrap items-end gap-3"
            role="search"
            @submit.prevent="apply"
        >
            <div class="grid min-w-56 flex-1 gap-1 sm:max-w-sm">
                <Label for="q">Name or agency</Label>
                <Input id="q" v-model="filters.q" type="search" />
            </div>
            <div class="grid gap-1">
                <Label for="year">Attended in</Label>
                <NativeSelect id="year" v-model="filters.year" @change="apply">
                    <option value="">Any year</option>
                    <option v-for="y in years" :key="y" :value="String(y)">
                        {{ y }}
                    </option>
                </NativeSelect>
            </div>
            <Button type="submit" variant="outline">Search</Button>
        </form>

        <div class="overflow-hidden rounded-2xl border bg-card">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead>Agency</TableHead>
                        <TableHead>Office</TableHead>
                        <TableHead>Supervisory courses attended</TableHead>
                    </TableRow>
                </TableHeader>
                <ListBody :columns="4">
                    <TableEmpty v-if="people.data.length === 0" :colspan="4"
                        ><EmptyState
                            :kind="marked === 0 ? 'nothing' : 'search'"
                            :title="
                                marked === 0
                                    ? 'Choose the supervisory courses first'
                                    : 'Nobody matches'
                            "
                            ><Button
                                v-if="marked === 0"
                                @click="choosing = true"
                                >Choose courses</Button
                            ><Button
                                v-else-if="filters.q || filters.year"
                                variant="outline"
                                @click="
                                    filters.q = '';
                                    filters.year = '';
                                    apply();
                                "
                                >Clear filters</Button
                            ></EmptyState
                        ></TableEmpty
                    >
                    <TableRow
                        v-for="person in people.data"
                        :key="person.id"
                        class="align-top"
                    >
                        <TableCell class="font-medium whitespace-normal">
                            <Link
                                :href="show(person.id)"
                                class="text-primary hover:underline"
                                >{{ person.name }}</Link
                            >
                        </TableCell>
                        <TableCell class="whitespace-normal">{{
                            person.agency
                        }}</TableCell>
                        <TableCell>{{ person.office }}</TableCell>
                        <TableCell class="min-w-72 whitespace-normal">
                            <ul class="space-y-1">
                                <li v-for="run in person.runs" :key="run.id">
                                    {{ run.training }}
                                    <span class="text-muted-foreground">{{
                                        run.dates
                                    }}</span>
                                </li>
                            </ul>
                        </TableCell>
                    </TableRow>
                </ListBody>
            </Table>
        </div>
        <DataPagination :meta="people" />
    </div>

    <Dialog v-model:open="choosing">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Choose the courses</DialogTitle>
                <DialogDescription>
                    Tick a course and every run of it counts, past and future. A
                    training added later under a different name has to be ticked
                    too.
                </DialogDescription>
            </DialogHeader>
            <Input
                v-model="search"
                placeholder="Search courses"
                aria-label="Search courses"
            />
            <ul class="max-h-[50vh] space-y-1 overflow-y-auto">
                <li
                    v-for="(course, i) in found"
                    :key="course.name"
                    class="flex items-start gap-3 py-2"
                >
                    <Checkbox
                        :id="'course-' + i"
                        class="mt-0.5"
                        :model-value="course.marked"
                        @update:model-value="
                            (v) => mark(course.name, v === true)
                        "
                    />
                    <Label
                        :for="'course-' + i"
                        class="leading-snug font-normal"
                        >{{ course.name }}</Label
                    >
                </li>
            </ul>
            <EmptyState
                v-if="!found.length"
                kind="search"
                title="No course matches"
                ><Button variant="outline" @click="search = ''"
                    >Clear search</Button
                ></EmptyState
            >
        </DialogContent>
    </Dialog>
</template>
