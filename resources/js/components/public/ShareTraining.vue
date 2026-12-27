<script setup lang="ts">
import { ref } from 'vue';
import { Share2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/trainings';

const props = defineProps<{ id: number; name: string; label?: string }>();

const url = new URL(show(props.id).url, window.location.origin).href;
const result = ref<'copied' | 'failed' | null>(null);

/** The phone's own share list where there is one; otherwise the link is copied. */
async function share() {
    if ('share' in navigator) {
        try {
            await navigator.share({ title: props.name, url });
            return;
        } catch (error) {
            // Closed without choosing anything.
            if ((error as Error).name === 'AbortError') return;
        }
    }

    try {
        await navigator.clipboard.writeText(url);
        result.value = 'copied';
    } catch {
        result.value = 'failed';
    }
}
</script>

<template>
    <div class="grid gap-2">
        <Button size="lg" variant="outline" @click="share"
            ><Share2 aria-hidden="true" />{{
                label ?? 'Share this training'
            }}</Button
        >
        <p role="status" class="text-center text-sm empty:hidden">
            <template v-if="result === 'copied'"
                >Link copied. Paste it in a post or message.</template
            >
            <template v-else-if="result === 'failed'"
                >Copy this link:
                <span class="wrap-anywhere select-all">{{
                    url
                }}</span></template
            >
        </p>
    </div>
</template>
