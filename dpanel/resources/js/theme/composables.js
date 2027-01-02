import { computed, inject, onUnmounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { buildPanelMenu, filterPanelMenu, resolveItemRouteName, sectionLabel } from '@/navigation/panelMenu';
import { usePanelStore } from '@/stores/panel';

export const PANEL_SHELL = Symbol('dpanel-shell');

/**
 * Sidebar and search controls of the built-in layout, for `parts/*.vue`.
 * Outside that layout they do nothing.
 */
export function usePanelShell() {
    const noop = () => {};

    return inject(PANEL_SHELL, () => ({
        collapsed: computed(() => false),
        openSidebar: noop,
        closeSidebar: noop,
        toggleSidebar: noop,
        openSearch: noop,
    }), true);
}

/**
 * Resolve dPanel's token-prefixed routes (`/dpt{token}/...`) cleanly from any
 * custom theme layout or page override.
 */
export function usePanelRoute() {
    const page = usePage();
    const panelToken = computed(() => String(page.props.panel?.token || ''));

    const panelRoute = (name, params = {}) => (
        panelToken.value
            ? route(name, { token: panelToken.value, ...params })
            : route(name, params)
    );

    const isRouteActive = (routeName) => {
        try {
            return Boolean(routeName && route().current(routeName));
        } catch {
            return false;
        }
    };

    return { panelRoute, panelToken, isRouteActive };
}

/**
 * Filtered sidebar/navigation menu items respecting user roles, permissions,
 * installed add-on features, and OS/platform capabilities.
 */
export function usePanelMenu() {
    const page = usePage();
    const roles = computed(() => page.props.auth?.roles ?? []);
    const permissions = computed(() => page.props.auth?.permissions ?? []);

    const menuItems = computed(() => buildPanelMenu(roles.value));

    const visibleMenu = computed(() => filterPanelMenu(menuItems.value, {
        roles: roles.value,
        permissions: permissions.value,
        features: page.props.features ?? {},
        closedRoutes: page.props.platform?.closedRoutes ?? [],
        userId: page.props.auth?.user?.id ?? null,
    }));

    const isItemActive = (item) => {
        const routeNames = item?.activeRouteNames?.length
            ? item.activeRouteNames
            : [resolveItemRouteName(item)];

        return routeNames.filter(Boolean).some((name) => {
            try {
                return route().current(name);
            } catch {
                return false;
            }
        });
    };

    return {
        menuItems,
        visibleMenu,
        sectionLabel,
        resolveItemRouteName,
        isItemActive,
    };
}

/**
 * Branding props (Settings -> Branding): panel name, logo URL, primary colour, app version.
 */
export function useBranding() {
    const page = usePage();

    return {
        appName: computed(() => page.props.branding?.name || page.props.app?.name || 'dPanel'),
        appVersion: computed(() => page.props.app?.version ?? '1.0'),
        brandColor: computed(() => page.props.branding?.color || ''),
        logoUrl: computed(() => page.props.branding?.logo_url || null),
    };
}

/**
 * Color mode (light/dark) composable backed by Pinia store. Respects single
 * color-mode themes without overwriting localStorage['dpanel-theme'].
 */
export function useColorMode() {
    const panel = usePanelStore();

    return {
        colorMode: computed(() => panel.effectiveTheme),
        isDark: computed(() => panel.isDark),
        canToggle: computed(() => panel.canToggleColorMode),
        forcedMode: computed(() => panel.forcedColorMode),
        toggle: () => panel.toggleTheme(),
        setMode: (mode) => panel.setTheme(mode),
    };
}

/**
 * Current authenticated user, roles, permissions and impersonation state.
 */
export function usePanelAuth() {
    const page = usePage();
    const user = computed(() => page.props.auth?.user ?? null);
    const roles = computed(() => page.props.auth?.roles ?? []);
    const permissions = computed(() => page.props.auth?.permissions ?? []);
    const impersonation = computed(() => page.props.auth?.impersonation ?? null);
    const sector = computed(() => {
        if (roles.value.includes('admin') || roles.value.includes('superadmin')) return 'admin';
        if (roles.value.includes('reseller')) return 'reseller';
        return user.value ? 'user' : 'guest';
    });

    const hasRole = (role) => roles.value.includes(role);
    const hasPermission = (permission) => permissions.value.includes(permission);

    return { user, roles, permissions, impersonation, sector, hasRole, hasPermission };
}

/**
 * Polling helper for dPanel notifications so custom themes can render their
 * own bell/drawer without re-implementing API calls.
 */
export function usePanelNotifications(pollIntervalMs = 30000) {
    const { panelRoute } = usePanelRoute();
    const notifications = ref([]);
    const unreadCount = ref(0);
    let timer = null;

    const fetchNotifications = async () => {
        try {
            const { data } = await window.axios.get(panelRoute('notifications.index'));
            notifications.value = data.notifications ?? [];
            unreadCount.value = data.unread_count ?? 0;
        } catch {
            // Silent retry on next poll cycle.
        }
    };

    const markAsRead = async (id) => {
        const item = notifications.value.find((n) => n.id === id);
        if (!item || item.read) return;
        item.read = true;
        unreadCount.value = Math.max(0, unreadCount.value - 1);
        try {
            await window.axios.post(panelRoute('notifications.read', { id }));
        } catch {
            // Reconciled on next poll.
        }
    };

    const markAllAsRead = async () => {
        notifications.value.forEach((n) => { n.read = true; });
        unreadCount.value = 0;
        try {
            await window.axios.post(panelRoute('notifications.read-all'));
        } catch {
            // Reconciled on next poll.
        }
    };

    const clearNotifications = async () => {
        notifications.value = [];
        unreadCount.value = 0;
        try {
            await window.axios.delete(panelRoute('notifications.clear'));
        } catch {
            // Reconciled on next poll.
        }
    };

    const startPolling = () => {
        stopPolling();
        fetchNotifications();
        timer = window.setInterval(fetchNotifications, pollIntervalMs);
    };

    const stopPolling = () => {
        if (timer !== null) {
            window.clearInterval(timer);
            timer = null;
        }
    };

    onUnmounted(stopPolling);

    return {
        notifications,
        unreadCount,
        fetchNotifications,
        markAsRead,
        markAllAsRead,
        clearNotifications,
        startPolling,
        stopPolling,
    };
}
