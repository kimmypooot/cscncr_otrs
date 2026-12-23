<script setup lang="ts">
import type { AlertDialogActionProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "@/lib/utils"
import { injectDialogRootContext, Primitive } from "reka-ui"
import { buttonVariants } from '@/components/ui/button'

const props = withDefaults(defineProps<AlertDialogActionProps & { class?: HTMLAttributes["class"] }>(), { as: "button" })
const emit = defineEmits<{ click: [event: MouseEvent] }>()

const delegatedProps = reactiveOmit(props, "class")
const dialog = injectDialogRootContext()

// Reka's own AlertDialogAction closes the dialog BEFORE the caller's click
// handler runs. Pages clear the selected row on close, so their handler then
// found nothing selected and silently sent no request. Run the handler first.
function onClick(event: MouseEvent) {
  emit("click", event)
  dialog.onOpenChange(false)
}
</script>

<template>
  <Primitive
    v-bind="delegatedProps"
    :type="props.as === 'button' ? 'button' : undefined"
    :class="cn(buttonVariants(), props.class)"
    @click="onClick"
  >
    <slot />
  </Primitive>
</template>
