<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { AuthenticatedLayout } = window.DPanel.layouts;

const props = defineProps({
    dashboardStats: { type: Object, default: null },
    accountSummary: { type: Object, default: null },
    canViewServerUsage: { type: Boolean, default: false },
    systemMailWarning: { type: Object, default: null },
});

const { t } = useI18n();
const { usePanelMenu, usePanelRoute, usePanelAuth } = window.DPanel.composables;
const { visibleMenu, sectionLabel, resolveItemRouteName } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const { user, roles } = usePanelAuth();

const filterQuery = ref('');
const collapsedSections = ref({});

const greeting = computed(() => {
    const hour = new Date().getHours();
    if (hour < 12) return t('dashboard.greetingMorning');
    if (hour < 18) return t('dashboard.greetingAfternoon');
    return t('dashboard.greetingEvening');
});

const SECTION_ACCENTS = {
    Websites: {
        icon: 'bi-globe2',
        badge: 'bg-cyan-100 text-cyan-700 dark:bg-cyan-950/80 dark:text-cyan-300',
        tileIcon: 'bg-cyan-100/90 text-cyan-700 dark:bg-cyan-950/90 dark:text-cyan-300',
    },
    Email: {
        icon: 'bi-envelope-at',
        badge: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300',
        tileIcon: 'bg-indigo-100/90 text-indigo-700 dark:bg-indigo-950/90 dark:text-indigo-300',
    },
    Databases: {
        icon: 'bi-database',
        badge: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/80 dark:text-emerald-300',
        tileIcon: 'bg-emerald-100/90 text-emerald-700 dark:bg-emerald-950/90 dark:text-emerald-300',
    },
    Domains: {
        icon: 'bi-diagram-3',
        badge: 'bg-sky-100 text-sky-700 dark:bg-sky-950/80 dark:text-sky-300',
        tileIcon: 'bg-sky-100/90 text-sky-700 dark:bg-sky-950/90 dark:text-sky-300',
    },
    Security: {
        icon: 'bi-shield-check',
        badge: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/80 dark:text-emerald-300',
        tileIcon: 'bg-emerald-100/90 text-emerald-700 dark:bg-emerald-950/90 dark:text-emerald-300',
    },
    System: {
        icon: 'bi-sliders',
        badge: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300',
        tileIcon: 'bg-indigo-100/90 text-indigo-700 dark:bg-indigo-950/90 dark:text-indigo-300',
    },
};

const accentFor = (section) => SECTION_ACCENTS[section] || {
    icon: 'bi-grid-1x2',
    badge: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300',
    tileIcon: 'bg-cyan-100/80 text-cyan-700 dark:bg-indigo-950/80 dark:text-cyan-300',
};

const toolSections = computed(() => {
    const query = filterQuery.value.trim().toLowerCase();
    const groups = new Map();

    for (const item of visibleMenu.value) {
        const key = item.section || 'General';
        const candidates = item.children?.length
            ? item.children.map((child) => ({
                label: child.label,
                hint: child.hint || '',
                iconClass: child.iconClass || item.iconClass || 'bi bi-grid',
                routeName: child.routeName,
                routeParams: child.routeParams || {},
            }))
            : (resolveItemRouteName(item) ? [{
                label: item.label,
                hint: item.hint || '',
                iconClass: item.iconClass || 'bi bi-grid',
                routeName: resolveItemRouteName(item),
                routeParams: item.routeParams || {},
            }] : []);

        const matched = candidates.filter((entry) => {
            if (!entry.routeName || entry.routeName === 'dashboard') return false;
            if (!query) return true;
            return `${entry.label} ${entry.hint} ${key}`.toLowerCase().includes(query);
        });

        if (!matched.length) continue;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(...matched);
    }

    return Array.from(groups.entries()).map(([section, items]) => ({
        section,
        title: sectionLabel(section),
        accent: accentFor(section),
        items,
    }));
});

const toggleSection = (section) => {
    collapsedSections.value[section] = !collapsedSections.value[section];
};

const expandAll = () => {
    collapsedSections.value = {};
};

const collapseAll = () => {
    const next = {};
    for (const group of toolSections.value) {
        next[group.section] = true;
    }
    collapsedSections.value = next;
};

const pct = (used, limit) => {
    const u = Number(used ?? 0);
    const l = Number(limit ?? 0);
    if (!Number.isFinite(u) || !Number.isFinite(l) || l <= 0) return null;
    return Math.min(100, Math.max(0, Math.round((u / l) * 100)));
};

