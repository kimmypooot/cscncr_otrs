<script setup lang="ts">
import { CalendarPlus } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { calendar } from '@/routes/my-trainings';

defineProps<{
    registration: number;
    training: string;
    /** Made by App\Support\CalendarEntry. */
    google: string;
    size?: 'lg';
}>();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="outline" :size="size"
                ><CalendarPlus aria-hidden="true" />Add to calendar<span
                    class="sr-only"
                    >: {{ training }}</span
                ></Button
            >
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
            <DropdownMenuItem class="min-h-11" as-child>
                <a :href="google" target="_blank" rel="noopener noreferrer"
                    >Google Calendar</a
                >
            </DropdownMenuItem>
            <DropdownMenuItem class="min-h-11" as-child>
                <!-- A real file address: iPhones do not open one made in the page. -->
                <a :href="calendar(registration).url"
                    >Outlook, Apple or phone calendar</a
                >
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
