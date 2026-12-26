<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue';
import { FileCheck2, Upload, X } from '@lucide/vue';

/**
 * A file field with room to drop on. The browser's own file input covers the
 * whole box, so dropping, clicking, the keyboard and `required` are all its own.
 */
const props = defineProps<{
    id: string;
    /** Extensions, as in ".pdf,.jpg". A dropped file skips the browser's own filter. */
    accept: string;
    required?: boolean;
    describedby?: string;
}>();

const file = defineModel<File | null>({ required: true });

const input = useTemplateRef('input');
const over = ref(false);
const refused = ref(false);
const kinds = computed(() =>
    props.accept.replaceAll('.', '').toUpperCase().split(',').join(', '),
);

function pick() {
    const picked = input.value?.files?.[0] ?? null;
    over.value = false;
    refused.value =
        picked !== null &&
        !props.accept
            .split(',')
            .some((end) => picked.name.toLowerCase().endsWith(end.trim()));
    file.value = refused.value ? null : picked;
    if (refused.value && input.value) input.value.value = '';
}

function remove() {
    file.value = null;
    refused.value = false;
    input.value?.focus();
}

// Cleared by the form, after sending for one: the input must forget it too.
watch(file, (value) => {
    if (value === null && input.value) input.value.value = '';
});
</script>

<template>
    <div>
        <div
            class="relative flex min-h-20 items-center justify-center gap-3 rounded-md border-2 border-dashed border-current/30 px-4 py-3 text-sm transition-colors focus-within:border-current focus-within:ring-2 focus-within:ring-current/40"
            :class="over ? 'border-current bg-current/10' : ''"
        >
            <input
                :id="id"
                ref="input"
                type="file"
                class="absolute inset-0 size-full cursor-pointer opacity-0"
                :accept="accept"
                :required="required"
                :aria-describedby="describedby"
                @change="pick"
                @dragenter="over = true"
                @dragleave="over = false"
                @drop="over = false"
            />
            <template v-if="file">
                <FileCheck2 class="size-5 shrink-0" aria-hidden="true" />
                <span class="min-w-0 font-medium break-all" role="status">{{
                    file.name
                }}</span>
                <button
                    type="button"
                    class="relative rounded p-1 hover:bg-current/10 focus-visible:ring-2 focus-visible:ring-current/50 focus-visible:outline-none"
                    :aria-label="'Remove ' + file.name"
                    @click="remove"
                >
                    <X class="size-4" aria-hidden="true" />
                </button>
            </template>
            <template v-else>
                <Upload class="size-5 shrink-0 opacity-70" aria-hidden="true" />
                <span>
                    Drop a file here, or
                    <span class="font-medium underline underline-offset-4"
                        >choose one</span
                    >
                </span>
            </template>
        </div>
        <p
            v-if="refused"
            class="mt-1 text-sm font-medium text-red-700 dark:text-red-400"
            role="alert"
        >
            That file type is not accepted. Please use {{ kinds }}.
        </p>
    </div>
</template>
