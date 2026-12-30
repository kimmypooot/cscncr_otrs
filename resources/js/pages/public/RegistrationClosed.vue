<script setup lang="ts">
import PageBanner from '@/components/public/PageBanner.vue';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/vue3';
import {
    index as myTrainings,
    login as participantLogin,
} from '@/routes/my-trainings';
import { index as trainingsIndex } from '@/routes/trainings';

defineProps<{
    reason: string;
    /** Full, but still open: logging in comes back to the waitlist. */
    waitlist?: boolean;
}>();
</script>

<template>
    <Head title="Not open for registration" />

    <PageBanner title="Not open for registration" />
    <div class="relative page-width -mt-14 pb-20">
        <div class="max-w-3xl rounded-2xl border bg-card p-6">
            <p class="text-lg">{{ reason }}</p>
            <p class="mt-3 text-muted-foreground">
                Already registered? Your slot is not affected. Log in to see it.
            </p>
            <div class="mt-6 flex flex-wrap gap-3">
                <Button v-if="waitlist" size="lg" as-child>
                    <Link :href="participantLogin()"
                        >Log in to join the waitlist</Link
                    >
                </Button>
                <Button
                    size="lg"
                    :variant="waitlist ? 'outline' : 'default'"
                    as-child
                >
                    <Link :href="trainingsIndex()">See other trainings</Link>
                </Button>
                <Button v-if="!waitlist" size="lg" variant="outline" as-child>
                    <Link
                        :href="
                            $page.props.auth.participant
                                ? myTrainings()
                                : participantLogin()
                        "
                        >{{
                            $page.props.auth.participant
                                ? 'My Trainings'
                                : 'Log in'
                        }}</Link
                    >
                </Button>
            </div>
        </div>
    </div>
</template>
