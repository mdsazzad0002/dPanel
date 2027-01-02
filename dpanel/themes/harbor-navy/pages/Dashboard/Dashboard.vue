<script setup>
import { computed } from 'vue';
import { Head, Link, useRemember } from '@inertiajs/vue3';
import { filterGroups, TONES } from '@kit/desk';
import { useDashboard } from '@kit/dashboard';
import DashboardAlerts from '@kit/DashboardAlerts.vue';
import MeterBar from '@kit/MeterBar.vue';

// Tools in panels that fold, and the account's facts in tables on the right.
const { AuthenticatedLayout } = window.DPanel.layouts;
const { t, text, groups, usage, load, loadTitle, facts, services, alerts, error, user } = useDashboard();

const query = useRemember('', 'harbor.query');
const closed = useRemember([], 'harbor.closed');
const shown = computed(() => filterGroups(groups.value, query.value));
const isOpen = (id) => query.value.trim() !== '' || !closed.value.includes(id);
const toggle = (id) => { closed.value = closed.value.includes(id) ? closed.value.filter((other) => other !== id) : [...closed.value, id]; };
const table = 'overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
const title = 'border-b border-slate-200 bg-slate-50 px-4 py-3 text-base font-bold text-slate-900 dark:border-slate-800 dark:bg-slate-800/50 dark:text-white';
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header><h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ t('dashboard.tools') }}</h1></template>
        <DashboardAlerts :alerts="alerts" :error="error" />

        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
            <div class="min-w-0 space-y-4">
                <label class="flex items-center gap-3 rounded-lg border border-slate-300 bg-white px-4 py-3 focus-within:border-blue-500 dark:border-slate-700 dark:bg-slate-900">
                    <i class="bi bi-search text-slate-500 dark:text-slate-400"></i>
                    <input v-model="query" type="search" :placeholder="text('findTool')" :aria-label="text('findTool')" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 placeholder:text-slate-500 focus:ring-0 dark:text-white dark:placeholder:text-slate-400" />
                </label>
                <section v-for="group in shown" :key="group.id" :class="table">
                    <button type="button" :aria-expanded="isOpen(group.id)" class="flex w-full items-center justify-between bg-slate-50 px-4 py-3 text-left text-base font-bold text-slate-900 dark:bg-slate-800/50 dark:text-white" @click="toggle(group.id)">
                        {{ group.label }}<i :class="['bi text-sm text-slate-500 dark:text-slate-400', isOpen(group.id) ? 'bi-chevron-up' : 'bi-chevron-down']"></i>
                    </button>
                    <div v-if="isOpen(group.id)" class="grid gap-x-3 border-t border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-2 lg:grid-cols-3">
                        <Link v-for="item in group.items" :key="item.route" :href="item.href" :title="item.hint" class="flex items-center gap-3.5 rounded-md px-2 py-2.5 text-sm font-medium text-blue-700 hover:bg-slate-100 dark:text-blue-300 dark:hover:bg-slate-800">
                            <i :class="['w-8 text-center text-[26px] leading-none', item.iconClass, TONES[group.tone].ink]"></i><span class="min-w-0">{{ item.label }}</span>
                        </Link>
                    </div>
                </section>
                <p v-if="!shown.length" :class="[table, 'px-4 py-10 text-center text-sm text-slate-600 dark:text-slate-300']">{{ text('nothing', { query }) }}</p>
            </div>

            <aside class="grid min-w-0 items-start gap-5 md:grid-cols-2 xl:grid-cols-1">
                <section :class="table">
                    <h2 :class="title">{{ t('dashboard.generalInfo') }}</h2>
                    <dl class="text-sm">
                        <div class="px-4 py-2.5"><dt class="text-xs text-slate-500 dark:text-slate-400">{{ t('dashboard.user') }}</dt><dd class="font-semibold text-slate-900 dark:text-white">{{ user.name }}</dd></div>
                        <div v-for="(fact, i) in facts" :key="fact.id" :class="['px-4 py-2.5', i % 2 === 0 && 'bg-slate-50 dark:bg-slate-800/40']">
                            <dt class="text-xs text-slate-500 dark:text-slate-400">{{ fact.label }}</dt>
                            <dd v-if="fact.value" class="truncate font-semibold text-slate-900 dark:text-white" :title="fact.value">{{ fact.value }}</dd>
                            <dd v-else class="mt-1 h-4 w-32 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></dd>
                        </div>
                    </dl>
                </section>
                <section :class="table">
                    <h2 :class="title">{{ t('dashboard.statistics') }}</h2>
                    <div v-for="row in usage" :key="row.id" class="border-b border-slate-100 px-4 py-2.5 text-sm last:border-0 dark:border-slate-800">
                        <p class="text-slate-600 dark:text-slate-300">{{ row.label }}</p>
                        <p class="font-semibold text-slate-900 dark:text-white">{{ row.used }} / {{ row.limit || '∞' }}<span v-if="row.limit" class="font-normal text-slate-500 dark:text-slate-400"> ({{ row.percent }}%)</span></p>
                        <MeterBar v-if="row.limit" :percent="row.percent" class="mt-1.5" />
                    </div>
                    <div v-if="!usage.length" class="m-4 h-40 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></div>
                </section>
                <section v-if="services.length" :class="table">
                    <h2 :class="title">{{ loadTitle }}</h2>
                    <div v-for="item in load" :key="item.id" class="px-4 pt-3 text-sm"><p class="flex justify-between gap-3 text-slate-600 dark:text-slate-300">{{ item.label }}<span class="font-semibold text-slate-900 dark:text-white">{{ item.percent }}%</span></p><MeterBar :percent="item.percent" class="mt-1.5" /></div>
                    <ul class="grid grid-cols-2 gap-2 p-4 text-xs text-slate-700 dark:text-slate-300"><li v-for="service in services" :key="service.id" class="flex items-center gap-2"><span :class="['h-2 w-2 rounded-full', service.dot]"></span>{{ service.name }}</li></ul>
                </section>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
