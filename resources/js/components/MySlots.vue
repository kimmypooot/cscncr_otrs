<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { leave } from '@/routes/my-trainings/waitlist';
import { create as registrationCreate } from '@/routes/registration';
import type { SlotRequest } from '@/types/participant';

/** Slots held for this account, and the waitlists it is on. */
defineProps<{ slots: SlotRequest[] }>();

const leaving = ref<SlotRequest | null>(null);
const busy = ref(false);

function confirm() {
    if (leaving.value === null) return;

    router.delete(leave(leaving.value.id).url, {
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => (leaving.value = null),
    });
}
</script>

<template>
    <section>
        <h2 class="wide text-lg font-semibold">Slots and waitlists</h2>
        <ul class="mt-4 divide-y rounded-2xl border bg-card">
            <li
                v-for="slot in slots"
                :key="slot.id"
                class="flex flex-wrap items-center gap-x-6 gap-y-3 p-5"
            >
                <div class="min-w-0 flex-1 basis-72">
                    <h3 class="font-semibold wrap-anywhere">{{ slot.name }}</h3>
                    <p class="text-muted-foreground">{{ slot.dates }}</p>
                    <p
                        class="mt-1"
                        :class="slot.until ? 'font-semibold text-late' : ''"
                    >
                        {{
                            slot.until
                                ? `${slot.by ? `${slot.by} reserved this slot for you. It is held` : 'A slot is held for you'} until ${slot.until}.`
                                : 'You are on the waitlist. We will email you when a slot opens.'
                        }}
                    </p>
                </div>
                <Button v-if="slot.until" size="lg" as-child>
                    <Link :href="registrationCreate(slot.training)"
                        >Register now<span class="sr-only">
                            for {{ slot.name }}</span
                        ></Link
                    >
                </Button>
                <Button size="lg" variant="outline" @click="leaving = slot"
                    >{{ slot.until ? 'Give up slot' : 'Leave waitlist'
                    }}<span class="sr-only"> for {{ slot.name }}</span></Button
                >
            </li>
        </ul>

        <Dialog
            :open="leaving !== null"
            @update:open="(v) => !v && (leaving = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        leaving?.until
                            ? 'Give up this slot?'
                            : 'Leave the waitlist?'
                    }}</DialogTitle>
                    <DialogDescription
                        >{{ leaving?.name }}.
                        {{
                            leaving?.until
                                ? 'Somebody else can then take it.'
                                : 'If you join again, you start at the end.'
                        }}</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="leaving = null"
                        >Go back</Button
                    >
                    <Button :loading="busy" @click="confirm">{{
                        leaving?.until ? 'Give up slot' : 'Leave waitlist'
                    }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>
