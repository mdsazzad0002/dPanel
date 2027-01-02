<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useDashboardLayout } from '@/Pages/Dashboard/composables/useDashboardLayout';
import SectionCustomizer from '@/Pages/Dashboard/components/SectionCustomizer.vue';
import QuickInstall from '../../components/QuickInstall.vue';
import ToolCard from '../../components/ToolCard.vue';
import ToolIcon from '../../components/ToolIcon.vue';
import { DASHBOARD_ORDER, groupMenu } from '../../lib/groups';
import { useText } from '../../lib/text';

const { AuthenticatedLayout } = window.DPanel.layouts;
const { usePanelAuth, usePanelMenu, usePanelRoute } = window.DPanel.composables;

// dashboardStats and accountSummary arrive after the page; until then the cards show placeholders.
const props = defineProps({
    dashboardStats: { type: Object, default: null },
    accountSummary: { type: Object, default: null },
    canViewServerUsage: { type: Boolean, default: false },
    systemMailWarning: { type: Object, default: null },
});

const { t } = useI18n();
const text = useText();
const page = usePage();
const { visibleMenu, resolveItemRouteName } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const { user, roles } = usePanelAuth();

// --- Tool cards ---
const groups = computed(() => groupMenu(visibleMenu.value, resolveItemRouteName)
    .flatMap((section) => section.groups)
    .map((group) => ({ ...group, label: text(group.id), iconClass: 'bi bi-grid' }))
    .sort((a, b) => DASHBOARD_ORDER.indexOf(a.id) - DASHBOARD_ORDER.indexOf(b.id)));
const routes = computed(() => new Set(groups.value.flatMap((group) => group.items.map((item) => item.route))));
const layout = useDashboardLayout(groups, `dpanel.jupiter.layout.v1.${user.value?.id ?? 'guest'}`);

const dragging = ref(null);
const drop = (id) => {
    if (dragging.value) layout.moveTo(dragging.value, id);
    dragging.value = null;
};

// --- General information ---
const initials = computed(() => String(user.value?.name || 'U').charAt(0).toUpperCase());
const dateTime = (value) => (value ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '');
const info = computed(() => {
    const { dashboardStats: stats, accountSummary: account } = props;

    return [
        { label: t('dashboard.lastLogin'), value: account && (account.last_login_ip ?? t('dashboard.notRecorded')), note: dateTime(account?.last_login_at) },
        { label: t('dashboard.hostname'), value: stats?.hostname },
        { label: t('dashboard.serverIp'), value: stats?.server_ip, copy: true },
        { label: t('dashboard.os'), value: stats?.os },
        { label: t('dashboard.uptime'), value: stats?.uptime },
    ];
});
const copied = ref(false);
const copy = async (value) => {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 1500);
    } catch {
        // No clipboard permission: the address is still there to select.
    }
};

const percent = (used, total) => (Number(total) > 0 ? Math.min(100, Math.round((Number(used || 0) / Number(total)) * 100)) : 0);
const tone = (value) => (value >= 90 ? 'bg-red-600' : value >= 75 ? 'bg-amber-600' : 'bg-emerald-600');
const load = computed(() => {
    const s = props.dashboardStats;
    if (!props.canViewServerUsage || !s) return [];

    return [
        { label: t('dashboard.cpu'), value: Math.min(100, Math.round(Number(s.cpu_load_percent ?? 0))), note: t('dashboard.cores', { count: s.cpu_cores ?? '—' }) },
        { label: t('dashboard.memory'), value: percent(s.memory_used_mb, s.memory_total_mb), note: `${s.memory_used_mb ?? 0} / ${s.memory_total_mb ?? 0} MB` },
        { label: t('dashboard.disk'), value: percent(s.disk_used_gb, s.disk_total_gb), note: `${s.disk_used_gb ?? 0} / ${s.disk_total_gb ?? 0} GB` },
    ];
});

