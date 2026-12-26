<script setup lang="ts">
/** Where a registration fee is paid. The only place the pages hold it. */
defineProps<{ fee?: string | null }>();
</script>

<template>
    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5">
        <dt class="text-muted-foreground">Bank</dt>
        <dd class="font-semibold">LBP Quezon Avenue Branch</dd>
        <dt class="text-muted-foreground">Account name</dt>
        <dd class="font-semibold">CSC NCR</dd>
        <dt class="text-muted-foreground">Account number</dt>
        <dd class="font-semibold tabular-nums">0662 1002 18</dd>
        <template v-if="fee">
            <dt class="text-muted-foreground">Amount</dt>
            <dd class="font-semibold">{{ fee }}</dd>
        </template>
    </dl>
</template>
