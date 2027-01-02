<script setup>
import { nextTick, onMounted, ref, watch } from 'vue';
import { Link, usePage, useRemember } from '@inertiajs/vue3';
import { menuColor } from '@/navigation/menuColors';
import { usePanelMenu, usePanelRoute, usePanelShell } from '@/theme/composables';

const props = defineProps({
    collapsed: { type: Boolean, default: false },
});

const { menuItems, visibleMenu, sectionLabel, resolveItemRouteName, isItemActive } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const { toggleSidebar } = usePanelShell();
const page = usePage();
const navRef = ref(null);

// One group is open at a time.
const expandedGroups = useRemember([], 'layout.sidebar.expanded');
const isGroupExpanded = (groupId) => expandedGroups.value.includes(groupId);
const isGroupActive = (group) => group.children.some(isItemActive);
const toggleGroup = (groupId) => {
    if (props.collapsed) {
        // There is no room for the pages of a group here, so make room.
        expandedGroups.value = [groupId];
        toggleSidebar();
        return;
    }
    expandedGroups.value = isGroupExpanded(groupId) ? [] : [groupId];
};

// Every page mounts its own layout, so the scroll position is kept outside it.
const SCROLL_KEY = 'layout.sidebar.scrollTop.v1';
const saveScroll = () => {
    try {
        sessionStorage.setItem(SCROLL_KEY, String(navRef.value?.scrollTop ?? 0));
    } catch {
        // Blocked storage: the menu just starts at the top.
    }
};
const restoreScroll = async () => {
    await nextTick();
    let top = 0;
    try {
        top = Number(sessionStorage.getItem(SCROLL_KEY)) || 0;
    } catch {
        // As above.
    }
    requestAnimationFrame(() => {
        if (navRef.value) navRef.value.scrollTop = top;
    });
};

onMounted(() => {
    if (!expandedGroups.value.length) {
        const active = menuItems.value.find((item) => item.children && item.id && isGroupActive(item));
        if (active) expandedGroups.value = [active.id];
    }
    restoreScroll();
});
watch(() => page.url, restoreScroll);

const rowClass = (active) => [
    'relative flex w-full items-center gap-3 rounded-lg py-1.5 text-left text-sm font-medium transition-colors',
    props.collapsed ? 'justify-center px-2' : 'px-2.5',
    active
        ? 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300'
        : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800/70',
];
const tileClass = (item) => [
    'inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg',
    menuColor(item).bg,
    menuColor(item).text,
];
</script>

<template>
    <nav ref="navRef" :class="collapsed ? 'px-2' : 'px-3'" class="min-h-0 space-y-0.5 overflow-y-auto pb-4 scrollbar-thin" @scroll.passive="saveScroll">
        <template v-for="item in visibleMenu" :key="item.id || item.routeName || item.label">
            <div v-if="item.sectionStart" :class="collapsed ? 'mx-2 my-2 border-t border-slate-200 dark:border-slate-700' : 'px-2.5 pb-1 pt-4'">
                <span v-if="!collapsed" class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ sectionLabel(item.sectionStart) }}</span>
            </div>

            <div v-if="item.children">
                <button
                    type="button"
                    :class="rowClass(collapsed && isGroupActive(item))"
                    :title="collapsed ? item.label : null"
                    :aria-label="collapsed ? item.label : null"
                    :aria-expanded="isGroupExpanded(item.id) && !collapsed"
                    :data-sidebar-active="collapsed && isGroupActive(item) ? 'true' : null"
                    @click="toggleGroup(item.id)"
                >
                    <span data-dp-icon :class="tileClass(item)"><i :class="['text-[15px]', item.iconClass || 'bi bi-grid']"></i></span>
                    <template v-if="!collapsed">
                        <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
                        <i :class="['bi bi-chevron-down shrink-0 text-[11px] text-slate-400 transition-transform duration-200', isGroupExpanded(item.id) && 'rotate-180']"></i>
                    </template>
                </button>

                <div v-show="isGroupExpanded(item.id) && !collapsed" class="my-0.5 ml-6 space-y-0.5 border-l border-slate-200 pl-2.5 dark:border-slate-700">
                    <Link
                        v-for="child in item.children"
                        :key="child.routeName || child.label"
                        :href="panelRoute(child.routeName, child.routeParams ?? {})"
                        preserve-state
                        preserve-scroll
                        :class="[
                            'flex items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-sm transition-colors',
                            isItemActive(child)
                                ? 'bg-blue-50 font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300'
                                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800/70',
                        ]"
                        :aria-current="isItemActive(child) ? 'page' : null"
                        :data-sidebar-active="isItemActive(child) ? 'true' : null"
                    >
                        <i :class="['shrink-0 text-sm', child.iconClass || 'bi bi-dot']"></i>
                        <span class="min-w-0 truncate">{{ child.label }}</span>
                    </Link>
                </div>
            </div>

            <Link
                v-else-if="resolveItemRouteName(item)"
                :href="panelRoute(resolveItemRouteName(item), item.routeParams ?? {})"
                preserve-state
                preserve-scroll
                :class="rowClass(isItemActive(item))"
                :title="collapsed ? item.label : null"
                :aria-label="collapsed ? item.label : null"
                :aria-current="isItemActive(item) ? 'page' : null"
                :data-sidebar-active="isItemActive(item) ? 'true' : null"
            >
                <span v-if="isItemActive(item) && !collapsed" data-dp-marker class="absolute inset-y-2 left-0 w-[3px] rounded-full bg-current" aria-hidden="true"></span>
                <span data-dp-icon :class="tileClass(item)"><i :class="['text-[15px]', item.iconClass || 'bi bi-grid']"></i></span>
                <span v-if="!collapsed" class="min-w-0 truncate">{{ item.label }}</span>
            </Link>
        </template>
    </nav>
</template>
