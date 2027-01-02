import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const DPANEL_ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const RESOURCES_JS = join(DPANEL_ROOT, 'resources', 'js');
const PAGES_ROOT = join(RESOURCES_JS, 'Pages');

/** Names the design options refer to: menu items, their icons, and Bootstrap Icons itself. */
export function panelIcons() {
    const menu = readFileSync(join(RESOURCES_JS, 'navigation', 'panelMenu.js'), 'utf8');
    const dashboard = readFileSync(join(PAGES_ROOT, 'Dashboard', 'Dashboard.vue'), 'utf8');
    const font = readFileSync(join(DPANEL_ROOT, 'public', 'assets', 'bs-icon', 'bootstrap-icons.css'), 'utf8');
    const all = (text, pattern) => [...new Set(Array.from(text.matchAll(pattern), (match) => match[1]))];

    return {
        menuKeys: new Set([
            ...all(menu, /\b(?:id|routeName): '([^']+)'/g),
            ...all(menu, /\bsection: '([^']+)'/g).map((name) => `section.${name.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`),
        ]),
        menuIcons: all(menu + dashboard, /'bi (bi-[a-z0-9-]+)'/g),
        known: new Set(all(font, /\.(bi-[a-z0-9-]+)::before/g)),
    };
}