const barClass = (percent) => {
    if (percent === null) return 'bg-cyan-500';
    if (percent >= 85) return 'bg-rose-500';
    if (percent >= 65) return 'bg-amber-500';
    return 'bg-gradient-to-r from-indigo-500 to-cyan-400';
};

const formatMb = (mb) => {
    const n = Number(mb ?? 0);
    if (!Number.isFinite(n) || n <= 0) return '0 MB';
    return n >= 1024 ? `${(n / 1024).toFixed(1)} GB` : `${Math.round(n)} MB`;
};

const formatGb = (gb) => {
    const n = Number(gb ?? 0);
    if (!Number.isFinite(n) || n <= 0) return '0 GB';
    return n < 0.01 ? `${(n * 1024).toFixed(1)} MB` : `${n.toFixed(2)} GB`;
};

const statRows = computed(() => {
    const s = props.accountSummary;
    if (!s) return [];
    return [
        {
            label: t('dashboard.websites'),
            value: s.websites_limit ? `${s.websites_used ?? 0} / ${s.websites_limit}` : `${s.websites_used ?? 0}`,
            percent: pct(s.websites_used, s.websites_limit),
        },
        {
            label: t('dashboard.databases'),
            value: s.databases_limit ? `${s.databases_used ?? 0} / ${s.databases_limit}` : `${s.databases_used ?? 0}`,
            percent: pct(s.databases_used, s.databases_limit),
        },
        {
            label: t('dashboard.mailboxes'),
            value: s.mailboxes_limit ? `${s.mailboxes_used ?? 0} / ${s.mailboxes_limit}` : `${s.mailboxes_used ?? 0}`,
            percent: pct(s.mailboxes_used, s.mailboxes_limit),
        },
        {
            label: t('dashboard.websiteDisk'),
            value: s.disk_limit_mb ? `${formatMb(s.disk_used_mb)} / ${formatMb(s.disk_limit_mb)}` : formatMb(s.disk_used_mb),
            percent: pct(s.disk_used_mb, s.disk_limit_mb),
        },
        {
            label: t('dashboard.bandwidth'),
            value: s.bandwidth_limit_gb ? `${formatGb(s.bandwidth_used_gb)} / ${s.bandwidth_limit_gb} GB` : formatGb(s.bandwidth_used_gb),
            percent: pct(s.bandwidth_used_gb, s.bandwidth_limit_gb),
        },
    ];
});

const serverBars = computed(() => {
    const d = props.dashboardStats;
    if (!props.canViewServerUsage || !d) return [];
    const memPct = pct(d.memory_used_mb, d.memory_total_mb);
    const diskPct = pct(d.disk_used_gb, d.disk_total_gb);
    const cpuPct = d.cpu_load_percent != null ? Math.min(100, Math.round(Number(d.cpu_load_percent))) : null;
    return [
        cpuPct !== null ? { label: t('dashboard.cpu'), value: `${cpuPct}%`, percent: cpuPct } : null,
        memPct !== null ? { label: t('dashboard.memory'), value: `${formatMb(d.memory_used_mb)} / ${formatMb(d.memory_total_mb)}`, percent: memPct } : null,
        diskPct !== null ? { label: t('dashboard.disk'), value: `${d.disk_used_gb} / ${d.disk_total_gb} GB`, percent: diskPct } : null,
    ].filter(Boolean);
});

const serviceEntries = computed(() => {
    const services = props.dashboardStats?.services;
    if (!services || typeof services !== 'object') return [];
    return Object.entries(services).map(([key, status]) => {
        const norm = String(status || 'unknown').toLowerCase();
        const ok = ['running', 'active', 'online', 'sqlite', 'mariadb', 'mysql', 'ok'].includes(norm);
        return { key, status: norm, ok };
    });
});
</script>

