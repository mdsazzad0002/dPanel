<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const activePillClass = 'bg-indigo-500/25 text-cyan-200 border-l-2 border-cyan-400';

const { t } = useI18n();
const {
    ApplicationLogo,
    ImpersonationBanner,
    LanguageSwitch,
    Modal,
    ThemeButton,
    TopbarProfileMenu,
} = window.DPanel.components;

const {
    useBranding,
    useColorMode,
    usePanelAuth,
    usePanelMenu,
    usePanelNotifications,
    usePanelRoute,
} = window.DPanel.composables;

const { appName, appVersion, brandColor } = useBranding();
const { colorMode, isDark, canToggle, toggle } = useColorMode();
const { user, roles, impersonation, sector } = usePanelAuth();
const { menuItems, visibleMenu, sectionLabel, resolveItemRouteName, isItemActive } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const {
    notifications,
    unreadCount,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    clearNotifications,
    startPolling,
} = usePanelNotifications();

const mobileOpen = ref(false);
const collapsed = useRemember(false, 'jm.sidebar.collapsed');
const expandedGroups = useRemember([], 'jm.sidebar.expanded');

const searchOpen = ref(false);
const searchQuery = ref('');
const searchIndex = ref(0);
const searchInputRef = ref(null);

const notifOpen = ref(false);
const notifRef = ref(null);

const toggleGroup = (id) => {
    expandedGroups.value = expandedGroups.value[0] === id ? [] : [id];
};
const isGroupExpanded = (id) => expandedGroups.value.includes(id);

const flatTools = computed(() => {
    const out = [];
    for (const item of visibleMenu.value) {
        const group = sectionLabel(item.section || 'General');
        if (item.children?.length) {
            for (const child of item.children) {
                if (!child.routeName) continue;
                out.push({
                    label: child.label,
                    hint: child.hint || group,
                    group,
                    iconClass: child.iconClass || item.iconClass || 'bi bi-grid',
                    href: panelRoute(child.routeName, child.routeParams || {}),
                });
            }
        } else {
            const routeName = resolveItemRouteName(item);
            if (!routeName) continue;
            out.push({
                label: item.label,
                hint: item.hint || group,
                group,
                iconClass: item.iconClass || 'bi bi-grid',
                href: panelRoute(routeName, item.routeParams || {}),
            });
        }
    }
    return out;
});

const filteredTools = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return flatTools.value.slice(0, 14);
    return flatTools.value
        .filter((item) => `${item.label} ${item.hint} ${item.group}`.toLowerCase().includes(q))
        .slice(0, 14);
});

const openSearch = async () => {
    searchOpen.value = true;
    searchIndex.value = 0;
    await nextTick();
    searchInputRef.value?.focus?.();
    searchInputRef.value?.select?.();
};

const closeSearch = () => {
    searchOpen.value = false;
    searchQuery.value = '';
};

const jumpToTool = (item) => {
    if (!item?.href) return;
    closeSearch();
    router.visit(item.href);
};

const onKeydown = (e) => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openSearch();
        return;
    }
    if (!searchOpen.value) return;
    const list = filteredTools.value;
    if (!list.length) return;
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        searchIndex.value = Math.min(list.length - 1, searchIndex.value + 1);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        searchIndex.value = Math.max(0, searchIndex.value - 1);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        jumpToTool(list[searchIndex.value]);
    }
};

const toggleNotifications = () => {
    notifOpen.value = !notifOpen.value;
    if (notifOpen.value) fetchNotifications();
};

const onOutsideClick = (e) => {
    if (!e.isTrusted) return;
    if (notifRef.value && !e.composedPath().includes(notifRef.value)) {
        notifOpen.value = false;
    }
};

const notifIcon = (status) => {
    if (status === 'completed') return 'bi-check-circle-fill text-emerald-400';
    if (status === 'failed' || status === 'blocked') return 'bi-x-circle-fill text-red-400';
    if (status === 'warning' || status === 'processing') return 'bi-exclamation-triangle-fill text-amber-400';
    return 'bi-info-circle-fill text-cyan-400';
};

