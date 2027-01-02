<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import { usePanelApi } from '@/composables/usePanelApi';
import { useColorMode } from '@/theme/composables';
import { themeInspectorEnabled, toggleThemeInspector } from '@/theme/inspector';
import { clearBrokenMark } from '@/theme/registry';
import ThemePreview from './ThemePreview.vue';

const props = defineProps({
    themes: { type: Array, default: () => [] },
    activeTheme: { type: Object, required: true },
    serverDefault: { type: String, default: 'default' },
    userSelection: { type: String, default: null },
    canManage: { type: Boolean, default: false },
    limits: { type: Object, default: () => ({ max_zip_mb: 20 }) },
});

const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);
const { colorMode, canToggle, forcedMode, setMode } = useColorMode();

const notice = ref('');
const error = ref('');
const errorLines = ref([]);
const switchingSlug = ref(null);
const busyThemeId = ref(null);

const archiveFile = ref(null);
const fileInputRef = ref(null);
const uploading = ref(false);

const deleteTarget = ref(null);
const deleting = ref(false);

const serverDefaultTheme = computed(() =>
    props.themes.find((item) => item.slug === props.serverDefault)
    || props.themes.find((item) => item.is_default)
    || { name: 'dPanel Default', slug: 'default' },
);

// An empty PHP array stands for an empty object here.
const hasDesign = (theme) => Boolean(theme.design) && Object.keys(theme.design).length > 0;
const previewDark = (theme) => (theme.color_modes?.length === 1 ? theme.color_modes[0] : colorMode.value) === 'dark';

const clearMessages = () => {
    notice.value = '';
    error.value = '';
    errorLines.value = [];
};

const extractErrors = (err, fallback) => {
    const errors = err?.response?.data?.errors;
    if (errors && typeof errors === 'object') {
        const flat = Object.values(errors).flat().filter(Boolean);
        if (flat.length > 1) {
            error.value = flat[0];
            errorLines.value = flat.slice(1);
            return;
        }
    }
    error.value = errorMessage(err, fallback);
    errorLines.value = [];
};

const exitSafeMode = () => {
    window.location.href = panelRoute('settings.appearance');
};

const selectTheme = async (slug) => {
    clearMessages();
    switchingSlug.value = slug ?? '__default__';
    try {
        await window.axios.patch(panelRoute('settings.appearance.select'), { theme: slug });
        if (slug) clearBrokenMark(slug);
        // Full reload guarantees previous theme CSS/JS is evicted from memory cleanly.
        window.location.reload();
    } catch (err) {
        extractErrors(err, t('appearance.selectFailed'));
        switchingSlug.value = null;
    }
};

const onFileChange = (event) => {
    archiveFile.value = event.target.files?.[0] || null;
};

const uploadTheme = async () => {
    clearMessages();
    if (!archiveFile.value) {
        error.value = t('appearance.selectFileFirst');
        return;
    }

    uploading.value = true;
    const body = new FormData();
    body.append('archive', archiveFile.value);

    try {
        const { data } = await window.axios.post(panelRoute('settings.appearance.themes.store'), body);
        notice.value = data.message || '';
        const installedSlug = data.theme?.slug;
        if (installedSlug) clearBrokenMark(installedSlug);
        archiveFile.value = null;
        if (fileInputRef.value) fileInputRef.value.value = '';

        if (installedSlug && installedSlug === props.activeTheme?.slug) {
            window.location.reload();
            return;
        }
        router.reload({ preserveScroll: true });
    } catch (err) {
        extractErrors(err, t('appearance.uploadFailed'));
    } finally {
        uploading.value = false;
    }
};

const setAsServerDefault = async (theme) => {
    clearMessages();
    busyThemeId.value = theme.id;
    try {
        const { data } = await window.axios.post(panelRoute('settings.appearance.themes.default', { theme: theme.id }));
        notice.value = data.message || '';
        if (props.userSelection === null) {
            window.location.reload();
            return;
        }
        router.reload({ preserveScroll: true });
    } catch (err) {
        extractErrors(err, t('appearance.actionFailed'));
    } finally {
        busyThemeId.value = null;
    }
};

