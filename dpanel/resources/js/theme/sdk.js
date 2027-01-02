import * as Vue from 'vue';
import { Head, Link, router, useForm, usePage, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import FloatingTaskQueue from '@/Components/FloatingTaskQueue.vue';
import Modal from '@/Components/Modal.vue';
import LanguageSwitch from '@/Components/i18n/LanguageSwitch.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import LegalLayout from '@/Layouts/LegalLayout.vue';
import ColorModeToggle from '@/Layouts/components/ColorModeToggle.vue';
import ImpersonationBanner from '@/Layouts/components/ImpersonationBanner.vue';
import SidebarNav from '@/Layouts/components/SidebarMenu.vue';
import ThemeButton from '@/Layouts/components/ThemeButton.vue';
import TopbarProfileMenu from '@/Layouts/components/TopbarProfileMenu.vue';

import {
    LOCALE_KEY,
    LOCALES,
    i18n,
    loadLocaleMessages,
    savedLocale,
    setLocale,
} from '@/i18n';
import { usePanelStore } from '@/stores/panel';
import {
    useBranding,
    useColorMode,
    usePanelAuth,
    usePanelMenu,
    usePanelNotifications,
    usePanelRoute,
    usePanelShell,
} from './composables';
import {
    THEME_API_VERSION,
    collectPages,
    registerThemeDefinition,
    resolveRoleSector,
    themeRegistry,
    triggerThemeFallback,
} from './registry';

/**
 * Expose `window.DPanel` SDK so pre-built theme bundles can share the panel's
 * Vue, Inertia, vue-i18n, Pinia store, layout resolvers, optional widgets,
 * composables, and WHMCS-style page auto-discovery helpers without bundling a
 * second runtime copy.
 */
export function installThemeSdk() {
    if (typeof window === 'undefined') return null;
    if (window.DPanel) return window.DPanel;

    const sdk = Object.freeze({
        apiVersion: THEME_API_VERSION,
        Vue,
        inertia: Object.freeze({
            Link,
            Head,
            router,
            usePage,
            useForm,
            useRemember,
        }),
        i18n: Object.freeze({
            useI18n,
            i18n,
            LOCALES,
            LOCALE_KEY,
            savedLocale,
            setLocale,
            loadLocaleMessages,
        }),
        stores: Object.freeze({
            usePanelStore,
        }),
        layouts: Object.freeze({
            AuthenticatedLayout,
            GuestLayout,
            LegalLayout,
        }),
        components: Object.freeze({
            ApplicationLogo,
            Dropdown,
            DropdownLink,
            FloatingTaskQueue,
            Modal,
            LanguageSwitch,
            TopbarProfileMenu,
            ImpersonationBanner,
            ColorModeToggle,
            SidebarNav,
            ThemeButton,
        }),
        composables: Object.freeze({
            usePanelRoute,
            usePanelShell,
            usePanelMenu,
            useBranding,
            useColorMode,
            usePanelAuth,
            usePanelNotifications,
        }),
        helpers: Object.freeze({
            collectPages,
            resolveRoleSector,
            themeRegistry,
            triggerThemeFallback,
        }),
        registerTheme(definition) {
            try {
                registerThemeDefinition(definition);
            } catch (error) {
                triggerThemeFallback(error?.message || 'Theme registration failed.', {
                    slug: definition?.id || themeRegistry.expectedSlug,
                    release: themeRegistry.release,
                });
            }
        },
    });

    Object.defineProperty(window, 'DPanel', {
        value: sdk,
        writable: false,
        configurable: false,
    });

    return sdk;
}
