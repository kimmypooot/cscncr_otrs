<script setup lang="ts">
import { computed } from 'vue';
import {
    AutocompleteAnchor,
    AutocompleteContent,
    AutocompleteEmpty,
    AutocompleteInput,
    AutocompleteItem,
    AutocompletePortal,
    AutocompleteRoot,
    AutocompleteTrigger,
    AutocompleteViewport,
    useFilter,
} from 'reka-ui';
import { Check, ChevronsUpDown } from '@lucide/vue';

/**
 * A combobox whose options are suggestions: what is typed is the value, whether
 * or not it is on the list.
 */
const props = defineProps<{
    id: string;
    options: string[];
    disabled?: boolean;
    required?: boolean;
    invalid?: boolean;
    emptyText?: string;
}>();

const model = defineModel<string>({ required: true });

const { contains } = useFilter({ sensitivity: 'base' });

// Filtered here rather than by the component, so that reopening the list on an
// already chosen option offers the others too, not only itself.
const visible = computed(() => {
    const term = model.value.trim();

    return term === '' || props.options.includes(model.value)
        ? props.options
        : props.options.filter((option) => contains(option, term));
});
</script>

<template>
    <AutocompleteRoot
        v-model="model"
        :disabled="disabled"
        ignore-filter
        open-on-click
    >
        <AutocompleteAnchor class="relative">
            <!--
                A plain input carrying ui/input's classes, not <Input> via as-child:
                two v-models on one element revert each other, and typing is lost.
            -->
            <AutocompleteInput
                :id="id"
                :required="required"
                :aria-invalid="invalid || undefined"
                class="h-9 w-full min-w-0 rounded-md border border-input bg-card py-1 pr-9 pl-3 text-base shadow-xs transition-[color,box-shadow] outline-none selection:bg-primary selection:text-primary-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
            />
            <AutocompleteTrigger
                class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-muted-foreground disabled:opacity-50"
            >
                <ChevronsUpDown class="size-4" />
            </AutocompleteTrigger>
        </AutocompleteAnchor>

        <AutocompletePortal>
            <AutocompleteContent
                position="popper"
                :side-offset="4"
                class="z-50 w-(--reka-combobox-trigger-width) overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md"
            >
                <AutocompleteViewport class="max-h-72 overflow-y-auto p-1">
                    <AutocompleteEmpty
                        class="px-2 py-1.5 text-sm text-muted-foreground"
                    >
                        {{ emptyText ?? 'No match.' }}
                    </AutocompleteEmpty>
                    <AutocompleteItem
                        v-for="option in visible"
                        :key="option"
                        :value="option"
                        class="relative flex cursor-default items-center rounded-sm py-1.5 pr-8 pl-2 text-sm outline-hidden select-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground"
                    >
                        {{ option }}
                        <Check
                            v-if="option === model"
                            class="absolute right-2 size-4"
                        />
                    </AutocompleteItem>
                </AutocompleteViewport>
            </AutocompleteContent>
        </AutocompletePortal>
    </AutocompleteRoot>
</template>
