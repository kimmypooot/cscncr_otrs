<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { withdrawal } from '@/routes/participants';
import type { PersonPayment } from '@/types/otrs';

/** Somebody asked to withdraw: approve or decline. */
const props = defineProps<{ person: PersonPayment }>();
const emit = defineEmits<{ done: [] }>();

const answer = useForm({ decision: '', remark: '', withdrawal: '' });

function decide(decision: 'approve' | 'decline') {
    answer.decision = decision;
    answer.post(withdrawal(props.person.id).url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('done'),
    });
}
</script>

<template>
    <section
        v-if="person.withdrawal"
        class="space-y-3 bg-warning p-5 text-warning-foreground"
    >
        <h3 class="font-semibold">Asked to withdraw</h3>
        <p class="wrap-anywhere whitespace-pre-line">
            {{ person.withdrawal.reason }}
        </p>
        <p class="text-sm">Sent {{ person.withdrawal.at }}</p>
        <div class="grid gap-1.5">
            <Label for="remark">Remark (required to decline)</Label>
            <Textarea
                id="remark"
                v-model="answer.remark"
                maxlength="500"
                rows="2"
                class="bg-card text-card-foreground"
                aria-describedby="remark-hint"
            />
            <p id="remark-hint" class="text-sm">
                Emailed to the participant. Approving cancels the registration
                and frees the slot.
            </p>
            <InputError
                :message="answer.errors.remark ?? answer.errors.withdrawal"
            />
        </div>
        <div class="grid grid-cols-2 gap-2">
            <Button
                :loading="answer.processing && answer.decision === 'approve'"
                :disabled="answer.processing"
                @click="decide('approve')"
                >Approve</Button
            >
            <Button
                variant="outline"
                class="text-foreground"
                :loading="answer.processing && answer.decision === 'decline'"
                :disabled="answer.processing"
                @click="decide('decline')"
                >Decline</Button
            >
        </div>
    </section>
</template>
