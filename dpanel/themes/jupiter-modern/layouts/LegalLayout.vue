<script setup>
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps({
    title: { type: String, required: true },
    updatedAt: { type: String, default: '' },
});

const { t } = useI18n();
const { ApplicationLogo, ColorModeToggle } = window.DPanel.components;
const { useBranding } = window.DPanel.composables;
const { appName } = useBranding();
</script>

<template>
    <div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
        <header class="jm-topbar border-b">
            <div class="jm-brand-bar h-1 w-full"></div>
            <div class="mx-auto flex max-w-4xl items-center justify-between px-4 py-3.5 sm:px-6">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <ApplicationLogo class="fill-current text-cyan-400" />
                    <span class="text-xs font-semibold uppercase tracking-widest text-cyan-300">{{ appName }}</span>
                </Link>
                <ColorModeToggle />
            </div>
        </header>

        <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
            <article class="jm-card p-6 sm:p-10">
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ title }}</h1>
                <p v-if="updatedAt" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ updatedAt }}</p>
                <div class="mt-6 space-y-4 text-sm leading-7 text-slate-700 dark:text-slate-300">
                    <slot />
                </div>
            </article>

            <div class="mt-6 flex items-center justify-center gap-4 text-xs text-slate-500 dark:text-slate-400">
                <Link href="/privacy-policy" class="hover:text-indigo-600 dark:hover:text-cyan-400">{{ t('layout.privacyPolicy') }}</Link>
                <span>·</span>
                <Link href="/terms-and-conditions" class="hover:text-indigo-600 dark:hover:text-cyan-400">{{ t('layout.terms') }}</Link>
            </div>
        </main>
    </div>
</template>
