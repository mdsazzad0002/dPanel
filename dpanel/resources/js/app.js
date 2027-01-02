import '../css/app.css';
import '../css/default-theme.css';
import './bootstrap';

// The Dengrweb services switcher (<dengr-apps>), shared with the other D apps.
import '@dengrweb/ui';

import { createInertiaApp, router, usePage } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createPinia } from 'pinia';
import { Fragment, createApp, defineComponent, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { describePage, trackLinkClicks } from './composables/usePageUsage';
import { i18n, initI18n } from './i18n';
import { usePanelStore } from './stores/panel';
import ThemeBoundary from './theme/ThemeBoundary.vue';
import ThemePageInspector from './theme/ThemePageInspector.vue';
import { bootThemeRuntime, runThemeSetup, syncThemeColorMode } from './theme/loader';
import { getPageOverride, resolvePageOverride, resolveRoleSector, themeRegistry } from './theme/registry';
import { installThemeSdk } from './theme/sdk';

// The tab title follows Settings → Branding (shared as `branding.name`).
const currentPage = usePage();
const appName = () => currentPage.props?.branding?.name || 'dPanel';
const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const THEME_KEY = 'dpanel-theme';

const applyInitialTheme = () => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    // Single color-mode themes enforce their mode temporarily without touching
    // the user's saved localStorage['dpanel-theme'] preference.
    const forced = document.documentElement.dataset.dpForcedMode;
    if (forced === 'dark' || forced === 'light') {
        document.documentElement.classList.toggle('dark', forced === 'dark');
        return;
    }

    let saved = null;
    try {
        saved = window.localStorage.getItem(THEME_KEY);
    } catch {
        // Blocked storage: fall back to system preference.
    }
    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const mode = saved === 'dark' || saved === 'light' ? saved : (prefersDark ? 'dark' : 'light');
    document.documentElement.classList.toggle('dark', mode === 'dark');
};

applyInitialTheme();

const readInitialThemeProps = () => {
    if (typeof document === 'undefined') return null;
    try {
        const raw = document.getElementById('app')?.dataset?.page;
        return raw ? (JSON.parse(raw)?.props?.theme ?? null) : null;
    } catch {
        return null;
    }
};

const registerServiceWorker = () => {
    // Skipped under the Vite dev server so the worker never sits in front of HMR.
    if (import.meta.env.DEV || typeof window === 'undefined' || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' })
            .then((registration) => {
                // Pull the rest of the compiled bundles into the cache once
                // this page has what it needs, so opening any other section
                // (or reloading with no connection) needs no download. The
                // worker skips this on a metered or very slow connection.
                const warm = () => (registration.active ?? navigator.serviceWorker.controller)
                    ?.postMessage({ type: 'warm-build-assets' });

                if ('requestIdleCallback' in window) {
                    window.requestIdleCallback(warm, { timeout: 5000 });
                } else {
                    window.setTimeout(warm, 2000);
                }
            })
            .catch(() => {});
    });
};

registerServiceWorker();

// @routes declares `const Ziggy`, which is not a property of window.
const ziggyConfig = () => (typeof Ziggy !== 'undefined' ? Ziggy : globalThis.Ziggy);

// The <meta> CSRF token and Ziggy's dpt default are rendered once with the
// HTML, but login/logout happen as Inertia visits that rotate both. Refresh
// them from every page's props so fetch() callers never send a stale token.
const syncSessionTokens = (pageProps) => {
    const csrfToken = pageProps?.csrf_token;
    if (csrfToken) {
        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', csrfToken);
    }

    const panelToken = pageProps?.panel?.token;
    const ziggy = ziggyConfig();
    if (ziggy && panelToken) {
        ziggy.defaults = { ...(ziggy.defaults || {}), token: panelToken };
    }
};

// Before the new page renders, so the links it builds have the new token too.
router.on('beforeUpdate', (event) => syncSessionTokens(event.detail.page.props));

// Settings → Branding colour as --brand-color on <html>; app.css paints the
// scrollbars with it. Blade sets it for the first paint, this keeps it current.
const applyBrandColor = (pageProps) => {
    if (typeof document === 'undefined') return;
    const color = pageProps?.branding?.color;
    if (color) {
        document.documentElement.style.setProperty('--brand-color', color);
    } else {
        document.documentElement.style.removeProperty('--brand-color');
    }
};

// Quick Access ranks tools by link clicks, counted per user in this browser only.
let currentUserId = null;

const pinia = createPinia();

const syncThemeContextAttributes = (page) => {
    if (typeof document === 'undefined' || !page) return;
    document.documentElement.dataset.dpRole = resolveRoleSector(
        page.props?.auth?.roles,
        Boolean(page.props?.auth?.user),
    );
    if (page.component) {
        document.documentElement.dataset.dpPage = String(page.component);
    }
};

