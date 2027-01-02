import { markRaw, reactive } from 'vue';
import { usePanelStore } from '@/stores/panel';

export const THEME_API_VERSION = 1;

const BROKEN_STORAGE_KEY = 'dpanel-broken-themes:v1';

/**
 * Friendly aliases for common Inertia page names so theme authors can write
 * either `pages: { dashboard: MyDashboard }` OR exact Inertia paths like
 * `pages: { 'Dashboard/Dashboard': MyDashboard, 'Websites/List': MySites }`.
 */
export const PAGE_ALIASES = {
    dashboard: 'Dashboard/Dashboard',
    admin: 'Users/Manage',
    reseller: 'Reseller/ResellerPanel',
    userpanel: 'Users/IndividualUserPanel',
    login: 'Auth/Login',
    register: 'Auth/Register',
    profile: 'Profile/Edit',
    appearance: 'Settings/Appearance/Index',
};

const LAYOUT_KEYS = ['authenticated', 'admin', 'reseller', 'user', 'guest', 'legal'];

const PART_KEYS = ['sidebar', 'topbar', 'footer'];

export const themeRegistry = reactive({
    activeSlug: 'default',
    release: null,
    status: 'idle', // 'idle' | 'loading' | 'ready' | 'fallback'
    fallbackReason: null,
    noticeDismissed: false,
    expectedSlug: null,
    layouts: {},
    parts: {},
    pages: {},
    design: {},
    setupFn: null,
    rawDef: null,
});

let registeredCallbacks = [];
let reportedErrors = new Set();
let piniaInstance = null;

export function bindThemePinia(pinia) {
    piniaInstance = pinia;
}

export function resolveRoleSector(roles = [], hasUser = false) {
    const list = Array.isArray(roles) ? roles : [];
    if (list.includes('admin') || list.includes('superadmin')) return 'admin';
    if (list.includes('reseller')) return 'reseller';
    return hasUser ? 'user' : 'guest';
}

export function normalizePageKey(key) {
    const clean = String(key || '').trim().replace(/^\/+|\.vue$/gi, '');
    if (!clean) return '';
    return PAGE_ALIASES[clean.toLowerCase()] || clean;
}

/**
 * WHMCS-style auto-discovery helper: pass the result of
 * `import.meta.glob('./pages/**\/*.vue', { eager: true })` (or lazy glob)
 * and every file under `src/pages/<Folder>/<Page>.vue` automatically maps to
 * dPanel's exact Inertia page component name `<Folder>/<Page>`.
 */
