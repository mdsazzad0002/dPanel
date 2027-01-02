<script setup>
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { usePanelRoute } from '@/theme/composables';

// Top bar shortcut to Settings -> Appearance, where the theme is changed.
const { t } = useI18n();
const { panelRoute, isRouteActive } = usePanelRoute();
</script>

<template>
    <Link
        v-if="route().has('settings.appearance')"
        :href="panelRoute('settings.appearance')"
        class="h-9 w-9 shrink-0 items-center justify-center rounded-lg border transition-all"
        :class="isRouteActive('settings.appearance')
            ? 'border-blue-300 bg-blue-50 text-blue-700 dark:border-blue-500/40 dark:bg-blue-500/15 dark:text-blue-300'
            : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900/70 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800/80'"
        :aria-label="t('layout.changeTheme')"
        :title="t('layout.changeTheme')"
        :aria-current="isRouteActive('settings.appearance') ? 'page' : null"
    >
        <i class="bi bi-palette text-xs"></i>
    </Link>
</template>
