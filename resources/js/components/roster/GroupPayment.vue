<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Receipt } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import ReceiptFields from '@/components/roster/ReceiptFields.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { groupPayment } from '@/routes/participants';

/** One receipt for several people, such as an agency paying for its own. */
const props = defineProps<{
    trainingId: number;
    selected: { id: number; name: string; status: string }[];
    officers: string[];
}>();
const emit = defineEmits<{ done: [] }>();

const open = ref(false);
const form = useForm({
    status: 'Paid',
    orno: '',
    ordate: '',
    collecting_officer: '',
});

/** Whoever the server would accept: they still owe, and are not already what is being recorded. */
const owing = computed(() =>
    props.selected.filter((p) =>
        ['Pending', 'Promissory Note'].includes(p.status),
    ),
);
const people = computed(() =>
    owing.value.filter((p) => p.status !== form.status),
);

function start() {
    form.reset();
    form.clearErrors();
    open.value = true;
}

const save = () =>
    form
        .transform((data) => ({ ...data, ids: people.value.map((p) => p.id) }))
        .post(groupPayment(props.trainingId).url, {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                emit('done');
            },
        });
</script>

<template>
    <Button v-if="owing.length" size="sm" @click="start">
        <Receipt aria-hidden="true" />Record payment for {{ owing.length }}
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90svh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle
                    >Record one payment for
                    {{ people.length }} participant(s)</DialogTitle
                >
                <DialogDescription
                    >For an agency paying for a group with one receipt. Each
                    person is recorded under the same OR.</DialogDescription
                >
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="save">
                <ul
                    class="max-h-32 overflow-y-auto rounded-md border px-3 py-2 text-sm"
                    tabindex="0"
                    aria-label="Participants"
                >
                    <li v-for="p in people" :key="p.id">{{ p.name }}</li>
                </ul>
                <div class="grid gap-1.5">
                    <Label for="group-status">Mark them as</Label>
                    <NativeSelect
                        id="group-status"
                        v-model="form.status"
                        class="w-full"
                    >
                        <option>Paid</option>
                        <option>Promissory Note</option>
                    </NativeSelect>
                    <InputError :message="form.errors.status" />
                </div>
                <ReceiptFields
                    v-if="form.status === 'Paid'"
                    v-model:orno="form.orno"
                    v-model:ordate="form.ordate"
                    v-model:officer="form.collecting_officer"
                    :officers="officers"
                    :errors="form.errors"
                    required
                />
                <InputError
                    :message="(form.errors as Record<string, string>).ids"
                />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :loading="form.processing"
                        :disabled="!people.length"
                        >Save</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
