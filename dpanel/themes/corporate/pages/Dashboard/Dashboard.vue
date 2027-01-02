<script setup>
import { computed } from 'vue';
import { Head, Link, useRemember } from '@inertiajs/vue3';
import { filterGroups } from '@kit/desk';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterBar from '@kit/MeterBar.vue';

// A strip of figures and one table with every tool.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, text, groups, find, usage, load, loadTitle, facts, services, alerts, error } = useDashboard();
const query = useRemember('', 'corporate.query');
const only = useRemember('', 'corporate.group');
const rows = computed(() => filterGroups(groups.value.filter((group) => !only.value || group.id === only.value), query.value)
    .flatMap((group) => group.items.map((item) => ({ ...item, group: group.label }))));
const box = 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h1 class="text-xl font-bold text-slate-900 dark:text-white">{{ t('dashboard.title') }}</h1><p class="text-sm text-slate-600 dark:text-slate-400">{{ facts.slice(0, 3).map((fact) => fact.value).filter(Boolean).join(' · ') || '…' }}</p></div>
                <Link v-if="find('websites.create')" :href="find('websites.create').href" class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-[#fff] hover:bg-blue-700">{{ text('addWebsite') }}</Link>
            </div>
        </template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div :class="[box, 'grid grid-cols-2 gap-px rounded !bg-slate-200 dark:!bg-slate-800 sm:grid-cols-3 xl:grid-cols-5']">
            <component :is="row.href ? Link : 'div'" v-for="row in usage.slice(0, 5)" :key="row.id" :href="row.href" class="bg-white px-4 py-3 last:max-sm:col-span-2 hover:bg-slate-50 dark:bg-slate-900 dark:hover:bg-slate-800 sm:max-xl:last:col-span-2">
                <span class="block text-xs font-medium text-slate-600 dark:text-slate-400">{{ row.label }}</span>
                <span class="block text-xl font-bold tabular-nums text-slate-900 dark:text-white">{{ row.used }}<span class="text-xs font-normal text-slate-500 dark:text-slate-400"> / {{ row.limit || '∞' }}</span></span>
                <MeterBar :percent="row.percent" class="mt-2" />
            </component>
            <template v-if="!usage.length"><div v-for="n in 5" :key="n" class="h-[82px] animate-pulse bg-slate-100 dark:bg-slate-900"></div></template>
        </div>

        <section :class="[box, 'mt-4 overflow-hidden rounded']">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 p-3 dark:border-slate-800">
                <h2 class="mr-auto text-sm font-bold text-slate-900 dark:text-white">{{ text('allTools') }} <span class="font-normal text-slate-500 dark:text-slate-400">({{ rows.length }})</span></h2>
                <select v-model="only" :aria-label="text('group')" class="rounded border-slate-300 bg-white py-1.5 pl-3 pr-8 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"><option value="">{{ text('group') }}</option><option v-for="group in groups" :key="group.id" :value="group.id">{{ group.label }}</option></select>
                <input v-model="query" type="search" :placeholder="text('findTool')" :aria-label="text('findTool')" class="w-full rounded border-slate-300 bg-white py-1.5 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white sm:w-60" />
            </div>
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800/50 dark:text-slate-400"><tr><th class="px-4 py-2 font-semibold">{{ text('tool') }}</th><th class="hidden px-4 py-2 font-semibold sm:table-cell">{{ text('group') }}</th><th class="hidden px-4 py-2 font-semibold lg:table-cell">{{ text('about') }}</th><th class="w-20 px-4 py-2"><span class="sr-only">{{ text('open') }}</span></th></tr></thead>
                <tbody>
                    <tr v-for="item in rows" :key="item.route" class="border-t border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/40">
                        <td class="px-4 py-2"><Link :href="item.href" class="flex items-center gap-3 font-semibold text-slate-900 dark:text-white"><i :class="['text-base text-slate-500 dark:text-slate-400', item.iconClass]"></i>{{ item.label }}</Link></td>
                        <td class="hidden whitespace-nowrap px-4 py-2 text-slate-600 dark:text-slate-400 sm:table-cell">{{ item.group }}</td>
                        <td class="hidden px-4 py-2 text-slate-600 dark:text-slate-400 lg:table-cell">{{ item.hint }}</td>
                        <td class="px-4 py-2 text-right"><Link :href="item.href" :aria-label="`${text('open')}: ${item.label}`" class="font-semibold text-blue-700 hover:underline dark:text-blue-300">{{ text('open') }}</Link></td>
                    </tr>
                    <tr v-if="!rows.length"><td colspan="4" class="px-4 py-10 text-center text-slate-600 dark:text-slate-300">{{ text('nothing', { query }) }}</td></tr>
                </tbody>
            </table>
        </section>

        <div v-if="services.length" class="mt-4 grid gap-4 lg:grid-cols-2">
            <section :class="[box, 'rounded p-4']"><h2 class="mb-3 text-sm font-bold text-slate-900 dark:text-white">{{ loadTitle }}</h2><div v-for="item in load" :key="item.id" class="mb-3 text-[13px] last:mb-0"><p class="mb-1 flex justify-between gap-3 text-slate-600 dark:text-slate-400">{{ item.label }}<b class="font-semibold text-slate-900 dark:text-white">{{ item.percent }}% · {{ item.value }}</b></p><MeterBar :percent="item.percent" /></div></section>
            <section :class="[box, 'rounded p-4']"><h2 class="mb-3 text-sm font-bold text-slate-900 dark:text-white">{{ t('dashboard.services') }}</h2><ul class="grid grid-cols-2 gap-2 text-[13px] text-slate-700 dark:text-slate-300"><li v-for="service in services" :key="service.id" class="flex items-center gap-2"><span :class="['h-2 w-2 rounded-full', service.dot]"></span>{{ service.name }}</li></ul></section>
        </div>
    </AuthenticatedLayout>
</template>
