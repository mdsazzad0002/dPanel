<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { AuthenticatedLayout } = window.DPanel.layouts;
const { usePanelRoute } = window.DPanel.composables;

defineProps({
    stats: { type: Object, required: true },
    recentWebsiteRequests: { type: Array, default: () => [] },
    recentDatabaseRequests: { type: Array, default: () => [] },
});

const { t } = useI18n();
const { panelRoute } = usePanelRoute();

const formatDate = (value) => (value ? new Date(value).toLocaleString() : '—');
</script>

<template>
    <Head :title="t('reseller.panel.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ t('reseller.panel.title') }}</h1>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ t('reseller.panel.subtitle') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link
                        :href="panelRoute('websites.create')"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-violet-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-violet-700"
                    >
                        <i class="bi bi-globe2"></i>{{ t('layout.newWebsite') }}
                    </Link>
                    <Link
                        :href="panelRoute('users.manage')"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:border-violet-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                    >
                        <i class="bi bi-people"></i>{{ t('layout.newUser') }}
                    </Link>
                </div>
            </div>
        </template>

        <div class="space-y-6">
            <section class="grid gap-4 sm:grid-cols-2">
                <article class="jm-card relative overflow-hidden p-5">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-violet-500 to-amber-400"></div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        {{ t('reseller.panel.websiteRequests') }}
                    </p>
                    <p class="mt-2 text-3xl font-bold text-slate-900 dark:text-white">{{ stats.website_requests_total ?? 0 }}</p>
                    <p class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                        {{ t('reseller.panel.pending', { count: stats.website_requests_pending ?? 0 }) }}
                    </p>
                </article>

                <article class="jm-card relative overflow-hidden p-5">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 to-cyan-400"></div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        {{ t('reseller.panel.databaseRequests') }}
                    </p>
                    <p class="mt-2 text-3xl font-bold text-slate-900 dark:text-white">{{ stats.database_requests_total ?? 0 }}</p>
                    <p class="mt-1 text-xs text-cyan-600 dark:text-cyan-400">
                        {{ t('reseller.panel.pending', { count: stats.database_requests_pending ?? 0 }) }}
                    </p>
                </article>
            </section>

            <section class="grid gap-6 lg:grid-cols-2">
                <div class="jm-card overflow-hidden">
                    <div class="border-b border-slate-200/80 px-5 py-3.5 dark:border-slate-800">
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-white">{{ t('reseller.panel.websiteRequests') }}</h2>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        <div
                            v-for="item in recentWebsiteRequests"
                            :key="item.id"
                            class="flex items-center justify-between gap-3 px-5 py-3 text-xs"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-slate-900 dark:text-slate-100">{{ item.domain || item.name || `#${item.id}` }}</p>
                                <p class="text-slate-500 dark:text-slate-400">{{ formatDate(item.created_at) }}</p>
                            </div>
                            <span class="rounded-full bg-violet-100 px-2.5 py-0.5 text-[11px] font-semibold capitalize text-violet-700 dark:bg-violet-950/70 dark:text-violet-300">
                                {{ item.status || 'active' }}
                            </span>
                        </div>
                        <p v-if="!recentWebsiteRequests.length" class="px-5 py-6 text-center text-xs text-slate-400">
                            {{ t('layout.noResults') }}
                        </p>
                    </div>
                </div>

                <div class="jm-card overflow-hidden">
                    <div class="border-b border-slate-200/80 px-5 py-3.5 dark:border-slate-800">
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-white">{{ t('reseller.panel.databaseRequests') }}</h2>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        <div
                            v-for="item in recentDatabaseRequests"
                            :key="item.id"
                            class="flex items-center justify-between gap-3 px-5 py-3 text-xs"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-slate-900 dark:text-slate-100">{{ item.database_name || `#${item.id}` }}</p>
                                <p class="text-slate-500 dark:text-slate-400">{{ formatDate(item.created_at) }}</p>
                            </div>
                            <span class="rounded-full bg-cyan-100 px-2.5 py-0.5 text-[11px] font-semibold capitalize text-cyan-700 dark:bg-cyan-950/70 dark:text-cyan-300">
                                {{ item.status || 'active' }}
                            </span>
                        </div>
                        <p v-if="!recentDatabaseRequests.length" class="px-5 py-6 text-center text-xs text-slate-400">
                            {{ t('layout.noResults') }}
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
