<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { ChevronDown, Mail, Megaphone, Video } from '@lucide/vue';
import FileDrop from '@/components/FileDrop.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { notify } from '@/routes/participants';
import type { StaffEmail } from '@/types/otrs';

const props = defineProps<{
    trainingId: number;
    selected: { id: number; name: string; status: string }[];
    emails: StaffEmail[];
}>();

const emit = defineEmits<{ sent: [] }>();

const KINDS = [
    {
        kind: 'acknowledgment',
        button: 'Send Ack Letter',
        icon: Mail,
    },
    {
        kind: 'zoom',
        button: 'Email Zoom Link',
        icon: Video,
    },
    {
        kind: 'advisory',
        button: 'Send Training Advisory',
        icon: Megaphone,
    },
] as const;

const added = computed(() =>
    props.emails.filter((e) => !KINDS.some((k) => k.kind === e.key)),
);

const kind = ref('acknowledgment');
const open = ref(false);
const current = computed(() => props.emails.find((e) => e.key === kind.value));
const recipients = computed(() => current.value?.recipients ?? []);
const eligible = computed(() =>
    props.selected.filter((p) => recipients.value.includes(p.status)),
);

const form = useForm<{
    zoom_link: string;
    advisory: File | null;
    background: File | null;
}>({
    zoom_link: '',
    advisory: null,
    background: null,
});

function choose(next: string) {
    kind.value = next;
    form.reset();
    form.clearErrors();
    open.value = true;
}

const error = (key: string) => (form.errors as Record<string, string>)[key];

function send() {
    form.transform((data) => ({
        ...data,
        type: kind.value,
        ids: eligible.value.map((p) => p.id),
    })).post(notify(props.trainingId).url, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            open.value = false;
            emit('sent');
        },
    });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <Button
            v-for="item in KINDS"
            :key="item.kind"
            variant="outline"
            size="sm"
            :disabled="selected.length === 0"
            @click="choose(item.kind)"
        >
            <component :is="item.icon" class="size-4" />
            {{ item.button }}
        </Button>
        <DropdownMenu v-if="added.length">
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="selected.length === 0"
                >
                    Other emails
                    <ChevronDown class="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuItem
                    v-for="email in added"
                    :key="email.key"
                    @select="choose(email.key)"
                    >{{ email.name }}</DropdownMenuItem
                >
            </DropdownMenuContent>
        </DropdownMenu>
        <p class="text-sm text-muted-foreground" aria-live="polite">
            {{
                selected.length
                    ? selected.length + ' selected'
                    : 'Select participants to email them'
            }}
        </p>
    </div>

    <!-- Kept open while sending: closing it would hide that emails are going out. -->
    <Dialog :open="open" @update:open="(v) => !form.processing && (open = v)">
        <DialogContent class="max-h-[85vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>Send {{ current?.name }}</DialogTitle>
                <DialogDescription>
                    <template v-if="eligible.length">
                        This will email {{ eligible.length }} participant(s)
                        straight away.
                    </template>
                    <template v-if="eligible.length < selected.length">
                        {{ selected.length - eligible.length }} of those
                        selected will not be emailed: this goes only to
                        {{ recipients.join(' and ') }} participants.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <form class="flex flex-col gap-4" @submit.prevent="send">
                <ul
                    v-if="eligible.length"
                    class="max-h-40 overflow-y-auto rounded-md border px-3 py-2 text-sm"
                    tabindex="0"
                    aria-label="Recipients"
                >
                    <li v-for="p in eligible" :key="p.id">{{ p.name }}</li>
                </ul>

                <template v-if="kind === 'zoom'">
                    <div class="grid gap-2">
                        <Label for="zoom_link">Enter Zoom Link</Label>
                        <Input
                            id="zoom_link"
                            v-model="form.zoom_link"
                            type="url"
                            required
                            placeholder="Paste the Zoom link here..."
                        />
                        <InputError :message="error('zoom_link')" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="advisory"
                            >Upload Training Advisory PDF file (optional, max
                            5MB)</Label
                        >
                        <FileDrop
                            id="advisory"
                            v-model="form.advisory"
                            accept=".pdf"
                        />
                        <InputError :message="error('advisory')" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="background"
                            >Upload Zoom Background (optional, JPG or PNG, max
                            5MB)</Label
                        >
                        <FileDrop
                            id="background"
                            v-model="form.background"
                            accept=".jpg,.jpeg,.png"
                        />
                        <InputError :message="error('background')" />
                    </div>
                </template>

                <InputError :message="error('ids') ?? error('type')" />
                <p
                    v-if="form.processing"
                    class="text-sm text-muted-foreground"
                    role="status"
                >
                    Sending emails. This can take a minute or two; please keep
                    this page open.
                </p>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :disabled="form.processing || eligible.length === 0"
                    >
                        <Spinner v-if="form.processing" />
                        Send
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
