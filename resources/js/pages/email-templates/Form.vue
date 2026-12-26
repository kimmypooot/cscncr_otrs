<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes';
import {
    index as templatesIndex,
    preview,
    store,
    update,
} from '@/routes/email-templates';

const props = defineProps<{
    template: {
        /** Null while adding one. */
        key: string | null;
        name: string;
        subject: string;
        body: string;
        builtIn: boolean;
    };
    fillIns: { token: string; about: string }[];
    subjectFillIns: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    },
});

const form = useForm({
    name: props.template.name,
    subject: props.template.subject,
    body: props.template.body,
});

function save() {
    form.submit(props.template.key ? update(props.template.key) : store());
}

function insert(token: string) {
    const box = document.getElementById('body') as HTMLTextAreaElement;
    const start = box.selectionStart;

    form.body =
        form.body.slice(0, start) + token + form.body.slice(box.selectionEnd);
    void nextTick(() => {
        box.focus();
        box.setSelectionRange(start + token.length, start + token.length);
    });
}

const shown = ref<{ subject: string; html: string } | null>(null);
const failed = ref(false);
const http = useHttp<
    { key: string | null; subject: string; body: string },
    { subject: string; html: string }
>({ key: props.template.key, subject: '', body: '' });

async function showPreview() {
    http.subject = form.subject;
    http.body = form.body;
    failed.value = false;
    form.clearErrors();

    try {
        // Resolves to nothing when the wording was refused.
        shown.value = (await http.post(preview().url)) ?? null;
        form.setError({ ...http.errors });
    } catch {
        shown.value = null;
        failed.value = true;
    }
}
</script>

<template>
    <Head :title="template.key ? template.name : 'Add template'" />

    <div class="grow space-y-6 p-4 sm:p-6">
        <PageHeader
            :title="template.key ? template.name : 'Add template'"
            text="Changes apply to emails sent after you save."
            :back="{
                title: 'Back to Email templates',
                href: templatesIndex().url,
            }"
        />

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <Card>
                <CardContent>
                    <form class="flex flex-col gap-5" @submit.prevent="save">
                        <div v-if="!template.builtIn" class="grid gap-2">
                            <Label for="name">Name</Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                maxlength="100"
                                required
                                aria-describedby="name-help"
                            />
                            <p
                                id="name-help"
                                class="text-sm text-muted-foreground"
                            >
                                What staff pick when sending. Participants do
                                not see it.
                            </p>
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="subject">Subject</Label>
                            <Input
                                id="subject"
                                v-model="form.subject"
                                maxlength="200"
                                required
                                aria-describedby="subject-help"
                            />
                            <p
                                id="subject-help"
                                class="text-sm text-muted-foreground"
                            >
                                Fill-ins you can use here:
                                {{ subjectFillIns.join(' ') }}
                            </p>
                            <InputError :message="form.errors.subject" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="body">Message</Label>
                            <Textarea
                                id="body"
                                v-model="form.body"
                                rows="20"
                                maxlength="10000"
                                required
                                aria-describedby="body-help"
                            />
                            <p
                                id="body-help"
                                class="text-sm text-muted-foreground"
                            >
                                Leave an empty line between paragraphs. Put two
                                asterisks on each side of words to make them
                                **bold**, and # before a line to make it a
                                heading.
                            </p>
                            <InputError :message="form.errors.body" />
                        </div>
                        <fieldset class="grid gap-2">
                            <legend class="mb-2 text-sm font-medium">
                                Fill-ins: click one to add it to the message
                            </legend>
                            <ul class="grid gap-1.5">
                                <li
                                    v-for="item in fillIns"
                                    :key="item.token"
                                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        class="font-mono text-xs"
                                        @click="insert(item.token)"
                                        >{{ item.token }}</Button
                                    >
                                    <span class="text-muted-foreground">{{
                                        item.about
                                    }}</span>
                                </li>
                            </ul>
                        </fieldset>
                        <div class="flex flex-wrap gap-2">
                            <Button type="submit" :disabled="form.processing">
                                <Spinner v-if="form.processing" />
                                Save
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="http.processing"
                                @click="showPreview"
                            >
                                <Spinner v-if="http.processing" />
                                <Eye v-else class="size-4" />
                                Preview
                            </Button>
                            <Button variant="ghost" as-child>
                                <Link :href="templatesIndex()">Cancel</Link>
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card class="xl:sticky xl:top-6">
                <CardContent class="grid gap-3" aria-live="polite">
                    <h2 class="font-bold">Preview</h2>
                    <p v-if="failed" class="text-sm text-destructive">
                        The preview could not be loaded. Try again.
                    </p>
                    <template v-else-if="shown">
                        <p class="text-sm">
                            <span class="text-muted-foreground">Subject:</span>
                            {{ shown.subject }}
                        </p>
                        <!-- Sandboxed: nothing in the message can run or reach this page. -->
                        <iframe
                            :srcdoc="shown.html"
                            sandbox=""
                            title="Email preview"
                            class="h-[70vh] w-full rounded-md border bg-white"
                        />
                    </template>
                    <p v-else class="text-sm text-muted-foreground">
                        Press Preview to see the email filled in for a made-up
                        participant. Nothing is sent or saved.
                    </p>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