const toggleThemeEnabled = async (theme) => {
    clearMessages();
    busyThemeId.value = theme.id;
    try {
        const { data } = await window.axios.put(panelRoute('settings.appearance.themes.state', { theme: theme.id }), {
            enabled: !theme.enabled,
        });
        notice.value = data.message || '';
        if (theme.slug === props.activeTheme?.slug && !data.theme?.enabled) {
            window.location.reload();
            return;
        }
        router.reload({ preserveScroll: true });
    } catch (err) {
        extractErrors(err, t('appearance.actionFailed'));
    } finally {
        busyThemeId.value = null;
    }
};

const confirmDelete = async () => {
    if (!deleteTarget.value) return;
    clearMessages();
    deleting.value = true;
    const target = deleteTarget.value;
    try {
        const { data } = await window.axios.delete(panelRoute('settings.appearance.themes.destroy', { theme: target.id }));
        deleteTarget.value = null;
        notice.value = data.message || '';
        if (target.slug === props.activeTheme?.slug) {
            window.location.reload();
            return;
        }
        router.reload({ preserveScroll: true });
    } catch (err) {
        extractErrors(err, t('appearance.actionFailed'));
        deleteTarget.value = null;
    } finally {
        deleting.value = false;
    }
};

const capabilityLabel = (cap) => {
    if (cap === 'skin') return t('appearance.capSkin');
    if (cap === 'layouts.authenticated') return t('appearance.capLayout');
    if (cap === 'layouts.admin') return t('appearance.capAdminLayout');
    if (cap === 'layouts.reseller') return t('appearance.capResellerLayout');
    if (cap === 'layouts.user') return t('appearance.capUserLayout');
    if (cap === 'layouts.guest') return t('appearance.capGuest');
    if (cap === 'layouts.legal') return t('appearance.capLegal');
    if (cap === 'pages.dashboard') return t('appearance.capDashboard');
    if (cap === 'pages.*') return t('appearance.capAllPages');
    if (cap.startsWith('pages.')) return `${t('appearance.capPage')}: ${cap.slice(6)}`;
    return cap;
};

const isActiveTheme = (theme) => props.activeTheme?.slug === theme.slug;
</script>

