<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterRing from '@kit/MeterRing.vue';

// The state of the server first: a line of facts, gauges and big numbers. Then the tools.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, groups, usage, load, loadTitle, facts, services, alerts, error } = useDashboard();
const counts = computed(() => usage.value.filter((row) => ['websites', 'mailboxes', 'databases', 'bandwidth'].includes(row.id)));
const box = 'bg-white dark:bg-slate-900';
const title = 'border-b border-slate-200 px-5 py-3 text-[15px] font-semibold text-slate-900 dark:border-slate-800 dark:text-white';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div :class="[box, 'flex flex-wrap items-center gap-x-6 gap-y-1.5 px-5 py-3 text-[13px]']">
                <h1 class="sr-only">{{ t('dashboard.title') }}</h1>
                <span v-for="fact in facts" :key="fact.id" class="text-slate-600 dark:text-slate-400">{{ fact.label }}: <b class="font-semibold text-slate-900 dark:text-white">{{ fact.value ?? '…' }}</b></span>
            </div>
        </template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div class="grid gap-3.5 xl:grid-cols-2">
            <section :class="box">
                <h2 :class="title">{{ loadTitle }}</h2>
                <div class="grid grid-cols-3 gap-2 px-3 py-6">
                    <div v-for="item in load" :key="item.id" class="flex flex-col items-center gap-2 text-center">
                        <span class="text-sm text-slate-700 dark:text-slate-300">{{ item.label }}</span>
                        <MeterRing :percent="item.percent" :thickness="3.4" class="h-20 w-20 text-lg font-bold text-slate-900 dark:text-white sm:h-28 sm:w-28 sm:text-2xl" />
                        <span class="text-xs text-slate-600 dark:text-slate-400">{{ item.value }}</span>
                    </div>
                    <template v-if="!load.length"><span v-for="n in 3" :key="n" class="mx-auto h-28 w-28 animate-pulse rounded-full bg-slate-200 dark:bg-slate-700"></span></template>
                </div>
            </section>
            <section :class="[box, 'flex flex-col']">
                <h2 :class="title">{{ t('dashboard.statistics') }}</h2>
                <div class="grid flex-1 grid-cols-2 gap-px bg-slate-200 dark:bg-slate-800">
                    <component :is="row.href ? Link : 'div'" v-for="row in counts" :key="row.id" :href="row.href" class="group flex flex-col justify-center bg-white px-6 py-4 dark:bg-slate-900">
                        <span class="text-sm text-slate-600 dark:text-slate-400">{{ row.label }}</span>
                        <span class="text-3xl font-light text-blue-700 group-hover:underline dark:text-blue-400">{{ row.used }}</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ row.limit ? `/ ${row.limit}` : t('dashboard.unlimited') }}</span>
                    </component>
                    <template v-if="!counts.length"><span v-for="n in 4" :key="n" class="h-24 animate-pulse bg-slate-100 dark:bg-slate-900"></span></template>
                </div>
            </section>
        </div>

        <section v-if="services.length" :class="[box, 'mt-3.5']">
            <h2 :class="title">{{ t('dashboard.services') }}</h2>
            <ul class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6"><li v-for="service in services" :key="service.id" class="flex items-center gap-2.5 px-5 py-3.5 text-sm text-slate-800 dark:text-slate-200"><i :class="['bi', service.down ? 'bi-stop-circle text-red-600 dark:text-red-400' : service.state === 'unknown' ? 'bi-question-circle text-amber-600 dark:text-amber-400' : 'bi-play-circle text-blue-600 dark:text-blue-400']"></i>{{ service.name }}</li></ul>
        </section>

        <section :class="[box, 'mt-3.5']">
            <h2 :class="title">{{ t('dashboard.tools') }}</h2>
            <div v-for="group in groups" :key="group.id" class="border-b border-slate-200 px-5 py-4 last:border-0 dark:border-slate-800">
                <h3 class="mb-2.5 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ group.label }}</h3>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6">
                    <Link v-for="item in group.items" :key="item.route" :href="item.href" :title="item.hint" class="flex min-w-0 items-center gap-2.5 border border-slate-200 px-3 py-2.5 text-[13px] text-slate-800 hover:border-blue-600 hover:text-blue-700 dark:border-slate-700 dark:text-slate-200 dark:hover:border-blue-400 dark:hover:text-blue-300"><i :class="['shrink-0 text-base text-slate-500 dark:text-slate-400', item.iconClass]"></i><span class="truncate">{{ item.label }}</span></Link>
                </div>
            </div>
        </section>
    </AuthenticatedLayout>
</template>
