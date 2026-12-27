<script setup lang="ts">
import { QrCode } from '@lucide/vue';
import SunRays from '@/components/SunRays.vue';
import { sealUrl } from '@/lib/seal';

/** A drawing of a certificate, not the real artwork. */
defineProps<{
    kind?: string;
    name?: string;
    training?: string;
    /** Given together, on the signatory page: marks where they are printed. */
    signatory?: string;
    title?: string;
}>();
</script>

<template>
    <div
        class="@container relative aspect-[1.414] overflow-hidden rounded-md bg-white text-[#14173a] shadow-lg ring-1 ring-black/10"
        aria-hidden="true"
    >
        <div class="absolute inset-y-0 left-0 w-[7%] bg-seal" />
        <div class="absolute inset-y-0 left-[7%] w-[1.6%] bg-csc-red" />
        <SunRays class="absolute -top-[34%] -right-[22%] w-[62%] text-seal/6" />
        <div
            class="absolute inset-y-[9%] right-[7%] left-[15%] flex flex-col text-[3cqw] leading-snug"
        >
            <img :src="sealUrl" alt="" class="w-[9cqw]" />
            <p class="wide mt-[3cqw] text-[5.4cqw] font-bold text-seal">
                {{ kind ?? 'Certificate of Completion' }}
            </p>
            <p class="mt-[2cqw]">is given to</p>
            <p
                class="wide line-clamp-2 text-[5cqw] leading-tight font-bold uppercase"
            >
                {{ name ?? 'Juan D. Santos' }}
            </p>
            <p class="mt-[1.5cqw] line-clamp-2 max-w-[80%]">
                {{ training ?? 'Name of training' }}
            </p>
            <div
                v-if="signatory !== undefined"
                class="mt-auto w-[55%] rounded-[1cqw] bg-sun/25 p-[1.5cqw] text-[2.6cqw]"
            >
                <b class="block wrap-anywhere uppercase">{{
                    signatory || 'Name'
                }}</b>
                {{ title || 'Title' }}
            </div>
        </div>
        <QrCode
            class="absolute right-[7%] bottom-[9%] size-[14cqw]"
            stroke-width="1.5"
        />
    </div>
</template>
