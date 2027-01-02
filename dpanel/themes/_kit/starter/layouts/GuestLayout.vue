<script setup>
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const { ApplicationLogo } = window.DPanel.components;
const { useBranding } = window.DPanel.composables;
const { appName } = useBranding();
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center bg-slate-950 px-4 py-10 text-slate-100">
        <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900/90 p-8 shadow-2xl">
            <div class="mb-6 flex items-center justify-center">
                <Link href="/" class="inline-flex items-center gap-3">
                    <ApplicationLogo class="fill-current text-indigo-400" />
                </Link>
            </div>

            <slot />

            <div class="mt-6 flex items-center justify-center gap-3 text-xs text-slate-400">
                <span>{{ appName }}</span>
                <span>·</span>
                <Link href="/privacy-policy" class="hover:text-slate-200">{{ t('layout.privacyPolicy') }}</Link>
                <span>·</span>
                <Link href="/terms-and-conditions" class="hover:text-slate-200">{{ t('layout.terms') }}</Link>
            </div>
        </div>
    </div>
</template>
