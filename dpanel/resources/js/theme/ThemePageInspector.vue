<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { getPageOverride, themeRegistry } from './registry';
import { hasInspectorUrlFlag, setThemeInspector, themeInspectorEnabled } from './inspector';

const page = usePage();
const { t } = useI18n();

const minimized = ref(false);
const copied = ref(false);

const isAdmin = computed(() => {
    const roles = page.props?.auth?.roles;
    return Array.isArray(roles) && roles.includes('admin');
});

const visible = computed(() => {
    if (hasInspectorUrlFlag()) return true;
    return themeInspectorEnabled.value && isAdmin.value;
});

const pageName = computed(() => page.component || 'Unknown');
const activeSlug = computed(() => page.props?.theme?.slug || 'default');
const targetThemeSlug = computed(() => (activeSlug.value === 'default' ? 'my-theme' : activeSlug.value));

const isOverridden = computed(() => {
    // Access themeRegistry.status so this stays reactive on theme boot/fallback.
    if (themeRegistry.status !== 'ready') return false;
    return Boolean(getPageOverride(pageName.value));
});

const filePathHint = computed(() => `dpanel/themes/${targetThemeSlug.value}/pages/${pageName.value}.vue`);
const copyCommand = computed(() => `npm run theme:page ${targetThemeSlug.value} ${pageName.value}`);

const copyCmd = async () => {
    try {
        await navigator.clipboard.writeText(copyCommand.value);
        copied.value = true;
        window.setTimeout(() => {
            copied.value = false;
        }, 1800);
    } catch {
        window.prompt(t('appearance.inspectorCopyPrompt'), copyCommand.value);
    }
};

const closeInspector = () => {
    setThemeInspector(false);
};
</script>

<template>
    <div
        v-if="visible"
        class="fixed bottom-3 right-3 z-[90] max-w-[calc(100vw-1.5rem)] font-sans text-xs"
    >
        <!-- Minimized chip -->
        <button
            v-if="minimized"
            type="button"
            class="flex items-center gap-2 rounded-full border border-cyan-400/40 bg-slate-950/95 px-3.5 py-2 text-slate-100 shadow-xl shadow-black/40 backdrop-blur hover:border-cyan-400"
            @click="minimized = false"
        >
            <i class="bi bi-file-earmark-code text-cyan-400"></i>
            <span class="max-w-[180px] truncate font-mono text-[11px] font-semibold">{{ pageName }}</span>
        </button>

        <!-- Expanded inspector card -->
        <div
            v-else
            class="w-[340px] max-w-full overflow-hidden rounded-2xl border border-cyan-400/35 bg-slate-950/95 text-slate-100 shadow-2xl shadow-black/50 backdrop-blur"
        >
            <div class="flex items-center justify-between gap-2 border-b border-white/10 bg-slate-900/90 px-3 py-2">
                <span class="flex items-center gap-1.5 text-[11px] font-semibold text-cyan-300">
                    <i class="bi bi-file-earmark-code"></i>
                    {{ t('appearance.inspectorTitle') }}
                </span>
                <div class="flex items-center gap-1">
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                        :class="isOverridden
                            ? 'bg-emerald-500/20 text-emerald-300'
                            : 'bg-slate-700/80 text-slate-300'"
                    >
                        {{ isOverridden ? t('appearance.inspectorCustom') : t('appearance.inspectorDefault') }}
                    </span>
                    <button
                        type="button"
                        class="rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white"
                        :aria-label="t('appearance.inspectorMinimize')"
                        @click="minimized = true"
                    >
                        <i class="bi bi-dash-lg text-[11px]"></i>
                    </button>
                    <button
                        type="button"
                        class="rounded-md p-1 text-slate-400 hover:bg-white/10 hover:text-white"
                        :aria-label="t('appearance.inspectorClose')"
                        @click="closeInspector"
                    >
                        <i class="bi bi-x-lg text-[11px]"></i>
                    </button>
                </div>
            </div>

            <div class="space-y-2 p-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] text-slate-400">{{ t('appearance.inspectorPage') }}</span>
                    <code class="truncate rounded bg-white/10 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-white">{{ pageName }}</code>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] text-slate-400">{{ t('appearance.inspectorTheme') }}</span>
                    <code class="truncate font-mono text-[11px] text-cyan-300">{{ activeSlug }}</code>
                </div>

                <div class="rounded-xl border border-white/10 bg-black/40 p-2">
                    <p class="truncate font-mono text-[10px] text-slate-400">{{ filePathHint }}</p>
                    <div class="mt-1.5 flex items-center gap-1.5">
                        <code class="min-w-0 flex-1 truncate font-mono text-[11px] text-emerald-300">{{ copyCommand }}</code>
                        <button
                            type="button"
                            class="shrink-0 rounded-lg bg-cyan-500 px-2.5 py-1 text-[11px] font-semibold text-slate-950 hover:bg-cyan-400"
                            @click="copyCmd"
                        >
                            {{ copied ? t('appearance.inspectorCopied') : t('appearance.inspectorCopy') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
