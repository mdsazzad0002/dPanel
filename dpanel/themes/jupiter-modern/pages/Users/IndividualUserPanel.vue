<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { AuthenticatedLayout } = window.DPanel.layouts;
const { usePanelRoute } = window.DPanel.composables;

const props = defineProps({
    panelUser: { type: Object, default: () => ({}) },
    requestStats: { type: Object, default: () => ({}) },
});

const { t } = useI18n();
const { panelRoute } = usePanelRoute();

const roleText = computed(() => (props.panelUser?.roles ?? []).join(', ') || t('users.individual.noRole'));
const verifiedText = computed(() => (props.panelUser?.email_verified_at ? t('users.individual.verified') : t('users.individual.notVerified')));
</script>

<template>
    <Head :title="t('users.individual.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ t('users.individual.title') }}</h1>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ t('users.individual.subtitle') }}</p>
            </div>
        </template>

        <div class="grid gap-6 lg:grid-cols-3">
            <section class="jm-card relative overflow-hidden p-6 lg:col-span-2">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 to-cyan-400"></div>
                <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    {{ t('users.individual.overview') }}
                </h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-950/50">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ t('users.individual.name') }}</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">{{ panelUser.name || '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-950/50">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ t('users.individual.email') }}</p>
                        <p class="mt-1 truncate text-sm font-semibold text-slate-900 dark:text-white">{{ panelUser.email || '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-950/50">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ t('users.individual.role') }}</p>
                        <p class="mt-1 text-sm font-semibold capitalize text-emerald-600 dark:text-emerald-400">{{ roleText }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-950/50">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ t('users.individual.emailStatus') }}</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">{{ verifiedText }}</p>
                    </div>
                </div>
            </section>

            <section class="jm-card p-6">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    {{ t('dashboard.statistics') }}
                </h2>
                <div class="mt-4 space-y-3 text-xs">
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 dark:bg-slate-950/50">
                        <span class="text-slate-500 dark:text-slate-400">{{ t('dashboard.websites') }}</span>
                        <span class="font-bold text-slate-900 dark:text-white">{{ requestStats.websites ?? requestStats.website_requests ?? 0 }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5 dark:bg-slate-950/50">
                        <span class="text-slate-500 dark:text-slate-400">{{ t('dashboard.databases') }}</span>
                        <span class="font-bold text-slate-900 dark:text-white">{{ requestStats.databases ?? requestStats.database_requests ?? 0 }}</span>
                    </div>
                </div>
                <div class="mt-5 flex flex-col gap-2">
                    <Link
                        :href="panelRoute('dashboard')"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-center text-xs font-semibold text-white hover:bg-emerald-700"
                    >
                        {{ t('layout.dashboard') }}
                    </Link>
                    <Link
                        :href="panelRoute('settings.appearance')"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-center text-xs font-semibold text-slate-700 hover:border-emerald-400 dark:border-slate-700 dark:text-slate-200"
                    >
                        {{ t('layout.appearance') }}
                    </Link>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
