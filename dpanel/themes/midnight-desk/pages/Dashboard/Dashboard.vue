<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { matches, useMenu } from '../../lib/menu';
import { useText } from '../../lib/text';
import { barTone, useUsage } from '../../lib/usage';

const { AuthenticatedLayout } = window.DPanel.layouts;
const { usePanelAuth, usePanelRoute } = window.DPanel.composables;

// dashboardStats and accountSummary arrive after the page.
const props = defineProps({
    dashboardStats: { type: Object, default: null },
    accountSummary: { type: Object, default: null },
    canViewServerUsage: { type: Boolean, default: false },
    systemMailWarning: { type: Object, default: null },
});

const { t } = useI18n();
const text = useText();
const page = usePage();
const { panelRoute } = usePanelRoute();
const { user } = usePanelAuth();
const { groups, has, page: findPage, hrefOf } = useMenu();
const { rows } = useUsage();

// --- Tools, filtered by the big search field ---
const query = ref('');
const found = computed(() => groups.value
    .map((group) => ({ ...group, label: text(group.id) }))
    .map((group) => ({ ...group, items: query.value.trim() ? group.items.filter((item) => matches({ ...item, group: group.label }, query.value)) : group.items }))
    .filter((group) => group.items.length));
const openFirst = () => {
    const first = query.value.trim() && found.value[0]?.items[0];
    if (first) router.visit(hrefOf(first));
};

// Two columns on a wide screen: each card goes under the shorter one.
const wide = window.matchMedia('(min-width: 1100px)');
const columnCount = ref(wide.matches ? 2 : 1);
const onWidth = () => { columnCount.value = wide.matches ? 2 : 1; };
onMounted(() => wide.addEventListener('change', onWidth));
onUnmounted(() => wide.removeEventListener('change', onWidth));
const columns = computed(() => {
    const list = Array.from({ length: columnCount.value }, () => ({ height: 0, groups: [] }));
    for (const group of found.value) {
        const column = list.reduce((shortest, candidate) => (candidate.height < shortest.height ? candidate : shortest));
        column.groups.push(group);
        column.height += group.items.length + 1;
    }

    return list;
});

const shortcuts = computed(() => [
    { icon: 'bi-globe2', item: findPage('websites.list') },
    { icon: 'bi-inbox', item: findPage('emails.list') },
].filter((shortcut) => shortcut.item));

const features = computed(() => [
    { id: 'wordpress', icon: 'bi-window', tone: 'blue', route: 'wordpress.index', button: 'open' },
    { id: 'templates', icon: 'bi-grid', tone: 'violet', route: 'docker.templates', button: 'browse' },
].filter((feature) => has(feature.route)));

// --- What needs attention ---
const SERVICES = { drust_gateway: 'Drust Gateway', drust_api: 'Drust API', database: 'MySQL', redis: 'Redis', mail: 'Postfix', dovecot: 'Dovecot' };
const DOWN = ['down', 'stopped', 'inactive', 'offline', 'failed'];
const alerts = computed(() => {
    const list = [];
    if (props.systemMailWarning) {
        list.push({ id: 'mail', line: props.systemMailWarning.source === 'system' ? t('dashboard.mailBroken') : t('dashboard.mailMissing'), note: t('dashboard.mailWhy'), href: panelRoute('emails.system-mail') });
    }
    if (props.canViewServerUsage) {
        for (const [key, name] of Object.entries(SERVICES)) {
            if (DOWN.includes(String(props.dashboardStats?.services?.[key]).toLowerCase())) {
                list.push({ id: key, line: text('serviceDown', { name }), href: has('monitoring.index') ? panelRoute('monitoring.index') : null });
            }
        }
    }
    for (const row of rows.value.filter((candidate) => candidate.percent >= 90)) {
        list.push({ id: `quota-${row.id}`, line: text('nearlyFull', { name: row.label, percent: row.percent }), href: has('usage.index') ? panelRoute('usage.index') : null });
    }
    if (user.value?.two_factor_enabled === false) {
        list.push({ id: '2fa', line: text('twoFactor'), href: panelRoute('profile.edit', { tab: 'two-factor' }) });
    }

    return list;
});

