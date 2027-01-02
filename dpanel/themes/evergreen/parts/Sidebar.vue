<script setup>
import { Link, router } from '@inertiajs/vue3';
import { useDesk } from '@kit/desk';
import IconRail from '@kit/IconRail.vue';

// One line per group. Its pages are the tabs under the top bar (parts/Topbar.vue).
const { menu } = useDesk();
const { collapsed } = window.DPanel.composables.usePanelShell();
</script>

<template>
    <slot name="logo" />
    <IconRail v-if="collapsed" :menu="menu" @pick="(group) => router.visit(group.href)" />
    <nav v-else class="min-h-0 flex-1 overflow-y-auto py-3 scrollbar-thin">
        <Link
            v-for="group in menu"
            :key="group.id"
            :href="group.href"
            :data-sidebar-active="group.active ? 'true' : null"
            :class="['ev-row flex items-center gap-3 px-5 text-sm', group.active ? 'font-semibold' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']"
        ><i :class="['bi w-5 text-center text-base', group.icon]"></i><span class="truncate">{{ group.label }}</span></Link>
    </nav>
    <slot name="footer" />
</template>
