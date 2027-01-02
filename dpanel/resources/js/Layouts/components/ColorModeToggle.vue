<script setup>
import { useI18n } from 'vue-i18n';
import { useColorMode } from '@/theme/composables';

const { t } = useI18n();
const { isDark, canToggle, toggle } = useColorMode();
</script>

<template>
    <button
        v-if="canToggle"
        type="button"
        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900/70 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800/80"
        :aria-label="isDark ? t('layout.dayMode') : t('layout.nightMode')"
        :title="isDark ? t('layout.dayMode') : t('layout.nightMode')"
        @click="toggle"
    >
        <i :class="['text-sm', isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill']"></i>
    </button>
</template>
