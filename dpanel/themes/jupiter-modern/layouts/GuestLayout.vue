<script setup>
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const { ApplicationLogo, ColorModeToggle } = window.DPanel.components;
const { useBranding } = window.DPanel.composables;
const { appName, appVersion } = useBranding();
</script>

<template>
    <div class="relative flex min-h-screen overflow-hidden bg-slate-100 text-slate-900 transition-colors dark:bg-slate-950 dark:text-slate-100">
        <!-- Ambient Indigo / Cyan / Emerald Glow -->
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_12%_15%,rgba(79,70,229,0.16),transparent_38%),radial-gradient(circle_at_88%_82%,rgba(6,182,212,0.16),transparent_36%),radial-gradient(circle_at_70%_12%,rgba(16,185,129,0.10),transparent_30%)]"></div>

        <!-- Top-right color mode toggle -->
        <div class="absolute right-4 top-4 z-20">
            <ColorModeToggle />
        </div>

        <div class="relative z-10 mx-auto flex w-full max-w-6xl items-center px-3.5 pb-8 pt-14 sm:px-6 sm:py-8 lg:px-8">
            <div class="grid w-full overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-2xl shadow-slate-900/10 dark:border-slate-800 dark:bg-slate-900/90 dark:shadow-black/50 sm:rounded-3xl lg:grid-cols-[1.05fr_0.95fr]">
                <!-- Left brand panel -->
                <div class="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-900 p-10 text-slate-100 lg:flex">
                    <div class="jm-brand-bar absolute inset-x-0 top-0 h-1"></div>
                    <div class="pointer-events-none absolute -right-20 -top-20 h-64 w-64 rounded-full bg-cyan-500/20 blur-3xl"></div>
                    <div class="pointer-events-none absolute -bottom-24 -left-16 h-72 w-72 rounded-full bg-indigo-500/25 blur-3xl"></div>

                    <div class="relative flex items-center justify-between gap-3">
                        <Link href="/" class="inline-flex items-center gap-3">
                            <ApplicationLogo class="fill-current text-cyan-400" />
                        </Link>
                        <span class="rounded-full border border-emerald-400/30 bg-emerald-500/15 px-3 py-1 text-[11px] font-semibold text-emerald-300">
                            <i class="bi bi-check-circle-fill mr-1"></i>{{ t('dashboard.online') }}
                        </span>
                    </div>

                    <div class="relative my-10">
                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-cyan-300">
                            {{ appName }} · v{{ appVersion }}
                        </p>
                        <h1 class="mt-4 text-4xl font-bold leading-tight tracking-tight text-white">
                            {{ t('guest.title') }}
                        </h1>
                        <p class="mt-4 text-sm leading-7 text-slate-300">
                            {{ t('guest.subtitle') }}
                        </p>
                    </div>

                    <div class="relative grid grid-cols-2 gap-3 text-xs">
                        <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur">
                            <p class="font-semibold uppercase tracking-wider text-cyan-300">
                                <i class="bi bi-cpu mr-1.5"></i>{{ t('guest.operations') }}
                            </p>
                            <p class="mt-1.5 leading-5 text-slate-300">{{ t('guest.operationsText') }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur">
                            <p class="font-semibold uppercase tracking-wider text-emerald-300">
                                <i class="bi bi-shield-check mr-1.5"></i>{{ t('guest.security') }}
                            </p>
                            <p class="mt-1.5 leading-5 text-slate-300">{{ t('guest.securityText') }}</p>
                        </div>
                    </div>
                </div>

                <!-- Right auth form slot -->
                <div class="flex min-h-[32rem] items-center justify-center bg-slate-950/95 px-6 py-10 text-slate-100 sm:px-10">
                    <div class="w-full max-w-md">
                        <div class="mb-7 flex items-center justify-between lg:hidden">
                            <Link href="/" class="inline-flex items-center gap-2.5">
                                <ApplicationLogo class="fill-current text-cyan-400" />
                                <span class="text-xs font-semibold uppercase tracking-widest text-cyan-300">{{ appName }}</span>
                            </Link>
                        </div>

                        <slot />

                        <div class="mt-8 flex flex-wrap items-center justify-center gap-3 text-xs text-slate-400">
                            <Link href="/privacy-policy" class="hover:text-cyan-300">{{ t('layout.privacyPolicy') }}</Link>
                            <span>·</span>
                            <Link href="/terms-and-conditions" class="hover:text-cyan-300">{{ t('layout.terms') }}</Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