onMounted(() => {
    if (expandedGroups.value.length === 0) {
        const activeGroup = menuItems.value.find(
            (item) => item.children && item.id && item.children.some((child) => isItemActive(child)),
        );
        if (activeGroup?.id) {
            expandedGroups.value = [activeGroup.id];
        }
    }
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('click', onOutsideClick);
    startPolling();
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('click', onOutsideClick);
});
</script>

<template>
    <div class="min-h-screen overflow-x-clip bg-slate-100 text-slate-900 transition-colors dark:bg-slate-950 dark:text-slate-100">
        <!-- Mobile backdrop -->
        <div
            v-if="mobileOpen"
            class="fixed inset-0 z-40 bg-slate-950/75 backdrop-blur-sm md:hidden"
            @click="mobileOpen = false"
        />

        <!-- Signature Deep-Navy Jupiter Sidebar (all 132+ pages) -->
        <aside
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
                collapsed ? 'md:w-[76px]' : 'md:w-[264px]',
            ]"
            class="jm-chrome fixed inset-y-0 left-0 z-50 flex w-[min(86vw,272px)] flex-col border-r transition-all duration-200 md:w-[264px]"
        >
            <div class="jm-brand-bar h-1 w-full shrink-0" :style="brandColor ? { background: brandColor } : undefined"></div>

            <!-- Brand header -->
            <div :class="collapsed ? 'justify-center px-2' : 'justify-between px-4'" class="flex h-16 items-center border-b border-white/10">
                <Link :href="panelRoute('dashboard')" class="flex items-center gap-2.5 overflow-hidden">
                    <ApplicationLogo
                        :sizeClass="collapsed ? 'w-[34px]' : 'w-[148px]'"
                        :src="collapsed ? '/sm_logo.png' : '/dpanel_logo.png'"
                        class="shrink-0 brightness-110"
                    />
                </Link>
                <button
                    type="button"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-white/10 hover:text-white md:hidden"
                    @click="mobileOpen = false"
                >
                    <i class="bi bi-x-lg text-sm"></i>
                </button>
            </div>

            <!-- Custom Jupiter Dark-Navy Navigation -->
            <nav :class="collapsed ? 'px-2' : 'px-3'" class="mt-2 min-h-0 flex-1 space-y-0.5 overflow-y-auto pb-4 scrollbar-thin">
                <template v-for="item in visibleMenu" :key="item.id || item.label">
                    <div
                        v-if="item.sectionStart"
                        :class="collapsed ? 'mx-2 my-2 border-t border-white/10' : 'px-2.5 pb-1 pt-3.5'"
                    >
                        <span v-if="!collapsed" class="text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400/80">
                            {{ sectionLabel(item.sectionStart) }}
                        </span>
                    </div>

                    <!-- Group item -->
                    <div v-if="item.children">
                        <button
                            type="button"
                            :class="[
                                collapsed ? 'justify-center px-2' : 'justify-between px-2.5',
                                'flex w-full items-center rounded-xl py-2 text-left text-slate-200 transition-colors hover:bg-white/10 hover:text-white',
                            ]"
                            :title="collapsed ? item.label : ''"
                            @click="toggleGroup(item.id)"
                        >
                            <span class="flex items-center gap-2.5">
                                <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white/10 text-cyan-300">
                                    <i :class="['text-[14px]', item.iconClass || 'bi bi-grid']"></i>
                                </span>
                                <span v-if="!collapsed" class="truncate text-[13px] font-medium">{{ item.label }}</span>
                            </span>
                            <i
                                v-if="!collapsed"
                                :class="['bi bi-chevron-down text-[11px] text-slate-400 transition-transform', isGroupExpanded(item.id) ? 'rotate-180' : '']"
                            ></i>
                        </button>

                        <div v-show="isGroupExpanded(item.id) && !collapsed" class="mt-0.5 space-y-0.5 pl-4">
                            <Link
                                v-for="child in item.children"
                                :key="child.label"
                                :href="panelRoute(child.routeName, child.routeParams ?? {})"
                                preserve-state
                                preserve-scroll
                                :class="[
                                    isItemActive(child)
                                        ? activePillClass + ' font-semibold'
                                        : 'border-l-2 border-transparent text-slate-300 hover:bg-white/5 hover:text-white',
                                    'flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-xs transition-colors',
                                ]"
                                @click="mobileOpen = false"
                            >
                                <i :class="['text-xs opacity-80', child.iconClass || 'bi bi-dot']"></i>
                                <span class="truncate">{{ child.label }}</span>
                            </Link>
                        </div>
                    </div>

                    <!-- Single route item -->
                    <Link
                        v-else-if="resolveItemRouteName(item)"
                        :href="panelRoute(resolveItemRouteName(item))"
                        preserve-state
                        preserve-scroll
                        :class="[
                            isItemActive(item)
                                ? activePillClass + ' font-semibold'
                                : 'border-l-2 border-transparent text-slate-300 hover:bg-white/10 hover:text-white',
                            collapsed ? 'justify-center px-2' : 'px-2.5',
                            'flex items-center gap-2.5 rounded-xl py-2 text-[13px] transition-colors',
                        ]"
                        :title="collapsed ? item.label : ''"
                        @click="mobileOpen = false"
                    >
                        <span
                            :class="[
                                'inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg',
                                isItemActive(item) ? 'bg-cyan-400/20 text-cyan-200' : 'bg-white/10 text-slate-300',
                            ]"
                        >
                            <i :class="['text-[14px]', item.iconClass || 'bi bi-grid']"></i>
                        </span>
                        <span v-if="!collapsed" class="truncate">{{ item.label }}</span>
                    </Link>
                </template>
            </nav>

            <!-- Sidebar status footer -->
            <div class="border-t border-white/10 px-3.5 py-3">
                <div :class="collapsed ? 'justify-center' : 'justify-between'" class="flex items-center gap-2">
                    <div v-if="!collapsed" class="min-w-0">
                        <div class="flex items-center gap-1.5 text-[11px] font-semibold text-emerald-400">
                            <span class="h-2 w-2 rounded-full bg-emerald-400 shadow-[0_0_8px_rgba(52,211,153,0.8)]"></span>
                            <span class="truncate">{{ appName }}</span>
                        </div>
                        <p class="text-[10px] text-slate-400">Jupiter Modern · v{{ appVersion }}</p>
                    </div>
                    <button
                        v-if="canToggle"
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-white/15 bg-white/5 text-slate-200 hover:bg-white/15"
                        :aria-label="isDark ? t('layout.dayMode') : t('layout.nightMode')"
                        :title="isDark ? t('layout.dayMode') : t('layout.nightMode')"
                        @click="toggle"
                    >
                        <i :class="['text-xs', isDark ? 'bi bi-sun-fill text-amber-300' : 'bi bi-moon-stars-fill text-cyan-300']"></i>
                    </button>
                </div>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div :class="collapsed ? 'md:pl-[76px]' : 'md:pl-[264px]'" class="flex min-h-screen flex-col transition-all duration-200">
            <!-- Signature Deep-Navy Jupiter Topbar (unmistakable on desktop & mobile!) -->
            <header class="jm-topbar sticky top-0 z-30 border-b shadow-md shadow-slate-950/15">
                <div class="jm-brand-bar h-1 w-full" :style="brandColor ? { background: brandColor } : undefined"></div>
                <div class="flex h-[56px] items-center justify-between gap-1.5 px-2.5 sm:h-[60px] sm:gap-2.5 sm:px-6">
                    <!-- Left controls -->
                    <div class="flex min-w-0 items-center gap-1.5 sm:gap-2">
                        <button
                            type="button"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/5 text-slate-100 hover:bg-white/15 sm:h-9 sm:w-9 md:hidden"
                            :aria-label="t('layout.openSidebar')"
                            @click="mobileOpen = true"
                        >
                            <i class="bi bi-list text-lg"></i>
                        </button>
                        <button
                            type="button"
                            class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/5 text-slate-200 hover:bg-white/15 md:inline-flex"
                            :aria-label="collapsed ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                            @click="collapsed = !collapsed"
                        >
                            <i :class="['bi text-sm', collapsed ? 'bi-text-indent-left' : 'bi-text-indent-right']"></i>
                        </button>

                        <!-- Mobile brand label -->
                        <Link
                            :href="panelRoute('dashboard')"
                            class="inline-flex min-w-0 items-center gap-1.5 truncate rounded-lg border border-cyan-400/25 bg-cyan-500/10 px-2.5 py-1 text-xs font-semibold text-cyan-200 md:hidden"
                        >
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-400"></span>
                            <span class="truncate">{{ appName }}</span>
                        </Link>
                    </div>

                    <!-- Center Quick Jump -->
                    <div class="hidden max-w-md flex-1 md:block">
                        <button
                            type="button"
                            class="flex h-9 w-full items-center gap-2.5 rounded-xl border border-white/15 bg-white/5 px-3.5 text-xs text-slate-300 transition-all hover:border-cyan-400/50 hover:bg-white/10 hover:text-white"
                            @click="openSearch"
                        >
                            <i class="bi bi-search text-xs text-cyan-300"></i>
                            <span class="truncate">{{ t('layout.searchButton') }}</span>
                            <kbd class="ml-auto rounded border border-white/20 bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold text-slate-300">⌘K</kbd>
                        </button>
                    </div>

                    <!-- Right actions -->
                    <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                        <button
                            type="button"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-xl border border-white/15 bg-white/5 text-slate-200 hover:bg-white/15 sm:h-9 sm:w-9 md:hidden"
                            :aria-label="t('layout.openSearch')"
                            @click="openSearch"
                        >
                            <i class="bi bi-search text-xs"></i>
                        </button>

                        <button
                            v-if="canToggle"
                            type="button"
                            class="hidden h-9 w-9 items-center justify-center rounded-xl border border-white/15 bg-white/5 text-slate-200 hover:bg-white/15 sm:inline-flex"
                            :aria-label="isDark ? t('layout.dayMode') : t('layout.nightMode')"
                            @click="toggle"
                        >
                            <i :class="['text-xs', isDark ? 'bi bi-sun-fill text-amber-300' : 'bi bi-moon-stars-fill text-cyan-300']"></i>
                        </button>

                        <LanguageSwitch />

                        <!-- Notifications -->
                        <div ref="notifRef" class="relative">
                            <button
                                type="button"
                                class="relative inline-flex h-8 w-8 items-center justify-center rounded-xl border border-white/15 bg-white/5 text-slate-200 hover:bg-white/15 sm:h-9 sm:w-9"
                                :aria-label="t('layout.notifications')"
                                @click.stop="toggleNotifications"
                            >
                                <i class="bi bi-bell text-xs"></i>
                                <span
                                    v-if="unreadCount > 0"
                                    class="absolute -right-1 -top-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-cyan-400 px-1 text-[10px] font-bold text-slate-950 ring-2 ring-slate-900"
                                >
                                    {{ unreadCount > 9 ? '9+' : unreadCount }}
                                </span>
                            </button>

                            <div
                                v-if="notifOpen"
                                class="fixed inset-x-3 top-16 z-50 w-auto overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-2xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80"
                            >
                                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                                    <h3 class="text-xs font-semibold uppercase tracking-wider">{{ t('layout.notifications') }}</h3>
                                    <div class="flex items-center gap-2 text-xs">
                                        <button v-if="unreadCount > 0" type="button" class="text-indigo-600 hover:underline dark:text-cyan-400" @click="markAllAsRead">
                                            {{ t('layout.markAllRead') }}
                                        </button>
                                        <button v-if="notifications.length" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" @click="clearNotifications">
                                            {{ t('layout.clearAll') }}
                                        </button>
                                    </div>
                                </div>

                                <div class="max-h-72 overflow-y-auto">
                                    <template v-if="notifications.length">
                                        <div
                                            v-for="item in notifications"
                                            :key="item.id"
                                            class="flex cursor-pointer items-start gap-2.5 border-b border-slate-100 px-4 py-3 text-xs hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                                            :class="{ 'bg-indigo-50/50 dark:bg-indigo-950/30': !item.read }"
                                            @click="markAsRead(item.id)"
                                        >
                                            <i :class="['bi mt-0.5 text-sm', notifIcon(item.status)]"></i>
                                            <div class="min-w-0 flex-1">
                                                <p class="font-semibold">{{ item.title }}</p>
                                                <p v-if="item.message" class="mt-0.5 text-slate-500 dark:text-slate-400">{{ item.message }}</p>
                                                <p v-if="item.time" class="mt-1 text-[10px] text-slate-400">{{ item.time }}</p>
                                            </div>
                                        </div>
                                    </template>
                                    <div v-else class="px-4 py-8 text-center text-xs text-slate-400">
                                        <i class="bi bi-bell-slash block text-2xl opacity-60"></i>
                                        <p class="mt-2">{{ t('layout.noNotifications') }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <span class="hidden sm:inline-flex">
                            <dengr-apps />
                        </span>

                        <ThemeButton class="hidden min-[420px]:inline-flex" />
                        <TopbarProfileMenu
                            :user="user || {}"
                            :roles="roles"
                            :impersonation="impersonation"
                            :theme="colorMode"
                            :show-theme-toggle="canToggle"
                            :app-name="appName"
                            :app-version="appVersion"
                            :panel-route="panelRoute"
                            @toggle-theme="toggle"
                        />
                    </div>
                </div>
            </header>

            <!-- Page body (ALL 132+ built-in & custom pages render here) -->
            <main class="min-w-0 flex-1 px-3 py-5 sm:px-6 sm:py-6 lg:px-8">
                <ImpersonationBanner />

                <div v-if="$slots.header" class="mb-5 border-b border-slate-200/80 pb-4 dark:border-slate-800/80 sm:mb-6">
                    <slot name="header" />
                </div>

                <slot />
            </main>

            <!-- Branded Jupiter Footer -->
            <footer class="border-t border-slate-200/80 bg-white/70 px-4 py-4 text-xs text-slate-500 backdrop-blur dark:border-slate-800/80 dark:bg-slate-900/70 dark:text-slate-400 sm:px-6 lg:px-8">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="flex items-center gap-2">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ appName }}</strong>
                        <span>v{{ appVersion }} · {{ t('layout.footerTagline') }}</span>
                    </span>
                    <span class="flex items-center gap-3">
                        <a href="/privacy-policy" target="_blank" class="hover:text-indigo-600 dark:hover:text-cyan-400">{{ t('layout.privacyPolicy') }}</a>
                        <a href="/terms-and-conditions" target="_blank" class="hover:text-indigo-600 dark:hover:text-cyan-400">{{ t('layout.terms') }}</a>
                    </span>
                </div>
            </footer>
        </div>

        <!-- Quick Jump Command Palette -->
        <Modal :show="searchOpen" maxWidth="xl" @close="closeSearch">
            <div class="border-b border-slate-200 p-4 dark:border-slate-800">
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 dark:border-slate-700 dark:bg-slate-950/60">
                    <i class="bi bi-search text-indigo-500 dark:text-cyan-400"></i>
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="text"
                        :placeholder="t('layout.searchPlaceholder')"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 outline-none focus:ring-0 dark:text-slate-100"
                    />
                    <kbd class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 dark:border-slate-700 dark:bg-slate-800">ESC</kbd>
                </div>
            </div>
            <div class="max-h-[55vh] overflow-y-auto p-3">
                <template v-if="filteredTools.length">
                    <button
                        v-for="(item, idx) in filteredTools"
                        :key="`${item.group}-${item.label}-${item.href}`"
                        type="button"
                        class="flex w-full items-center gap-3 rounded-xl border px-3.5 py-2.5 text-left transition-colors"
                        :class="idx === searchIndex
                            ? 'border-indigo-400 bg-indigo-50/80 dark:border-cyan-500/60 dark:bg-cyan-950/30'
                            : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-800/60'"
                        @mouseenter="searchIndex = idx"
                        @click="jumpToTool(item)"
                    >
                        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600 dark:bg-indigo-950/80 dark:text-cyan-300">
                            <i :class="['text-sm', item.iconClass]"></i>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ item.label }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
                        </span>
                        <span class="shrink-0 rounded-md border border-slate-200 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-700 dark:text-slate-400">
                            {{ item.group }}
                        </span>
                    </button>
                </template>
                <div v-else class="py-10 text-center text-sm text-slate-400">
                    {{ t('layout.noResults') }}
                </div>
            </div>
        </Modal>
    </div>
</template>
