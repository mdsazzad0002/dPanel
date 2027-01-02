<script setup>
import { computed, watch } from 'vue';
import { Link, usePage, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ToolIcon from './ToolIcon.vue';
import { groupMenu } from '../lib/groups';
import { useText } from '../lib/text';

const props = defineProps({
    open: { type: Boolean, default: false }, // the drawer of small screens
    collapsed: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'toggle']);

const { t } = useI18n();
const text = useText();
const page = usePage();
const { ApplicationLogo } = window.DPanel.components;
const { useBranding, usePanelMenu, usePanelRoute } = window.DPanel.composables;
const { appName, appVersion, brandColor, logoUrl } = useBranding();
const { visibleMenu, resolveItemRouteName, isItemActive } = usePanelMenu();
const { panelRoute, isRouteActive } = usePanelRoute();

const sections = computed(() => groupMenu(visibleMenu.value, resolveItemRouteName));
const groups = computed(() => sections.value.flatMap((section) => section.groups));
const isActive = (item) => isItemActive({ ...item, routeName: item.route });
const activeGroup = computed(() => page.url && groups.value.find((group) => group.items.some(isActive))?.id);

// One group is open at a time; going to a page opens its group.
const openGroup = useRemember(activeGroup.value ?? '', 'jm.sidebar.group');
watch(activeGroup, (id) => { if (id) openGroup.value = id; });

// On a phone the drawer always shows the labels.
const narrow = computed(() => props.collapsed && !props.open);
const press = (group) => {
    if (narrow.value) {
        openGroup.value = group.id;
        emit('toggle');
        return;
    }
    openGroup.value = openGroup.value === group.id ? '' : group.id;
};
</script>

<template>
    <aside
        :class="[open ? 'translate-x-0' : '-translate-x-full md:translate-x-0', narrow ? 'md:w-[72px]' : 'md:w-60']"
        class="jm-side fixed inset-y-0 left-0 z-50 flex w-[min(84vw,17rem)] flex-col border-r transition-[width,transform] duration-200"
    >
        <div v-if="brandColor" class="h-1 w-full shrink-0" :style="{ backgroundColor: brandColor }"></div>

        <div :class="['jm-line flex h-[62px] shrink-0 items-center border-b', narrow ? 'justify-center' : 'justify-between px-3.5']">
            <Link :href="panelRoute('dashboard')" class="flex min-w-0 items-center gap-2.5">
                <ApplicationLogo v-if="logoUrl && !narrow" size-class="max-h-9 max-w-[150px]" />
                <template v-else>
                    <span class="jm-mark flex h-[31px] w-[31px] shrink-0 items-center justify-center rounded-lg text-[17px] font-bold leading-none" aria-hidden="true">{{ appName.charAt(0).toLowerCase() }}.</span>
                    <span v-if="!narrow" class="min-w-0 leading-tight">
                        <span class="block truncate text-sm font-semibold text-slate-900 dark:text-white">{{ appName }}</span>
                        <span class="block truncate text-[11px] text-slate-500 dark:text-slate-400">Powered by Drust Web</span>
                    </span>
                </template>
            </Link>
            <button type="button" class="jm-ghost h-8 w-8 md:hidden" :aria-label="t('common.close')" @click="emit('close')"><i class="bi bi-x-lg text-sm"></i></button>
        </div>

        <nav class="scrollbar-thin min-h-0 flex-1 overflow-y-auto px-2.5 py-3" :aria-label="t('layout.mainMenu')">
            <Link
                :href="panelRoute('dashboard')"
                :class="['jm-nav', isRouteActive('dashboard') && 'is-active', narrow && 'justify-center']"
                :aria-current="isRouteActive('dashboard') ? 'page' : null"
                :title="narrow ? t('dashboard.tools') : null"
                :aria-label="narrow ? t('dashboard.tools') : null"
                @click="emit('close')"
            >
                <ToolIcon name="grid" class="h-[18px] w-[18px]" />
                <span v-if="!narrow" class="truncate">{{ t('dashboard.tools') }}</span>
            </Link>

            <section v-for="section in sections" :key="section.id">
                <div v-if="narrow" class="jm-line mx-2 my-2.5 border-t"></div>
                <h2 v-else class="px-2.5 pb-1.5 pt-4 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400">{{ text(section.id) }}</h2>

                <div v-for="group in section.groups" :key="group.id">
                    <button
                        type="button"
                        :class="['jm-nav w-full', !narrow && openGroup === group.id && 'is-open', narrow && activeGroup === group.id && 'is-active', narrow && 'justify-center']"
                        :aria-expanded="!narrow && openGroup === group.id"
                        :title="narrow ? text(group.id) : null"
                        :aria-label="narrow ? text(group.id) : null"
                        @click="press(group)"
                    >
                        <ToolIcon :name="group.icon" class="h-[18px] w-[18px]" />
                        <template v-if="!narrow">
                            <span class="min-w-0 flex-1 truncate text-left">{{ text(group.id) }}</span>
                            <i :class="['bi bi-chevron-right text-[10px] opacity-70 transition-transform duration-200', openGroup === group.id && 'rotate-90']"></i>
                        </template>
                    </button>

                    <div v-if="!narrow && openGroup === group.id" class="jm-line my-1 ml-[19px] border-l pl-3">
                        <Link
                            v-for="item in group.items"
                            :key="item.route"
                            :href="panelRoute(item.route, item.routeParams ?? {})"
                            preserve-state
                            preserve-scroll
                            :class="['jm-sub', isActive(item) && 'is-active']"
                            :aria-current="isActive(item) ? 'page' : null"
                            @click="emit('close')"
                        >{{ item.label }}</Link>
                    </div>
                </div>
            </section>
        </nav>

        <div :class="['jm-line flex h-11 shrink-0 items-center border-t', narrow ? 'justify-center' : 'justify-between px-3']">
            <span v-if="!narrow" class="flex min-w-0 items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                <span class="h-[7px] w-[7px] shrink-0 rounded-full bg-emerald-500"></span>
                <span class="truncate">{{ appName }}</span>
                <span class="jm-chip rounded px-1.5 py-0.5 font-mono text-[10px]">v{{ appVersion }}</span>
            </span>
            <button
                type="button"
                class="jm-ghost hidden h-8 w-8 md:inline-flex"
                :aria-label="narrow ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                :title="narrow ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                @click="emit('toggle')"
            ><i class="bi bi-layout-sidebar text-sm"></i></button>
        </div>
    </aside>
</template>