// --- Server ---
const percent = (used, total) => (Number(total) > 0 ? Math.min(100, Math.round((Number(used || 0) / Number(total)) * 100)) : 0);
const load = computed(() => {
    const s = props.dashboardStats;
    if (!props.canViewServerUsage || !s) return [];
    const gigabytes = (mb) => (Number(mb || 0) / 1024).toFixed(1);

    return [
        { label: t('dashboard.cpu'), percent: Math.min(100, Math.round(Number(s.cpu_load_percent || 0))), value: t('dashboard.cores', { count: s.cpu_cores ?? '—' }) },
        { label: t('dashboard.memory'), percent: percent(s.memory_used_mb, s.memory_total_mb), value: `${gigabytes(s.memory_used_mb)} / ${gigabytes(s.memory_total_mb)} GB` },
        { label: t('dashboard.disk'), percent: percent(s.disk_used_gb, s.disk_total_gb), value: `${s.disk_used_gb ?? 0} / ${s.disk_total_gb ?? 0} GB` },
    ];
});
const facts = computed(() => [
    [t('dashboard.hostname'), props.dashboardStats?.hostname],
    [t('dashboard.serverIp'), props.dashboardStats?.server_ip],
    [t('dashboard.os'), props.dashboardStats?.os],
    [t('dashboard.uptime'), props.dashboardStats?.uptime],
    [t('dashboard.lastLogin'), props.accountSummary ? (props.accountSummary.last_login_ip ?? t('dashboard.notRecorded')) : null],
]);
const services = computed(() => Object.entries(SERVICES)
    .map(([key, name]) => ({ name, state: String(props.dashboardStats?.services?.[key] ?? '').toLowerCase() }))
    .filter((service) => service.state && service.state !== 'not-installed')
    .map((service) => ({ ...service, tone: DOWN.includes(service.state) ? 'bg-red-500' : service.state === 'unknown' ? 'bg-amber-500' : 'bg-emerald-500' })));
</script>

