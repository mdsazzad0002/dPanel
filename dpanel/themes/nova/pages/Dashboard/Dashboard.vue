<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { TONES } from '@kit/desk';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterRing from '@kit/MeterRing.vue';

// Colourful counters on top, then every tool as an app icon.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, groups, usage, load, facts, services, alerts, error } = useDashboard();

const COUNTERS = {
    websites: ['bi-globe2', 'from-blue-600 to-blue-800'],
    mailboxes: ['bi-envelope-fill', 'from-violet-600 to-fuchsia-700'],
    databases: ['bi-database-fill', 'from-cyan-700 to-teal-700'],
    disk: ['bi-hdd-fill', 'from-orange-600 to-red-700'],
};
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header><h1 class="text-2xl font-extrabold text-slate-900 dark:text-white">{{ t('dashboard.title') }}</h1></template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <component :is="row.href ? Link : 'div'" v-for="row in usage.filter((entry) => COUNTERS[entry.id])" :key="row.id" :href="row.href" :class="['relative overflow-hidden rounded-2xl bg-gradient-to-br p-5 text-[#fff] shadow-lg shadow-slate-900/10 transition hover:-translate-y-0.5', COUNTERS[row.id][1]]">
                <i :class="['bi absolute -bottom-3 -right-2 text-[84px] leading-none opacity-20', COUNTERS[row.id][0]]"></i>
                <span class="block text-sm font-semibold">{{ row.label }}</span>
                <span class="mt-1 block text-2xl font-extrabold sm:text-4xl">{{ row.used }}</span>
                <span class="mt-2 block text-xs">{{ row.limit ? `${row.percent}% · ${row.limit}` : t('dashboard.unlimited') }}</span>
            </component>
            <template v-if="!usage.length"><div v-for="n in 4" :key="n" class="h-[132px] animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-700"></div></template>
        </div>

        <section class="mt-5 flex flex-wrap items-center gap-x-8 gap-y-5 rounded-2xl bg-white p-5 shadow-lg shadow-slate-900/5 dark:bg-slate-900">
            <div v-for="item in load" :key="item.id" class="flex items-center gap-3">
                <MeterRing :percent="item.percent" :thickness="4" class="h-14 w-14 text-xs font-bold text-slate-900 dark:text-white" />
                <span class="text-sm"><b class="block text-slate-900 dark:text-white">{{ item.label }}</b><span class="text-xs text-slate-600 dark:text-slate-400">{{ item.value }}</span></span>
            </div>
            <ul v-if="services.length" class="flex min-w-0 flex-1 basis-60 flex-wrap gap-2 xl:justify-end"><li v-for="service in services" :key="service.id" class="flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200"><span :class="['h-2 w-2 rounded-full', service.dot]"></span>{{ service.name }}</li></ul>
        </section>

        <div class="mt-5 gap-5 xl:columns-2">
            <section v-for="group in groups" :key="group.id" class="mb-5 break-inside-avoid rounded-2xl bg-white p-5 shadow-lg shadow-slate-900/5 dark:bg-slate-900">
                <h2 class="mb-4 text-base font-extrabold text-slate-900 dark:text-white">{{ group.label }}</h2>
                <div class="grid grid-cols-3 gap-x-2 gap-y-4 sm:grid-cols-4 lg:grid-cols-5 xl:grid-cols-4">
                    <Link v-for="item in group.items" :key="item.route" :href="item.href" :title="item.hint" class="group flex flex-col items-center gap-2 text-center">
                        <span :class="['flex h-14 w-14 items-center justify-center rounded-2xl text-2xl shadow-md transition group-hover:scale-110', TONES[group.tone].solid]"><i :class="item.iconClass"></i></span>
                        <span class="text-xs font-semibold leading-tight text-slate-700 dark:text-slate-200">{{ item.label }}</span>
                    </Link>
                </div>
            </section>
        </div>

        <dl class="flex flex-wrap gap-x-8 gap-y-3 rounded-2xl bg-white px-5 py-4 text-sm shadow-lg shadow-slate-900/5 dark:bg-slate-900">
            <div v-for="fact in facts" :key="fact.id"><dt class="text-xs text-slate-500 dark:text-slate-400">{{ fact.label }}</dt><dd class="font-semibold text-slate-900 dark:text-white">{{ fact.value ?? '…' }}</dd></div>
        </dl>
    </AuthenticatedLayout>
</template>
