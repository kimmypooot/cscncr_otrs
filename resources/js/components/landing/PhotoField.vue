<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { preparePhoto } from '@/lib/photo';

/** The photo shown now, and a box to replace it. Nothing is sent until the section is saved. */
const props = defineProps<{ id: string; src: string; error?: string }>();
const file = defineModel<File | null>({ required: true });

const picked = ref<File | null>(null);
const preview = ref('');
const failed = ref(false);

function clearPreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = '';
}

watch(picked, async (original) => {
    failed.value = false;
    file.value = null;
    clearPreview();
    if (!original) return;

    try {
        const ready = await preparePhoto(original);
        // Another one was chosen while this one was being made smaller.
        if (picked.value !== original) return;
        file.value = ready;
        preview.value = URL.createObjectURL(ready);
    } catch {
        if (picked.value === original) {
            picked.value = null;
            // After the line above has cleared the message of the last one.
            setTimeout(() => (failed.value = true));
        }
    }
});

// Cleared by the form once it is saved.
watch(file, (value) => {
    if (value === null && preview.value) picked.value = null;
});

onBeforeUnmount(clearPreview);
</script>

<template>
    <div class="grid gap-2">
        <Label :for="props.id">Photo</Label>
        <img
            v-if="preview || src"
            :src="preview || src"
            :alt="preview ? 'The new photo, not saved yet' : 'The photo now'"
            class="max-h-56 w-fit max-w-full rounded-lg border object-contain"
        />
        <p v-if="preview" class="text-sm font-medium" role="status">
            New photo. Select Save to show it on the site.
        </p>
        <FileDrop
            :id="props.id"
            v-model="picked"
            accept=".jpg,.jpeg,.png,.webp"
        />
        <InputError
            :message="
                failed
                    ? 'This photo cannot be opened. Please try a JPG or PNG.'
                    : error
            "
        />
    </div>
</template>
