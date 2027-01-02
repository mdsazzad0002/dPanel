<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useDesk } from '@kit/desk';
import IconRail from '@kit/IconRail.vue';

// Two columns: the groups as icons, and the pages of the chosen one.
const { menu, activeGroup } = useDesk();
const { collapsed, toggleSidebar } = window.DPanel.composables.usePanelShell();
const openId = ref(activeGroup.value?.id ?? 'overview');
const open = computed(() => menu.value.find((group) => group.id === openId.value) ?? menu.value[0]);
const pick = (group) => {
    openId.value = group.id;
    toggleSidebar();
};
</script>

<template>
    <slot name="logo" />
    <IconRail v-if="collapsed" :menu="menu" @pick="pick" />
    <div v-else class="flex min-h-0 flex-1">
        <nav class="w-14 shrink-0 space-y-1 overflow-y-auto border-r border-slate-200 bg-slate-50 px-2 py-3 dark:border-slate-700 dark:bg-slate-950/50 [scrollbar-width:none]">
            <button
                v-for="group in menu"
                :key="group.id"
                type="button"
                :title="group.label"
                :aria-label="group.label"
                :aria-pressed="open.id === group.id"
                :class="['relative flex h-10 w-10 items-center justify-center rounded-md', open.id === group.id ? 'bg-[rgb(var(--dp-accent))] text-[#fff]' : 'text-slate-600 hover:bg-slate-200 dark:text-slate-300 dark:hover:bg-slate-800']"
                @click="openId = group.id"
            ><i :class="['bi text-lg', group.icon]"></i><span v-if="group.active && open.id !== group.id" class="absolute right-1 top-1 h-1.5 w-1.5 rounded-full bg-blue-500"></span></button>
        </nav>
        <div class="min-w-0 flex-1 overflow-y-auto px-2 py-3 scrollbar-thin">
            <h2 class="px-2.5 pb-2 text-sm font-bold text-slate-900 dark:text-white">{{ open.label }}</h2>
            <Link
                v-for="item in open.items"
                :key="item.route"
                :href="item.href"
                :aria-current="item.active ? 'page' : null"
                :data-sidebar-active="item.active ? 'true' : null"
                :class="['block truncate rounded px-2.5 py-1.5 text-[13px]', item.active ? 'bg-blue-50 font-semibold text-blue-700 dark:bg-blue-500/15 dark:text-blue-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
            >{{ item.label }}</Link>
        </div>
    </div>
    <slot name="footer" />
</template>
