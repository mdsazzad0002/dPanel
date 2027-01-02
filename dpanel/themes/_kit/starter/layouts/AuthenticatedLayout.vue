<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const {
    ApplicationLogo,
    ColorModeToggle,
    ImpersonationBanner,
    LanguageSwitch,
    SidebarNav,
    ThemeButton,
    TopbarProfileMenu,
} = window.DPanel.components;

const {
    useBranding,
    useColorMode,
    usePanelAuth,
    usePanelRoute,
} = window.DPanel.composables;

const { appName, appVersion, brandColor } = useBranding();
const { colorMode, canToggle, toggle } = useColorMode();
const { user, roles, impersonation } = usePanelAuth();
const { panelRoute } = usePanelRoute();

const mobileOpen = ref(false);
const collapsed = ref(false);
</script>

<template>
    <div class="min-h-screen bg-slate-100 text-slate-900 transition-colors dark:bg-slate-950 dark:text-slate-100">
        <!-- Mobile backdrop -->
        <div
            v-if="mobileOpen"
            class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-sm md:hidden"
            @click="mobileOpen = false"
        />

        <!-- Sidebar -->
        <aside
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
                collapsed ? 'md:w-20' : 'md:w-72',
            ]"
            class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-200/80 bg-white transition-all duration-200 dark:border-slate-800 dark:bg-slate-900"
        >
            <div v-if="brandColor" class="h-1 w-full shrink-0" :style="{ backgroundColor: brandColor }"></div>

            <div class="flex h-16 items-center justify-between border-b border-slate-200/80 px-4 dark:border-slate-800">
                <Link :href="panelRoute('dashboard')" class="flex items-center gap-2">
                    <ApplicationLogo
                        :sizeClass="collapsed ? 'w-[36px]' : 'w-[160px]'"
                        :src="collapsed ? '/sm_logo.png' : '/dpanel_logo.png'"
                    />
                </Link>
                <button
                    type="button"
                    class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 md:hidden dark:hover:bg-slate-800"
                    @click="mobileOpen = false"
                >
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <SidebarNav :collapsed="collapsed" class="mt-3 flex-1" />

            <div class="flex items-center justify-between border-t border-slate-200/80 px-4 py-3 text-xs text-slate-400 dark:border-slate-800">
                <span v-if="!collapsed">{{ appName }} v{{ appVersion }}</span>
                <ColorModeToggle />
            </div>
        </aside>

        <!-- Main content -->
        <div :class="collapsed ? 'md:pl-20' : 'md:pl-72'" class="transition-all duration-200">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90 sm:px-6">
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-600 md:hidden dark:border-slate-700 dark:text-slate-300"
                        @click="mobileOpen = true"
                    >
                        <i class="bi bi-list"></i>
                    </button>
                    <button
                        type="button"
                        class="hidden h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 md:inline-flex dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                        @click="collapsed = !collapsed"
                    >
                        <i :class="['bi', collapsed ? 'bi-text-indent-left' : 'bi-text-indent-right']"></i>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <LanguageSwitch />
                    <ThemeButton class="hidden min-[420px]:inline-flex" />
                    <ColorModeToggle />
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
            </header>

            <main class="px-4 py-6 sm:px-6">
                <ImpersonationBanner />

                <div v-if="$slots.header" class="mb-6">
                    <slot name="header" />
                </div>

                <slot />
            </main>

            <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 px-4 py-4 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400 sm:px-6">
                <span>{{ appName }} v{{ appVersion }} - {{ t('layout.footerTagline') }}</span>
                <span class="flex items-center gap-3">
                    <a href="/privacy-policy" target="_blank" class="hover:text-slate-700 dark:hover:text-slate-200">{{ t('layout.privacyPolicy') }}</a>
                    <a href="/terms-and-conditions" target="_blank" class="hover:text-slate-700 dark:hover:text-slate-200">{{ t('layout.terms') }}</a>
                </span>
            </footer>
        </div>
    </div>
</template>
