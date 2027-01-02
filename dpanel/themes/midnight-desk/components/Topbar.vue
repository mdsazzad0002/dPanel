<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useMenu } from '../lib/menu';
import { useText } from '../lib/text';

const emit = defineEmits(['open-menu', 'toggle', 'search']);

const { t } = useI18n();
const text = useText();
const { LanguageSwitch, ThemeButton, TopbarProfileMenu } = window.DPanel.components;
const { useBranding, useColorMode, usePanelAuth, usePanelNotifications, usePanelRoute } = window.DPanel.composables;
const { appName, appVersion } = useBranding();
const { colorMode, isDark, canToggle, toggle } = useColorMode();
const { user, roles, impersonation } = usePanelAuth();
const { panelRoute } = usePanelRoute();
const { current } = useMenu();
const { notifications, unreadCount, fetchNotifications, markAsRead, markAllAsRead, clearNotifications, startPolling } = usePanelNotifications();

const bell = ref(null);
const bellOpen = ref(false);
const toggleBell = () => {
    bellOpen.value = !bellOpen.value;
    if (bellOpen.value) fetchNotifications();
};
const onClick = (event) => {
    if (bell.value && !event.composedPath().includes(bell.value)) bellOpen.value = false;
};
const noteIcon = (status) => ({
    completed: 'bi-check-circle text-emerald-500',
    failed: 'bi-x-circle text-red-500',
    blocked: 'bi-x-circle text-red-500',
    warning: 'bi-exclamation-triangle text-amber-500',
    processing: 'bi-arrow-repeat text-amber-500',
}[status] ?? 'bi-info-circle text-blue-500');

onMounted(() => {
    document.addEventListener('click', onClick);
    startPolling();
});
onUnmounted(() => document.removeEventListener('click', onClick));
</script>

<template>
    <header class="md-top sticky top-0 z-30 flex h-16 items-center gap-2 border-b px-3 sm:gap-3 sm:px-7">
        <button type="button" class="md-square h-9 w-9 md:hidden" :aria-label="t('layout.openSidebar')" @click="emit('open-menu')"><i class="bi bi-list text-lg"></i></button>
        <button type="button" class="md-square hidden h-9 w-9 md:inline-flex" :aria-label="t('layout.collapseSidebar')" :title="t('layout.collapseSidebar')" @click="emit('toggle')"><i class="bi bi-list text-lg"></i></button>

        <nav class="hidden min-w-0 items-center gap-2.5 text-sm sm:flex" aria-label="Breadcrumb">
            <Link :href="panelRoute('dashboard')" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white" :aria-label="t('dashboard.title')"><i class="bi bi-house"></i></Link>
            <i class="bi bi-chevron-right text-[10px] text-slate-400 dark:text-slate-500"></i>
            <template v-if="current">
                <span class="hidden truncate text-slate-500 dark:text-slate-400 xl:inline">{{ current.group }}</span>
                <i class="bi bi-chevron-right hidden text-[10px] text-slate-400 dark:text-slate-500 xl:inline"></i>
            </template>
            <span class="truncate font-semibold text-slate-900 dark:text-white">{{ current?.label ?? t('dashboard.title') }}</span>
        </nav>

        <div class="md-tools ml-auto flex min-w-0 shrink-0 items-center gap-1.5 sm:gap-2">
            <button type="button" class="md-jump hidden h-9 w-44 items-center gap-2.5 rounded-[10px] border px-3 text-[13px] lg:flex xl:w-72" @click="emit('search')">
                <i class="bi bi-search text-xs"></i><span class="truncate">{{ text('jump') }}</span><kbd class="md-key ml-auto">Ctrl K</kbd>
            </button>
            <button type="button" class="md-square h-9 w-9 lg:hidden" :aria-label="t('layout.openSearch')" @click="emit('search')"><i class="bi bi-search text-xs"></i></button>
            <button v-if="canToggle" type="button" class="md-square hidden h-9 w-9 min-[480px]:inline-flex" :aria-label="isDark ? t('layout.dayMode') : t('layout.nightMode')" :title="isDark ? t('layout.dayMode') : t('layout.nightMode')" @click="toggle"><i :class="['bi text-sm', isDark ? 'bi-sun' : 'bi-moon']"></i></button>
            <ThemeButton class="hidden min-[380px]:inline-flex" />
            <LanguageSwitch />

            <div ref="bell" class="relative">
                <button type="button" class="md-square relative h-9 w-9" :aria-label="t('layout.notifications')" :title="t('layout.notifications')" :aria-expanded="bellOpen" @click="toggleBell">
                    <i class="bi bi-bell text-sm"></i>
                    <span v-if="unreadCount > 0" class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-[#fff]">{{ unreadCount > 9 ? '9+' : unreadCount }}</span>
                </button>
                <div v-if="bellOpen" class="md-pop fixed inset-x-3 top-[60px] z-50 overflow-hidden rounded-xl border sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80">
                    <div class="md-line flex items-center justify-between border-b px-4 py-3">
                        <h3 class="text-sm font-bold">{{ t('layout.notifications') }}</h3>
                        <span class="flex items-center gap-3 text-xs">
                            <button v-if="unreadCount > 0" type="button" class="text-blue-600 hover:underline dark:text-blue-400" @click="markAllAsRead">{{ t('layout.markAllRead') }}</button>
                            <button v-if="notifications.length" type="button" class="text-slate-500 hover:underline dark:text-slate-400" @click="clearNotifications">{{ t('layout.clearAll') }}</button>
                        </span>
                    </div>
                    <div class="max-h-80 overflow-y-auto">
                        <button v-for="note in notifications" :key="note.id" type="button" :class="['md-line flex w-full items-start gap-3 border-b px-4 py-3 text-left text-xs last:border-b-0', note.read && 'opacity-70']" @click="markAsRead(note.id)">
                            <i :class="['bi mt-0.5 text-sm', noteIcon(note.status)]"></i>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{ note.title }}</span>
                                <span v-if="note.message" class="mt-0.5 block text-slate-600 dark:text-slate-300">{{ note.message }}</span>
                                <span v-if="note.time" class="mt-1 block text-[11px] text-slate-500 dark:text-slate-400">{{ note.time }}</span>
                            </span>
                        </button>
                        <p v-if="!notifications.length" class="px-4 py-9 text-center text-xs text-slate-500 dark:text-slate-400">{{ t('layout.noNotifications') }}</p>
                    </div>
                </div>
            </div>
            <span class="hidden sm:inline-flex"><dengr-apps /></span>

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
</template>
