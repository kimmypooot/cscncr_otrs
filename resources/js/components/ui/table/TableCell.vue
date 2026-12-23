<script setup lang="ts">

/*
 * This cell wraps by default; shadcn ships it with `whitespace-nowrap`.
 *
 * Government agency names in this data run well past 70 characters
 * ("DEPARTMENT OF THE INTERIOR AND LOCAL GOVERNMENT - NATIONAL CAPITAL
 * REGION"), and the table wrapper is `overflow-auto`, so with nowrap on every
 * cell the only thing a long value could do was push the whole table into
 * horizontal scroll. Cells that genuinely must stay on one line — receipt
 * numbers, status badges, action buttons — pass `whitespace-nowrap` themselves.
 */
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <td
    data-slot="table-cell"
    :class="
      cn(
        'px-3 py-2.5 align-middle break-words [&:has([role=checkbox])]:pr-0 *:[[role=checkbox]]:translate-y-0.5',
        props.class,
      )
    "
  >
    <slot />
  </td>
</template>