export function collectPages(globModules, prefix = './pages/') {
    const pages = {};
    if (!globModules || typeof globModules !== 'object') {
        return pages;
    }

    const normalizedPrefix = String(prefix || './pages/').replace(/\/?$/, '/');
    for (const [rawPath, mod] of Object.entries(globModules)) {
        let key = rawPath;
        const idx = key.indexOf(normalizedPrefix);
        if (idx !== -1) {
            key = key.slice(idx + normalizedPrefix.length);
        } else {
            key = key.replace(/^\.?\/*pages\//i, '');
        }
        key = key.replace(/\.vue$/i, '');
        if (!key) continue;

        const target = typeof mod === 'function' ? mod : (mod?.default ?? mod);
        if (target) {
            pages[key] = target;
        }
    }

    return pages;
}

export function isMarkedBroken(slug, release) {
    if (typeof window === 'undefined' || !slug || slug === 'default') return false;
    try {
        const list = JSON.parse(window.sessionStorage.getItem(BROKEN_STORAGE_KEY) || '[]');
        return Array.isArray(list) && list.includes(`${slug}@${release || ''}`);
    } catch {
        return false;
    }
}

export function markBroken(slug, release) {
    if (typeof window === 'undefined' || !slug || slug === 'default') return;
    try {
        const key = `${slug}@${release || ''}`;
        const list = JSON.parse(window.sessionStorage.getItem(BROKEN_STORAGE_KEY) || '[]');
        const next = Array.isArray(list) ? list.filter((item) => item !== key) : [];
        next.push(key);
        window.sessionStorage.setItem(BROKEN_STORAGE_KEY, JSON.stringify(next.slice(-20)));
    } catch {
        // Ignore blocked sessionStorage.
    }
}

export function clearBrokenMark(slug) {
    if (typeof window === 'undefined' || !slug) return;
    try {
        const list = JSON.parse(window.sessionStorage.getItem(BROKEN_STORAGE_KEY) || '[]');
        if (!Array.isArray(list)) return;
        const next = list.filter((item) => !String(item).startsWith(`${slug}@`));
        window.sessionStorage.setItem(BROKEN_STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Ignore blocked sessionStorage.
    }
}

export function onThemeRegistered(callback) {
    registeredCallbacks.push(callback);
    return () => {
        registeredCallbacks = registeredCallbacks.filter((cb) => cb !== callback);
    };
}

export function registerThemeDefinition(def) {
    if (!def || typeof def !== 'object') {
        throw new Error('registerTheme() expects a theme definition object.');
    }

    const id = typeof def.id === 'string' ? def.id.trim() : '';
    const api = def.api;

    if (!id) {
        throw new Error('Theme definition is missing a valid "id".');
    }
    if (api !== THEME_API_VERSION) {
        throw new Error(`Theme "${id}" targets API v${api}, but this panel supports API v${THEME_API_VERSION}.`);
    }
    if (themeRegistry.expectedSlug && id !== themeRegistry.expectedSlug) {
        throw new Error(`Theme bundle registered "${id}", expected "${themeRegistry.expectedSlug}".`);
    }

    const layouts = {};
    if (def.layouts && typeof def.layouts === 'object') {
        for (const key of LAYOUT_KEYS) {
            if (def.layouts[key]) {
                layouts[key] = markRaw(def.layouts[key]);
            }
        }
    }

    const parts = {};
    for (const key of PART_KEYS) {
        if (def.parts?.[key]) {
            parts[key] = markRaw(def.parts[key]);
        }
    }

    const pages = {};
    if (def.pages && typeof def.pages === 'object') {
        Object.entries(def.pages).forEach(([key, comp]) => {
            const normalized = normalizePageKey(key);
            if (!normalized || !comp) return;
            pages[normalized] = typeof comp === 'function' ? comp : markRaw(comp);
        });
    }

    themeRegistry.activeSlug = id;
    themeRegistry.layouts = layouts;
    themeRegistry.parts = parts;
    themeRegistry.pages = pages;
    themeRegistry.design = def.design && typeof def.design === 'object' ? { ...def.design } : {};
    themeRegistry.setupFn = typeof def.setup === 'function' ? def.setup : null;
    themeRegistry.rawDef = markRaw(def);
    themeRegistry.status = 'ready';
    themeRegistry.fallbackReason = null;

    registeredCallbacks.forEach((cb) => {
        try {
            cb(def);
        } catch {
            // Listener failures must not break registration.
        }
    });
}

export function getLayoutOverride(name) {
    if (themeRegistry.status !== 'ready') return null;
    return themeRegistry.layouts[name] || null;
}

/** A theme's `parts/<Name>.vue`, used inside the built-in signed-in layout. */
export function getPartOverride(name) {
    if (themeRegistry.status !== 'ready') return null;
    return themeRegistry.parts[name] || null;
}

/** Where the built-in signed-in layout puts its menu on a wide screen. */
export function getNavigation() {
    return themeRegistry.status === 'ready' && themeRegistry.design.navigation === 'top' ? 'top' : 'side';
}

/** The theme's icon for a menu item (`id` or route name), else the panel's own. */
export function themedMenuIcon(key, iconClass) {
    if (themeRegistry.status !== 'ready') return iconClass;
    const { menuIcons, iconVariants } = themeRegistry.design;
    if (menuIcons?.[key]) return menuIcons[key];
    const variant = iconVariants?.[String(iconClass).replace(/^bi /, '')];

    return variant ? `bi ${variant}` : iconClass;
}

/**
 * Resolve authenticated layout by user sector:
 *   layouts[sector] ('admin' | 'reseller' | 'user') -> layouts.authenticated -> null (default)
 */
export function getAuthenticatedLayoutOverride(sector) {
    if (themeRegistry.status !== 'ready') return null;
    if (sector && ['admin', 'reseller', 'user'].includes(sector) && themeRegistry.layouts[sector]) {
        return themeRegistry.layouts[sector];
    }
    return themeRegistry.layouts.authenticated || null;
}

export function getPageOverride(inertiaComponentName) {
    if (themeRegistry.status !== 'ready') return null;
    const normalized = normalizePageKey(inertiaComponentName);
    return themeRegistry.pages[normalized] || null;
}

/**
 * Resolve an eager Vue component OR an async factory `() => Promise<Module>`
 * registered for a given Inertia page name. Caches resolved component in place.
 */
export async function resolvePageOverride(inertiaComponentName) {
    const entry = getPageOverride(inertiaComponentName);
    if (!entry) return null;

    const isAsyncFactory = typeof entry === 'function'
        && !entry.render
        && !entry.setup
        && !entry.template;

    if (!isAsyncFactory) {
        return entry;
    }

    try {
        const mod = await entry();
        const component = mod?.default ?? mod;
        if (!component) return null;
        const normalized = normalizePageKey(inertiaComponentName);
        const raw = markRaw(component);
        themeRegistry.pages[normalized] = raw;
        return raw;
    } catch (error) {
        triggerThemeFallback(`Failed loading theme page "${inertiaComponentName}": ${error?.message || error}`, {
            slug: themeRegistry.activeSlug,
            release: themeRegistry.release,
        });
        return null;
    }
}

function reportThemeFailure(slug, reason) {
    if (typeof window === 'undefined' || !slug || slug === 'default') return;
    const dedupeKey = `${slug}:${reason}`;
    if (reportedErrors.has(dedupeKey)) return;
    reportedErrors.add(dedupeKey);

    try {
        const ziggy = typeof Ziggy !== 'undefined' ? Ziggy : globalThis.Ziggy;
        const token = ziggy?.defaults?.token;
        if (!token || typeof route !== 'function' || !route().has('settings.appearance.themes.report')) {
            return;
        }
        const url = route('settings.appearance.themes.report', { token, theme: slug });
        window.axios?.post(url, { error: String(reason).slice(0, 500) }).catch(() => {});
    } catch {
        // Best-effort diagnostics only.
    }
}

/**
 * Immediately disarm any custom theme CSS/JS, restore the built-in default
 * layout & user's saved color mode, mark this release broken for the session,
 * and report the failure to the server.
 */
export function triggerThemeFallback(reason, { slug = null, release = null, report = true } = {}) {
    const failedSlug = slug || themeRegistry.expectedSlug || themeRegistry.activeSlug;
    const failedRelease = release || themeRegistry.release;
    const message = String(reason || 'Theme failed to load.');

    if (typeof document !== 'undefined') {
        const cssLink = document.getElementById('dpanel-theme-css');
        if (cssLink) {
            cssLink.disabled = true;
            cssLink.remove();
        }
        const jsScript = document.getElementById('dpanel-theme-js');
        if (jsScript) {
            jsScript.remove();
        }
        document.documentElement.dataset.dpTheme = 'default';
        delete document.documentElement.dataset.dpForcedMode;
    }

    if (piniaInstance) {
        try {
            usePanelStore(piniaInstance).setForcedColorMode(null);
        } catch {
            // Store may not be active yet.
        }
    }

    themeRegistry.activeSlug = 'default';
    themeRegistry.layouts = {};
    themeRegistry.parts = {};
    themeRegistry.pages = {};
    themeRegistry.design = {};
    themeRegistry.setupFn = null;
    themeRegistry.rawDef = null;
    themeRegistry.status = 'fallback';
    themeRegistry.fallbackReason = message;
    themeRegistry.noticeDismissed = false;

    if (failedSlug && failedSlug !== 'default') {
        markBroken(failedSlug, failedRelease);
        if (report) {
            reportThemeFailure(failedSlug, message);
        }
    }
}

export function dismissFallbackNotice() {
    themeRegistry.noticeDismissed = true;
}
