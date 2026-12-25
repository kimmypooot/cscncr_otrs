<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Download, Mail, RefreshCw } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import { email, regenerate, zip } from '@/routes/certificates';

/** What can be done with the ticked certificates, for a training or a pasted list. */
const props = defineProps<{
    selectedIds: number[];
    canIssue: boolean;
    hourTypes: string[];
    /** A pasted list: no email addresses, and names are corrected here. */
    fromList?: boolean;
    /** Everyone on the pasted list is ticked, so its training can be corrected. */
    wholeList?: boolean;
    modes?: string[];
}>();

const emit = defineEmits<{ done: [] }>();

const action = ref<'email' | 'regenerate'>('email');
const open = ref(false);
const form = useForm({
    venue: '',
    hours: '',
    hour_type: '',
    recipient_name: '',
    recipient_position: '',
    recipient_agency: '',
    training_name: '',
    starts_on: '',
    ends_on: '',
    mode: '',
});
const error = computed(
    () => (form.errors as Record<string, string>).ids ?? null,
);
const nameFields = [
    { key: 'recipient_name', label: 'Name' },
    { key: 'recipient_position', label: 'Position' },
    { key: 'recipient_agency', label: 'Agency' },
] as const;

function choose(next: 'email' | 'regenerate') {
    action.value = next;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function submit() {
    form.transform((data) => ({
        ids: props.selectedIds,
        ...(action.value === 'regenerate' ? data : {}),
    })).post((action.value === 'email' ? email() : regenerate()).url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('done');
        },
    });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <p class="mr-2 text-sm text-muted-foreground" aria-live="polite">
            {{ selectedIds.length }} selected
        </p>
        <Button
            v-if="selectedIds.length"
            as="a"
            variant="outline"
            size="sm"
            :href="zip({ query: { ids: selectedIds } }).url"
        >
            <Download class="size-3.5" />
            Download ZIP
        </Button>
        <Button v-else variant="outline" size="sm" disabled>
            <Download class="size-3.5" />
            Download ZIP
        </Button>
        <template v-if="canIssue">
            <Button
                v-if="!fromList"
                variant="outline"
                size="sm"
                :disabled="!selectedIds.length"
                @click="choose('email')"
            >
                <Mail class="size-3.5" />
                Email
            </Button>
            <Button
                variant="outline"
                size="sm"
                :disabled="!selectedIds.length"
                @click="choose('regenerate')"
            >
                <RefreshCw class="size-3.5" />
                Regenerate
            </Button>
        </template>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto">
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ action === 'email' ? 'Email' : 'Regenerate' }}
                        {{ selectedIds.length }} certificate(s)
                    </DialogTitle>
                    <DialogDescription v-if="action === 'email'">
                        Each participant is sent their own certificate as a PDF.
                        Up to 50 at a time. Please keep this page open until it
                        finishes.
                    </DialogDescription>
                    <DialogDescription v-else>
                        Draws them again
                        {{
                            fromList
                                ? 'with the details below'
                                : 'from the registrations as they are now'
                        }}. The number and QR code stay the same. Leave a box
                        empty to keep what is printed.
                    </DialogDescription>
                </DialogHeader>

                <template v-if="action === 'regenerate'">
                    <template v-if="fromList && selectedIds.length === 1">
                        <div
                            v-for="field in nameFields"
                            :key="field.key"
                            class="grid gap-2"
                        >
                            <Label :for="field.key">{{ field.label }}</Label>
                            <Input
                                :id="field.key"
                                v-model="form[field.key]"
                                maxlength="254"
                            />
                            <InputError :message="form.errors[field.key]" />
                        </div>
                    </template>
                    <template v-if="wholeList">
                        <div class="grid gap-2">
                            <Label for="new-training">Training</Label>
                            <Input
                                id="new-training"
                                v-model="form.training_name"
                                maxlength="254"
                            />
                            <InputError :message="form.errors.training_name" />
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid content-start gap-2">
                                <Label for="new-start">First day</Label>
                                <Input
                                    id="new-start"
                                    v-model="form.starts_on"
                                    type="date"
                                />
                                <InputError :message="form.errors.starts_on" />
                            </div>
                            <div class="grid content-start gap-2">
                                <Label for="new-end">Last day</Label>
                                <Input
                                    id="new-end"
                                    v-model="form.ends_on"
                                    type="date"
                                />
                                <InputError :message="form.errors.ends_on" />
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="new-mode">Mode</Label>
                            <NativeSelect id="new-mode" v-model="form.mode">
                                <option value="">No change</option>
                                <option v-for="m in modes" :key="m" :value="m">
                                    {{ m }}
                                </option>
                            </NativeSelect>
                            <InputError :message="form.errors.mode" />
                        </div>
                    </template>
                    <p
                        v-else-if="fromList"
                        class="text-sm text-muted-foreground"
                    >
                        To correct the training, dates or mode, select everyone
                        on the list.
                    </p>
                    <div class="grid gap-2">
                        <Label for="new-venue">Venue or platform</Label>
                        <Input
                            id="new-venue"
                            v-model="form.venue"
                            maxlength="254"
                        />
                        <InputError :message="form.errors.venue" />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label for="new-hours">Training hours</Label>
                            <Input
                                id="new-hours"
                                v-model="form.hours"
                                type="number"
                                min="1"
                                max="999"
                            />
                            <InputError :message="form.errors.hours" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="new-level">Level</Label>
                            <NativeSelect
                                id="new-level"
                                v-model="form.hour_type"
                            >
                                <option value="">No change</option>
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
                    </div>
                </template>

                <InputError v-if="error" :message="error" />

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="form.processing">
                        {{
                            form.processing
                                ? 'Please wait…'
                                : action === 'email'
                                  ? 'Send'
                                  : 'Regenerate'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
