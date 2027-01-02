<script>
import { ref as moduleRef } from 'vue';

// Module scope, not per instance: every page mounts its own layout, so the
// notification panel stays open across Inertia visits until an outside click.
const notificationsOpenState = moduleRef(false);
</script>

<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { usePanelRoute } from '@/theme/composables';

const { t } = useI18n();
const { panelRoute } = usePanelRoute();

// Notification state — backed by NotificationController (app/Http/Controllers/NotificationController.php),
// polled periodically so background work (quick export, etc.) shows up without a manual refresh.
const notifications = ref([]);
const unreadNotificationsCount = ref(0);
const isNotificationsOpen = notificationsOpenState;
const notificationsRef = ref(null);
let notificationsPollTimer = null;

const fetchNotifications = async () => {
    try {
        const { data } = await window.axios.get(panelRoute('notifications.index'));
        notifications.value = data.notifications ?? [];
        unreadNotificationsCount.value = data.unread_count ?? 0;
    } catch {
        // Silent — the bell just won't update this cycle; next poll retries.
    }
};

const startNotificationsPolling = () => {
    fetchNotifications();
    notificationsPollTimer = window.setInterval(fetchNotifications, 30000);
};

const stopNotificationsPolling = () => {
    window.clearInterval(notificationsPollTimer);
};

const markAsRead = async (id) => {
    const notification = notifications.value.find(n => n.id === id);
    if (!notification || notification.read) return;
    notification.read = true;
    unreadNotificationsCount.value = Math.max(0, unreadNotificationsCount.value - 1);
    try {
        await window.axios.post(panelRoute('notifications.read', { id }));
    } catch {
        // Best-effort — next poll reconciles state if this failed.
    }
};

const markAllAsRead = async () => {
    notifications.value.forEach(n => n.read = true);
    unreadNotificationsCount.value = 0;
    try {
        await window.axios.post(panelRoute('notifications.read-all'));
    } catch {
        // Best-effort — next poll reconciles state if this failed.
    }
};

const clearNotifications = async () => {
    notifications.value = [];
    unreadNotificationsCount.value = 0;
    try {
        await window.axios.delete(panelRoute('notifications.clear'));
    } catch {
        // Best-effort — next poll reconciles state if this failed.
    }
};

const toggleNotifications = () => {
    isNotificationsOpen.value = !isNotificationsOpen.value;
    if (isNotificationsOpen.value) fetchNotifications();
};

const closeNotifications = (event) => {
    // Only real user clicks: the Download button's programmatic link.click()
    // bubbles up from <body> and would otherwise look like an outside click.
    if (!event.isTrusted) return;
    // composedPath() is fixed when the click is dispatched, so a button that
    // removes itself (Mark all read, Clear all) still counts as an inside click.
    if (notificationsRef.value && !event.composedPath().includes(notificationsRef.value)) {
        isNotificationsOpen.value = false;
    }
};

const getNotificationIcon = (notification) => {
    if (notification.status === 'completed') return 'bi-check-circle-fill text-emerald-500';
    if (notification.status === 'blocked' || notification.status === 'failed') return 'bi-x-circle-fill text-red-500';
    if (notification.status === 'warning') return 'bi-exclamation-triangle-fill text-amber-500';
    if (notification.status === 'processing') return 'bi-arrow-repeat text-amber-500';
    return 'bi-info-circle-fill text-blue-500';
};

const openNotification = (notification) => {
    // Mark read in place; navigating away made the panel feel like a page refresh.
    markAsRead(notification.id);
};

const downloadNotification = (notification, event) => {
    event.stopPropagation();
    const url = notification.data?.download_url;
    if (!url) return;
    const link = document.createElement('a');
    link.href = url;
    document.body.appendChild(link);
    link.click();
    link.remove();
};

const copyNotificationLink = async (notification, event) => {
    event.stopPropagation();
    const url = notification.data?.download_url;
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
    } catch {
        // Clipboard permissions can be denied silently — nothing actionable to show here in the dropdown.
    }
};

onMounted(() => {
    document.addEventListener('click', closeNotifications);
    startNotificationsPolling();
});

onUnmounted(() => {
    document.removeEventListener('click', closeNotifications);
    stopNotificationsPolling();
});
</script>

<template>
    <div class="relative" ref="notificationsRef">
        <button
            type="button"
            class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900/70 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800/80"
            :aria-label="t('layout.notifications')"
            :title="t('layout.notifications')"
            @click.stop="toggleNotifications"
        >
            <i class="bi bi-bell text-xs"></i>
            <span
                v-if="unreadNotificationsCount > 0"
                class="absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-red-500 text-[10px] font-bold text-white shadow-sm ring-2 ring-white dark:ring-slate-900"
            >
                {{ unreadNotificationsCount > 9 ? '9+' : unreadNotificationsCount }}
            </span>
        </button>

        <!-- Notifications Dropdown -->
        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="isNotificationsOpen"
                class="fixed inset-x-3 top-16 z-50 w-auto overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80"
            >
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t('layout.notifications') }}</h3>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="unreadNotificationsCount > 0"
                            @click="markAllAsRead"
                            class="text-xs text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                        >
                            {{ t('layout.markAllRead') }}
                        </button>
                        <button
                            v-if="notifications.length > 0"
                            @click="clearNotifications"
                            class="text-xs text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300"
                        >
                            {{ t('layout.clearAll') }}
                        </button>
                    </div>
                </div>

                <!-- Notifications List -->
                <div class="max-h-80 overflow-y-auto">
                    <template v-if="notifications.length > 0">
                        <div
                            v-for="notification in notifications"
                            :key="notification.id"
                            @click="openNotification(notification)"
                            class="flex items-start gap-3 border-b border-slate-100 px-4 py-3 transition-colors hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                            :class="{ 'bg-blue-50/50 dark:bg-blue-900/10': !notification.read }"
                        >
                            <span class="mt-0.5">
                                <i :class="['bi text-lg', getNotificationIcon(notification)]"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">
                                    {{ notification.title }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    {{ notification.message }}
                                </p>
                                <p class="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                                    {{ notification.time }}
                                </p>
                                <div v-if="notification.data?.download_url" class="mt-2 flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="rounded-md border border-slate-300 px-2 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                                        @click="copyNotificationLink(notification, $event)"
                                    >
                                        <i class="bi bi-clipboard mr-1"></i>{{ t('layout.copy') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md bg-violet-600 px-2 py-1 text-[11px] font-semibold text-white hover:bg-violet-700"
                                        @click="downloadNotification(notification, $event)"
                                    >
                                        <i class="bi bi-download mr-1"></i>{{ t('layout.download') }}
                                    </button>
                                </div>
                            </div>
                            <span
                                v-if="!notification.read"
                                class="mt-2 h-2 w-2 shrink-0 rounded-full bg-blue-500"
                            ></span>
                        </div>
                    </template>
                    <div v-else class="px-4 py-8 text-center">
                        <i class="bi bi-bell-slash text-3xl text-slate-300 dark:text-slate-600"></i>
                        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ t('layout.noNotifications') }}</p>
                    </div>
                </div>

                <!-- Footer -->
                <div class="border-t border-slate-200 px-4 py-2 dark:border-slate-700">
                    <button
                        class="w-full text-center text-xs font-medium text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                        @click="router.visit(panelRoute('notifications.all'))"
                    >
                        {{ t('layout.viewAllNotifications') }}
                    </button>
                </div>
            </div>
        </Transition>
    </div>
</template>
