<script setup lang="ts">
import UploadProgress from '@/components/UploadProgress.vue';
import { nextTick, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { OUTPUT_BADGES, type OutputDay } from '@/lib/outputs';
import { file, output } from '@/routes/my-trainings';

/** A participant's outputs for one training, a line for each day. */
const props = defineProps<{
    registration: number;
    training: string;
    days: OutputDay[];
}>();

const LABELS = {
    missing: 'Not yet sent',
    review: 'Sent, being checked',
    approved: 'Approved',
    returned: 'Returned',
};

const form = useForm({ file: null as File | null });
const uploading = ref<number | null>(null);
const sent = ref<number | null>(null);
const inputId = (day: number) => `output-${props.registration}-${day}`;

function close() {
    form.file = null;
    form.clearErrors();
    uploading.value = null;
}

async function open(day: number) {
    close();
    sent.value = null;
    uploading.value = day;
    await nextTick();
    document.getElementById(inputId(day))?.focus();
}

function submit(day: number) {
    form.post(output([props.registration, day]).url, {
        preserveScroll: true,
        onSuccess: () => {
            close();
            sent.value = day;
        },
    });
}
</script>

<template>
    <section class="mt-4 border-t pt-4">
        <h4 class="font-semibold">
            Training outputs<span class="sr-only">: {{ training }}</span>
        </h4>
        <ul class="mt-1 divide-y">
            <li v-for="d in days" :key="d.day" class="py-3">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span class="mr-auto"
                        >Day {{ d.day }},
                        <span class="text-muted-foreground">{{
                            d.date
                        }}</span></span
                    >
                    <span
                        v-if="!d.open && d.state === 'missing'"
                        class="text-sm text-muted-foreground"
                        >Opens on {{ d.date }}</span
                    >
                    <Badge v-else :variant="OUTPUT_BADGES[d.state]">{{
                        LABELS[d.state]
                    }}</Badge>
                    <Button v-if="d.name" size="sm" variant="ghost" as-child>
                        <a
                            :href="file([registration, `day${d.day}`]).url"
                            target="_blank"
                            rel="noopener"
                            >View<span class="sr-only">
                                Day {{ d.day }} output</span
                            ></a
                        >
                    </Button>
                    <Button
                        v-if="
                            d.open &&
                            d.state !== 'approved' &&
                            uploading !== d.day
                        "
                        size="sm"
                        :variant="d.state === 'review' ? 'outline' : 'default'"
                        @click="open(d.day)"
                        >{{
                            d.state === 'review'
                                ? 'Replace'
                                : d.state === 'returned'
                                  ? 'Upload again'
                                  : 'Upload'
                        }}<span class="sr-only">
                            Day {{ d.day }} output</span
                        ></Button
                    >
                </div>
                <p
                    v-if="d.state === 'returned'"
                    class="mt-2 rounded-md bg-warning px-3 py-2 text-sm wrap-anywhere whitespace-pre-line text-warning-foreground"
                >
                    {{ d.remark }}
                </p>
                <p v-if="sent === d.day" class="mt-2 text-sm" role="status">
                    We received your Day {{ d.day }} output.
                </p>
                <form
                    v-if="uploading === d.day"
                    class="mt-3"
                    novalidate
                    @submit.prevent="submit(d.day)"
                >
                    <label :for="inputId(d.day)" class="text-sm font-medium"
                        >Day {{ d.day }} output</label
                    >
                    <FileDrop
                        :id="inputId(d.day)"
                        v-model="form.file"
                        accept=".pdf,.docx,.xlsx,.pptx,.jpg,.jpeg,.png"
                        :describedby="`${inputId(d.day)}-hint`"
                        required
                        class="mt-2"
                    />
                    <p
                        :id="`${inputId(d.day)}-hint`"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        One file: PDF, DOCX, XLSX, PPTX, JPG or PNG. Max 10 MB.
                    </p>
                    <InputError :message="form.errors.file" class="mt-1" />
                    <UploadProgress
                        :progress="form.file ? form.progress : null"
                    />
                    <div class="mt-3 flex gap-2">
                        <Button type="submit" :loading="form.processing"
                            >Send output</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            :disabled="form.processing"
                            @click="close"
                            >Cancel</Button
                        >
                    </div>
                </form>
            </li>
        </ul>
    </section>
</template>
