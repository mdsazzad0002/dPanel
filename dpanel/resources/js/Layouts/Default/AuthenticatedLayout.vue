<script setup>
import { computed, onMounted, onUnmounted, provide, ref } from 'vue';
import { Link, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import LanguageSwitch from '@/Components/i18n/LanguageSwitch.vue';
import { usePanelStore } from '@/stores/panel';
import LayoutPart from '@/theme/LayoutPart';
import { PANEL_SHELL, useBranding, usePanelAuth, usePanelMenu, usePanelRoute } from '@/theme/composables';
import { getNavigation } from '@/theme/registry';
import ImpersonationBanner from '@/Layouts/components/ImpersonationBanner.vue';
import NotificationBell from '@/Layouts/components/NotificationBell.vue';
import QuickActions from '@/Layouts/components/QuickActions.vue';
import SearchPalette from '@/Layouts/components/SearchPalette.vue';
import SidebarMenu from '@/Layouts/components/SidebarMenu.vue';
import ThemeButton from '@/Layouts/components/ThemeButton.vue';
import TopbarProfileMenu from '@/Layouts/components/TopbarProfileMenu.vue';
import DefaultFooter from '@/Layouts/Default/parts/Footer.vue';
import DefaultSidebar from '@/Layouts/Default/parts/Sidebar.vue';
import DefaultTopbar from '@/Layouts/Default/parts/Topbar.vue';
import TopNav from '@/Layouts/Default/parts/TopNav.vue';

const { t } = useI18n();
const panel = usePanelStore();

const { panelRoute } = usePanelRoute();
// brandColor (Settings -> Branding) is a thin bar over the sidebar and the page.
const { appName, appVersion, brandColor } = useBranding();
const { user: currentUser, roles: userRoles, impersonation } = usePanelAuth();
const { visibleMenu, resolveItemRouteName, isItemActive } = usePanelMenu();

const sidebarOpen = useRemember(false, 'layout.sidebar.open');
const collapsedOnDesktop = useRemember(false, 'layout.sidebar.collapsed');
const searchRef = ref(null);
const openSearch = () => searchRef.value?.open();

// On a phone the sidebar is a drawer, which always shows the labels.
const desktop = window.matchMedia('(min-width: 768px)');
const isDesktop = ref(desktop.matches);
const onDesktopChange = (event) => { isDesktop.value = event.matches; };
onMounted(() => desktop.addEventListener('change', onDesktopChange));
onUnmounted(() => desktop.removeEventListener('change', onDesktopChange));
const sidebarCollapsed = computed(() => collapsedOnDesktop.value && isDesktop.value);

// A theme can put the menu in a bar under the top bar instead (`design.layout.navigation`).
const menuOnTop = computed(() => getNavigation() === 'top');
const menuHref = (item) => {
    const routeName = resolveItemRouteName(item);

    return routeName ? panelRoute(routeName, item.routeParams ?? {}) : null;
};

const theme = computed(() => panel.effectiveTheme);
const canToggleColorMode = computed(() => panel.canToggleColorMode);

// Through the panel store (stores/panel.js): it paints <html>, mirrors the
// choice to localStorage for the next first paint, and keeps it in IndexedDB.
const toggleTheme = () => {
    panel.toggleTheme();
};

const toggleSidebar = () => {
    collapsedOnDesktop.value = !collapsedOnDesktop.value;
};

// For theme parts (usePanelShell() in theme/composables.js).
provide(PANEL_SHELL, {
    collapsed: computed(() => sidebarCollapsed.value),
    openSidebar: () => { sidebarOpen.value = true; },
    closeSidebar: () => { sidebarOpen.value = false; },
    toggleSidebar,
    openSearch,
});
</script>

<template>
    <div data-dp-part="shell" class="min-h-screen bg-slate-100 text-slate-900 transition-colors dark:bg-slate-950 dark:text-slate-100">
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-sm md:hidden"
            @click="sidebarOpen = false"
        />

        <!-- With the menu on top, this is the drawer of small screens only. -->
        <aside
            data-dp-part="sidebar"
            :data-dp-open="sidebarOpen ? '' : null"
            :data-dp-collapsed="sidebarCollapsed ? '' : null"
            :class="[
                sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
                menuOnTop ? 'md:hidden' : sidebarCollapsed ? 'md:w-20' : 'md:w-72'
            ]"
            class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-200/80 bg-white transition-all duration-300 dark:border-slate-700/80 dark:bg-slate-900"
        >
            <div v-if="brandColor" class="h-1 w-full shrink-0" :style="{ backgroundColor: brandColor }"></div>
            <LayoutPart name="sidebar" :fallback="DefaultSidebar">
                <template #logo>
                    <div :class="sidebarCollapsed ? 'justify-center' : 'justify-between'" class="flex h-16 items-center border-b border-slate-200/80 px-4 dark:border-slate-700/80">
                        <Link :href="panelRoute('dashboard')" class="flex items-center gap-2">
                            <ApplicationLogo v-if="!sidebarCollapsed" sizeClass="w-[180px]" src="/dpanel_logo.png" class="shrink-0" />
                            <ApplicationLogo v-else sizeClass="w-[40px]" src="/sm_logo.png" class="shrink-0" />
                        </Link>
                        <button
                            class="rounded-lg p-2 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-600 md:hidden dark:hover:bg-slate-800 dark:hover:text-slate-300"
                            @click="sidebarOpen = false"
                        >
                            <span class="sr-only">Close sidebar</span>
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M6 18L18 6" />
                            </svg>
                        </button>
                    </div>
                </template>
                <template #menu>
                    <SidebarMenu :collapsed="sidebarCollapsed" class="mt-3 flex-1" />
                </template>
                <template #footer>
                    <div class="border-t border-slate-200/80 px-4 py-3 dark:border-slate-700/80">
                        <div :class="sidebarCollapsed ? 'justify-center' : 'justify-between'" class="flex items-center">
                            <span v-if="!sidebarCollapsed" class="text-xs text-slate-400 dark:text-slate-500">{{ appName }} v{{ appVersion }}</span>
                            <button
                                v-if="canToggleColorMode"
                                @click="toggleTheme"
                                class="rounded-lg p-2 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-300"
                                :aria-label="theme === 'dark' ? t('layout.dayMode') : t('layout.nightMode')"
                                :title="theme === 'dark' ? t('layout.dayMode') : t('layout.nightMode')"
                            >
                                <i :class="['text-base', theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill']"></i>
                            </button>
                        </div>
                    </div>
                </template>
            </LayoutPart>
        </aside>

        <!-- Main Content -->
        <div
            data-dp-part="content"
            :data-dp-collapsed="sidebarCollapsed ? '' : null"
            :class="menuOnTop ? '' : sidebarCollapsed ? 'md:pl-20' : 'md:pl-72'"
            class="transition-all duration-300"
        >
            <div v-if="brandColor && menuOnTop" class="hidden h-1 w-full md:block" :style="{ backgroundColor: brandColor }"></div>
            <LayoutPart name="topbar" :fallback="DefaultTopbar">
                <template #toggle>
                    <div class="flex items-center gap-1.5">
                        <!-- Mobile Menu Button -->
                        <button
                            class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-slate-100 md:hidden dark:text-slate-300 dark:hover:bg-slate-800"
                            @click="sidebarOpen = true"
                        >
                            <span class="sr-only">{{ t('layout.openSidebar') }}</span>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>

                        <Link v-if="menuOnTop" :href="panelRoute('dashboard')" class="hidden shrink-0 md:block">
                            <ApplicationLogo sizeClass="w-[150px]" src="/dpanel_logo.png" />
                        </Link>
                        <!-- Sidebar Toggle (Desktop) -->
                        <button
                            v-else
                            type="button"
                            class="hidden h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900/70 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800/80 md:inline-flex"
                            :aria-label="sidebarCollapsed ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                            :title="sidebarCollapsed ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                            @click="toggleSidebar"
                        >
                            <i :class="['bi text-xs', sidebarCollapsed ? 'bi-text-indent-left' : 'bi-text-indent-right']"></i>
                        </button>
                    </div>
                </template>
                <template #search>
                    <div class="hidden min-w-0 max-w-xl flex-1 md:block">
                        <button
                            @click="openSearch"
                            class="flex h-9 w-full items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs text-slate-500 transition-all hover:border-slate-300 hover:bg-slate-100 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400 dark:hover:border-slate-600 dark:hover:bg-slate-700 dark:hover:text-slate-300"
                        >
                            <i class="bi bi-search text-xs"></i>
                            <span class="truncate">{{ t('layout.searchButton') }}</span>
                            <kbd class="ml-auto rounded border border-slate-300 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-500">⌘K</kbd>
                        </button>
                    </div>
                </template>
                <template #actions>
                    <div class="flex shrink-0 items-center gap-1 sm:gap-1.5">
                        <!-- Mobile Search Button -->
                        <button
                            type="button"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900/70 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800/80 md:hidden"
                            :aria-label="t('layout.openSearch')"
                            :title="t('layout.openSearch')"
                            @click="openSearch"
                        >
                            <i class="bi bi-search text-xs"></i>
                        </button>

                        <LanguageSwitch />
                        <ThemeButton class="hidden min-[420px]:inline-flex" />
                        <NotificationBell />
                        <QuickActions />
                        <dengr-apps />

                        <TopbarProfileMenu
                            :user="currentUser ?? {}"
                            :roles="userRoles"
                            :impersonation="impersonation"
                            :theme="theme"
                            :show-theme-toggle="canToggleColorMode"
                            :app-name="appName"
                            :app-version="appVersion"
                            :panel-route="panelRoute"
                            @toggle-theme="toggleTheme"
                        />
                    </div>
                </template>
            </LayoutPart>

            <TopNav v-if="menuOnTop" :menu="visibleMenu" :is-active="isItemActive" :href-of="menuHref" />

            <main data-dp-part="main" class="px-4 py-6 sm:px-6">
                <ImpersonationBanner />
                <!-- Page Header with Breadcrumb -->
                <div class="mb-6">
                    <slot name="header">
                        <div class="flex items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
                            <Link :href="panelRoute('dashboard')" class="hover:text-slate-700 dark:hover:text-slate-300">
                                <i class="bi bi-house-door"></i>
                            </Link>
                            <i class="bi bi-chevron-right text-xs"></i>
                            <span class="font-medium text-slate-900 dark:text-slate-100">{{ t('layout.dashboard') }}</span>
                        </div>
                        <h1 class="mt-2 text-2xl font-bold text-slate-900 dark:text-slate-100">{{ t('layout.dashboard') }}</h1>
                    </slot>
                </div>

                <slot />
            </main>

            <LayoutPart name="footer" :fallback="DefaultFooter">
                <template #version>
                    <span>{{ appName }} v{{ appVersion }} - {{ t('layout.footerTagline') }}</span>
                </template>
                <template #links>
                    <span class="flex items-center gap-3">
                        <a href="/privacy-policy" target="_blank" class="hover:text-slate-700 dark:hover:text-slate-200">{{ t('layout.privacyPolicy') }}</a>
                        <a href="/terms-and-conditions" target="_blank" class="hover:text-slate-700 dark:hover:text-slate-200">{{ t('layout.terms') }}</a>
                    </span>
                </template>
            </LayoutPart>
        </div>

        <SearchPalette ref="searchRef" />
    </div>
</template>

