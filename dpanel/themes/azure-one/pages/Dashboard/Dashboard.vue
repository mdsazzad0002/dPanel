<script setup>
import { computed } from 'vue';
import { Head, Link, useRemember } from '@inertiajs/vue3';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';

// Blocks of different sizes: a large blue one for the server, small ones for the numbers.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, text, groups, find, usage, load, facts, services, alerts, error, user, greeting } = useDashboard();
const SHORT = 4;
const opened = useRemember([], 'azure.open');
const itemsOf = (group) => (opened.value.includes(group.id) ? group.items : group.items.slice(0, SHORT));
const toggle = (id) => { opened.value = opened.value.includes(id) ? opened.value.filter((other) => other !== id) : [...opened.value, id]; };
const fact = computed(() => Object.fromEntries(facts.value.map((entry) => [entry.id, entry.value])));
const block = 'rounded-2xl bg-white dark:bg-slate-900';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header><h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ t('dashboard.title') }}</h1></template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <section class="az-hero col-span-2 row-span-2 flex flex-col justify-between gap-8 overflow-hidden rounded-2xl p-6 text-[#fff]">
                <div>
                    <p class="text-sm">{{ greeting }}, {{ user.name }}</p>
                    <p class="mt-1 break-words text-2xl font-bold sm:text-3xl">{{ fact.hostname ?? '…' }}</p>
                    <p class="mt-2 text-sm">{{ [fact.os, fact.ip, fact.uptime].filter(Boolean).join(' · ') }}</p>
                </div>
                <div class="grid grid-cols-3 gap-4">
                    <div v-for="item in load" :key="item.id" class="min-w-0">
                        <p class="text-xs">{{ item.label }}</p>
                        <p class="text-2xl font-bold">{{ item.percent }}%</p>
                        <span class="my-1.5 block h-1.5 rounded-full bg-[#fff]/25"><span class="block h-full rounded-full bg-[#fff]" :style="{ width: `${item.percent}%` }"></span></span>
                        <p class="truncate text-[11px]">{{ item.value }}</p>
                    </div>
                </div>
            </section>
            <component :is="row.href ? Link : 'div'" v-for="row in usage.slice(0, 4)" :key="row.id" :href="row.href" :class="[block, 'flex flex-col justify-between p-5 ring-blue-500 transition hover:ring-2']">
                <span class="text-sm text-slate-600 dark:text-slate-400">{{ row.label }}</span>
                <span class="mt-4"><b class="block text-3xl text-slate-900 dark:text-white">{{ row.used }}</b><span class="text-xs text-slate-500 dark:text-slate-400">{{ row.limit ? `/ ${row.limit}` : t('dashboard.unlimited') }}</span></span>
            </component>
            <template v-if="!usage.length"><div v-for="n in 4" :key="n" class="h-32 animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800"></div></template>
            <ul v-if="services.length" :class="[block, 'col-span-2 flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4 text-sm text-slate-700 dark:text-slate-300 lg:col-span-4']">
                <li v-for="service in services" :key="service.id" class="flex items-center gap-2"><span :class="['h-2.5 w-2.5 rounded-full', service.dot]"></span>{{ service.name }}</li>
                <li v-if="find('monitoring.index')" class="ml-auto"><Link :href="find('monitoring.index').href" class="font-semibold text-blue-700 hover:underline dark:text-blue-300">{{ t('dashboard.viewMonitoring') }}</Link></li>
            </ul>
        </div>

        <div class="mt-4 grid items-start gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <section v-for="group in groups" :key="group.id" :class="[block, 'p-5']">
                <h2 class="mb-2 flex items-center gap-3 text-base font-bold text-slate-900 dark:text-white"><i :class="['bi text-xl text-blue-600 dark:text-blue-400', group.icon]"></i>{{ group.label }}</h2>
                <Link v-for="item in itemsOf(group)" :key="item.route" :href="item.href" class="group -mx-2 flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-800 dark:text-slate-100">{{ item.label }}</span><span class="block truncate text-xs text-slate-600 dark:text-slate-400">{{ item.hint }}</span></span>
                    <span class="shrink-0 rounded-full border border-blue-200 px-3 py-1 text-xs font-semibold text-blue-700 group-hover:bg-blue-600 group-hover:text-[#fff] dark:border-blue-500/40 dark:text-blue-300">{{ text('open') }}</span>
                </Link>
                <button v-if="group.items.length > SHORT" type="button" class="mt-2 text-xs font-semibold text-blue-700 hover:underline dark:text-blue-300" @click="toggle(group.id)">{{ opened.includes(group.id) ? text('less') : text('more', { count: group.items.length - SHORT }) }}</button>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
