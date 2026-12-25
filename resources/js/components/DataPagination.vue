<script setup lang="ts">
/**
 * Pager for Laravel's length-aware paginator.
 *
 * Every list page used to render Laravel's `links` array as a row of bare
 * buttons with v-html'd labels — including the literal "&laquo; Previous"
 * entries — and showed no record count at all. With 22,866 participants that
 * gave no sense of position: you could not tell page 2 of 915 from page 2 of 3.
 *
 * Laravel's own `links` array is deliberately ignored here. It bakes a window
 * of page numbers into the payload, so the component cannot decide how many to
 * show; it also hands back pre-escaped HTML, which is why the old markup needed
 * v-html. Paging is driven from last_page/current_page instead, and the window
 * is computed here where the viewport is known.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationFirst,
    PaginationItem,
    PaginationLast,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { Button } from '@/components/ui/button';

const props = withDefaults(
    defineProps<{
        /** Laravel paginator metadata. */
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            from: number | null;
            to: number | null;
            total: number;
        };
        /** What is being counted, for the summary line. */
        unit?: string;
        /** Query parameters to preserve when changing page. */
        only?: string[];
    }>(),
    { unit: 'record', only: () => [] },
);

const summary = computed(() => {
    const { from, to, total } = props.meta;
    const noun = total === 1 ? props.unit : `${props.unit}s`;

    if (total === 0 || from === null || to === null) {
        return `No ${props.unit}s`;
    }

    return `Showing ${from.toLocaleString()}–${to.toLocaleString()} of ${total.toLocaleString()} ${noun}`;
});

function goTo(page: number) {
    if (page === props.meta.current_page) {
        return;
    }

    router.visit(window.location.pathname + buildQuery(page), {
        preserveScroll: true,
        preserveState: true,
        only: props.only.length ? props.only : undefined,
    });
}

/** Keeps the current filters (search, status tab) when the page changes. */
function buildQuery(page: number): string {
    const params = new URLSearchParams(window.location.search);
    if (page <= 1) {
        params.delete('page');
    } else {
        params.set('page', String(page));
    }
    const query = params.toString();
    return query ? `?${query}` : '';
}
</script>

<template>
    <div
        v-if="meta.total > 0"
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="text-sm text-muted-foreground tabular-nums">{{ summary }}</p>

        <Pagination
            v-if="meta.last_page > 1"
            v-slot="{ page }"
            :items-per-page="meta.per_page"
            :total="meta.total"
            :default-page="meta.current_page"
            :sibling-count="1"
            show-edges
            @update:page="goTo"
        >
            <PaginationContent v-slot="{ items }">
                <PaginationFirst />
                <PaginationPrevious />

                <template v-for="(item, index) in items">
                    <PaginationItem
                        v-if="item.type === 'page'"
                        :key="index"
                        :value="item.value"
                        :is-active="item.value === page"
                        class="tabular-nums"
                    >
                        {{ item.value }}
                    </PaginationItem>
                    <PaginationEllipsis
                        v-else
                        :key="item.type"
                        :index="index"
                    />
                </template>

                <PaginationNext />
                <PaginationLast />
            </PaginationContent>
        </Pagination>
    </div>
</template>