// --- Statistics ---
const megabytes = (value) => (Number(value || 0) >= 1024 ? `${(value / 1024).toFixed(2)} GB` : `${Number(Number(value || 0).toFixed(2))} MB`);
const statistics = computed(() => {
    const s = props.accountSummary;
    if (!s) return [];
    const row = (label, icon, used, limit, format = (value) => Number(value || 0), note = null) => ({
        label,
        icon,
        used: format(used),
        limit: limit === null || limit === undefined ? t('dashboard.unlimited') : format(limit),
        percent: limit ? percent(used, limit) : null,
        note: note ?? (limit ? t('dashboard.percentUsed', { percent: percent(used, limit) }) : t('dashboard.noLimit')),
    });

    return [
        row(t('dashboard.websites'), 'globe', s.websites_used, s.websites_limit),
        row(t('dashboard.websiteDisk'), 'disk', s.disk_used_mb, s.disk_limit_mb, megabytes),
        row(t('dashboard.databases'), 'database', s.databases_used, s.databases_limit),
        row(t('dashboard.mailboxes'), 'mail', s.mailboxes_used, s.mailboxes_limit, undefined, t('dashboard.mailStorage', { size: megabytes(s.mail_storage_mb) })),
        row(t('dashboard.bandwidth'), 'pulse', (s.bandwidth_used_gb ?? 0) * 1024, s.bandwidth_limit_gb ? s.bandwidth_limit_gb * 1024 : s.bandwidth_limit_gb, megabytes, t('dashboard.bandwidthNote', { status: s.bandwidth_status ?? '', count: s.bandwidth_requests ?? 0 })),
        ...(s.cpu_limit_percent ? [row(t('dashboard.cpu'), 'chip', s.cpu_used_percent, s.cpu_limit_percent, (value) => `${Math.round(value || 0)}%`, t('dashboard.cpuNote'))] : []),
        ...(s.memory_limit_mb ? [row(t('dashboard.memory'), 'chip', s.memory_used_mb, s.memory_limit_mb, megabytes)] : []),
    ];
});

// --- Services ---
const UP = ['running', 'active', 'online', 'mariadb', 'mysql', 'sqlite'];
const DOWN = ['down', 'stopped', 'inactive', 'offline', 'failed'];
const NAMES = { mariadb: 'MariaDB', mysql: 'MySQL', sqlite: 'SQLite', 'not-installed': 'Not installed' };
const services = computed(() => {
    const s = props.dashboardStats?.services ?? {};

    return [
        { name: 'Drust Gateway', icon: 'bolt', state: s.drust_gateway },
        { name: 'Drust API', icon: 'chip', state: s.drust_api },
        { name: 'MySQL', icon: 'database', state: s.database },
        { name: 'Redis', icon: 'redis', state: s.redis },
        { name: 'Postfix', icon: 'emails.guide', state: s.mail },
        { name: 'Dovecot', icon: 'inbox', state: s.dovecot },
    ].filter((service) => service.state).map((service) => {
        const state = String(service.state).toLowerCase();

        return { ...service, up: UP.includes(state), down: DOWN.includes(state), absent: state === 'not-installed', label: NAMES[state] ?? (['running', 'active'].includes(state) ? text('running') : service.state) };
    });
});
const installed = computed(() => services.value.filter((service) => !service.absent));
const running = computed(() => installed.value.filter((service) => service.up).length);
</script>

