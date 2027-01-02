<script setup>
import { onMounted } from 'vue';
import { Link, useRemember } from '@inertiajs/vue3';
import { usePanelMenu, usePanelRoute } from '@/theme/composables';

const props = defineProps({
    collapsed: { type: Boolean, default: false },
});

const { menuItems, visibleMenu, sectionLabel, resolveItemRouteName, isItemActive } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const expandedGroups = useRemember([], 'layout.sidebar.expanded');

const toggleGroup = (groupId) => {
    expandedGroups.value = expandedGroups.value[0] === groupId ? [] : [groupId];
};

const isGroupExpanded = (groupId) => expandedGroups.value.includes(groupId);

onMounted(() => {
    if (expandedGroups.value.length === 0) {
        const activeGroup = menuItems.value.find(
            (item) => item.children && item.id && item.children.some((child) => isItemActive(child)),
        );
        if (activeGroup?.id) {
            expandedGroups.value = [activeGroup.id];
        }
    }
});
</script>

<template>
    <nav :class="props.collapsed ? 'px-2' : 'px-3'" class="space-y-0.5 overflow-y-auto pb-4 scrollbar-thin">
        <template v-for="item in visibleMenu" :key="item.id || item.label">
            <div
                v-if="item.sectionStart"
                :class="props.collapsed ? 'mx-2 my-2 border-t border-slate-200 dark:border-slate-700' : 'px-3 pb-0.5 pt-3'"
            >
                <span v-if="!props.collapsed" class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                    {{ sectionLabel(item.sectionStart) }}
                </span>
            </div>

            <div v-if="item.children">
                <button
                    type="button"
                    :class="[
                        props.collapsed ? 'justify-center px-2' : 'justify-between px-3',
                        'flex w-full items-center rounded-lg py-1.5 text-left text-slate-700 transition-colors hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800',
                    ]"
                    :title="props.collapsed ? item.label : ''"
                    @click="toggleGroup(item.id)"
                >
                    <span class="flex items-center gap-2.5">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <i :class="['text-[15px]', item.iconClass || 'bi bi-grid']"></i>
                        </span>
                        <span v-if="!props.collapsed" class="text-sm font-medium">{{ item.label }}</span>
                    </span>
                    <i
                        v-if="!props.collapsed"
                        :class="['bi bi-chevron-down text-xs text-slate-400 transition-transform', isGroupExpanded(item.id) ? 'rotate-180' : '']"
                    ></i>
                </button>

                <div v-show="isGroupExpanded(item.id) && !props.collapsed" class="mt-0.5 space-y-0.5 pl-5">
                    <Link
                        v-for="child in item.children"
                        :key="child.label"
                        :href="panelRoute(child.routeName, child.routeParams ?? {})"
                        preserve-state
                        preserve-scroll
                        :class="[
                            isItemActive(child)
                                ? 'bg-blue-50 font-medium text-blue-600 dark:bg-blue-900/20 dark:text-blue-400'
                                : 'text-slate-600 dark:text-slate-400',
                            'flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-sm transition-colors hover:bg-slate-100 dark:hover:bg-slate-800',
                        ]"
                    >
                        <i :class="['text-sm', child.iconClass || 'bi bi-dot']"></i>
                        <span>{{ child.label }}</span>
                    </Link>
                </div>
            </div>

            <Link
                v-else-if="resolveItemRouteName(item)"
                :href="panelRoute(resolveItemRouteName(item))"
                preserve-state
                preserve-scroll
                :class="[
                    isItemActive(item)
                        ? 'bg-blue-50 font-medium text-blue-600 dark:bg-blue-900/20 dark:text-blue-400'
                        : 'text-slate-600 dark:text-slate-400',
                    props.collapsed ? 'justify-center px-2' : 'px-3',
                    'flex items-center gap-2.5 rounded-lg py-1.5 text-sm transition-colors hover:bg-slate-100 dark:hover:bg-slate-800',
                ]"
                :title="props.collapsed ? item.label : ''"
            >
                <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                    <i :class="['text-[15px]', item.iconClass || 'bi bi-grid']"></i>
                </span>
                <span v-if="!props.collapsed" class="font-medium">{{ item.label }}</span>
            </Link>
        </template>
    </nav>
</template>
