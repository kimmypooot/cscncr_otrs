<script setup lang="ts">
import { ArrowDown, ArrowUp, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** Move one row of a list up or down, or take it out. */
const props = defineProps<{ index: number; name: string }>();
const list = defineModel<unknown[]>({ required: true });

function move(by: -1 | 1) {
    const rows = [...list.value];
    const [row] = rows.splice(props.index, 1);
    rows.splice(props.index + by, 0, row);
    list.value = rows;
}

const remove = () =>
    (list.value = list.value.filter((_, i) => i !== props.index));
</script>

<template>
    <div class="flex gap-1">
        <Button
            type="button"
            variant="outline"
            size="icon"
            :disabled="index === 0"
            :aria-label="`Move ${name} up`"
            @click="move(-1)"
            ><ArrowUp aria-hidden="true"
        /></Button>
        <Button
            type="button"
            variant="outline"
            size="icon"
            :disabled="index === list.length - 1"
            :aria-label="`Move ${name} down`"
            @click="move(1)"
            ><ArrowDown aria-hidden="true"
        /></Button>
        <Button
            type="button"
            variant="outline"
            size="icon"
            :aria-label="`Remove ${name}`"
            @click="remove"
            ><Trash2 aria-hidden="true"
        /></Button>
    </div>
</template>
