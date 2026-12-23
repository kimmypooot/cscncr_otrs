<script setup lang="ts">
import { sealUrl } from '@/lib/seal';
import { Link, usePage } from '@inertiajs/vue3';
import { home, login } from '@/routes';
import { index as trainingsIndex } from '@/routes/trainings';
import { about as verifyAbout } from '@/routes/verification';

/**
 * Internal links go through the generated route helpers, never hand-written
 * paths. This app is mounted under /otrs_v2/public, so a literal href="/login"
 * resolves against the domain root and lands on the LEGACY site instead — which
 * 404s for /login and, worse, silently succeeds for /verify, where the legacy
 * app has a page of its own. The helpers carry the mount prefix and stay correct
 * if it ever changes.
 *
 * Links that genuinely belong to the legacy app (proof of payment) stay
 * root-absolute on purpose, and are marked where they appear.
 */

/**
 * Shell for the public site.
 *
 * The masthead is set as an official letterhead rather than a product navbar:
 * the agency's name leads, the system is named beneath it, and a hairline rule
 * closes it. That is how every document this office issues is headed, and it is
 * the quickest way for a visitor to confirm they are on the real thing.
 */
const page = usePage();
const currentPath = () => page.url.split('?')[0];
const isCurrent = (path: string) => currentPath() === path;
</script>

<template>
    <div class="flex min-h-screen flex-col bg-wash font-sans text-ink">
        <header class="border-b border-rule bg-white">
            <div class="mx-auto flex max-w-5xl flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:justify-between">
                <Link :href="home()" class="group flex items-center gap-3.5">
                    <img
                        :src="sealUrl"
                        alt=""
                        class="size-11 shrink-0"
                        width="44"
                        height="44"
                    />
                    <span class="flex flex-col leading-tight">
                        <span class="font-serif text-[1.0625rem] font-600 tracking-tight text-seal">
                            Civil Service Commission
                        </span>
                        <span class="text-[0.8125rem] text-ink/70">
                            National Capital Region
                        </span>
                        <span class="mt-0.5 text-[0.75rem] text-ink/55">
                            Online Training Registration System
                        </span>
                    </span>
                </Link>

                <nav class="flex items-center gap-5 text-[0.875rem]">
                    <Link
                        :href="trainingsIndex()"
                        class="border-b-2 pb-0.5 transition-colors hover:text-seal"
                        :class="
                            isCurrent('/trainings')
                                ? 'border-seal text-seal'
                                : 'border-transparent text-ink/75'
                        "
                    >
                        Trainings
                    </Link>
                    <Link
                        :href="home()"
                        class="border-b-2 pb-0.5 transition-colors hover:text-seal"
                        :class="
                            isCurrent('/') ? 'border-seal text-seal' : 'border-transparent text-ink/75'
                        "
                    >
                        About Us
                    </Link>
                    <Link
                        :href="verifyAbout()"
                        class="border-b-2 pb-0.5 transition-colors hover:text-seal"
                        :class="
                            isCurrent('/verify') ? 'border-seal text-seal' : 'border-transparent text-ink/75'
                        "
                    >
                        Verify a document
                    </Link>
                </nav>
            </div>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-rule bg-white">
            <div class="mx-auto max-w-5xl px-5 py-8 text-[0.8125rem] text-ink/65">
                <div class="flex flex-col gap-6 sm:flex-row sm:justify-between">
                    <div class="max-w-xs">
                        <p class="font-serif text-[0.9375rem] text-seal">
                            Civil Service Commission
                        </p>
                        <p class="mt-1">
                            National Capital Region<br />
                            Human Resource Division
                        </p>
                    </div>

                    <div>
                        <p class="mb-2 text-ink/45">Registration</p>
                        <ul class="flex flex-col gap-1.5">
                            <li>
                                <Link :href="trainingsIndex()" class="hover:text-seal hover:underline">
                                    CSC NCR Offered Trainings
                                </Link>
                            </li>
                            <li>
                                <!-- Legacy app, at the domain root: root-absolute on purpose. -->
                                <a href="/proof_payment" class="hover:text-seal hover:underline">
                                    Upload Proof of Payment
                                </a>
                            </li>
                            <li>
                                <Link :href="verifyAbout()" class="hover:text-seal hover:underline">
                                    Verify a document
                                </Link>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <p class="mb-2 text-ink/45">For staff</p>
                        <ul class="flex flex-col gap-1.5">
                            <li>
                                <Link :href="login()" class="hover:text-seal hover:underline">
                                    Sign in
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>

                <p class="mt-8 border-t border-rule pt-5 text-ink/45">
                    Developed by the Information Technology Group, CSC NCR.
                </p>
            </div>
        </footer>
    </div>
</template>
