<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { TONES, useDesk } from '@kit/desk';

// A floating card with the groups as colourful buttons; the chosen one lists its pages below.
const { menu, activeGroup } = useDesk();
const { collapsed, toggleSidebar } = window.DPanel.composables.usePanelShell();
const openId = ref(activeGroup.value?.id ?? 'overview');
const open = computed(() => menu.value.find((group) => group.id === openId.value) ?? menu.value[0]);
const pick = (group) => {
    openId.value = group.id;
    if (collapsed.value) toggleSidebar();
};
</script>

<template>
    <div class="m-3 flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl bg-white shadow-xl shadow-slate-900/10 ring-1 ring-slate-200/70 dark:bg-slate-900 dark:ring-slate-700/70">
        <slot name="logo" />
        <nav class="min-h-0 flex-1 overflow-y-auto p-2.5 scrollbar-thin">
            <div :class="collapsed ? 'space-y-1.5' : 'grid grid-cols-3 gap-1'">
                <button
                    v-for="group in menu"
                    :key="group.id"
                    type="button"
                    :title="group.label"
                    :aria-label="group.label"
                    :aria-pressed="!collapsed && open.id === group.id"
                    :class="['flex w-full flex-col items-center gap-1.5 rounded-xl py-2 transition-colors', !collapsed && open.id === group.id ? 'bg-slate-100 dark:bg-slate-800' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60']"
                    @click="pick(group)"
                >
                    <span :class="['flex items-center justify-center rounded-xl shadow-sm', collapsed ? 'h-9 w-9' : 'h-10 w-10 text-lg', TONES[group.tone].solid]"><i :class="['bi', group.icon]"></i></span>
                    <span v-if="!collapsed" class="line-clamp-2 w-full px-0.5 text-center text-[11px] font-semibold leading-tight text-slate-700 dark:text-slate-300">{{ group.label }}</span>
                </button>
            </div>
            <div v-if="!collapsed" class="mt-3 border-t border-slate-200 pt-3 dark:border-slate-700">
                <h2 class="px-3 pb-1.5 text-xs font-bold text-slate-500 dark:text-slate-400">{{ open.label }}</h2>
                <Link
                    v-for="item in open.items"
                    :key="item.route"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : null"
                    :data-sidebar-active="item.active ? 'true' : null"
                    :class="['block truncate rounded-xl px-3 py-2 text-sm font-medium', item.active ? '' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
                >{{ item.label }}</Link>
            </div>
        </nav>
        <slot name="footer" />
    </div>
</template>
