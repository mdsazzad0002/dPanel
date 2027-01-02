import { ref } from 'vue';

const STORAGE_KEY = 'dpanel-theme-inspector';

const readInitial = () => {
    if (typeof window === 'undefined') return false;
    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
};

export const themeInspectorEnabled = ref(readInitial());

export function setThemeInspector(value) {
    const next = Boolean(value);
    themeInspectorEnabled.value = next;
    try {
        if (next) {
            window.localStorage.setItem(STORAGE_KEY, '1');
        } else {
            window.localStorage.removeItem(STORAGE_KEY);
        }
    } catch {
        // Ignore blocked storage.
    }
}

export function toggleThemeInspector() {
    setThemeInspector(!themeInspectorEnabled.value);
}

export function hasInspectorUrlFlag() {
    if (typeof window === 'undefined') return false;
    try {
        return new URLSearchParams(window.location.search).get('theme_debug') === '1';
    } catch {
        return false;
    }
}
