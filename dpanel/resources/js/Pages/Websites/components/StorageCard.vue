<script setup>
// Disk use of the website's folder and of its whole system user, side by side.
// Each is counted only when asked for, and lists its folders only when opened.
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { usePanelApi } from '@/composables/usePanelApi';

const SHOWN = 8;

const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);

const props = defineProps({
    website: { type: Object, required: true },
});

const part = () => ({ data: null, loading: false, error: '' });
const parts = reactive({ site: part(), user: part() });
const labels = computed(() => ({ site: t('usage.disk.card.site'), user: t('usage.disk.card.user') }));
const opened = ref(null); // the part whose folders are listed
const details = computed(() => (opened.value ? parts[opened.value].data : null));
const request = new AbortController();

const size = (bytes) => {
    let value = Math.max(0, Number(bytes) || 0);
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) { value /= 1024; unit += 1; }
    return `${unit === 0 ? value : value.toFixed(1)} ${units[unit]}`;
};
const share = (bytes) => (details.value?.bytes ? (bytes / details.value.bytes) * 100 : 0);

const calculate = async (scope) => {
    const target = parts[scope];
    target.loading = true;
    target.error = '';
    try {
        const { data } = await window.axios.get(panelRoute('websites.storage.folder', { id: props.website.id }), {
            params: { ...(scope === 'site' ? { scope } : {}), ...(target.data ? { refresh: 1 } : {}) },
            headers: { Accept: 'application/json' },
            signal: request.signal,
        });
        target.data = data;
    } catch (e) {
        if (!request.signal.aborted) target.error = errorMessage(e, t('usage.disk.failed'));
    } finally {
        target.loading = false;
    }
};

onBeforeUnmount(() => request.abort());
</script>

<template>
    <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800/80 dark:bg-slate-900/50">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">{{ t('websites.metrics.diskUsage') }}</p>

        <div class="mt-3 grid grid-cols-2 divide-x divide-slate-200/80 dark:divide-slate-800/80">
            <div v-for="(item, scope) in parts" :key="scope" class="min-w-0 first:pr-4 last:pl-4">
                <p class="truncate text-xs text-slate-500 dark:text-slate-400" :title="scope === 'user' ? website.site_owner : website.domain">
                    <i class="bi mr-1" :class="scope === 'user' ? 'bi-person' : 'bi-globe2'"></i>{{ labels[scope] }}
                </p>
                <p class="mt-1 text-xl font-bold text-slate-900 dark:text-slate-100" :class="item.loading ? 'opacity-50' : ''">{{ item.data ? size(item.data.bytes) : '—' }}</p>
                <p v-if="item.data" class="text-[11px] text-slate-400 dark:text-slate-500">{{ t('websites.metrics.files', { count: item.data.files.toLocaleString() }) }}</p>
                <p v-if="item.data && !item.data.complete" class="mt-1 text-[11px] text-amber-600 dark:text-amber-400">{{ t('usage.disk.incomplete') }}</p>
                <p v-if="item.error" class="mt-1 break-words text-xs text-red-600">{{ item.error }}</p>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 text-xs font-medium">
                    <button type="button" :disabled="item.loading" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-2.5 py-1 text-slate-700 hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800" :title="item.data ? t('usage.disk.refresh') : ''" @click="calculate(scope)">
                        <i :class="item.loading ? 'bi bi-arrow-repeat animate-spin' : item.data ? 'bi bi-arrow-clockwise' : 'bi bi-calculator'"></i>
                        <template v-if="!item.data">{{ t('usage.disk.card.calculate') }}</template>
                    </button>
                    <button v-if="item.data" type="button" class="text-emerald-700 hover:underline dark:text-emerald-300" :aria-expanded="opened === scope" @click="opened = opened === scope ? null : scope">
                        {{ t('usage.disk.open') }} <i class="bi" :class="opened === scope ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                    </button>
                </div>
            </div>
        </div>

        <div v-if="details" class="mt-4 border-t border-slate-200/80 pt-3 dark:border-slate-800/80">
            <p class="text-xs text-slate-500">
                <span class="font-medium text-slate-900 dark:text-slate-100">{{ labels[opened] }}</span> · {{ t('usage.disk.measured', { time: new Date(details.measured_at).toLocaleTimeString() }) }}
            </p>
            <ul class="mt-3 space-y-2">
                <li v-for="entry in details.entries.slice(0, SHOWN)" :key="entry.name">
                    <div class="flex items-center justify-between gap-3 text-xs">
                        <span class="min-w-0 truncate text-slate-700 dark:text-slate-300" :title="entry.name">
                            <i class="bi mr-1" :class="entry.is_dir ? 'bi-folder-fill text-amber-500' : 'bi-file-earmark text-slate-400'"></i>{{ entry.name }}
                        </span>
                        <span class="shrink-0 font-medium text-slate-900 dark:text-slate-100">{{ size(entry.bytes) }}</span>
                    </div>
                    <div class="mt-1 h-1 overflow-hidden rounded-full bg-slate-100 dark:bg-white/[0.06]">
                        <div class="h-full rounded-full bg-emerald-500" :style="{ width: `${share(entry.bytes)}%` }"></div>
                    </div>
                </li>
            </ul>
            <p v-if="details.entries.length === 0" class="mt-2 text-xs text-slate-500">{{ t('usage.disk.empty') }}</p>
            <Link :href="panelRoute('websites.storage.index', { id: website.id })" class="mt-3 inline-block text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                <i class="bi bi-folder2-open"></i> {{ t('usage.disk.card.all') }}
            </Link>
        </div>
    </div>
</template>
