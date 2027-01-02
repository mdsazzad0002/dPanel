import type { App, Component, ComputedRef, Ref } from 'vue';
import type * as VueRuntime from 'vue';

export type PanelSector = 'admin' | 'reseller' | 'user' | 'guest';

export interface PanelMenuItem {
    id?: string;
    section?: string;
    sectionStart?: string;
    label: string;
    hint?: string;
    icon?: string;
    iconClass?: string;
    color?: string;
    routeName?: string;
    routeParams?: Record<string, unknown>;
    activeRouteNames?: string[];
    children?: PanelMenuItem[];
}

export interface PanelNotification {
    id: string | number;
    title: string;
    message?: string;
    status?: 'completed' | 'failed' | 'blocked' | 'warning' | 'processing' | 'info' | string;
    read: boolean;
    time?: string;
    data?: Record<string, unknown>;
}

export type ThemePageEntry = Component | (() => Promise<Component | { default: Component }>);

export interface DPanelThemeDefinition {
    /** Must match `id` in theme.json. */
    id: string;
    /** Must equal window.DPanel.apiVersion (currently 1). */
    api: 1;
    /**
     * Sector-specific & shell layouts.
     * Authenticated pages resolve `layouts[sector]` (`admin` | `reseller` | `user`)
     * -> `layouts.authenticated` -> built-in default.
     */
    layouts?: {
        authenticated?: Component;
        admin?: Component;
        reseller?: Component;
        user?: Component;
        guest?: Component;
        legal?: Component;
    };
    /**
     * Pieces of the built-in signed-in layout (`parts/Sidebar.vue`, `Topbar.vue`, `Footer.vue`).
     * Ignored when the theme replaces the whole signed-in layout.
     */
    parts?: {
        sidebar?: Component;
        topbar?: Component;
        footer?: Component;
    };
    /**
     * Override ANY of dPanel's 137+ Inertia pages with 100% custom Vue templates.
     * Supports exact Inertia component paths (e.g. `'Dashboard/Dashboard'`, `'Websites/List'`,
     * `'Users/Manage'`, `'Reseller/ResellerPanel'`, `'Users/IndividualUserPanel'`, `'Auth/Login'`)
     * as well as friendly aliases (`dashboard`, `admin`, `reseller`, `userPanel`, `login`, `register`, `profile`, `appearance`).
     * Use `window.DPanel.helpers.collectPages(import.meta.glob('./pages/**\/*.vue', { eager: true }))`
     * for zero-boilerplate WHMCS-style folder mirroring.
     */
    pages?: Record<string, ThemePageEntry>;
    /** Written by the theme CLI from `design` in theme.json; the rest of `design` is CSS. */
    design?: {
        navigation?: 'top';
        /** Menu item `id`, route name or `section.<name>` to icon classes. */
        menuIcons?: Record<string, string>;
        /** Bootstrap icon to the one shown instead, for the whole menu. */
        iconVariants?: Record<string, string>;
    };
    /** Optional hook invoked once before Vue mounts. */
    setup?: (ctx: { app: App; pinia: unknown }) => void;
}

export interface DPanelSDK {
    readonly apiVersion: 1;
    readonly Vue: typeof VueRuntime;
    readonly inertia: {
        readonly Link: Component;
        readonly Head: Component;
        readonly router: Record<string, unknown>;
        readonly usePage: () => { props: Record<string, any>; url: string; component: string };
        readonly useForm: (...args: any[]) => any;
        readonly useRemember: <T>(data: T, key?: string) => Ref<T>;
    };
    readonly i18n: {
        readonly useI18n: () => { t: (key: string, params?: Record<string, unknown>) => string; locale: Ref<string> };
        readonly i18n: Record<string, any>;
        readonly LOCALES: Array<{ code: string; label: string; keywords: string; dir?: string }>;
        readonly LOCALE_KEY: string;
        readonly savedLocale: () => string;
        readonly setLocale: (code: string) => Promise<void>;
        readonly loadLocaleMessages: (code: string) => Promise<void>;
    };
    readonly stores: {
        readonly usePanelStore: (...args: any[]) => Record<string, any>;
    };
    /** Active layout resolvers so overridden pages can reuse the active theme's shell if desired. */
    readonly layouts: {
        readonly AuthenticatedLayout: Component;
        readonly GuestLayout: Component;
        readonly LegalLayout: Component;
    };
    readonly components: {
        readonly ApplicationLogo: Component;
        readonly Dropdown: Component;
        readonly DropdownLink: Component;
        readonly FloatingTaskQueue: Component;
        readonly Modal: Component;
        readonly LanguageSwitch: Component;
        readonly TopbarProfileMenu: Component;
        readonly ImpersonationBanner: Component;
        readonly ColorModeToggle: Component;
        readonly SidebarNav: Component;
        readonly ThemeButton: Component;
    };
    readonly composables: {
        readonly usePanelRoute: () => {
            panelRoute: (name: string, params?: Record<string, unknown>) => string;
            panelToken: ComputedRef<string>;
            isRouteActive: (routeName?: string) => boolean;
        };
        readonly usePanelShell: () => {
            collapsed: ComputedRef<boolean>;
            openSidebar: () => void;
            closeSidebar: () => void;
            toggleSidebar: () => void;
            openSearch: () => void;
        };
        readonly usePanelMenu: () => {
            menuItems: ComputedRef<PanelMenuItem[]>;
            visibleMenu: ComputedRef<PanelMenuItem[]>;
            sectionLabel: (section: string) => string;
            resolveItemRouteName: (item: PanelMenuItem) => string | null;
            isItemActive: (item: PanelMenuItem) => boolean;
        };
        readonly useBranding: () => {
            appName: ComputedRef<string>;
            appVersion: ComputedRef<string>;
            brandColor: ComputedRef<string>;
            logoUrl: ComputedRef<string | null>;
        };
        readonly useColorMode: () => {
            colorMode: ComputedRef<'light' | 'dark'>;
            isDark: ComputedRef<boolean>;
            canToggle: ComputedRef<boolean>;
            forcedMode: ComputedRef<'light' | 'dark' | null>;
            toggle: () => void;
            setMode: (mode: 'light' | 'dark') => void;
        };
        readonly usePanelAuth: () => {
            user: ComputedRef<Record<string, any> | null>;
            roles: ComputedRef<string[]>;
            permissions: ComputedRef<string[]>;
            impersonation: ComputedRef<{ active: boolean; admin_name?: string } | null>;
            sector: ComputedRef<PanelSector>;
            hasRole: (role: string) => boolean;
            hasPermission: (permission: string) => boolean;
        };
        readonly usePanelNotifications: (pollIntervalMs?: number) => {
            notifications: Ref<PanelNotification[]>;
            unreadCount: Ref<number>;
            fetchNotifications: () => Promise<void>;
            markAsRead: (id: string | number) => Promise<void>;
            markAllAsRead: () => Promise<void>;
            clearNotifications: () => Promise<void>;
            startPolling: () => void;
            stopPolling: () => void;
        };
    };
    readonly helpers: {
        readonly collectPages: (globModules: Record<string, any>, prefix?: string) => Record<string, ThemePageEntry>;
        readonly resolveRoleSector: (roles?: string[], hasUser?: boolean) => PanelSector;
    };
    registerTheme(definition: DPanelThemeDefinition): void;
}

declare global {
    interface Window {
        DPanel: DPanelSDK;
    }
}

export {};
