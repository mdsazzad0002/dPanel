<script setup>
import { router, Link } from '@inertiajs/vue3';
import { useActiveInView, useDesk } from '@kit/desk';
import IconRail from '@kit/IconRail.vue';

// A short list: one line per group, and the pages of the group you are in.
const { menu } = useDesk();
const { collapsed } = window.DPanel.composables.usePanelShell();
const nav = useActiveInView();
</script>

<template>
    <slot name="logo" />
    <IconRail v-if="collapsed" :menu="menu" @pick="(group) => router.visit(group.href)" />
    <nav v-else ref="nav" class="min-h-0 flex-1 overflow-y-auto py-2 scrollbar-thin">
        <div v-for="group in menu" :key="group.id">
            <Link
                :href="group.href"
                :data-sidebar-active="group.active && group.items.length === 1 ? 'true' : null"
                :class="['flex items-center gap-3.5 border-l-4 px-4 py-2.5 text-[15px] font-medium', group.active ? 'border-blue-500 bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-white' : 'border-transparent text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
            ><i :class="['bi w-5 text-center text-lg', group.icon]"></i>{{ group.label }}</Link>
            <div v-if="group.active && group.items.length > 1" class="bg-slate-50 py-1.5 dark:bg-slate-950/40">
                <Link
                    v-for="item in group.items"
                    :key="item.route"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : null"
                    :data-sidebar-active="item.active ? 'true' : null"
                    :class="['block truncate py-1.5 pl-[3.625rem] pr-4 text-[13px]', item.active ? 'font-semibold text-blue-700 dark:text-blue-300' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white']"
                >{{ item.label }}</Link>
            </div>
        </div>
    </nav>
    <slot name="footer" />
</template>
