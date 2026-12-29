<script setup>
// One system user's home. Each folder is measured when it is opened, because counting walks its files.
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { usePanelApi } from '@/composables/usePanelApi';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);

const props = defineProps({
    url: { type: String, required: true }, // answers with one folder
    owner: { type: Object, required: true }, // { name, websites: [{ id, domain }], path?: the folder to start at }
    startOpen: { type: Boolean, default: false },
});

const open = ref(false);
const path = ref(props.owner.path || '');
const folder = ref(null);
const homeBytes = ref(null);
const loading = ref(false);
const error = ref('');
let request = null;

const crumbs = computed(() => {
    const parts = path.value ? path.value.split('/') : [];
    return [{ label: props.owner.name, path: '' }, ...parts.map((label, index) => ({ label, path: parts.slice(0, index + 1).join('/') }))];
});
const fileManager = computed(() => (props.owner.websites.length
    ? panelRoute('websites.filemanager', { id: props.owner.websites[0].id, path: path.value })
    : null));

const size = (bytes) => {
    let value = Math.max(0, Number(bytes) || 0);
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) { value /= 1024; unit += 1; }
    return `${unit === 0 ? value : value.toFixed(1)} ${units[unit]}`;
};
const share = (bytes) => (folder.value?.bytes ? (bytes / folder.value.bytes) * 100 : 0);
const date = (seconds) => new Date(seconds * 1000).toLocaleDateString();

const load = async (target, refresh = false) => {
    request?.abort();
    const current = new AbortController();
    request = current;
    path.value = target;
    loading.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.get(props.url, {
            params: { path: target, ...(refresh ? { refresh: 1 } : {}) },
            headers: { Accept: 'application/json' },
            signal: current.signal,
        });
        folder.value = data;
        if (target === '') homeBytes.value = data.bytes;
    } catch (e) {
        if (current.signal.aborted) return;
        folder.value = null;
        error.value = errorMessage(e, t('usage.disk.failed'));
    } finally {
        if (request === current) loading.value = false;
    }
};
const toggle = () => {
    open.value = !open.value;
    if (open.value && !folder.value && !loading.value) load(path.value);
};
const enter = (entry) => load(path.value ? `${path.value}/${entry.name}` : entry.name);

onMounted(() => { if (props.startOpen) toggle(); });
onBeforeUnmount(() => request?.abort());
</script>

