<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { filterGroups, useActiveInView, useDesk } from '@kit/desk';
import IconRail from '@kit/IconRail.vue';

// A tree with a filter on top. Typing opens every branch that matches.
const { menu, text, activeGroup } = useDesk();
const { collapsed, toggleSidebar } = window.DPanel.composables.usePanelShell();
const nav = useActiveInView();
const query = ref('');
const opened = ref(new Set([activeGroup.value?.id ?? 'overview']));
const shown = computed(() => filterGroups(menu.value, query.value));
const isOpen = (group) => query.value.trim() !== '' || opened.value.has(group.id);
const toggle = (group) => { if (!opened.value.delete(group.id)) opened.value.add(group.id); };
const pick = (group) => {
    opened.value.add(group.id);
    toggleSidebar();
};
</script>

<template>
    <slot name="logo" />
    <IconRail v-if="collapsed" :menu="menu" @pick="pick" />
    <template v-else>
        <label class="m-3 flex items-center gap-2 border-b-2 border-slate-200 px-1 pb-1.5 focus-within:border-blue-500 dark:border-slate-700">
            <i class="bi bi-funnel text-xs text-slate-500 dark:text-slate-400"></i>
            <input v-model="query" type="text" :placeholder="text('filter')" :aria-label="text('filter')" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 placeholder:text-slate-500 focus:ring-0 dark:text-white dark:placeholder:text-slate-400" @keydown.esc="query = ''" />
        </label>
        <nav ref="nav" class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 scrollbar-thin">
            <div v-for="group in shown" :key="group.id">
                <button type="button" :aria-expanded="isOpen(group)" class="flex w-full items-center gap-2 py-1.5 text-left text-sm font-semibold text-slate-800 hover:text-blue-700 dark:text-slate-200 dark:hover:text-blue-300" @click="toggle(group)">
                    <i :class="['bi text-xs', isOpen(group) ? 'bi-dash-square' : 'bi-plus-square']"></i>
                    <span class="min-w-0 flex-1 truncate">{{ group.label }}</span>
                    <span class="text-xs font-normal tabular-nums text-slate-500 dark:text-slate-400">{{ group.items.length }}</span>
                </button>
                <ul v-if="isOpen(group)" class="mb-1 ml-[5px]">
                    <li v-for="item in group.items" :key="item.route" class="bp-branch pl-5">
                        <Link :href="item.href" :aria-current="item.active ? 'page' : null" :data-sidebar-active="item.active ? 'true' : null" :class="['block truncate px-2 py-1 text-[13px]', item.active ? 'bg-blue-50 font-semibold text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-600 hover:text-blue-700 dark:text-slate-400 dark:hover:text-blue-300']">{{ item.label }}</Link>
                    </li>
                </ul>
            </div>
            <p v-if="!shown.length" class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">{{ text('nothing', { query }) }}</p>
        </nav>
    </template>
    <slot name="footer" />
</template>
