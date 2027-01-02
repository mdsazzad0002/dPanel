<script setup>
import { computed, watch } from 'vue';
import { Link, usePage, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useMenu } from '../lib/menu';
import { useText } from '../lib/text';
import { barTone, useUsage } from '../lib/usage';

const props = defineProps({
    open: { type: Boolean, default: false }, // the drawer of small screens
    collapsed: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'expand']);

const { t } = useI18n();
const text = useText();
const page = usePage();
const { ApplicationLogo } = window.DPanel.components;
const { useBranding, usePanelAuth, usePanelRoute } = window.DPanel.composables;
const { appName, appVersion, brandColor, logoUrl } = useBranding();
const { user, sector } = usePanelAuth();
const { panelRoute, isRouteActive } = usePanelRoute();
const { sections, groups, isActive, hrefOf, has } = useMenu();
const { rows } = useUsage();

const role = computed(() => text({ admin: 'roleAdmin', reseller: 'roleReseller' }[sector.value] ?? 'roleUser'));
const activeGroup = computed(() => (page.url && groups.value.find((group) => group.items.some(isActive))?.id) || '');

// One group is open at a time; going to a page opens its group.
const openGroup = useRemember(activeGroup.value, 'md.sidebar.group');
watch(activeGroup, (id) => { if (id) openGroup.value = id; });

const narrow = computed(() => props.collapsed && !props.open);
const press = (group) => {
    if (narrow.value) emit('expand');
    openGroup.value = !narrow.value && openGroup.value === group.id ? '' : group.id;
};
</script>

<template>
    <aside
        :class="[open ? 'translate-x-0' : '-translate-x-full md:translate-x-0', narrow ? 'md:w-[76px]' : 'md:w-[264px]']"
        class="md-side fixed inset-y-0 left-0 z-50 flex w-[min(86vw,18rem)] flex-col border-r transition-[width,transform] duration-200"
    >
        <div v-if="brandColor" class="h-1 w-full shrink-0" :style="{ backgroundColor: brandColor }"></div>
        <div :class="['md-line flex h-16 shrink-0 items-center gap-3 border-b', narrow ? 'justify-center' : 'px-4']">
            <Link :href="panelRoute('dashboard')" class="flex min-w-0 flex-1 items-center gap-3" :class="narrow && 'justify-center'">
                <ApplicationLogo v-if="logoUrl && !narrow" size-class="max-h-9 max-w-[140px]" />
                <template v-else>
                    <span class="md-mark flex h-9 w-9 shrink-0 items-center justify-center rounded-[10px] text-base font-bold" aria-hidden="true">{{ appName.charAt(0).toUpperCase() }}</span>
                    <span v-if="!narrow" class="truncate text-base font-bold text-slate-900 dark:text-white">{{ appName }}</span>
                </template>
            </Link>
            <span v-if="!narrow" class="md-role shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider">{{ role }}</span>
            <button type="button" class="md-square h-8 w-8 md:hidden" :aria-label="t('common.close')" @click="emit('close')"><i class="bi bi-x-lg text-xs"></i></button>
        </div>

        <div class="scrollbar-thin min-h-0 flex-1 overflow-y-auto px-2.5 pb-4">
            <nav :aria-label="t('layout.mainMenu')">
                <section v-for="section in sections" :key="section.id">
                    <div v-if="narrow" class="md-line mx-2 my-3 border-t first:hidden"></div>
                    <h2 v-else class="px-2.5 pb-1.5 pt-4 text-[11px] font-bold uppercase tracking-[0.1em] text-slate-500 dark:text-slate-400">{{ text(section.id) }}</h2>

                    <Link
                        v-if="section.id === 'overview'"
                        :href="panelRoute('dashboard')"
                        :class="['md-nav', isRouteActive('dashboard') && 'is-active', narrow && 'justify-center']"
                        :aria-current="isRouteActive('dashboard') ? 'page' : null"
                        :title="narrow ? t('dashboard.title') : null"
                        @click="emit('close')"
                    ><i class="bi bi-house"></i><span :class="narrow ? 'sr-only' : 'truncate'">{{ t('dashboard.title') }}</span></Link>
                    <Link
                        v-for="item in section.links"
                        :key="item.route"
                        :href="hrefOf(item)"
                        preserve-state
                        preserve-scroll
                        :class="['md-nav', isActive(item) && 'is-active', narrow && 'justify-center']"
                        :aria-current="isActive(item) ? 'page' : null"
                        :title="narrow ? item.label : null"
                        @click="emit('close')"
                    ><i :class="item.iconClass"></i><span :class="narrow ? 'sr-only' : 'truncate'">{{ item.label }}</span></Link>

                    <div v-for="group in section.groups" :key="group.id">
                        <button
                            type="button"
                            :class="['md-nav w-full', narrow && 'justify-center', narrow && activeGroup === group.id && 'is-active']"
                            :aria-expanded="!narrow && openGroup === group.id"
                            :title="narrow ? text(group.id) : null"
                            @click="press(group)"
                        >
                            <i :class="['bi', group.icon]"></i>
                            <span :class="narrow ? 'sr-only' : 'min-w-0 flex-1 truncate text-left'">{{ text(group.id) }}</span>
                            <i v-if="!narrow" :class="['bi bi-chevron-right md-chevron', openGroup === group.id && 'rotate-90']"></i>
                        </button>
                        <div v-if="!narrow && openGroup === group.id" class="md-line my-1 ml-5 border-l pl-3">
                            <Link
                                v-for="item in group.items"
                                :key="item.route"
                                :href="hrefOf(item)"
                                preserve-state
                                preserve-scroll
                                :class="['md-sub', isActive(item) && 'is-active']"
                                :aria-current="isActive(item) ? 'page' : null"
                                @click="emit('close')"
                            >{{ item.label }}</Link>
                        </div>
                    </div>
                </section>
            </nav>

            <!-- What the account uses -->
            <component :is="has('usage.index') ? Link : 'div'" v-if="!narrow && rows.length" :href="has('usage.index') ? panelRoute('usage.index') : undefined" class="md-widget mt-4 block rounded-xl border p-3">
                <span class="mb-2 flex items-baseline justify-between gap-3 text-xs">
                    <b class="truncate text-slate-900 dark:text-white">{{ text('space') }}</b>
                    <span class="truncate text-slate-500 dark:text-slate-400">{{ user?.name }}</span>
                </span>
                <span v-for="row in rows" :key="row.id" class="flex items-center gap-2 py-[3px] text-[11px]">
                    <span class="w-[4.5rem] shrink-0 truncate text-slate-500 dark:text-slate-400">{{ row.label }}</span>
                    <span class="md-track min-w-0 flex-1"><span v-if="row.limited" :class="barTone(row.percent)" :style="{ width: `${Math.max(row.percent, 2)}%` }"></span></span>
                    <span class="shrink-0 font-mono text-slate-800 dark:text-slate-200">{{ row.value }}</span>
                </span>
            </component>
        </div>

        <p v-if="!narrow" class="shrink-0 px-5 py-3 text-[11px] leading-relaxed text-slate-500 dark:text-slate-400"><span class="font-mono">v{{ appVersion }}</span><br>© {{ appName }} {{ new Date().getFullYear() }}</p>
    </aside>
</template>
