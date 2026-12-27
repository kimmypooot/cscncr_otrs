<script setup lang="ts">
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/EmptyState.vue';
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

/** "Which training?", for a shortcut that needs one first. */
const props = defineProps<{
    title: string;
    choices: { id: number; label: string; note?: string }[];
    href: (id: number) => string;
}>();
const open = defineModel<boolean>('open', { required: true });

const search = ref('');
watch(open, () => (search.value = ''));
const found = computed(() =>
    props.choices.filter((choice) =>
        choice.label.toLowerCase().includes(search.value.trim().toLowerCase()),
    ),
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>Which training?</DialogDescription>
            </DialogHeader>
            <Input
                v-if="choices.length > 6"
                v-model="search"
                placeholder="Search trainings"
                aria-label="Search trainings"
            />
            <ul class="-mx-2 max-h-[50vh] overflow-y-auto">
                <li v-for="choice in found" :key="choice.id">
                    <Link
                        :href="href(choice.id)"
                        class="flex items-center gap-3 rounded-lg px-3 py-3 hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                    >
                        <span class="min-w-0 flex-1">
                            <b class="font-medium">{{ choice.label }}</b>
                            <span
                                v-if="choice.note"
                                class="block text-sm text-muted-foreground"
                                >{{ choice.note }}</span
                            >
                        </span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
            <EmptyState
                v-if="!found.length"
                :kind="choices.length ? 'search' : 'nothing'"
                :title="
                    choices.length
                        ? 'No training matches'
                        : 'No training from the last 90 days or coming up'
                "
                ><Button
                    v-if="choices.length"
                    variant="outline"
                    @click="search = ''"
                    >Clear search</Button
                ></EmptyState
            >
        </DialogContent>
    </Dialog>
</template>
