<script setup>
import { computed } from 'vue';
import { Head, Link, useRemember } from '@inertiajs/vue3';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterBar from '@kit/MeterBar.vue';
import MeterRing from '@kit/MeterRing.vue';

// A welcome with the plan's use in rings, then one group of tools at a time.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, text, groups, find, usage, load, facts, services, alerts, error, user, greeting } = useDashboard();

const tab = useRemember('', 'violet.tab');
const open = computed(() => groups.value.find((group) => group.id === tab.value) ?? groups.value[0]);
const quick = computed(() => ['emails.create', 'databases.create', 'backups.index', 'wordpress.index'].map(find).filter(Boolean));
const card = 'rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/60 dark:bg-slate-900 dark:ring-slate-800';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white sm:text-3xl">{{ greeting }}, {{ user.name }}</h1>
                <Link v-if="find('websites.create')" :href="find('websites.create').href" class="inline-flex items-center gap-2 rounded-full bg-blue-600 px-5 py-2.5 text-sm font-semibold text-[#fff] hover:bg-blue-700"><i class="bi bi-plus-lg"></i>{{ text('addWebsite') }}</Link>
            </div>
        </template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <section :class="card">
            <div class="grid grid-cols-2 gap-y-6 sm:grid-cols-3 lg:grid-cols-5">
                <component :is="row.href ? Link : 'div'" v-for="row in usage.slice(0, 5)" :key="row.id" :href="row.href" class="flex flex-col items-center gap-2 text-center last:max-sm:col-span-2">
                    <MeterRing :percent="row.percent" :thickness="2.6" class="h-24 w-24"><b class="max-w-16 text-base leading-tight text-slate-900 dark:text-white">{{ row.used }}</b></MeterRing>
                    <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ row.label }}</span>
                    <span class="-mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ row.limit ? `/ ${row.limit}` : t('dashboard.unlimited') }}</span>
                </component>
                <template v-if="!usage.length"><span v-for="n in 5" :key="n" class="mx-auto h-24 w-24 animate-pulse rounded-full bg-slate-200 dark:bg-slate-700"></span></template>
            </div>
            <div v-if="quick.length" class="mt-6 flex flex-wrap justify-center gap-2 border-t border-slate-200 pt-5 dark:border-slate-800">
                <Link v-for="item in quick" :key="item.route" :href="item.href" class="inline-flex items-center gap-2 rounded-full bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-100 dark:bg-blue-500/15 dark:text-blue-300 dark:hover:bg-blue-500/25"><i :class="item.iconClass"></i>{{ item.label }}</Link>
            </div>
        </section>

        <div role="tablist" class="mt-7 flex gap-1.5 overflow-x-auto pb-3 scrollbar-thin">
            <button v-for="group in groups" :key="group.id" type="button" role="tab" :aria-selected="open.id === group.id" :class="['inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold', open.id === group.id ? 'bg-slate-900 text-[#fff] dark:bg-slate-100 dark:text-slate-900' : 'text-slate-600 hover:bg-slate-200/70 dark:text-slate-300 dark:hover:bg-slate-800']" @click="tab = group.id"><i :class="['bi', group.icon]"></i>{{ group.label }}</button>
        </div>
        <div v-if="open" role="tabpanel" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link v-for="item in open.items" :key="item.route" :href="item.href" class="group flex items-center gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/60 transition hover:-translate-y-0.5 hover:shadow-lg hover:ring-blue-400 dark:bg-slate-900 dark:ring-slate-800">
                <i :class="['text-2xl leading-none text-blue-600 dark:text-blue-400', item.iconClass]"></i>
                <span class="min-w-0 flex-1"><b class="block text-[15px] text-slate-900 dark:text-white">{{ item.label }}</b><span class="mt-0.5 block text-[13px] text-slate-600 dark:text-slate-400">{{ item.hint }}</span></span>
                <i class="bi bi-arrow-right text-slate-400 transition group-hover:translate-x-1 group-hover:text-blue-600"></i>
            </Link>
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <section :class="card">
                <h2 class="mb-3 text-lg font-bold text-slate-900 dark:text-white">{{ t('dashboard.generalInfo') }}</h2>
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    <div v-for="fact in facts" :key="fact.id" class="min-w-0"><dt class="text-xs text-slate-500 dark:text-slate-400">{{ fact.label }}</dt><dd v-if="fact.value" class="truncate text-sm font-semibold text-slate-900 dark:text-white" :title="fact.value">{{ fact.value }}</dd><dd v-else class="mt-1 h-4 w-28 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></dd></div>
                </dl>
            </section>
            <section :class="card">
                <h2 class="mb-3 text-lg font-bold text-slate-900 dark:text-white">{{ text('usage') }}</h2>
                <div v-for="item in load" :key="item.id" class="mb-3.5 text-sm"><p class="mb-1.5 flex justify-between gap-3"><b class="font-semibold text-slate-900 dark:text-white">{{ item.label }}</b><span class="text-slate-600 dark:text-slate-400">{{ item.value }}</span></p><MeterBar :percent="item.percent" /></div>
                <ul v-if="services.length" class="flex flex-wrap gap-x-4 gap-y-2 pt-1 text-xs text-slate-600 dark:text-slate-300"><li v-for="service in services" :key="service.id" class="flex items-center gap-1.5"><span :class="['h-2 w-2 rounded-full', service.dot]"></span>{{ service.name }}</li></ul>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
