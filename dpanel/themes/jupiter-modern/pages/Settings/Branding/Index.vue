<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { AuthenticatedLayout } = window.DPanel.layouts;
const { usePanelRoute } = window.DPanel.composables;

const props = defineProps({
    branding: { type: Object, required: true },
    scope: { type: String, default: 'server' },
});

const { t } = useI18n();
const { panelRoute } = usePanelRoute();

const form = reactive({
    panel_name: props.branding.panel_name || '',
    primary_color: props.branding.primary_color || '#4f46e5',
});
const logo = ref(null);
const preview = ref(props.branding.logo_url || '');
const busy = ref(false);
const error = ref('');
const notice = ref('');

const displayName = computed(() => form.panel_name.trim() || 'dPanel');
const accentHex = computed(() => (/^#[0-9a-fA-F]{6}$/.test(form.primary_color) ? form.primary_color : '#4f46e5'));

const pick = (event) => {
    logo.value = event.target.files?.[0] || null;
    if (logo.value) preview.value = URL.createObjectURL(logo.value);
};

const extractError = (e) => {
    const data = e?.response?.data;
    if (data?.errors) {
        const first = Object.values(data.errors).flat()[0];
        if (first) return String(first);
    }
    return data?.message || t('branding.failed');
};

const save = async (removeLogo = false) => {
    busy.value = true;
    error.value = '';
    notice.value = '';

    const body = new FormData();
    body.append('panel_name', form.panel_name.trim());
    if (form.primary_color) body.append('primary_color', form.primary_color);
    if (logo.value && !removeLogo) body.append('logo', logo.value);
    if (removeLogo) body.append('remove_logo', '1');

    try {
        const { data } = await window.axios.post(panelRoute('settings.branding.update'), body);
        notice.value = data.message;
        if (removeLogo) preview.value = '';
        logo.value = null;
        router.reload();
    } catch (e) {
        error.value = extractError(e);
    } finally {
        busy.value = false;
    }
};
</script>

<template>
    <Head :title="t('branding.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-slate-900 dark:text-white sm:text-2xl">{{ t('branding.title') }}</h1>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ scope === 'server' ? t('branding.serverHelp') : t('branding.resellerHelp') }}
                    </p>
                </div>
                <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 text-[11px] font-semibold capitalize text-indigo-700 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300">
                    <i class="bi bi-palette2"></i>{{ scope }}
                </span>
            </div>
        </template>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
            <!-- Form Card -->
            <form class="jm-card space-y-5 p-4 sm:p-6" @submit.prevent="save(false)">
                <div
                    v-if="error"
                    class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-300"
                >
                    {{ error }}
                </div>
                <div
                    v-if="notice"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300"
                >
                    {{ notice }}
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                        {{ t('branding.name') }}
                    </label>
                    <input
                        v-model="form.panel_name"
                        type="text"
                        maxlength="60"
                        placeholder="dPanel"
                        class="mt-1.5 block w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 focus:border-indigo-500 focus:bg-white focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950/60 dark:text-slate-100"
                    />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                            {{ t('branding.color') }}
                        </label>
                        <div class="mt-1.5 flex items-center gap-2.5">
                            <input
                                v-model="form.primary_color"
                                type="color"
                                class="h-10 w-12 shrink-0 cursor-pointer rounded-xl border border-slate-200 bg-transparent p-0.5 dark:border-slate-700"
                            />
                            <input
                                v-model="form.primary_color"
                                type="text"
                                placeholder="#4f46e5"
                                pattern="#[0-9a-fA-F]{6}"
                                class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-slate-100"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                            {{ t('branding.logo') }}
                        </label>
                        <input
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="mt-1.5 block w-full rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white dark:border-slate-700 dark:bg-slate-950/60 dark:text-slate-300"
                            @change="pick"
                        />
                        <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ t('branding.logoHelp') }}</p>
                    </div>
                </div>

                <div
                    v-if="preview"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-950/50"
                >
                    <img :src="preview" :alt="t('branding.logo')" class="h-10 max-w-[180px] object-contain" />
                    <button
                        type="button"
                        :disabled="busy"
                        class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-100 disabled:opacity-50 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-300"
                        @click="save(true)"
                    >
                        <i class="bi bi-trash3 mr-1"></i>{{ t('branding.removeLogo') }}
                    </button>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400">{{ t('branding.fallback') }}</p>

                <div class="flex justify-end border-t border-slate-100 pt-4 dark:border-slate-800">
                    <button
                        type="submit"
                        :disabled="busy"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-50 sm:w-auto"
                    >
                        <i class="bi bi-check2-circle"></i>
                        {{ t('branding.save') }}
                    </button>
                </div>
            </form>

            <!-- Live Jupiter Brand Preview Card -->
            <aside class="jm-card overflow-hidden">
                <div class="h-1.5 w-full" :style="{ background: accentHex }"></div>
                <div class="bg-slate-950 px-4 py-3 text-slate-100">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <img v-if="preview" :src="preview" :alt="displayName" class="h-7 max-w-[120px] object-contain" />
                            <span v-else class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-xs font-bold text-white" :style="{ background: accentHex }">
                                {{ displayName.slice(0, 1).toUpperCase() }}
                            </span>
                            <span class="truncate text-sm font-bold text-white">{{ displayName }}</span>
                        </div>
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-emerald-400"></span>
                    </div>
                </div>
                <div class="space-y-3 p-4 text-xs">
                    <p class="font-semibold uppercase tracking-wider text-slate-400">Live Preview</p>
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 dark:bg-slate-950/60">
                        <span class="text-slate-500 dark:text-slate-400">{{ t('branding.name') }}</span>
                        <span class="truncate font-semibold text-slate-900 dark:text-white">{{ displayName }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 dark:bg-slate-950/60">
                        <span class="text-slate-500 dark:text-slate-400">{{ t('branding.color') }}</span>
                        <span class="inline-flex items-center gap-1.5 font-mono font-semibold text-slate-900 dark:text-white">
                            <span class="h-3.5 w-3.5 rounded-full border border-black/10" :style="{ background: accentHex }"></span>
                            {{ accentHex }}
                        </span>
                    </div>
                </div>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