<template>
    <Head :title="t('dashboard.title')" />

    <AuthenticatedLayout>
        <div v-if="page.props.flash?.error" role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">{{ page.props.flash.error }}</div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="flex min-w-0 items-center gap-2.5 text-sm text-slate-600 dark:text-slate-300">
                <span v-if="dashboardStats" class="truncate">{{ dashboardStats.hostname }}</span>
                <span v-else class="md-wait h-4 w-28"></span>
                <span class="md-role shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold">{{ user?.name }}</span>
            </p>
            <div class="flex flex-wrap gap-2">
                <Link v-for="{ icon, item } in shortcuts" :key="item.route" :href="hrefOf(item)" class="md-button"><i :class="['bi', icon]"></i>{{ item.label }}</Link>
                <Link v-if="has('websites.create')" :href="panelRoute('websites.create')" class="md-button is-primary"><i class="bi bi-plus-lg"></i>{{ text('addWebsite') }}</Link>
            </div>
        </div>

        <h1 class="mb-5 mt-6 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white sm:text-[32px] sm:leading-tight">{{ text('ask') }}</h1>

        <form class="md-search flex items-center gap-3 rounded-2xl border p-2 pl-5" role="search" @submit.prevent="openFirst">
            <i class="bi bi-search text-slate-500 dark:text-slate-400"></i>
            <input v-model="query" type="search" :placeholder="text('task')" :aria-label="text('task')" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-slate-900 outline-none placeholder:text-slate-500 focus:ring-0 dark:text-white dark:placeholder:text-slate-400" @keydown.esc="query = ''" />
            <button type="submit" class="md-button">{{ t('common.search') }}</button>
        </form>

        <div v-if="features.length && !query.trim()" :class="['mt-5 grid gap-4', features.length > 1 && 'lg:grid-cols-2']">
            <section v-for="feature in features" :key="feature.id" class="md-card flex items-center gap-4 p-5">
                <span :class="['md-tone h-12 w-12 shrink-0 rounded-xl text-xl', `is-${feature.tone}`]"><i :class="['bi', feature.icon]"></i></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-[15px] font-bold text-slate-900 dark:text-white">{{ text(feature.id) }}</h2>
                    <p class="mt-0.5 text-[13px] leading-snug text-slate-600 dark:text-slate-300">{{ text(`${feature.id}Text`) }}</p>
                </div>
                <Link :href="panelRoute(feature.route)" class="md-button shrink-0">{{ text(feature.button) }}</Link>
            </section>
        </div>

        <div class="mt-4 grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_336px] xl:gap-5">
            <div class="order-2 flex min-w-0 items-start gap-4 xl:order-1">
                <div v-for="(column, i) in columns" v-show="column.groups.length || i === 0" :key="i" class="min-w-0 flex-1 space-y-4">
                    <section v-for="group in column.groups" :key="group.id" class="md-card p-4">
                        <h2 class="mb-3 flex items-center gap-2.5 text-[15px] font-bold text-slate-900 dark:text-white">
                            <span :class="['md-tone h-8 w-8 rounded-[10px] text-sm', `is-${group.tone}`]"><i :class="['bi', group.icon]"></i></span>{{ group.label }}
                        </h2>
                        <div class="space-y-1.5">
                            <Link v-for="item in group.items" :key="item.route" :href="hrefOf(item)" class="md-tool block rounded-[10px] px-3 py-2.5">
                                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-50">{{ item.label }}</span>
                                <span v-if="item.hint" class="mt-0.5 block text-[13px] leading-snug text-slate-600 dark:text-slate-400">{{ item.hint }}</span>
                            </Link>
                        </div>
                    </section>
                    <p v-if="!found.length" class="md-card px-5 py-12 text-center text-sm text-slate-600 dark:text-slate-300">{{ text('nothing', { query }) }}</p>
                </div>
            </div>

            <div class="order-1 grid min-w-0 items-start gap-4 md:grid-cols-2 xl:order-2 xl:grid-cols-1">
                <section class="md-card p-5" aria-live="polite">
                    <div class="flex items-center gap-3">
                        <span :class="['md-tone h-11 w-11 shrink-0 rounded-xl text-lg', alerts.length ? 'is-amber' : 'is-green']"><i :class="['bi', alerts.length ? 'bi-exclamation-triangle' : 'bi-check2-circle']"></i></span>
                        <div class="min-w-0">
                            <h2 class="text-[15px] font-bold text-slate-900 dark:text-white">{{ alerts.length ? text(alerts.length === 1 ? 'attention' : 'attentionMany', { count: alerts.length }) : text('allGood') }}</h2>
                            <p class="text-[13px] text-slate-600 dark:text-slate-400">{{ text(alerts.length ? 'attentionText' : 'allGoodText') }}</p>
                        </div>
                    </div>
                    <ul v-if="alerts.length" class="mt-4 space-y-2">
                        <li v-for="alert in alerts" :key="alert.id" class="md-alert flex items-center gap-3 rounded-[10px] px-3 py-2.5 text-[13px]" :title="alert.note">
                            <i class="bi bi-exclamation-triangle shrink-0"></i>
                            <span class="min-w-0 flex-1 leading-snug">{{ alert.line }}</span>
                            <Link v-if="alert.href" :href="alert.href" class="shrink-0 font-semibold underline underline-offset-2">{{ text('open') }}</Link>
                        </li>
                    </ul>
                </section>

                <section class="md-card p-5">
                    <h2 class="md-line mb-1 border-b pb-4 text-[15px] font-bold text-slate-900 dark:text-white">{{ text('space') }}</h2>
                    <div v-for="row in rows" :key="row.id" class="flex items-center gap-3 py-2 text-[13px]">
                        <span class="w-24 shrink-0 truncate font-semibold text-slate-900 dark:text-slate-100">{{ row.label }}</span>
                        <span class="md-track min-w-0 flex-1"><span v-if="row.limited" :class="barTone(row.percent)" :style="{ width: `${Math.max(row.percent, 2)}%` }"></span></span>
                        <span class="shrink-0 font-mono text-xs text-slate-600 dark:text-slate-300">{{ row.value }}<template v-if="!row.limited"> ({{ t('dashboard.unlimited').toLowerCase() }})</template></span>
                    </div>
                    <template v-if="!rows.length"><div v-for="n in 5" :key="n" class="md-wait my-3 h-5"></div></template>
                </section>

                <section class="md-card p-5">
                    <h2 class="md-line mb-1 border-b pb-4 text-[15px] font-bold text-slate-900 dark:text-white">{{ text('server') }}</h2>
                    <div v-for="item in load" :key="item.label" class="py-2 text-[13px]">
                        <div class="flex justify-between gap-3"><span class="font-semibold text-slate-900 dark:text-slate-100">{{ item.label }}</span><span class="font-mono text-xs text-slate-600 dark:text-slate-300">{{ item.percent }}% · {{ item.value }}</span></div>
                        <div class="md-track mt-1.5"><span :class="barTone(item.percent)" :style="{ width: `${Math.max(item.percent, 2)}%` }"></span></div>
                    </div>
                    <dl>
                        <div v-for="[label, value] in facts" :key="label" class="flex items-center justify-between gap-4 py-2 text-[13px]">
                            <dt class="shrink-0 text-slate-600 dark:text-slate-400">{{ label }}</dt>
                            <dd v-if="value" class="truncate font-medium text-slate-900 dark:text-slate-100" :title="value">{{ value }}</dd>
                            <dd v-else class="md-wait h-4 w-24"></dd>
                        </div>
                    </dl>
                    <ul v-if="services.length" class="md-line mt-2 flex flex-wrap gap-1.5 border-t pt-4">
                        <li v-for="service in services" :key="service.name" class="md-chip flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium" :title="service.state"><span :class="['h-1.5 w-1.5 rounded-full', service.tone]"></span>{{ service.name }}</li>
                    </ul>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