let bootedThemeSlug = 'default';
let bootedThemeRelease = null;
let reloadingForTheme = false;

// A theme's CSS and JS are loaded with the document, so another theme needs a full load.
const reloadForTheme = (nextTheme) => {
    const nextSlug = nextTheme?.slug || 'default';
    const nextRelease = nextTheme?.release || null;
    if (
        themeRegistry.status === 'fallback'
        || nextTheme?.safe_mode
        || (nextSlug === bootedThemeSlug && (nextSlug === 'default' || !nextRelease || nextRelease === bootedThemeRelease))
    ) {
        return false;
    }
    // Deferred props may arrive while the page is already reloading.
    if (!reloadingForTheme) {
        reloadingForTheme = true;
        window.location.reload();
    }
    return true;
};

// Signing in replaces the history entry, and Inertia fires no `navigate` for that.
router.on('success', (event) => {
    const props = event.detail.page.props;
    if (props && 'theme' in props) {
        reloadForTheme(props.theme);
    }
});

router.on('navigate', (event) => {
    const page = event.detail.page;
    syncSessionTokens(page.props);
    applyBrandColor(page.props);
    syncThemeContextAttributes(page);

    const nextTheme = page.props?.theme;
    if (reloadForTheme(nextTheme)) {
        return;
    }

    if (themeRegistry.status !== 'fallback') {
        syncThemeColorMode(nextTheme, pinia);
    }
    currentUserId = page.props?.auth?.user?.id ?? null;

    // <Head> sets document.title after the page renders, so read it a moment later.
    const userId = currentUserId;
    const subject = page.props?.website?.domain ?? page.props?.databaseRequest?.database_name ?? null;
    window.setTimeout(() => {
        const title = document.title.replace(new RegExp(` - ${escapeRegExp(appName())}$`), '').trim();
        describePage(userId, page.url, title, subject);
    }, 150);
});

if (typeof document !== 'undefined') {
    trackLinkClicks(router, () => currentUserId);
}

installThemeSdk();

const pageModules = import.meta.glob('./Pages/**/*.vue');

const wrapPageWithThemeOverride = async (name, defaultModule) => {
    const defaultPage = defaultModule?.default ?? defaultModule;
    const resolvedOverride = await resolvePageOverride(name);
    if (!resolvedOverride) {
        return defaultModule;
    }

    const wrapper = defineComponent({
        name: `ThemePage(${name})`,
        inheritAttrs: false,
        setup(_, { attrs, slots }) {
            return () => {
                const activeOverride = getPageOverride(name);
                if (!activeOverride || typeof activeOverride === 'function') {
                    return h(defaultPage, attrs, slots);
                }

                return h(
                    ThemeBoundary,
                    { label: `pages.${name}` },
                    {
                        default: () => h(activeOverride, attrs, slots),
                        fallback: () => h(defaultPage, attrs, slots),
                    },
                );
            };
        },
    });

    if (defaultPage && Object.prototype.hasOwnProperty.call(defaultPage, 'layout')) {
        wrapper.layout = defaultPage.layout;
    }

    return wrapper;
};

const startApp = () => createInertiaApp({
    title: (title) => (title ? `${title} - ${appName()}` : appName()),
    resolve: async (name) => {
        const defaultModule = await resolvePageComponent(`./Pages/${name}.vue`, pageModules);
        return wrapPageWithThemeOverride(name, defaultModule);
    },
    setup({ el, App, props, plugin }) {
        syncSessionTokens(props?.initialPage?.props);

        const vueApp = createApp({
            render: () => h(Fragment, [h(App, props), h(ThemePageInspector)]),
        })
            .use(plugin)
            .use(pinia)
            .use(ZiggyVue)
            .use(i18n);

        runThemeSetup(vueApp, pinia);

        const mounted = vueApp.mount(el);

        // What this browser remembers (theme, language, collapsed menus),
        // read after mounting so the first paint waits for nothing.
        usePanelStore(pinia).hydrate();

        return mounted;
    },
    progress: {
        color: '#4B5563',
    },
});

// Load the active language and any uploadable theme bundle in parallel before
// mounting so the first render paints translated text and theme layouts/pages.
const initialThemeProps = readInitialThemeProps();
if (initialThemeProps) {
    bootedThemeSlug = initialThemeProps.slug || 'default';
    bootedThemeRelease = initialThemeProps.release || null;
}
Promise.allSettled([
    initI18n(),
    bootThemeRuntime(initialThemeProps, pinia),
]).finally(startApp);
