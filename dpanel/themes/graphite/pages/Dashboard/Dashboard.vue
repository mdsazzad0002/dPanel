<script setup>
import { Head, Link, useRemember } from '@inertiajs/vue3';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterBar from '@kit/MeterBar.vue';

// One sheet with tabs. The tools are rows: the group on the left, its pages in a line.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, server, groups, usage, load, loadTitle, facts, services, alerts, error } = useDashboard();
const TABS = { tools: 'dashboard.tools', statistics: 'dashboard.statistics', info: 'dashboard.generalInfo' };
const tab = useRemember('tools', 'graphite.tab');
const cell = 'px-4 py-2.5';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ facts[0].value ?? t('dashboard.title') }}</h1>
                <span v-for="fact in facts.slice(1, 4).filter((entry) => entry.value)" :key="fact.id" class="text-xs text-slate-600 dark:text-slate-400">{{ fact.label }}: <b class="font-semibold text-slate-800 dark:text-slate-200">{{ fact.value }}</b></span>
            </div>
        </template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div class="border border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900">
            <div role="tablist" class="flex overflow-x-auto border-b border-slate-300 bg-slate-100 dark:border-slate-700 dark:bg-slate-800/60">
                <button v-for="(key, id) in TABS" :key="id" type="button" role="tab" :aria-selected="tab === id" :class="['shrink-0 border-r border-slate-300 px-5 py-2.5 text-sm font-semibold dark:border-slate-700', tab === id ? '-mb-px border-t-2 border-t-blue-600 bg-white text-slate-900 dark:bg-slate-900 dark:text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white']" @click="tab = id">{{ t(key) }}</button>
            </div>

            <div v-if="tab === 'tools'" role="tabpanel">
                <section v-for="group in groups" :key="group.id" class="grid border-b border-slate-200 last:border-0 dark:border-slate-800 md:grid-cols-[190px_minmax(0,1fr)]">
                    <h2 class="flex items-center gap-2.5 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-900 dark:bg-slate-800/30 dark:text-white"><i :class="['bi text-base text-blue-600 dark:text-blue-400', group.icon]"></i>{{ group.label }}</h2>
                    <div class="flex flex-wrap gap-x-5 gap-y-1 px-4 py-3">
                        <Link v-for="item in group.items" :key="item.route" :href="item.href" :title="item.hint" class="py-0.5 text-sm text-blue-700 hover:underline dark:text-blue-300">{{ item.label }}</Link>
                    </div>
                </section>
            </div>

            <div v-else-if="tab === 'statistics'" role="tabpanel" class="overflow-x-auto">
                <table class="w-full min-w-[520px] text-sm">
                    <tbody>
                        <tr v-for="row in usage" :key="row.id" class="border-b border-slate-200 dark:border-slate-800">
                            <th scope="row" :class="[cell, 'w-44 text-left font-medium text-slate-700 dark:text-slate-300']">{{ row.label }}</th>
                            <td :class="[cell, 'w-48 font-semibold text-slate-900 dark:text-white']">{{ row.used }} / {{ row.limit || t('dashboard.unlimited') }}</td>
                            <td :class="cell"><MeterBar :percent="row.percent" /></td>
                        </tr>
                        <tr v-for="item in server ? load : []" :key="`server-${item.id}`" class="border-b border-slate-200 last:border-0 dark:border-slate-800">
                            <th scope="row" :class="[cell, 'text-left font-medium text-slate-700 dark:text-slate-300']">{{ loadTitle }}: {{ item.label }}</th>
                            <td :class="[cell, 'font-semibold text-slate-900 dark:text-white']">{{ item.value }}</td>
                            <td :class="cell"><MeterBar :percent="item.percent" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <table v-else role="tabpanel" class="w-full text-sm">
                <tbody>
                    <tr v-for="fact in facts" :key="fact.id" class="border-b border-slate-200 dark:border-slate-800"><th scope="row" :class="[cell, 'w-44 text-left font-medium text-slate-700 dark:text-slate-300']">{{ fact.label }}</th><td :class="[cell, 'break-words font-semibold text-slate-900 dark:text-white']">{{ fact.value ?? '…' }}</td></tr>
                    <tr v-for="service in services" :key="service.id" class="border-b border-slate-200 last:border-0 dark:border-slate-800"><th scope="row" :class="[cell, 'text-left font-medium text-slate-700 dark:text-slate-300']">{{ service.name }}</th><td :class="[cell, 'font-semibold text-slate-900 dark:text-white']"><span :class="['mr-2 inline-block h-2 w-2 rounded-full', service.dot]"></span>{{ service.state }}</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'tools'" class="mt-4 flex flex-wrap border border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900">
            <div v-for="row in usage" :key="row.id" class="min-w-32 flex-1 border-r border-slate-200 px-4 py-2.5 last:border-0 dark:border-slate-800"><p class="text-xs text-slate-600 dark:text-slate-400">{{ row.label }}</p><p class="text-sm font-semibold text-slate-900 dark:text-white">{{ row.used }}<span class="font-normal text-slate-500 dark:text-slate-400"> / {{ row.limit || '∞' }}</span></p></div>
        </div>
    </AuthenticatedLayout>
</template>
