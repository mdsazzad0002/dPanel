<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ToolIcon from './ToolIcon.vue';
import { groupMenu } from '../lib/groups';
import { useText } from '../lib/text';

// Ctrl/Cmd+K: jump to any page of the menu.
const { t } = useI18n();
const text = useText();
const { Modal } = window.DPanel.components;
const { usePanelMenu, usePanelRoute } = window.DPanel.composables;
const { visibleMenu, resolveItemRouteName } = usePanelMenu();
const { panelRoute } = usePanelRoute();

const shown = ref(false);
const query = ref('');
const index = ref(0);
const input = ref(null);

const pages = computed(() => groupMenu(visibleMenu.value, resolveItemRouteName)
    .flatMap((section) => section.groups)
    .flatMap((group) => group.items.map((item) => ({ ...item, group: text(group.id) }))));
const results = computed(() => {
    const words = query.value.trim().toLowerCase();

    return pages.value.filter((item) => `${item.label} ${item.hint} ${item.group}`.toLowerCase().includes(words)).slice(0, 14);
});

const open = async () => {
    query.value = '';
    index.value = 0;
    shown.value = true;
    await nextTick();
    input.value?.focus();
};
const close = () => { shown.value = false; };
const go = (item) => {
    if (!item) return;
    close();
    router.visit(panelRoute(item.route, item.routeParams ?? {}));
};
const onKeydown = (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open();
    } else if (shown.value && ['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
        event.preventDefault();
        if (event.key === 'Enter') go(results.value[index.value]);
        else index.value = Math.max(0, Math.min(results.value.length - 1, index.value + (event.key === 'ArrowDown' ? 1 : -1)));
    }
};
onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => document.removeEventListener('keydown', onKeydown));
defineExpose({ open });
</script>

<template>
    <Modal :show="shown" max-width="xl" @close="close">
        <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-3.5 dark:border-slate-800">
            <i class="bi bi-search text-slate-400"></i>
            <input
                ref="input"
                v-model="query"
                type="text"
                :placeholder="t('layout.searchPlaceholder')"
                :aria-label="t('layout.searchPlaceholder')"
                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 outline-none focus:ring-0 dark:text-slate-100"
                @input="index = 0"
            />
            <kbd class="jm-chip rounded px-1.5 py-0.5 text-[10px] font-semibold">ESC</kbd>
        </div>
        <div class="max-h-[55vh] overflow-y-auto p-2">
            <button
                v-for="(item, i) in results"
                :key="item.route"
                type="button"
                :class="['flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left', i === index && 'bg-slate-100 dark:bg-slate-800']"
                @mouseenter="index = i"
                @click="go(item)"
            >
                <ToolIcon :name="item.route" :fallback="item.iconClass" class="h-6 w-6 shrink-0 text-slate-800 dark:text-slate-100" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ item.label }}</span>
                    <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
                </span>
                <span class="shrink-0 text-[11px] text-slate-500 dark:text-slate-400">{{ item.group }}</span>
            </button>
            <p v-if="!results.length" class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">{{ t('layout.noResults') }}</p>
        </div>
    </Modal>
</template>