<template>
    <Head :title="t('appearance.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ t('appearance.title') }}</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        {{ canManage ? t('appearance.adminSubtitle') : t('appearance.subtitle') }}
                    </p>
                </div>
                <Link
                    v-if="canManage"
                    :href="panelRoute('settings.appearance.guide')"
                    class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-700 transition-colors hover:bg-indigo-100 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300 dark:hover:bg-cyan-500/20"
                >
                    <i class="bi bi-book"></i>
                    {{ t('appearance.openGuide') }}
                </Link>
            </div>
        </template>

        <div class="space-y-6">
            <!-- Safe mode notice -->
            <div
                v-if="activeTheme?.safe_mode"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <div class="flex items-start gap-2.5">
                    <i class="bi bi-shield-exclamation mt-0.5 text-base text-amber-600 dark:text-amber-400"></i>
                    <div>
                        <p class="font-semibold">{{ t('appearance.safeModeTitle') }}</p>
                        <p class="text-xs opacity-90">{{ t('appearance.safeModeText') }}</p>
                    </div>
                </div>
                <button
                    type="button"
                    class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700"
                    @click="exitSafeMode"
                >
                    {{ t('appearance.exitSafeMode') }}
                </button>
            </div>

            <!-- Feedback banners -->
            <div v-if="error" class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/60 dark:text-red-300">
                <p class="font-medium">{{ error }}</p>
                <ul v-if="errorLines.length" class="mt-1.5 list-disc space-y-0.5 pl-5 text-xs">
                    <li v-for="(line, idx) in errorLines" :key="idx">{{ line }}</li>
                </ul>
            </div>
            <div v-if="notice" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300">
                {{ notice }}
            </div>

            <!-- Color Mode + Server Default bar -->
            <div class="grid gap-4 lg:grid-cols-2">
                <!-- Color Mode -->
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800/80 dark:bg-slate-900/50">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t('appearance.colorModeTitle') }}</h2>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ t('appearance.colorModeHelp') }}</p>
                        </div>
                        <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-1 dark:border-slate-700 dark:bg-slate-800">
                            <button
                                type="button"
                                :disabled="!canToggle"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60"
                                :class="colorMode === 'light'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-700 dark:text-slate-100'
                                    : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200'"
                                @click="setMode('light')"
                            >
                                <i class="bi bi-sun"></i>
                                {{ t('appearance.lightMode') }}
                            </button>
                            <button
                                type="button"
                                :disabled="!canToggle"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60"
                                :class="colorMode === 'dark'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-700 dark:text-slate-100'
                                    : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200'"
                                @click="setMode('dark')"
                            >
                                <i class="bi bi-moon-stars"></i>
                                {{ t('appearance.darkMode') }}
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="!canToggle && forcedMode"
                        class="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-300"
                    >
                        <i class="bi bi-lock mr-1.5"></i>{{ t('appearance.colorModeLocked', { mode: forcedMode }) }}
                    </p>
                </div>

                <!-- Follow Server Default -->
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800/80 dark:bg-slate-900/50">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t('appearance.followDefaultTitle') }}</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ t('appearance.followDefaultHint', { name: serverDefaultTheme.name }) }}
                        </p>
                    </div>
                    <span
                        v-if="userSelection === null"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300"
                    >
                        <i class="bi bi-check-circle-fill"></i>
                        {{ t('appearance.followingDefault') }}
                    </span>
                    <button
                        v-else
                        type="button"
                        :disabled="switchingSlug !== null"
                        class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                        @click="selectTheme(null)"
                    >
                        {{ switchingSlug === '__default__' ? t('appearance.switching') : t('appearance.followDefaultAction') }}
                    </button>
                </div>
            </div>

            <!-- Admin-only: Live Page Inspector toggle for theme design -->
            <section
                v-if="canManage"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800/80 dark:bg-slate-900/50"
            >
                <div class="max-w-2xl">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                        <i class="bi bi-file-earmark-code mr-1.5 text-cyan-500"></i>{{ t('appearance.inspectorTitle') }}
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ t('appearance.inspectorHelp') }}
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-semibold transition-colors"
                    :class="themeInspectorEnabled
                        ? 'border-cyan-500 bg-cyan-500/15 text-cyan-700 dark:border-cyan-400/50 dark:bg-cyan-500/20 dark:text-cyan-200'
                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700'"
                    @click="toggleThemeInspector"
                >
                    <i :class="['bi', themeInspectorEnabled ? 'bi-toggle-on text-base' : 'bi-toggle-off text-base']"></i>
                    {{ themeInspectorEnabled ? t('appearance.inspectorOn') : t('appearance.inspectorOff') }}
                </button>
            </section>

            <!-- Admin-only: Upload Theme Package (.zip) -->
            <section
                v-if="canManage"
                class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm dark:border-slate-800/80 dark:bg-slate-900/50"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="max-w-2xl">
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                            <i class="bi bi-cloud-arrow-up mr-1.5 text-indigo-500"></i>{{ t('appearance.uploadTitle') }}
                        </h2>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            {{ t('appearance.uploadHelp', { maxMb: limits.max_zip_mb }) }}
                        </p>
                        <p class="mt-2 rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                            <i class="bi bi-shield-lock mr-1.5"></i>{{ t('appearance.uploadWarning') }}
                        </p>
                    </div>
                </div>

                <form class="mt-4 flex flex-wrap items-center gap-3" @submit.prevent="uploadTheme">
                    <input
                        ref="fileInputRef"
                        type="file"
                        accept=".zip,application/zip"
                        class="block max-w-md flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-indigo-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                        @change="onFileChange"
                    />
                    <button
                        type="submit"
                        :disabled="uploading || !archiveFile"
                        class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-semibold text-white transition-colors hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <i :class="['bi', uploading ? 'bi-arrow-repeat animate-spin' : 'bi-upload']"></i>
                        {{ uploading ? t('appearance.uploading') : t('appearance.uploadAction') }}
                    </button>
                </form>
            </section>

            <!-- Installed Themes Grid -->
            <section>
                <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {{ t('appearance.themesHeading') }}
                </h2>

                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <article
                        v-for="theme in themes"
                        :key="theme.id"
                        class="flex flex-col overflow-hidden rounded-2xl border bg-white shadow-sm transition-all dark:bg-slate-900/60"
                        :class="isActiveTheme(theme)
                            ? 'border-indigo-500 ring-1 ring-indigo-500/40 dark:border-indigo-400'
                            : 'border-slate-200/80 dark:border-slate-800/80'"
                    >
                        <!-- Preview thumbnail -->
                        <div class="relative aspect-[16/10] w-full overflow-hidden border-b border-slate-200/70 bg-slate-100 dark:border-slate-800 dark:bg-slate-950">
                            <img
                                v-if="theme.screenshot_url"
                                :src="theme.screenshot_url"
                                :alt="theme.name"
                                class="h-full w-full object-cover"
                            />
                            <ThemePreview v-else-if="hasDesign(theme)" :design="theme.design" :slug="theme.slug" :dark="previewDark(theme)" />
                            <div
                                v-else
                                class="flex h-full w-full flex-col items-center justify-center bg-gradient-to-br from-slate-100 via-slate-50 to-indigo-50 p-4 text-center dark:from-slate-900 dark:via-slate-950 dark:to-indigo-950/50"
                            >
                                <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-300">
                                    <i class="bi bi-brush text-xl"></i>
                                </span>
                                <span class="mt-2 text-xs font-semibold text-slate-700 dark:text-slate-300">{{ theme.name }}</span>
                                <span class="text-[11px] text-slate-400">{{ theme.slug }}</span>
                            </div>

                            <!-- Status badges -->
                            <div class="absolute left-2.5 top-2.5 flex flex-wrap gap-1.5">
                                <span
                                    v-if="isActiveTheme(theme)"
                                    class="rounded-md bg-indigo-600 px-2 py-0.5 text-[10px] font-semibold text-white shadow-sm"
                                >
                                    {{ t('appearance.active') }}
                                </span>
                                <span
                                    v-if="theme.is_default"
                                    class="rounded-md bg-emerald-600 px-2 py-0.5 text-[10px] font-semibold text-white shadow-sm"
                                >
                                    {{ t('appearance.serverDefault') }}
                                </span>
                                <span
                                    v-if="theme.is_builtin"
                                    class="rounded-md bg-slate-800/85 px-2 py-0.5 text-[10px] font-semibold text-white"
                                >
                                    {{ t('appearance.builtin') }}
                                </span>
                                <span
                                    v-if="!theme.enabled"
                                    class="rounded-md bg-amber-600 px-2 py-0.5 text-[10px] font-semibold text-white"
                                >
                                    {{ t('appearance.disabled') }}
                                </span>
                                <span
                                    v-else-if="!theme.usable"
                                    class="rounded-md bg-red-600 px-2 py-0.5 text-[10px] font-semibold text-white"
                                >
                                    {{ t('appearance.incompatible') }}
                                </span>
                            </div>
                        </div>

                        <!-- Metadata -->
                        <div class="flex flex-1 flex-col p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                        {{ theme.name }}
                                    </h3>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                        v{{ theme.version }}
                                        <span v-if="theme.author"> · {{ t('appearance.byAuthor', { author: theme.author }) }}</span>
                                    </p>
                                </div>
                                <span
                                    v-if="canManage && typeof theme.users_count === 'number'"
                                    class="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                                >
                                    {{ t('appearance.usersCount', { count: theme.users_count }) }}
                                </span>
                            </div>

                            <p v-if="theme.description" class="mt-2 line-clamp-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                                {{ theme.description }}
                            </p>

                            <!-- Capability chips -->
                            <div v-if="theme.provides?.length" class="mt-3 flex flex-wrap gap-1">
                                <span
                                    v-for="cap in theme.provides"
                                    :key="cap"
                                    class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                >
                                    {{ capabilityLabel(cap) }}
                                </span>
                            </div>

                            <!-- Admin diagnostic: last reported client error -->
                            <div
                                v-if="canManage && theme.last_error"
                                class="mt-3 rounded-xl border border-red-200 bg-red-50/80 px-2.5 py-2 text-[11px] text-red-700 dark:border-red-900/70 dark:bg-red-950/40 dark:text-red-300"
                            >
                                <p class="font-semibold">
                                    <i class="bi bi-exclamation-circle mr-1"></i>{{ t('appearance.lastError') }}
                                </p>
                                <p class="mt-0.5 break-words">{{ theme.last_error }}</p>
                            </div>

                            <!-- Actions -->
                            <div class="mt-auto pt-4">
                                <button
                                    type="button"
                                    :disabled="!theme.usable || switchingSlug !== null || (isActiveTheme(theme) && userSelection === theme.slug)"
                                    class="w-full rounded-xl px-3 py-2 text-xs font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-60"
                                    :class="isActiveTheme(theme)
                                        ? 'border border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-300'
                                        : 'bg-indigo-600 text-white hover:bg-indigo-700'"
                                    @click="selectTheme(theme.slug)"
                                >
                                    <template v-if="switchingSlug === theme.slug">{{ t('appearance.switching') }}</template>
                                    <template v-else-if="isActiveTheme(theme) && (userSelection === theme.slug || (userSelection === null && theme.is_default))">
                                        <i class="bi bi-check2 mr-1"></i>{{ t('appearance.active') }}
                                    </template>
                                    <template v-else>{{ t('appearance.useTheme') }}</template>
                                </button>

                                <!-- Admin management actions -->
                                <div v-if="canManage" class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <button
                                        v-if="!theme.is_default && theme.usable"
                                        type="button"
                                        :disabled="busyThemeId === theme.id"
                                        class="flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                        @click="setAsServerDefault(theme)"
                                    >
                                        {{ t('appearance.setServerDefault') }}
                                    </button>
                                    <button
                                        v-if="!theme.is_builtin"
                                        type="button"
                                        :disabled="busyThemeId === theme.id"
                                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                        @click="toggleThemeEnabled(theme)"
                                    >
                                        {{ theme.enabled ? t('appearance.disable') : t('appearance.enable') }}
                                    </button>
                                    <button
                                        v-if="!theme.is_builtin"
                                        type="button"
                                        :disabled="busyThemeId === theme.id"
                                        class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-[11px] font-medium text-red-700 hover:bg-red-100 disabled:opacity-50 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300 dark:hover:bg-red-950/70"
                                        @click="deleteTarget = theme"
                                    >
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            </section>
        </div>

        <!-- Delete confirmation modal -->
        <Modal :show="Boolean(deleteTarget)" maxWidth="md" @close="deleteTarget = null">
            <div class="p-6">
                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                    {{ t('appearance.deleteConfirmTitle', { name: deleteTarget?.name || '' }) }}
                </h3>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                    {{ t('appearance.deleteConfirmText') }}
                </p>
                <div class="mt-6 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                        @click="deleteTarget = null"
                    >
                        {{ t('appearance.cancel') }}
                    </button>
                    <button
                        type="button"
                        :disabled="deleting"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700 disabled:opacity-50"
                        @click="confirmDelete"
                    >
                        {{ deleting ? t('appearance.deleting') : t('appearance.confirmDelete') }}
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
