<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useActiveInView, useDesk } from '@kit/desk';
import IconRail from '@kit/IconRail.vue';

// A group opens in place of the menu, with a way back.
const { menu, groups, text, activeGroup } = useDesk();
const { collapsed, toggleSidebar } = window.DPanel.composables.usePanelShell();
const nav = useActiveInView();

const openId = ref(activeGroup.value && activeGroup.value.id !== 'overview' ? activeGroup.value.id : null);
const open = computed(() => groups.value.find((group) => group.id === openId.value) ?? null);
const pick = (group) => {
    openId.value = group.id === 'overview' ? null : group.id;
    toggleSidebar();
};
const row = 'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium transition-colors';
const quiet = 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800';
const on = 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300';
</script>

<template>
    <slot name="logo" />
    <IconRail v-if="collapsed" :menu="menu" @pick="pick" />
    <nav v-else ref="nav" class="min-h-0 flex-1 overflow-y-auto overflow-x-hidden px-3 py-4 scrollbar-thin">
        <div v-if="open" key="group" class="vh-in">
            <button type="button" :class="[row, quiet]" @click="openId = null"><i class="bi bi-arrow-left text-base"></i>{{ text('allMenu') }}</button>
            <h2 class="flex items-center gap-3 px-3 pb-3 pt-4 text-lg font-bold text-slate-900 dark:text-white"><i :class="['bi text-xl text-blue-600 dark:text-blue-400', open.icon]"></i>{{ open.label }}</h2>
            <Link v-for="item in open.items" :key="item.route" :href="item.href" :aria-current="item.active ? 'page' : null" :data-sidebar-active="item.active ? 'true' : null" :class="[row, item.active ? on : quiet]"><span class="truncate">{{ item.label }}</span></Link>
        </div>
        <div v-else key="menu" class="vh-back">
            <Link v-for="item in menu[0].items" :key="item.route" :href="item.href" :aria-current="item.active ? 'page' : null" :data-sidebar-active="item.active ? 'true' : null" :class="[row, item.active ? on : quiet]"><i :class="['text-lg leading-none', item.iconClass]"></i><span class="truncate">{{ item.label }}</span></Link>
            <hr class="mx-3 my-3 border-slate-200 dark:border-slate-700" />
            <button v-for="group in groups" :key="group.id" type="button" :class="[row, group.active ? on : quiet]" @click="openId = group.id">
                <i :class="['bi text-lg leading-none', group.icon]"></i><span class="min-w-0 flex-1 truncate">{{ group.label }}</span><i class="bi bi-chevron-right text-xs opacity-50"></i>
            </button>
        </div>
    </nav>
    <slot name="footer" />
</template>
