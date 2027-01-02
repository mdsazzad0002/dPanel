<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterBar from '@kit/MeterBar.vue';

// A page of plain links in columns under blue headings, like an index.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, text, groups, usage, load, loadTitle, facts, services, alerts, error, user } = useDashboard();
const box = 'mb-4 break-inside-avoid border border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900';
const band = 'bg-blue-600 px-3.5 py-2 text-sm font-bold text-[#fff] dark:bg-blue-800';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header><h1 class="border-b-2 border-blue-600 pb-2 text-xl font-bold text-slate-900 dark:text-white">{{ facts[0].value ?? t('dashboard.title') }}</h1></template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_280px]">
            <div class="min-w-0 gap-4 sm:columns-2 lg:columns-3">
                <section v-for="group in groups" :key="group.id" :class="box">
                    <h2 :class="band">{{ group.label }}</h2>
                    <ul class="py-1.5">
                        <li v-for="item in group.items" :key="item.route"><Link :href="item.href" :title="item.hint" class="block px-3.5 py-1.5 text-sm text-blue-700 hover:bg-blue-50 hover:underline dark:text-blue-300 dark:hover:bg-blue-500/10">{{ item.label }}</Link></li>
                    </ul>
                </section>
            </div>

            <aside class="min-w-0 gap-4 md:columns-2 xl:columns-1">
                <section :class="box">
                    <h2 :class="band">{{ user.name }}</h2>
                    <table class="w-full text-[13px]"><tbody>
                        <tr v-for="row in usage" :key="row.id" class="border-b border-slate-200 last:border-0 dark:border-slate-800"><th scope="row" class="px-3.5 py-2 text-left font-normal text-slate-600 dark:text-slate-400">{{ row.label }}</th><td class="px-3.5 py-2 text-right font-semibold tabular-nums text-slate-900 dark:text-white">{{ row.used }} / {{ row.limit || '∞' }}</td></tr>
                    </tbody></table>
                    <div v-if="!usage.length" class="m-3.5 h-32 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></div>
                </section>
                <section :class="box">
                    <h2 :class="band">{{ loadTitle }}</h2>
                    <div class="space-y-3 p-3.5 text-[13px]"><div v-for="item in load" :key="item.id"><p class="mb-1 flex justify-between gap-2 text-slate-600 dark:text-slate-400">{{ item.label }}<span class="font-semibold text-slate-900 dark:text-white">{{ item.value }}</span></p><MeterBar :percent="item.percent" /></div></div>
                </section>
                <section :class="box">
                    <h2 :class="band">{{ t('dashboard.generalInfo') }}</h2>
                    <dl class="p-3.5 text-[13px]"><template v-for="fact in facts" :key="fact.id"><dt class="text-slate-600 dark:text-slate-400">{{ fact.label }}</dt><dd class="mb-2 break-words font-semibold text-slate-900 dark:text-white">{{ fact.value ?? '…' }}</dd></template></dl>
                    <ul v-if="services.length" class="grid grid-cols-2 gap-1.5 border-t border-slate-200 p-3.5 text-xs text-slate-700 dark:border-slate-800 dark:text-slate-300"><li v-for="service in services" :key="service.id" class="flex items-center gap-2"><span :class="['h-2 w-2', service.dot]"></span>{{ service.name }}</li></ul>
                </section>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
