<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import { search } from '@/routes';
</script>

<template>
    <Form :action="search()" class="relative" role="search">
        <Search
            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <Input
            name="q"
            type="search"
            required
            minlength="2"
            class="bg-card pl-9 text-foreground"
            placeholder="Find a person or training"
            aria-label="Find a person or training"
        />
    </Form>
</template>
