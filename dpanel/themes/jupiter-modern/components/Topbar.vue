<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useText } from '../lib/text';

const emit = defineEmits(['open-menu', 'search']);

const { t } = useI18n();
const text = useText();
const page = usePage();
const { LanguageSwitch, ThemeButton, TopbarProfileMenu } = window.DPanel.components;
const { useBranding, useColorMode, usePanelAuth, usePanelNotifications, usePanelRoute } = window.DPanel.composables;
const { appName, appVersion } = useBranding();
const { colorMode, canToggle, toggle } = useColorMode();
const { user, roles, impersonation } = usePanelAuth();
const { panelRoute } = usePanelRoute();
const { notifications, unreadCount, fetchNotifications, markAsRead, markAllAsRead, clearNotifications, startPolling } = usePanelNotifications();

// Only the dashboard receives the state of the services, so the pill shows there.
const gateway = computed(() => page.props.dashboardStats?.services?.drust_gateway ?? null);
const gatewayUp = computed(() => ['running', 'active', 'online'].includes(String(gateway.value).toLowerCase()));
const gatewayKnown = computed(() => gateway.value && !['unknown', 'not-installed'].includes(String(gateway.value).toLowerCase()));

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
    <header class="jm-top sticky top-0 z-30 flex h-[62px] items-center gap-2 border-b px-3 sm:px-6">
        <button type="button" class="jm-ghost h-9 w-9 md:hidden" :aria-label="t('layout.openSidebar')" @click="emit('open-menu')"><i class="bi bi-list text-xl"></i></button>

        <div class="hidden min-w-0 flex-1 md:flex lg:justify-center">
            <button type="button" class="jm-search flex h-9 w-full max-w-[26rem] items-center gap-2.5 rounded-lg border px-3 text-[13px]" @click="emit('search')">
                <i class="bi bi-search text-[13px]"></i>
                <span class="truncate">{{ t('layout.searchButton') }}</span>
                <kbd class="jm-chip ml-auto rounded px-1.5 py-0.5 font-sans text-[10px] font-medium">⌘K</kbd>
            </button>
        </div>

        <div class="jm-tools ml-auto flex shrink-0 items-center gap-0.5 sm:gap-1">
            <span v-if="gatewayKnown" class="jm-pill mr-1 hidden h-[30px] items-center gap-2 whitespace-nowrap rounded-full border px-3 text-xs font-medium xl:inline-flex">
                <span :class="['h-[7px] w-[7px] rounded-full', gatewayUp ? 'bg-emerald-500' : 'bg-red-500']"></span>
                {{ text(gatewayUp ? 'gatewayOnline' : 'gatewayOffline') }}
            </span>
            <button type="button" class="jm-ghost h-9 w-9 md:hidden" :aria-label="t('layout.openSearch')" @click="emit('search')"><i class="bi bi-search text-sm"></i></button>
            <LanguageSwitch />
            <ThemeButton class="hidden min-[400px]:inline-flex" />
            <span class="hidden sm:inline-flex"><dengr-apps /></span>

            <div ref="bell" class="relative">
                <button type="button" class="jm-ghost relative h-9 w-9" :aria-label="t('layout.notifications')" :title="t('layout.notifications')" :aria-expanded="bellOpen" @click="toggleBell">
                    <i class="bi bi-bell text-base"></i>
                    <span v-if="unreadCount > 0" class="absolute right-2 top-1.5 h-[7px] w-[7px] rounded-full bg-red-500"></span>
                </button>
                <div v-if="bellOpen" class="jm-pop fixed inset-x-3 top-[58px] z-50 overflow-hidden rounded-xl border sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-1.5 sm:w-80">
                    <div class="jm-line flex items-center justify-between border-b px-4 py-3">
                        <h3 class="text-sm font-semibold">{{ t('layout.notifications') }}</h3>
                        <span class="flex items-center gap-3 text-xs">
                            <button v-if="unreadCount > 0" type="button" class="text-blue-600 hover:underline dark:text-blue-400" @click="markAllAsRead">{{ t('layout.markAllRead') }}</button>
                            <button v-if="notifications.length" type="button" class="text-slate-500 hover:underline dark:text-slate-400" @click="clearNotifications">{{ t('layout.clearAll') }}</button>
                        </span>
                    </div>
                    <div class="max-h-80 overflow-y-auto">
                        <button
                            v-for="note in notifications"
                            :key="note.id"
                            type="button"
                            :class="['jm-line flex w-full items-start gap-3 border-b px-4 py-3 text-left text-xs last:border-b-0 hover:bg-slate-50 dark:hover:bg-slate-800', note.read && 'opacity-70']"
                            @click="markAsRead(note.id)"
                        >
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
