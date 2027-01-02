import { usePanelStore } from '@/stores/panel';
import {
    bindThemePinia,
    isMarkedBroken,
    onThemeRegistered,
    themeRegistry,
    triggerThemeFallback,
} from './registry';

const LOAD_TIMEOUT_MS = 5000;

/**
 * Sync <html data-dp-theme> and forced single-mode color override without ever
 * clobbering localStorage['dpanel-theme'].
 */
export function syncThemeColorMode(themeProps, pinia) {
    if (!pinia) return;
    const store = usePanelStore(pinia);
    const modes = Array.isArray(themeProps?.color_modes) ? themeProps.color_modes : ['light', 'dark'];
    const forced = modes.length === 1 && (modes[0] === 'dark' || modes[0] === 'light') ? modes[0] : null;
    store.setForcedColorMode(forced);

    if (typeof document !== 'undefined' && themeProps?.slug) {
        document.documentElement.dataset.dpTheme = themeProps.slug;
    }
}

/**
 * Ensure the theme stylesheet link sits at the end of <head> (important under
 * Vite dev server where Vite appends <style> tags dynamically) and wire up
 * fallback if the stylesheet fails to load.
 */
function ensureStylesheetGuard(themeProps) {
    if (typeof document === 'undefined' || !themeProps?.css_url) return;

    let link = document.getElementById('dpanel-theme-css');
    if (!link) {
        link = document.createElement('link');
        link.id = 'dpanel-theme-css';
        link.rel = 'stylesheet';
        link.href = themeProps.css_url;
        link.dataset.themeSlug = themeProps.slug;
        document.head.appendChild(link);
    } else if (link.parentNode === document.head && document.head.lastElementChild !== link) {
        document.head.appendChild(link);
    }

    link.addEventListener('error', () => {
        triggerThemeFallback(`Stylesheet failed to load (${themeProps.css_url}).`, {
            slug: themeProps.slug,
            release: themeProps.release,
        });
    }, { once: true });
}

function loadThemeScript(themeProps) {
    return new Promise((resolve) => {
        if (typeof document === 'undefined') {
            resolve();
            return;
        }

        let settled = false;
        let timer = null;
        let offRegistered = null;

        const finish = () => {
            if (settled) return;
            settled = true;
            if (timer !== null) window.clearTimeout(timer);
            offRegistered?.();
            resolve();
        };

        offRegistered = onThemeRegistered(() => {
            finish();
        });

        timer = window.setTimeout(() => {
            if (!settled && themeRegistry.status !== 'ready') {
                triggerThemeFallback(`Theme script timed out without calling registerTheme() (${themeProps.slug}).`, {
                    slug: themeProps.slug,
                    release: themeProps.release,
                });
                finish();
            }
        }, LOAD_TIMEOUT_MS);

        const script = document.createElement('script');
        script.id = 'dpanel-theme-js';
        script.src = themeProps.js_url;
        script.async = true;
        script.dataset.themeSlug = themeProps.slug;

        script.addEventListener('error', () => {
            triggerThemeFallback(`Theme script failed to load (${themeProps.js_url}).`, {
                slug: themeProps.slug,
                release: themeProps.release,
            });
            finish();
        }, { once: true });

        script.addEventListener('load', () => {
            // Give synchronous IIFE registration a microtask to settle; if it
            // finished executing without calling registerTheme(), fall back now.
            queueMicrotask(() => {
                if (!settled && themeRegistry.status !== 'ready') {
                    triggerThemeFallback(`Theme script loaded but did not call DPanel.registerTheme() (${themeProps.slug}).`, {
                        slug: themeProps.slug,
                        release: themeProps.release,
                    });
                    finish();
                }
            });
        }, { once: true });

        document.head.appendChild(script);
    });
}

/**
 * Boot the active theme before Vue mounts so custom layouts and page overrides
 * (such as `pages.dashboard`) are registered before Inertia resolves the first page.
 */
export async function bootThemeRuntime(themeProps, pinia) {
    bindThemePinia(pinia);

    if (!themeProps || themeProps.is_builtin || themeProps.slug === 'default' || themeProps.safe_mode) {
        themeRegistry.activeSlug = 'default';
        themeRegistry.expectedSlug = null;
        themeRegistry.release = themeProps?.release || null;
        themeRegistry.status = 'ready';
        syncThemeColorMode({ slug: 'default', color_modes: ['light', 'dark'] }, pinia);
        return;
    }

    themeRegistry.expectedSlug = themeProps.slug;
    themeRegistry.release = themeProps.release || null;

    if (isMarkedBroken(themeProps.slug, themeProps.release)) {
        triggerThemeFallback(`Theme "${themeProps.slug}" previously crashed in this browser session.`, {
            slug: themeProps.slug,
            release: themeProps.release,
            report: false,
        });
        return;
    }

    syncThemeColorMode(themeProps, pinia);
    ensureStylesheetGuard(themeProps);

    if (!themeProps.js_url) {
        // CSS-only skin theme: ready immediately.
        themeRegistry.activeSlug = themeProps.slug;
        themeRegistry.status = 'ready';
        return;
    }

    themeRegistry.status = 'loading';
    await loadThemeScript(themeProps);
}

/**
 * Run the optional theme `setup({ app, pinia })` hook inside a safety boundary.
 */
export function runThemeSetup(app, pinia) {
    if (themeRegistry.status !== 'ready' || typeof themeRegistry.setupFn !== 'function') {
        return;
    }
    try {
        themeRegistry.setupFn({ app, pinia });
    } catch (error) {
        triggerThemeFallback(`Theme setup() threw an error: ${error?.message || error}`, {
            slug: themeRegistry.activeSlug,
            release: themeRegistry.release,
        });
    }
}
