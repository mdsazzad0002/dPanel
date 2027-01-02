<script setup>
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ToolIcon from './ToolIcon.vue';
import { useText } from '../lib/text';

defineProps({
    group: { type: Object, required: true },
    collapsed: { type: Boolean, default: false },
});
defineEmits(['toggle']);

const { t } = useI18n();
const text = useText();
const { panelRoute } = window.DPanel.composables.usePanelRoute();
</script>

<template>
    <section class="jm-card overflow-hidden">
        <button type="button" class="jm-card-head flex w-full items-center gap-3 px-4 py-3.5 text-left sm:px-5" :aria-expanded="!collapsed" @click="$emit('toggle')">
            <span class="jm-tile flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-blue-600 dark:text-blue-400"><ToolIcon :name="group.icon" class="h-[18px] w-[18px]" /></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-[15px] font-semibold leading-snug text-slate-900 dark:text-white">{{ group.label }}</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ t('dashboard.toolCount', { count: group.items.length }, group.items.length) }}</span>
            </span>
            <i :class="['bi bi-chevron-up text-xs text-slate-500 transition-transform duration-200 dark:text-slate-400', collapsed && 'rotate-180']"></i>
        </button>

        <div v-show="!collapsed" class="jm-line grid gap-x-2 gap-y-1 border-t p-3 min-[460px]:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            <Link
                v-for="item in group.items"
                :key="item.route"
                :href="panelRoute(item.route, item.routeParams ?? {})"
                :title="item.hint ? `${item.label} — ${item.hint}` : item.label"
                class="jm-tool flex min-w-0 items-center gap-3 rounded-lg px-3 py-2.5"
            >
                <ToolIcon :name="item.route" :fallback="item.iconClass" class="h-[30px] w-[30px] shrink-0 text-[24px] text-slate-900 dark:text-slate-100" />
                <span class="min-w-0 flex-1">
                    <span class="line-clamp-2 text-sm font-medium leading-snug text-slate-900 dark:text-slate-100">{{ item.label }}</span>
                    <span v-if="item.hint" class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
                </span>
            </Link>
        </div>
    </section>
</template>