<template>
    <Head :title="t('dashboard.title')" />

    <AuthenticatedLayout>
        <div v-if="page.props.flash?.error" role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">{{ page.props.flash.error }}</div>

        <div class="grid items-start gap-[18px] xl:grid-cols-[minmax(0,1fr)_290px]">
            <div class="min-w-0">
                <div v-if="systemMailWarning" role="alert" class="jm-alert mb-5 flex flex-wrap items-center gap-4 rounded-xl border p-4">
                    <span class="jm-alert-icon hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg sm:flex"><ToolIcon name="mail" class="h-5 w-5" /></span>
                    <div class="min-w-0 flex-1 basis-64 text-[13px] leading-relaxed">
                        <p class="jm-alert-title font-semibold">{{ systemMailWarning.source === 'system' ? t('dashboard.mailBroken') : t('dashboard.mailMissing') }}</p>
                        <p>{{ t('dashboard.mailWhy') }}</p>
                        <p class="mt-1 text-xs opacity-85">{{ systemMailWarning.problem }}</p>
                    </div>
                    <Link :href="panelRoute('emails.system-mail')" class="jm-alert-button w-full shrink-0 rounded-lg px-3.5 py-2 text-center text-[13px] font-semibold sm:w-auto">
                        {{ systemMailWarning.source === 'system' ? t('dashboard.mailFix') : t('dashboard.mailSetUp') }}
                    </Link>
                </div>

                <div class="mb-3.5 flex items-center justify-between gap-3">
                    <h1 class="text-[21px] font-semibold tracking-tight text-slate-900 dark:text-white">{{ t('dashboard.tools') }}</h1>
                    <SectionCustomizer
                        class="jm-customizer"
                        :sections="layout.ordered.value"
                        :is-hidden="layout.isHidden"
                        :all-collapsed="layout.allCollapsed.value"
                        @set-hidden="layout.setHidden"
                        @collapse-all="layout.setAllCollapsed"
                        @reset="layout.reset"
                    />
                </div>

                <TransitionGroup tag="div" move-class="transition-transform duration-300" class="space-y-4">
                    <div
                        v-for="group in layout.visible.value"
                        :key="group.id"
                        draggable="true"
                        :class="dragging === group.id && 'opacity-40'"
                        @dragstart="dragging = group.id"
                        @dragend="dragging = null"
                        @dragover.prevent
                        @drop.prevent="drop(group.id)"
                    >
                        <ToolCard :group="group" :collapsed="layout.isCollapsed(group.id)" @toggle="layout.toggleCollapsed(group.id)" />
                    </div>
                </TransitionGroup>
                <div v-if="!layout.visible.value.length" class="jm-card px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                    <i18n-t keypath="dashboard.allHidden" scope="global"><template #customize><b>{{ t('dashboard.customize') }}</b></template></i18n-t>
                </div>
            </div>

            <div class="grid min-w-0 items-start gap-4 md:grid-cols-2 xl:grid-cols-1">
                <QuickInstall :routes="routes" />

                <section v-if="routes.has('ai-gateway.dashboard')" class="jm-ai flex items-center gap-3 rounded-xl border p-3.5">
                    <span class="jm-tile flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-blue-600 dark:text-blue-400"><ToolIcon name="sparkle" class="h-[18px] w-[18px]" /></span>
                    <span class="min-w-0 flex-1 leading-tight">
                        <span class="flex items-center gap-2 text-[13px] font-semibold text-slate-900 dark:text-white"><span class="truncate">{{ text('ai') }}</span><span class="jm-new shrink-0 rounded px-1 py-px text-[9px] font-bold uppercase">{{ text('new') }}</span></span>
                        <span class="mt-0.5 block truncate text-[11px] text-slate-600 dark:text-slate-400">{{ text('aiText') }}</span>
                    </span>
                    <Link :href="panelRoute('ai-gateway.dashboard')" class="jm-tile jm-tile-link shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-900 dark:text-slate-100">{{ text('open') }} <i class="bi bi-arrow-right text-blue-600 dark:text-blue-400"></i></Link>
                </section>

                <!-- General information -->
                <section class="jm-card overflow-hidden">
                    <h2 class="jm-rail-title jm-line border-b">{{ t('dashboard.generalInfo') }}</h2>
                    <div class="p-4">
                        <div class="jm-tile mb-2 flex items-center gap-3 rounded-lg p-2.5">
                            <span class="jm-avatar flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-sm font-semibold">{{ initials }}</span>
                            <span class="min-w-0 flex-1 leading-tight">
                                <span class="block truncate text-[13px] font-semibold text-slate-900 dark:text-white">{{ user?.name }}</span>
                                <span class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ user?.email }}</span>
                            </span>
                            <span v-if="roles[0]" class="jm-avatar shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium capitalize">{{ roles[0].replace('_', ' ') }}</span>
                        </div>
                        <dl>
                            <div v-for="row in info" :key="row.label" class="jm-row">
                                <dt>{{ row.label }}</dt>
                                <dd class="min-w-0 text-right">
                                    <span v-if="row.value" class="flex items-center justify-end gap-1.5">
                                        <span class="truncate text-[13px] font-medium text-slate-900 dark:text-slate-100" :title="row.value">{{ row.value }}</span>
                                        <button v-if="row.copy" type="button" class="text-slate-400 hover:text-blue-600" :aria-label="text(copied ? 'copied' : 'copy')" :title="text(copied ? 'copied' : 'copy')" @click="copy(row.value)"><i :class="['bi text-[11px]', copied ? 'bi-check2 text-emerald-500' : 'bi-copy']"></i></button>
                                    </span>
                                    <span v-else class="jm-wait inline-block h-3.5 w-24"></span>
                                    <span v-if="row.note" class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ row.note }}</span>
                                </dd>
                            </div>
                        </dl>

                        <template v-if="load.length">
                            <h3 class="jm-small mb-2.5 mt-4">{{ t('dashboard.serverLoad') }}</h3>
                            <div v-for="item in load" :key="item.label" class="mb-3">
                                <div class="flex justify-between gap-2 text-xs font-medium text-slate-900 dark:text-slate-100"><span>{{ item.label }}</span><span class="truncate">{{ item.value }}% · {{ item.note }}</span></div>
                                <div class="jm-track"><div :class="tone(item.value)" :style="{ width: `${item.value}%` }"></div></div>
                            </div>
                            <Link v-if="routes.has('monitoring.index')" :href="panelRoute('monitoring.index')" class="jm-link">{{ t('dashboard.viewMonitoring') }} <i class="bi bi-arrow-right"></i></Link>
                        </template>
                    </div>
                </section>

                <!-- Statistics -->
                <section class="jm-card overflow-hidden">
                    <header class="jm-line flex items-start justify-between gap-3 border-b pr-4">
                        <h2 class="jm-rail-title">{{ t('dashboard.statistics') }}<span class="mt-0.5 block text-xs font-normal text-slate-500 dark:text-slate-400">{{ accountSummary?.scope ?? '…' }}</span></h2>
                        <Link v-if="routes.has('bandwidth.index')" :href="panelRoute('bandwidth.index')" class="jm-link mt-4 shrink-0">{{ t('dashboard.bandwidth') }} <i class="bi bi-arrow-up-right"></i></Link>
                    </header>
                    <ul class="px-4 py-2">
                        <li v-for="row in statistics" :key="row.label" class="py-2">
                            <div class="flex items-center gap-2 text-[13px]">
                                <ToolIcon :name="row.icon" class="h-4 w-4 shrink-0 text-blue-600 dark:text-blue-400" />
                                <span class="min-w-0 flex-1 truncate font-medium text-slate-900 dark:text-slate-100">{{ row.label }}</span>
                                <span class="shrink-0 font-semibold text-slate-900 dark:text-white">{{ row.used }} <span class="text-[11px] font-normal text-slate-500 dark:text-slate-400">/ {{ row.limit }}</span></span>
                            </div>
                            <div v-if="row.percent !== null" class="jm-track"><div :class="tone(row.percent)" :style="{ width: `${row.percent}%` }"></div></div>
                            <p class="mt-0.5 truncate text-[11px] text-slate-500 dark:text-slate-400" :title="row.note">{{ row.note }}</p>
                        </li>
                        <template v-if="!accountSummary"><li v-for="n in 5" :key="n" class="jm-wait my-3 h-7"></li></template>
                    </ul>
                </section>

                <!-- Services -->
                <section class="jm-card overflow-hidden">
                    <header class="jm-line flex items-center gap-3 border-b">
                        <h2 class="jm-rail-title !pr-0">{{ t('dashboard.services') }}</h2>
                        <span v-if="services.length" :class="['jm-state', running === installed.length ? 'is-up' : 'is-warn']">{{ t('dashboard.running', { healthy: running, total: installed.length }) }}</span>
                    </header>
                    <ul class="px-4">
                        <li v-for="service in services" :key="service.name" class="jm-line flex items-center gap-2.5 border-b py-2.5 last:border-b-0">
                            <ToolIcon :name="service.icon" class="h-[18px] w-[18px] shrink-0 text-blue-600 dark:text-blue-400" />
                            <span class="min-w-0 flex-1 truncate text-[13px] font-medium text-slate-900 dark:text-slate-100">{{ service.name }}</span>
                            <span :class="['jm-state', service.up ? 'is-up' : service.down ? 'is-down' : service.absent ? '' : 'is-warn']">{{ service.label }}</span>
                        </li>
                        <template v-if="!dashboardStats"><li v-for="n in 6" :key="n" class="jm-wait my-3 h-5"></li></template>
                        <li v-else-if="!services.length" class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">{{ t('dashboard.noServices') }}</li>
                    </ul>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
