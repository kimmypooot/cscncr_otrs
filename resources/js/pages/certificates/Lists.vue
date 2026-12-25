<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import DataPagination from '@/components/DataPagination.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import { show, store } from '@/routes/certificate-lists';

const props = defineProps<{
    types: { value: string; label: string; modes: string[] }[];
    modes: string[];
    hourTypes: string[];
    notReady: string | null;
    batches: {
        data: {
            id: number;
            label: string;
            training: string;
            dates: string;
            issuedBy: string;
            issuedOn: string | null;
            count: number;
        }[];
        current_page: number;
        last_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const form = useForm({
    training_name: '',
    starts_on: '',
    ends_on: '',
    mode: props.modes[0],
    venue: '',
    type: props.types[0].value,
    hours: '',
    hour_type: props.hourTypes[0],
    people: '',
});

/** Shown before issuing: a certificate cannot be withdrawn, and a pasted header row would become one. */
const confirming = ref(false);
const names = computed(() =>
    form.people
        .split(/\r\n|\r|\n/)
        .filter((line) => line.trim())
        .map((line) => line.split(/[\t|]/)[0].trim()),
);

function issue() {
    confirming.value = false;
    form.post(store().url, { preserveScroll: 'errors' });
}

const offered = computed(() =>
    props.types.filter((type) => type.modes.includes(form.mode)),
);

watch(offered, (types) => {
    if (!types.some((type) => type.value === form.type))
        form.type = types[0].value;
});
watch(
    () => form.starts_on,
    (start) => {
        if (!form.ends_on || form.ends_on < start) form.ends_on = start;
    },
);
</script>

<template>
    <Head title="Certificates from a List" />

    <div class="flex flex-1 flex-col gap-5 p-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Certificates from a List
            </h1>
            <p class="text-sm text-muted-foreground">
                For people who are not registered in OTRS. For a training in
                OTRS, please open its Certificates page instead.
            </p>
        </div>

        <Alert>
            <AlertDescription>
                OTRS has no payment or attendance record for these people, so
                please check both before you issue. These certificates can be
                downloaded but not emailed.
            </AlertDescription>
        </Alert>
        <Alert v-if="notReady">
            <AlertDescription>{{ notReady }}</AlertDescription>
        </Alert>

        <Card>
            <CardContent>
                <form
                    class="grid gap-5 md:grid-cols-2"
                    @submit.prevent="confirming = true"
                >
                    <div class="grid gap-2 md:col-span-2">
                        <Label for="training_name">Training</Label>
                        <Input
                            id="training_name"
                            v-model="form.training_name"
                            maxlength="254"
                            required
                        />
                        <InputError :message="form.errors.training_name" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="starts_on">First day</Label>
                        <Input
                            id="starts_on"
                            v-model="form.starts_on"
                            type="date"
                            required
                        />
                        <InputError :message="form.errors.starts_on" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="ends_on">Last day</Label>
                        <Input
                            id="ends_on"
                            v-model="form.ends_on"
                            type="date"
                            :min="form.starts_on"
                            required
                        />
                        <InputError :message="form.errors.ends_on" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="mode">Mode</Label>
                        <NativeSelect id="mode" v-model="form.mode">
                            <option v-for="m in modes" :key="m" :value="m">
                                {{ m }}
                            </option>
                        </NativeSelect>
                        <InputError :message="form.errors.mode" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="venue">Venue or platform</Label>
                        <Input
                            id="venue"
                            v-model="form.venue"
                            maxlength="254"
                            required
                        />
                        <InputError :message="form.errors.venue" />
                    </div>
                    <div class="grid content-start gap-2 md:col-span-2">
                        <Label for="type">Format</Label>
                        <NativeSelect id="type" v-model="form.type">
                            <option
                                v-for="type in offered"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </option>
                        </NativeSelect>
                        <InputError :message="form.errors.type" />
                    </div>
                    <template v-if="form.type !== 'appearance'">
                        <div class="grid content-start gap-2">
                            <Label for="hours">Training hours</Label>
                            <Input
                                id="hours"
                                v-model="form.hours"
                                type="number"
                                min="1"
                                max="999"
                                required
                            />
                            <InputError :message="form.errors.hours" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="hour_type">Level</Label>
                            <NativeSelect
                                id="hour_type"
                                v-model="form.hour_type"
                            >
                                <option
                                    v-for="type in hourTypes"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ type }}
                                </option>
                            </NativeSelect>
                            <InputError :message="form.errors.hour_type" />
                        </div>
                    </template>
                    <div class="grid gap-2 md:col-span-2">
                        <Label for="people">Names</Label>
                        <Textarea
                            id="people"
                            v-model="form.people"
                            rows="8"
                            required
                            aria-describedby="people-hint"
                            placeholder="Juan D. Santos | Records Officer II | Department of Health"
                        />
                        <p
                            id="people-hint"
                            class="text-sm text-muted-foreground"
                        >
                            One person on each line, up to 200: name, position
                            and agency. Paste three columns from Excel, or
                            separate them with |. Names are printed as typed, in
                            capital letters.
                        </p>
                        <InputError :message="form.errors.people" />
                    </div>
                    <div>
                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Issuing…'
                                    : 'Issue Certificates'
                            }}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Issued from a list</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Training</TableHead>
                            <TableHead>Dates</TableHead>
                            <TableHead>Format</TableHead>
                            <TableHead class="text-right">Names</TableHead>
                            <TableHead>Issued by</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="!batches.data.length" :colspan="5">
                            Nothing has been issued from a list yet.
                        </TableEmpty>
                        <TableRow v-for="b in batches.data" :key="b.id">
                            <TableCell class="font-medium">
                                <Link
                                    :href="show(b.id)"
                                    class="text-primary underline-offset-4 hover:underline"
                                    >{{ b.training }}</Link
                                >
                            </TableCell>
                            <TableCell>{{ b.dates }}</TableCell>
                            <TableCell>{{ b.label }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                b.count
                            }}</TableCell>
                            <TableCell class="text-muted-foreground"
                                >{{ b.issuedBy }}, {{ b.issuedOn }}</TableCell
                            >
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <DataPagination :meta="batches" unit="list" />

        <Dialog v-model:open="confirming">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Issue {{ names.length }} certificate(s)?</DialogTitle
                    >
                    <DialogDescription>
                        Please check these details. Certificates can be
                        corrected later, but not withdrawn.
                    </DialogDescription>
                </DialogHeader>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-muted-foreground">Training</dt>
                    <dd>{{ form.training_name }}</dd>
                    <dt class="text-muted-foreground">Dates</dt>
                    <dd>{{ form.starts_on }} to {{ form.ends_on }}</dd>
                    <dt class="text-muted-foreground">Mode and venue</dt>
                    <dd>{{ form.mode }}, {{ form.venue }}</dd>
                    <dt class="text-muted-foreground">First names</dt>
                    <dd>
                        {{ names.slice(0, 3).join('; ')
                        }}{{ names.length > 3 ? '; …' : '' }}
                    </dd>
                </dl>
                <DialogFooter>
                    <Button variant="outline" @click="confirming = false"
                        >Go Back</Button
                    >
                    <Button @click="issue">Issue Certificates</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
