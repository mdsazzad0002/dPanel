<script setup>
import { Link, router } from '@inertiajs/vue3';
import { useActiveInView, useDesk } from '@kit/desk';
import IconRail from '@kit/IconRail.vue';

// Every page in sight: nothing to open or close.
const { menu } = useDesk();
const { collapsed } = window.DPanel.composables.usePanelShell();
const nav = useActiveInView();
</script>

<template>
    <slot name="logo" />
    <IconRail v-if="collapsed" :menu="menu" @pick="(group) => router.visit(group.href)" />
    <nav v-else ref="nav" class="min-h-0 flex-1 overflow-y-auto pb-3 scrollbar-thin">
        <section v-for="group in menu" :key="group.id">
            <h2 class="sticky top-0 z-10 flex items-center gap-2 bg-white px-4 pb-1 pt-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:bg-slate-900 dark:text-slate-400"><i :class="['bi text-xs', group.icon]"></i>{{ group.label }}</h2>
            <Link
                v-for="item in group.items"
                :key="item.route"
                :href="item.href"
                :aria-current="item.active ? 'page' : null"
                :data-sidebar-active="item.active ? 'true' : null"
                :class="['mx-2 block truncate rounded px-2 pl-7 text-[13px] leading-5', item.active ? 'font-semibold' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
            >{{ item.label }}</Link>
        </section>
    </nav>
    <slot name="footer" />
</template>
