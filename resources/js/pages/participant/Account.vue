<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Info, KeyRound, LogOut, Pencil, QrCode } from '@lucide/vue';
import MyQrCode from '@/components/MyQrCode.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { password, profile, signOut } from '@/routes/my-trainings';

const props = defineProps<{
    values: {
        mobileno: string | null;
        agency_name: string | null;
        positiontitle: string | null;
        office: string | null;
    };
}>();

const page = usePage();
const qr = ref(false);

const facts = computed(() => [
    ['Name', page.props.auth.participant?.name],
    ['Email', page.props.auth.participant?.email],
    ['Mobile number', props.values.mobileno],
    ['Agency', props.values.agency_name],
    ['Position', props.values.positiontitle],
    ['CSC field office', props.values.office],
]);

/** flushAll: the next person on a shared computer must not get this one's cached pages. */
const logOut = () =>
    router.post(signOut().url, {}, { onSuccess: () => router.flushAll() });

const row =
    'flex w-full items-center gap-4 py-4 text-left hover:text-primary focus-visible:outline-2 focus-visible:outline-ring';
</script>

<template>
    <Head title="My Account" />
    <PageHeader title="My Account" />

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_400px]">
        <section class="rounded-2xl border bg-card p-6">
            <h2 class="text-lg font-semibold">Your information</h2>
            <dl class="mt-5 grid gap-x-8 gap-y-5 sm:grid-cols-2">
                <div v-for="[label, value] in facts" :key="String(label)">
                    <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                    <dd class="font-medium wrap-anywhere">
                        {{ value || '—' }}
                    </dd>
                </div>
            </dl>
            <Button class="mt-6" as-child>
                <Link :href="profile()"
                    ><Pencil aria-hidden="true" />Edit my information</Link
                >
            </Button>
            <p class="mt-6 flex items-start gap-3 rounded-lg bg-secondary p-4">
                <Info class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                Your name is printed on your certificates. If it is wrong,
                please contact HRD to correct it.
            </p>
        </section>

        <section class="divide-y rounded-2xl border bg-card px-6">
            <h2 class="sr-only">Account actions</h2>
            <button type="button" :class="row" @click="qr = true">
                <QrCode class="size-5 text-primary" aria-hidden="true" />
                <span
                    ><b>My QR code</b
                    ><span class="block text-sm text-muted-foreground"
                        >For attendance at face to face trainings</span
                    ></span
                >
            </button>
            <Link :href="password()" :class="row">
                <KeyRound class="size-5 text-primary" aria-hidden="true" />
                <span
                    ><b>Change password</b
                    ><span class="block text-sm text-muted-foreground"
                        >Choose a new one</span
                    ></span
                >
            </Link>
            <button type="button" :class="row" @click="logOut">
                <LogOut class="size-5 text-primary" aria-hidden="true" />
                <span
                    ><b>Log out</b
                    ><span class="block text-sm text-muted-foreground"
                        >Do this on a shared computer</span
                    ></span
                >
            </button>
        </section>
    </div>
    <MyQrCode v-model:open="qr" />
</template>
