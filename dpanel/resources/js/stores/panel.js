import { defineStore } from 'pinia';
import { idbGet, idbSet } from '@/lib/idb';
import { LOCALES, i18n, setLocale } from '@/i18n';

const STORAGE_KEY = 'panel-state:v1';
const THEME_KEY = 'dpanel-theme';

/**
 * The panel's own client state — what the browser remembers about this user
 * between visits, rather than anything the server owns.
 *
 * It lives in IndexedDB (see lib/idb.js) and is hydrated once at boot; the
 * theme is also mirrored to localStorage, because app.js and the Blade shell
 * read it synchronously before any of this runs, to paint the first frame in
 * the right colours.
 */
export const usePanelStore = defineStore('panel', {
    state: () => ({
        theme: 'light',
        /** Set when the active UI theme only supports a single color mode; never persisted. */
        forcedColorMode: null,
        locale: i18n.global.locale.value,
        /** Sidebar groups the user collapsed, by group id. */
        collapsedGroups: [],
        hydrated: false,
    }),

    getters: {
        effectiveTheme: (state) => state.forcedColorMode ?? state.theme,
        isDark: (state) => (state.forcedColorMode ?? state.theme) === 'dark',
        canToggleColorMode: (state) => state.forcedColorMode === null,
        localeLabel: (state) => LOCALES.find((locale) => locale.code === state.locale)?.label ?? state.locale,
    },

    actions: {
        /** Reads the saved state; falls back to what the DOM already shows. */
        async hydrate() {
            if (this.hydrated) return;

            const saved = await idbGet(STORAGE_KEY);

            // Read the user's own preference without overwriting it with any
            // single-mode theme override currently painted on <html>.
            const prefersDark = typeof window !== 'undefined'
                && window.matchMedia
                && window.matchMedia('(prefers-color-scheme: dark)').matches;
            let stored = null;
            try {
                stored = window.localStorage.getItem(THEME_KEY);
            } catch {
                // Blocked storage: fall back to IndexedDB or system preference.
            }
            this.theme = stored === 'dark' || stored === 'light'
                ? stored
                : (saved?.theme === 'dark' || saved?.theme === 'light'
                    ? saved.theme
                    : (prefersDark ? 'dark' : 'light'));
            this.locale = i18n.global.locale.value;
            this.collapsedGroups = Array.isArray(saved?.collapsedGroups) ? saved.collapsedGroups : [];
            this.hydrated = true;

            if (typeof document !== 'undefined') {
                document.documentElement.classList.toggle('dark', this.isDark);
            }
        },

        /**
         * Temporarily force a color mode for single-mode themes without
         * touching localStorage['dpanel-theme'] or IndexedDB.
         */
        setForcedColorMode(mode) {
            this.forcedColorMode = mode === 'dark' || mode === 'light' ? mode : null;
            if (typeof document !== 'undefined') {
                document.documentElement.classList.toggle('dark', this.isDark);
                if (this.forcedColorMode) {
                    document.documentElement.dataset.dpForcedMode = this.forcedColorMode;
                } else {
                    delete document.documentElement.dataset.dpForcedMode;
                }
            }
        },

        setTheme(theme) {
            if (this.forcedColorMode !== null) {
                return;
            }
            this.theme = theme === 'dark' ? 'dark' : 'light';

            if (typeof document !== 'undefined') {
                document.documentElement.classList.toggle('dark', this.isDark);
            }
            try {
                window.localStorage.setItem(THEME_KEY, this.theme);
            } catch {
                // Blocked storage: the IndexedDB copy still carries it.
            }

            this.persist();
        },

        toggleTheme() {
            if (this.forcedColorMode !== null) {
                return;
            }
            this.setTheme(this.isDark ? 'light' : 'dark');
        },

        /** Switches language, loading that bundle first (i18n/index.js). */
        async useLocale(code) {
            await setLocale(code);
            this.locale = i18n.global.locale.value;
            this.persist();
        },

        setGroupCollapsed(groupId, collapsed) {
            const id = String(groupId);
            const kept = this.collapsedGroups.filter((item) => item !== id);
            this.collapsedGroups = collapsed ? [...kept, id] : kept;
            this.persist();
        },

        /** Writes the whole state back; failures are not worth reporting. */
        persist() {
            idbSet(STORAGE_KEY, {
                theme: this.theme,
                locale: this.locale,
                collapsedGroups: [...this.collapsedGroups],
            });
        },
    },
});
