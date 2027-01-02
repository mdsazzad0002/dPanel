import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useDesk } from './desk';

const SERVICES = { drust_gateway: 'Drust Gateway', drust_api: 'Drust API', database: 'MySQL', redis: 'Redis', mail: 'Postfix', dovecot: 'Dovecot' };
const DOWN = ['down', 'stopped', 'inactive', 'offline', 'failed'];

const size = (mb) => (Number(mb || 0) >= 1024 ? `${Number((mb / 1024).toFixed(1))} GB` : `${Number(Number(mb || 0).toFixed(1))} MB`);
const whole = (value) => Number(value || 0).toLocaleString();
const share = (used, total) => (Number(total) > 0 ? Math.min(100, Math.round((Number(used || 0) / Number(total)) * 100)) : 0);

/** The dashboard's numbers in words and percentages. Lists are empty until the panel has sent them. */
export function useDashboard() {
    const desk = useDesk();
    const { t, text, find, panelRoute } = desk;
    const page = usePage();
    const user = computed(() => page.props.auth?.user ?? {});
    const stats = computed(() => page.props.dashboardStats ?? null);
    const summary = computed(() => page.props.accountSummary ?? null);
    const server = computed(() => page.props.canViewServerUsage === true);

    // What the account uses of its limits: { id, label, used, limit, percent, href }. `limit` is '' without one.
    const usage = computed(() => {
        const s = summary.value;
        if (!s) return [];
        const row = (id, label, used, limit, format = whole, route = 'usage.index') => {
            const limited = limit !== null && limit !== undefined;

            return { id, label, used: format(used), limit: limited ? format(limit) : '', percent: limited ? share(used, limit) : 0, href: find(route)?.href ?? null };
        };
        const gigabytes = s.bandwidth_limit_gb;

        return [
            row('websites', t('dashboard.websites'), s.websites_used, s.websites_limit, whole, 'websites.list'),
            row('mailboxes', t('dashboard.mailboxes'), s.mailboxes_used, s.mailboxes_limit, whole, 'emails.list'),
            row('databases', t('dashboard.databases'), s.databases_used, s.databases_limit, whole, 'databases.list'),
            row('disk', t('dashboard.disk'), s.disk_used_mb, s.disk_limit_mb, size),
            row('bandwidth', t('dashboard.bandwidth'), Number(s.bandwidth_used_gb || 0) * 1024, gigabytes === null || gigabytes === undefined ? null : gigabytes * 1024, size, 'bandwidth.index'),
            ...(s.memory_limit_mb ? [row('memory', t('dashboard.memory'), s.memory_used_mb, s.memory_limit_mb, size)] : []),
            ...(s.cpu_limit_percent ? [row('cpu', t('dashboard.cpu'), s.cpu_used_percent, s.cpu_limit_percent, (value) => `${Math.round(value || 0)}%`)] : []),
        ];
    });

    // CPU, memory and disk: of the server for who may see it, else of the account.
    const load = computed(() => {
        const s = stats.value;
        if (!server.value) {
            return usage.value.filter((row) => ['disk', 'bandwidth', 'memory', 'cpu'].includes(row.id)).slice(0, 3)
                .map((row) => ({ id: row.id, label: row.label, percent: row.percent, value: row.limit ? `${row.used} / ${row.limit}` : row.used }));
        }
        if (!s) return [];

        return [
            { id: 'cpu', label: t('dashboard.cpu'), percent: Math.min(100, Math.round(Number(s.cpu_load_percent || 0))), value: t('dashboard.cores', { count: s.cpu_cores ?? '—' }) },
            { id: 'memory', label: t('dashboard.memory'), percent: share(s.memory_used_mb, s.memory_total_mb), value: `${size(s.memory_used_mb)} / ${size(s.memory_total_mb)}` },
            { id: 'disk', label: t('dashboard.disk'), percent: share(s.disk_used_gb, s.disk_total_gb), value: `${s.disk_used_gb ?? 0} / ${s.disk_total_gb ?? 0} GB` },
        ];
    });

    const loadTitle = computed(() => (server.value ? t('dashboard.serverLoad') : text('usage')));

    // `value` is null while it loads.
    const facts = computed(() => [
        { id: 'hostname', label: t('dashboard.hostname'), value: stats.value?.hostname ?? null },
        { id: 'ip', label: t('dashboard.serverIp'), value: stats.value?.server_ip ?? null },
        { id: 'os', label: t('dashboard.os'), value: stats.value?.os ?? null },
        { id: 'uptime', label: t('dashboard.uptime'), value: stats.value?.uptime ?? null },
        { id: 'login', label: t('dashboard.lastLogin'), value: summary.value ? (summary.value.last_login_ip ?? t('dashboard.notRecorded')) : null },
    ]);

    const services = computed(() => Object.entries(SERVICES)
        .map(([id, name]) => ({ id, name, state: String(stats.value?.services?.[id] ?? '').toLowerCase() }))
        .filter((service) => service.state && service.state !== 'not-installed')
        .map((service) => ({ ...service, down: DOWN.includes(service.state), dot: DOWN.includes(service.state) ? 'bg-red-500' : service.state === 'unknown' ? 'bg-amber-500' : 'bg-emerald-500' })));

    const alerts = computed(() => {
        const mail = page.props.systemMailWarning;

        return [
            ...(mail ? [{ id: 'mail', line: mail.source === 'system' ? t('dashboard.mailBroken') : t('dashboard.mailMissing'), note: t('dashboard.mailWhy'), href: panelRoute('emails.system-mail') }] : []),
            ...(server.value ? services.value.filter((service) => service.down).map((service) => ({ id: service.id, line: text('serviceDown', { name: service.name }), href: find('monitoring.index')?.href })) : []),
            ...usage.value.filter((row) => row.percent >= 90).map((row) => ({ id: `quota-${row.id}`, line: text('nearlyFull', { name: row.label, percent: row.percent }), href: find('usage.index')?.href })),
            ...(user.value.two_factor_enabled === false ? [{ id: '2fa', line: text('twoFactor'), href: panelRoute('profile.edit', { tab: 'two-factor' }) }] : []),
        ];
    });

    const hour = new Date().getHours();
    const greeting = computed(() => t(hour < 12 ? 'dashboard.greetingMorning' : hour < 18 ? 'dashboard.greetingAfternoon' : 'dashboard.greetingEvening'));

    return { ...desk, user, server, usage, load, loadTitle, facts, services, alerts, greeting, error: computed(() => page.props.flash?.error ?? null) };
}
