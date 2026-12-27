<script setup lang="ts">
import type { PrimitiveProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ButtonVariants } from "."
import { cn } from "@/lib/utils"
import { Primitive } from "reka-ui"
import { Spinner } from "@/components/ui/spinner"
import { buttonVariants } from "."

interface Props extends PrimitiveProps {
  variant?: ButtonVariants["variant"]
  size?: ButtonVariants["size"]
  class?: HTMLAttributes["class"]
  disabled?: boolean
  /** Saving or sending. The label keeps its place, so the button does not change size. Not with asChild. */
  loading?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  as: "button",
})
</script>

<template>
  <Primitive
    data-slot="button"
    :data-variant="variant"
    :data-size="size"
    :as="as"
    :as-child="asChild"
    :disabled="disabled || loading || undefined"
    :aria-busy="loading || undefined"
    :class="cn(
      buttonVariants({ variant, size }),
      props.class,
      loading && 'relative [-webkit-text-fill-color:transparent] [&>:not([data-slot=button-spinner])]:opacity-0',
    )"
  >
    <slot />
    <span
      v-if="loading"
      data-slot="button-spinner"
      class="absolute inset-0 flex items-center justify-center"
    ><Spinner /></span>
  </Primitive>
</template>
