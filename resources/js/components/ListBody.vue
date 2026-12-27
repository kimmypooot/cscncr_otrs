<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import { TableBody, TableCell, TableRow } from '@/components/ui/table';
import { useWaiting } from '@/composables/useWaiting';

/** The rows of a list, or grey shapes in their place while the next ones load. */
withDefaults(defineProps<{ columns: number; rows?: number }>(), { rows: 8 });

const waiting = useWaiting();
/** Uneven, as real text is. */
const WIDTHS = ['w-4/5', 'w-3/5', 'w-2/3', 'w-1/2'];
</script>

<template>
    <TableBody :aria-busy="waiting || undefined">
        <template v-if="waiting">
            <TableRow v-for="row in rows" :key="row">
                <TableCell v-for="column in columns" :key="column">
                    <span
                        v-if="row === 1 && column === 1"
                        class="sr-only"
                        role="status"
                        >Loading</span
                    >
                    <Skeleton
                        class="h-4 max-w-56 min-w-4"
                        :class="WIDTHS[(row + column) % WIDTHS.length]"
                    />
                </TableCell>
            </TableRow>
        </template>
        <slot v-else />
    </TableBody>
</template>