<template>
    <Head :title="t('dashboard.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-3.5 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="truncate text-xl font-bold tracking-tight text-slate-900 dark:text-white sm:text-2xl">
                            {{ greeting }}, {{ user?.name || t('dashboard.user') }}
                        </h1>
                        <span class="hidden rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300 sm:inline-flex">
                            <i class="bi bi-circle-fill mr-1.5 text-[7px] text-emerald-500"></i>{{ t('dashboard.online') }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        {{ t('dashboard.tools') }} · {{ roles[0] || t('dashboard.user') }}
                    </p>
                </div>

                <!-- Filter & collapse controls -->
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div class="relative w-full sm:w-64">
                        <i class="bi bi-funnel absolute left-3 top-1/2 -translate-y-1/2 text-xs text-indigo-500 dark:text-cyan-400"></i>
                        <input
                            v-model="filterQuery"
                            type="search"
                            :placeholder="t('layout.searchPlaceholder')"
                            class="w-full rounded-xl border border-slate-200 bg-white py-2 pl-8 pr-3 text-xs text-slate-900 shadow-sm focus:border-indigo-400 focus:ring-indigo-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-2 sm:flex">
                        <button
                            type="button"
                            class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-center text-xs font-medium text-slate-600 hover:border-indigo-300 hover:text-indigo-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-cyan-500/50 dark:hover:text-cyan-300"
                            @click="expandAll"
                        >
                            {{ t('dashboard.expandAll') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-center text-xs font-medium text-slate-600 hover:border-indigo-300 hover:text-indigo-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-cyan-500/50 dark:hover:text-cyan-300"
                            @click="collapseAll"
                        >
                            {{ t('dashboard.collapseAll') }}
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Admin System Mail Warning -->
        <div
            v-if="systemMailWarning"
            class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-800/80 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <div class="flex items-start gap-2.5">
                <i class="bi bi-exclamation-triangle-fill mt-0.5 text-sm text-amber-500"></i>
                <div>
                    <p class="font-semibold">{{ t('dashboard.mailBroken') }}</p>
                    <p class="mt-0.5 opacity-90">{{ systemMailWarning.problem }}</p>
                </div>
            </div>
            <Link
                :href="panelRoute('emails.system-mail')"
                class="rounded-lg bg-amber-600 px-3 py-1.5 font-semibold text-white hover:bg-amber-700"
            >
                {{ t('dashboard.mailFix') }}
            </Link>
        </div>

        <!-- 2-Column cPanel Jupiter Grid -->
        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
            <!-- Left: Collapsible Icon-Grid Tool Categories -->
            <div class="space-y-5">
                <section
                    v-for="group in toolSections"
                    :key="group.section"
                    class="jm-card overflow-hidden"
                >
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-3 border-b border-slate-200/70 px-5 py-3.5 text-left transition-colors hover:bg-slate-50/70 dark:border-slate-800/80 dark:hover:bg-slate-800/30"
                        @click="toggleSection(group.section)"
                    >
                        <span class="flex items-center gap-2.5">
                            <span :class="['inline-flex h-7 w-7 items-center justify-center rounded-lg text-sm', group.accent.badge]">
                                <i :class="['bi', group.accent.icon]"></i>
                            </span>
                            <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ group.title }}</span>
                        </span>
                        <span class="flex items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                {{ group.items.length }}
                            </span>
                            <i
                                :class="[
                                    'bi bi-chevron-up text-xs text-slate-400 transition-transform duration-200',
                                    collapsedSections[group.section] ? 'rotate-180' : '',
                                ]"
                            ></i>
                        </span>
                    </button>

                    <div
                        v-show="!collapsedSections[group.section]"
                        class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <Link
                            v-for="item in group.items"
                            :key="`${group.section}-${item.routeName}-${item.label}`"
                            :href="panelRoute(item.routeName, item.routeParams)"
                            class="jm-tile group flex items-center gap-3 rounded-xl p-3"
                        >
                            <span :class="['inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-transform group-hover:scale-105', group.accent.tileIcon]">
                                <i :class="['text-lg', item.iconClass]"></i>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-xs font-semibold text-slate-900 group-hover:text-indigo-700 dark:text-slate-100 dark:group-hover:text-cyan-300">
                                    {{ item.label }}
                                </span>
                                <span v-if="item.hint" class="mt-0.5 block truncate text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ item.hint }}
                                </span>
                            </span>
                        </Link>
                    </div>
                </section>

                <div v-if="!toolSections.length" class="jm-card p-10 text-center text-sm text-slate-500 dark:text-slate-400">
                    <i class="bi bi-search block text-2xl opacity-50"></i>
                    <p class="mt-2">{{ t('layout.noResults') }}</p>
                </div>
            </div>

            <!-- Right Rail: Jupiter General Information + Statistics + Services -->
            <aside class="space-y-5 xl:sticky xl:top-20">
                <!-- General Information -->
                <div class="jm-card p-5">
                    <h2 class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                        <i class="bi bi-info-circle text-cyan-500"></i>
                        {{ t('dashboard.generalInfo') }}
                    </h2>
                    <dl class="mt-4 divide-y divide-slate-100 text-xs dark:divide-slate-800/80">
                        <div class="flex items-center justify-between gap-2 py-2">
                            <dt class="text-slate-500 dark:text-slate-400">{{ t('dashboard.user') }}</dt>
                            <dd class="truncate font-semibold text-slate-900 dark:text-slate-100">{{ user?.name || '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2 py-2">
                            <dt class="text-slate-500 dark:text-slate-400">{{ t('dashboard.hostname') }}</dt>
                            <dd class="truncate font-mono text-[11px] text-slate-800 dark:text-slate-200">{{ dashboardStats?.hostname || '…' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2 py-2">
                            <dt class="text-slate-500 dark:text-slate-400">{{ t('dashboard.serverIp') }}</dt>
                            <dd class="font-mono text-[11px] text-cyan-700 dark:text-cyan-300">{{ dashboardStats?.server_ip || '…' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2 py-2">
                            <dt class="text-slate-500 dark:text-slate-400">{{ t('dashboard.os') }}</dt>
                            <dd class="truncate text-slate-700 dark:text-slate-300">{{ dashboardStats?.os || '…' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2 py-2">
                            <dt class="text-slate-500 dark:text-slate-400">{{ t('dashboard.uptime') }}</dt>
                            <dd class="text-slate-700 dark:text-slate-300">{{ dashboardStats?.uptime || '…' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2 py-2">
                            <dt class="text-slate-500 dark:text-slate-400">{{ t('dashboard.lastLogin') }}</dt>
                            <dd class="font-mono text-[11px] text-slate-700 dark:text-slate-300">{{ accountSummary?.last_login_ip || t('dashboard.notRecorded') }}</dd>
                        </div>
                    </dl>
                </div>

                <!-- Account Statistics -->
                <div class="jm-card p-5">
                    <h2 class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                        <i class="bi bi-bar-chart-line text-indigo-500"></i>
                        {{ t('dashboard.statistics') }}
                    </h2>

                    <div v-if="statRows.length" class="mt-4 space-y-3.5">
                        <div v-for="row in statRows" :key="row.label">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-600 dark:text-slate-300">{{ row.label }}</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100">{{ row.value }}</span>
                            </div>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div
                                    :class="['h-full rounded-full transition-all', barClass(row.percent)]"
                                    :style="{ width: `${row.percent !== null ? Math.max(row.percent, 4) : 18}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="mt-4 space-y-2.5">
                        <div v-for="n in 4" :key="n" class="h-6 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                </div>

                <!-- Admin Server Load & Services -->
                <div v-if="canViewServerUsage" class="jm-card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                            <i class="bi bi-activity text-emerald-500"></i>
                            {{ t('dashboard.serverLoad') }}
                        </h2>
                        <Link
                            v-if="route().has('monitoring.index')"
                            :href="panelRoute('monitoring.index')"
                            class="text-[11px] font-medium text-indigo-600 hover:underline dark:text-cyan-400"
                        >
                            {{ t('dashboard.viewMonitoring') }}
                        </Link>
                    </div>

                    <div v-if="serverBars.length" class="mt-4 space-y-3">
                        <div v-for="bar in serverBars" :key="bar.label">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-600 dark:text-slate-300">{{ bar.label }}</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100">{{ bar.value }}</span>
                            </div>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div
                                    :class="['h-full rounded-full', barClass(bar.percent)]"
                                    :style="{ width: `${Math.max(bar.percent, 3)}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <div v-if="serviceEntries.length" class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ t('dashboard.services') }}</p>
                        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                            <div
                                v-for="svc in serviceEntries"
                                :key="svc.key"
                                class="flex items-center gap-1.5 rounded-lg bg-slate-50 px-2 py-1 dark:bg-slate-950/60"
                            >
                                <span :class="['h-2 w-2 shrink-0 rounded-full', svc.ok ? 'bg-emerald-500' : 'bg-amber-500']"></span>
                                <span class="truncate capitalize text-slate-700 dark:text-slate-300">{{ svc.key.replace(/_/g, ' ') }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
