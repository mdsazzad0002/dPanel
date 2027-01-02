import { computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const size = (mb) => (Number(mb || 0) >= 1024 ? `${(mb / 1024).toFixed(1)} GB` : `${Number(Number(mb || 0).toFixed(1))} MB`);
const whole = (value) => Number(value || 0).toLocaleString();

/**
 * What the account uses, for the sidebar and the dashboard.
 * Only the dashboard gets these numbers from the panel, so the last ones are kept for this browser tab.
 */
export function useUsage() {
    const { t } = useI18n();
    const page = usePage();
    const key = computed(() => `md.usage.${page.props.auth?.user?.id ?? 0}`);

    const stored = () => {
        try {
            return JSON.parse(sessionStorage.getItem(key.value));
        } catch {
            return null;
        }
    };
    watch(() => page.props.accountSummary, (summary) => {
        if (!summary) return;
        try {
            sessionStorage.setItem(key.value, JSON.stringify(summary));
        } catch {
            // Storage is off: the sidebar shows the numbers on the dashboard only.
        }
    }, { immediate: true });
    const summary = computed(() => page.props.accountSummary ?? stored());

    const rows = computed(() => {
        const s = summary.value;
        if (!s) return [];
        const row = (id, label, used, limit, format = whole) => {
            const limited = limit !== null && limit !== undefined;

            return {
                id,
                label,
                value: limited ? `${format(used)} / ${format(limit)}` : format(used),
                limited,
                percent: limited && Number(limit) > 0 ? Math.min(100, Math.round((Number(used || 0) / Number(limit)) * 100)) : 0,
            };
        };

        return [
            row('disk', t('dashboard.disk'), s.disk_used_mb, s.disk_limit_mb, size),
            row('websites', t('dashboard.websites'), s.websites_used, s.websites_limit),
            row('mailboxes', t('dashboard.mailboxes'), s.mailboxes_used, s.mailboxes_limit),
            row('databases', t('dashboard.databases'), s.databases_used, s.databases_limit),
            row('bandwidth', t('dashboard.bandwidth'), Number(s.bandwidth_used_gb || 0) * 1024, s.bandwidth_limit_gb === null || s.bandwidth_limit_gb === undefined ? null : s.bandwidth_limit_gb * 1024, size),
            ...(s.memory_limit_mb ? [row('memory', t('dashboard.memory'), s.memory_used_mb, s.memory_limit_mb, size)] : []),
            ...(s.cpu_limit_percent ? [row('cpu', t('dashboard.cpu'), s.cpu_used_percent, s.cpu_limit_percent, (value) => `${Math.round(value || 0)}%`)] : []),
        ];
    });

    return { summary, rows };
}

export const barTone = (percent) => (percent >= 90 ? 'is-full' : percent >= 75 ? 'is-high' : '');
