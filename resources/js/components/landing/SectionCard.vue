<script setup lang="ts">
import { ref } from 'vue';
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
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

/** One section of the landing page, saved on its own. */
defineProps<{
    title: string;
    text: string;
    /** Not the original any more, so there is something to go back to. */
    changed: boolean;
    dirty: boolean;
    processing: boolean;
    failed: boolean;
}>();
const emit = defineEmits<{ save: []; restore: [] }>();

const confirming = ref(false);
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>{{ title }}</CardTitle>
            <CardDescription>{{ text }}</CardDescription>
        </CardHeader>
        <CardContent>
            <form class="flex flex-col gap-5" @submit.prevent="emit('save')">
                <slot />
                <p v-if="failed" class="text-late" role="alert">
                    Not saved. Please check the messages above.
                </p>
                <div class="flex flex-wrap items-center gap-3">
                    <Button type="submit" :loading="processing">Save</Button>
                    <Button
                        v-if="changed"
                        type="button"
                        variant="outline"
                        :disabled="processing"
                        @click="confirming = true"
                        >Restore original</Button
                    >
                    <span v-if="dirty" class="text-sm text-muted-foreground"
                        >Not saved yet</span
                    >
                </div>
            </form>
        </CardContent>
    </Card>

    <AlertDialog v-model:open="confirming">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle
                    >Restore the original "{{ title }}"?</AlertDialogTitle
                >
                <AlertDialogDescription>
                    The words and photos you saved in this section will be
                    deleted. The other sections stay as they are.
                </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>Cancel</AlertDialogCancel>
                <AlertDialogAction @click="emit('restore')"
                    >Restore original</AlertDialogAction
                >
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