<template>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-white/10 dark:bg-slate-900">
        <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-left" :aria-expanded="open" @click="toggle">
            <i class="bi bi-hdd text-lg text-emerald-600"></i>
            <span class="min-w-0 flex-1">
                <span class="block truncate font-medium text-slate-900 dark:text-white">{{ owner.websites.map((site) => site.domain).join(', ') || owner.name }}</span>
                <span class="block truncate text-xs text-slate-500">{{ t('usage.disk.home') }}: {{ owner.name }}</span>
            </span>
            <span v-if="homeBytes !== null" class="text-sm font-semibold text-slate-900 dark:text-white">{{ size(homeBytes) }}</span>
            <i class="bi text-slate-400" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
        </button>

        <div v-if="open" class="space-y-4 border-t border-slate-100 p-4 dark:border-white/[0.06]">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <nav class="flex min-w-0 flex-wrap items-center gap-1 text-sm">
                    <template v-for="(crumb, index) in crumbs" :key="crumb.path">
                        <span v-if="index" class="text-slate-400">/</span>
                        <span v-if="index === crumbs.length - 1" class="break-all font-medium text-slate-900 dark:text-white">{{ crumb.label }}</span>
                        <button v-else type="button" class="break-all text-emerald-700 hover:underline dark:text-emerald-300" @click="load(crumb.path)">{{ crumb.label }}</button>
                    </template>
                </nav>
                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <span v-if="folder && !loading" class="text-slate-500">{{ t('usage.disk.measured', { time: new Date(folder.measured_at).toLocaleTimeString() }) }}</span>
                    <button type="button" :disabled="loading" class="font-medium text-emerald-700 hover:underline disabled:opacity-50 dark:text-emerald-300" @click="load(path, true)">
                        <i class="bi bi-arrow-clockwise"></i> {{ t('usage.disk.refresh') }}
                    </button>
                    <Link v-if="fileManager" :href="fileManager" class="font-medium text-emerald-700 hover:underline dark:text-emerald-300">
                        <i class="bi bi-folder2-open"></i> {{ t('usage.disk.fileManager') }}
                    </Link>
                </div>
            </div>

            <p v-if="loading" class="py-8 text-center text-sm text-slate-500">{{ t('usage.disk.loading') }}</p>
            <p v-else-if="error" class="text-sm text-red-600">{{ error }}</p>
            <template v-else-if="folder">
                <p v-if="!folder.complete" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                    {{ t('usage.disk.incomplete') }}
                </p>

                <div>
                    <h2 class="mb-2 text-sm font-semibold text-slate-900 dark:text-white">{{ t('usage.disk.folders') }} · {{ size(folder.bytes) }}</h2>
                    <p v-if="folder.entries.length === 0" class="text-sm text-slate-500">{{ t('usage.disk.empty') }}</p>
                    <div v-else class="max-h-[32rem] overflow-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="py-2 pr-4">{{ t('usage.disk.name') }}</th>
                                    <th class="px-4 py-2 text-right">{{ t('usage.disk.size') }}</th>
                                    <th class="px-4 py-2">{{ t('usage.disk.share') }}</th>
                                    <th class="px-4 py-2 text-right">{{ t('usage.disk.files') }}</th>
                                    <th class="py-2 pl-4 text-right">{{ t('usage.disk.modified') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                <tr v-for="entry in folder.entries" :key="entry.name">
                                    <td class="py-2 pr-4">
                                        <button v-if="entry.is_dir" type="button" class="break-all text-left font-medium text-emerald-700 hover:underline dark:text-emerald-300" @click="enter(entry)">
                                            <i class="bi bi-folder-fill mr-1 text-amber-500"></i>{{ entry.name }}
                                        </button>
                                        <span v-else class="break-all"><i class="bi bi-file-earmark mr-1 text-slate-400"></i>{{ entry.name }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2 text-right font-medium text-slate-900 dark:text-white">{{ size(entry.bytes) }}</td>
                                    <td class="px-4 py-2">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100 dark:bg-white/[0.06]">
                                                <div class="h-full rounded-full bg-emerald-500" :style="{ width: `${share(entry.bytes)}%` }"></div>
                                            </div>
                                            <span class="text-xs text-slate-500">{{ share(entry.bytes).toFixed(1) }}%</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2 text-right text-slate-500">{{ entry.files.toLocaleString() }}</td>
                                    <td class="whitespace-nowrap py-2 pl-4 text-right text-slate-500">{{ date(entry.modified_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="folder.hidden_entries" class="mt-2 text-xs text-slate-500">{{ t('usage.disk.hidden', { count: folder.hidden_entries }) }} ({{ size(folder.hidden_bytes) }})</p>
                </div>

                <div>
                    <h2 class="mb-2 text-sm font-semibold text-slate-900 dark:text-white">{{ t('usage.disk.largest') }}</h2>
                    <p v-if="folder.largest_files.length === 0" class="text-sm text-slate-500">{{ t('usage.disk.noFiles') }}</p>
                    <ul v-else class="divide-y divide-slate-100 text-sm dark:divide-white/[0.06]">
                        <li v-for="file in folder.largest_files" :key="file.path" class="flex items-center justify-between gap-4 py-1.5">
                            <span class="min-w-0 break-all">{{ file.path }}</span>
                            <span class="whitespace-nowrap text-slate-500"><span class="font-medium text-slate-900 dark:text-white">{{ size(file.bytes) }}</span> · {{ date(file.modified_at) }}</span>
                        </li>
                    </ul>
                </div>
            </template>
        </div>
    </section>
</template>
