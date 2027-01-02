#!/usr/bin/env node
/**
 * dPanel Central Theme CLI — Zero-boilerplate WHMCS-style Vue theme workflow.
 *
 * Uses dPanel's own Vite + Vue + Tailwind installation (zero per-theme node_modules,
 * zero vite.config.js / postcss.config.js / tailwind.config.js / package.json needed).
 *
 * Commands (run from `dpanel/`):
 *   npm run theme:list                         List themes in dpanel/themes/
 *   npm run theme:new <slug> [-- --full]       Create a new theme folder (--full adds layouts and a dashboard page)
 *   npm run theme:part <slug> <Part> [...]     Add parts/Sidebar.vue, Topbar.vue or Footer.vue ready to edit
 *   npm run theme:icons                        List the menu items whose icon theme.json can change
 *   npm run theme:pages [filter]               List all overridable dPanel Inertia pages
 *   npm run theme:page <slug> <Page> [...]     Copy real dPanel page(s) into theme/pages/ ready to edit
 *   npm run theme:build <slug>                 Build theme -> dpanel/themes/<slug>/dist/
 *   npm run theme:dev <slug>                   Watch & auto-rebuild theme on every save
 *   npm run theme:pack <slug>                  Build & pack -> release/<slug>-<version>.zip
 */
import { execFileSync } from 'node:child_process';
import {
    cpSync,
    existsSync,
    mkdirSync,
    readdirSync,
    readFileSync,
    statSync,
    unlinkSync,
    writeFileSync,
} from 'node:fs';
import { dirname, join, posix, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import autoprefixer from 'autoprefixer';
import tailwindcss from 'tailwindcss';
import { build as viteBuild } from 'vite';
import vue from '@vitejs/plugin-vue';
import { designCss, designErrors, designFiles, designRuntime, designWarnings } from './design.mjs';
import { panelIcons } from './panel-icons.mjs';
import { markThemedElements, markUtilities, scopeUtilities } from './scope-utilities.mjs';
import dpanelPreset from './tailwind-preset.js';

const KIT_DIR = dirname(fileURLToPath(import.meta.url));
const KIT_LIB = join(KIT_DIR, 'lib'); // `@kit/…` in a theme
const THEMES_ROOT = resolve(KIT_DIR, '..');
const DPANEL_ROOT = resolve(THEMES_ROOT, '..');
const RESOURCES_JS = join(DPANEL_ROOT, 'resources', 'js');
const PAGES_ROOT = join(RESOURCES_JS, 'Pages');
const APP_DIR = join(DPANEL_ROOT, 'app');

const PARTS = ['Sidebar', 'Topbar', 'Footer'];

const SLUG_RE = /^[a-z0-9][a-z0-9-]{1,62}$/;

const toPosix = (p) => p.split(sep).join('/');

function die(msg) {
    console.error(`\nError: ${msg}\n`);
    process.exit(1);
}

function assertValidSlug(slug) {
    if (!slug || !SLUG_RE.test(slug) || slug === 'default') {
        die(`Invalid theme slug "${slug || ''}". Use lowercase letters, digits, and hyphens (e.g. my-theme).`);
    }
}

function resolveThemeDir(slug) {
    assertValidSlug(slug);
    const dir = join(THEMES_ROOT, slug);
    if (!existsSync(dir)) {
        die(`Theme folder not found: dpanel/themes/${slug}\nRun "npm run theme:new ${slug}" first.`);
    }
    const manifestPath = join(dir, 'theme.json');
    if (!existsSync(manifestPath)) {
        die(`Missing theme.json inside dpanel/themes/${slug}`);
    }
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    if (manifest.id !== slug) {
        die(`theme.json "id" ("${manifest.id}") must match folder name ("${slug}").`);
    }
    const problems = designErrors(manifest.design);
    if (!problems.length) {
        problems.push(...designFiles(manifest.design)
            .filter((file) => !existsSync(join(dir, file)))
            .map((file) => `design: dpanel/themes/${slug}/${file} does not exist.`));
    }
    if (problems.length) die(`theme.json has a problem:\n  ${problems.join('\n  ')}`);
    return { dir, manifest };
}

function collectInertiaPagesFromPhp() {
    const pages = new Set();
    const walk = (dir) => {
        if (!existsSync(dir)) return;
        for (const item of readdirSync(dir)) {
            const abs = join(dir, item);
            const st = statSync(abs);
            if (st.isDirectory()) {
                walk(abs);
            } else if (item.endsWith('.php')) {
                const text = readFileSync(abs, 'utf8');
                const matches = text.matchAll(/Inertia::render\(\s*['"]([^'"]+)['"]/g);
                for (const m of matches) {
                    const candidate = join(PAGES_ROOT, `${m[1]}.vue`);
                    if (existsSync(candidate)) {
                        pages.add(m[1]);
                    }
                }
            }
        }
    };
    walk(APP_DIR);
    return Array.from(pages).sort();
}

function countVueFiles(dir) {
    if (!existsSync(dir)) return 0;
    let count = 0;
    for (const item of readdirSync(dir)) {
        const abs = join(dir, item);
        const st = statSync(abs);
        if (st.isDirectory()) count += countVueFiles(abs);
        else if (item.endsWith('.vue')) count++;
    }
    return count;
}

// ---------------------------------------------------------------------------
// Command: list
// ---------------------------------------------------------------------------
function cmdList() {
    const entries = readdirSync(THEMES_ROOT).filter((name) => {
        if (name.startsWith('.') || name.startsWith('_')) return false;
        const abs = join(THEMES_ROOT, name);
        return statSync(abs).isDirectory() && existsSync(join(abs, 'theme.json'));
    });

    if (!entries.length) {
        console.log('No themes found in dpanel/themes/. Run: npm run theme:new my-theme');
        return;
    }

    console.log('\nInstalled themes in dpanel/themes/:\n');
    for (const slug of entries.sort()) {
        const dir = join(THEMES_ROOT, slug);
        const manifest = JSON.parse(readFileSync(join(dir, 'theme.json'), 'utf8'));
        const hasCss = existsSync(join(dir, 'dist', 'theme.css'));
        const hasJs = existsSync(join(dir, 'dist', 'theme.js'));
        const layouts = countVueFiles(join(dir, 'layouts')) + countVueFiles(join(dir, 'src', 'layouts'));
        const pages = countVueFiles(join(dir, 'pages')) + countVueFiles(join(dir, 'src', 'pages'));
        const built = (hasCss || hasJs) ? 'built' : 'not built';
        console.log(`  - ${slug} (v${manifest.version}) [${built}]  layouts: ${layouts}, custom pages: ${pages}`);
    }
    console.log('');
}

// ---------------------------------------------------------------------------
// Command: new <slug>
// ---------------------------------------------------------------------------
function cmdNew(slug, { full = false } = {}) {
    assertValidSlug(slug);
    const target = join(THEMES_ROOT, slug);
    if (existsSync(target)) {
        die(`Theme already exists: dpanel/themes/${slug}`);
    }

    const starterDir = join(KIT_DIR, 'starter');
    const SKIP = full ? [] : ['layouts', 'pages', 'README.md'];
    cpSync(starterDir, target, {
        recursive: true,
        filter: (src) => !SKIP.includes(relative(starterDir, src))
            && !/[\\/](node_modules|release|dist)([\\/]|$)/.test(relative(starterDir, src)),
    });

    const prettyName = slug
        .split('-')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');

    const manifestPath = join(target, 'theme.json');
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    manifest.id = slug;
    manifest.name = prettyName;
    if (!full) {
        for (const key of ['description', 'author', 'license', 'color_modes']) delete manifest[key];
        manifest.provides = ['skin'];
        writeFileSync(join(target, 'theme.css'), '@tailwind components;\n@tailwind utilities;\n\n/* Your own CSS. design.primary in theme.json already sets the main colour. */\n', 'utf8');
    }
    writeFileSync(manifestPath, `${JSON.stringify(manifest, null, 4)}\n`, 'utf8');

    console.log(`\nCreated new theme at dpanel/themes/${slug}/\n`);
    console.log('Colour, background, icons and structure: "design" in theme.json (docs/theme-development.md)');
    console.log('\nNext steps:');
    console.log(`  npm run theme:build ${slug}               # Build, then pick it in Settings -> Appearance`);
    console.log(`  npm run theme:part ${slug} Sidebar        # Redesign only the sidebar (or Topbar, Footer)`);
    console.log(`  npm run theme:page ${slug} Websites/List  # Copy a whole page to redesign it`);
    console.log(`  npm run theme:dev ${slug}                 # Rebuild on every save\n`);
}

// ---------------------------------------------------------------------------
// Command: part <slug> <Sidebar|Topbar|Footer ...> [--force]
// ---------------------------------------------------------------------------
function cmdCopyParts(slug, args) {
    const { dir: themeDir } = resolveThemeDir(slug);
    const force = args.includes('--force');
    const names = args.filter((arg) => arg !== '--force').map((arg) => arg.replace(/\.vue$/i, ''));
    if (!names.length) die(`Name at least one part: ${PARTS.join(', ')}.`);

    for (const name of names) {
        const part = PARTS.find((p) => p.toLowerCase() === name.toLowerCase());
        if (!part) die(`Unknown part "${name}". Parts: ${PARTS.join(', ')}.`);
        const dest = join(themeDir, 'parts', `${part}.vue`);
        if (existsSync(dest) && !force) {
            console.log(`  [exists] ${relative(DPANEL_ROOT, dest)} (pass --force to overwrite)`);
            continue;
        }
        mkdirSync(dirname(dest), { recursive: true });
        cpSync(join(KIT_DIR, 'parts', `${part}.vue`), dest);
        console.log(`  [added] ${relative(DPANEL_ROOT, dest)}`);
    }
    console.log(`\nEdit it, then run: npm run theme:build ${slug}\n`);
}

// ---------------------------------------------------------------------------
// Command: icons
// ---------------------------------------------------------------------------
function cmdIcons() {
    console.log('\nMenu items for "design.icons.menu" in theme.json:\n');
    for (const key of panelIcons().menuKeys) console.log(`  ${key}`);
    console.log('\nExample: "menu": { "dashboard": "bi-house", "web-management": "icons/globe.svg" }\n');
}

// ---------------------------------------------------------------------------
// Command: pages [filter]
// ---------------------------------------------------------------------------
function cmdPages(filter = '') {
    const all = collectInertiaPagesFromPhp();
    const q = filter.trim().toLowerCase();
    const matched = q ? all.filter((p) => p.toLowerCase().includes(q)) : all;

    if (!matched.length) {
        console.log(`No pages matched "${filter}".`);
        return;
    }

    console.log(`\nOverridable dPanel pages (${matched.length}/${all.length}):\n`);
    let lastGroup = '';
    for (const p of matched) {
        const group = p.includes('/') ? p.split('/')[0] : '(root)';
        if (group !== lastGroup) {
            console.log(`  [${group}]`);
            lastGroup = group;
        }
        console.log(`    ${p}`);
    }
    console.log('\nCopy any page into your theme with:');
    console.log('  npm run theme:page <theme-slug> <Page/Name>');
    console.log('  npm run theme:page <theme-slug> --group=Websites\n');
}

// ---------------------------------------------------------------------------
// Command: page <slug> <PageName...> [--group=Folder] [--force]
// ---------------------------------------------------------------------------
function rewriteRelativeImports(code, pageRelPath) {
    const pageDirPosix = posix.dirname(toPosix(pageRelPath));
    // Rewrite static ESM imports: `from './foo'` or `from '../bar'` -> `from '@/Pages/...'`
    return code.replace(
        /(\bfrom\s*['"]|\bimport\s*\(\s*['"])(\.\.?\/[^'"]+)(['"])/g,
        (match, prefix, relSpecifier, suffix) => {
            const joined = posix.normalize(posix.join(pageDirPosix, relSpecifier));
            if (joined.startsWith('..')) {
                // Points outside Pages/ (e.g. ../../Components/...) -> resolve from resources/js
                const fromResources = posix.normalize(posix.join('Pages', pageDirPosix, relSpecifier));
                return `${prefix}@/${fromResources}${suffix}`;
            }
            return `${prefix}@/Pages/${joined}${suffix}`;
        },
    );
}

function cmdCopyPages(slug, args) {
    const { dir: themeDir } = resolveThemeDir(slug);
    const force = args.includes('--force');
    const targets = [];

    for (const arg of args) {
        if (arg === '--force') continue;
        if (arg.startsWith('--group=')) {
            const group = arg.slice('--group='.length).trim().toLowerCase();
            const all = collectInertiaPagesFromPhp();
            const groupMatches = all.filter((p) => p.split('/')[0].toLowerCase() === group);
            if (!groupMatches.length) {
                die(`No Inertia pages found in group "${group}". Run "npm run theme:pages" to see groups.`);
            }
            targets.push(...groupMatches);
            continue;
        }
        targets.push(arg.replace(/^\/+/, '').replace(/\.vue$/i, ''));
    }

    if (!targets.length) {
        die('Specify at least one page name (e.g. npm run theme:page jupiter-modern Websites/List) or --group=Websites');
    }

    // Use `src/pages/` if theme uses legacy `src/` layout, otherwise clean `pages/`.
    const pagesBase = existsSync(join(themeDir, 'src', 'index.js'))
        ? join(themeDir, 'src', 'pages')
        : join(themeDir, 'pages');

    let copied = 0;
    for (const rawName of targets) {
        const srcFile = join(PAGES_ROOT, `${rawName}.vue`);
        if (!existsSync(srcFile)) {
            console.error(`  [skip] Not found: dpanel/resources/js/Pages/${rawName}.vue`);
            continue;
        }
        const destFile = join(pagesBase, `${rawName}.vue`);
        if (existsSync(destFile) && !force) {
            console.log(`  [exists] ${relative(DPANEL_ROOT, destFile)} (pass --force to overwrite)`);
            continue;
        }
        mkdirSync(dirname(destFile), { recursive: true });
        const original = readFileSync(srcFile, 'utf8');
        const rewritten = rewriteRelativeImports(original, `${rawName}.vue`);
        writeFileSync(destFile, rewritten, 'utf8');
        console.log(`  [copied] ${relative(DPANEL_ROOT, destFile)}`);
        copied++;
    }

    if (copied > 0) {
        console.log(`\nCopied ${copied} page(s)! Edit the HTML/CSS inside ${relative(DPANEL_ROOT, pagesBase)}/, then run:`);
        console.log(`  npm run theme:build ${slug}\n`);
    }
}

// ---------------------------------------------------------------------------
// Vite Virtual Entry & Host Singleton Shims Plugin
// ---------------------------------------------------------------------------
function createThemePlugin(themeDir, manifest) {
    const VIRTUAL_ENTRY = '\0dpanel-theme-entry';
    // A real-looking path, so Vite runs it through the normal CSS pipeline.
    const DESIGN_CSS = toPosix(join(themeDir, '__dpanel-design.css'));
    const SHIMS = new Map([
        ['\0dp-shim:auth-layout', 'export default window.DPanel.layouts.AuthenticatedLayout;'],
        ['\0dp-shim:guest-layout', 'export default window.DPanel.layouts.GuestLayout;'],
        ['\0dp-shim:legal-layout', 'export default window.DPanel.layouts.LegalLayout;'],
        ['\0dp-shim:axios', 'export default window.axios;'],
        [
            '\0dp-shim:i18n',
            [
                'const _i = window.DPanel.i18n;',
                'export const i18n = _i.i18n;',
                'export const LOCALES = _i.LOCALES;',
                'export const LOCALE_KEY = _i.LOCALE_KEY;',
                'export const savedLocale = _i.savedLocale;',
                'export const setLocale = _i.setLocale;',
                'export const loadLocaleMessages = _i.loadLocaleMessages;',
                'export const useI18n = _i.useI18n;',
                'export default _i.i18n;',
            ].join('\n'),
        ],
        [
            '\0dp-shim:panel-store',
            'export const usePanelStore = window.DPanel.stores.usePanelStore;',
        ],
        [
            '\0dp-shim:theme-composables',
            [
                'const _c = window.DPanel.composables;',
                'export const useBranding = _c.useBranding;',
                'export const useColorMode = _c.useColorMode;',
                'export const usePanelAuth = _c.usePanelAuth;',
                'export const usePanelMenu = _c.usePanelMenu;',
                'export const usePanelNotifications = _c.usePanelNotifications;',
                'export const usePanelRoute = _c.usePanelRoute;',
                'export const usePanelShell = _c.usePanelShell;',
            ].join('\n'),
        ],
        [
            '\0dp-shim:theme-registry',
            [
                'const _h = window.DPanel.helpers;',
                'export const collectPages = _h.collectPages;',
                'export const resolveRoleSector = _h.resolveRoleSector;',
                'export const themeRegistry = _h.themeRegistry;',
                'export const triggerThemeFallback = _h.triggerThemeFallback;',
            ].join('\n'),
        ],
    ]);

    const findExisting = (...candidates) => candidates.find((rel) => existsSync(join(themeDir, rel))) || null;

    const buildVirtualEntry = () => {
        const lines = [`import ${JSON.stringify(DESIGN_CSS)};`]; // before theme.css, which may override it
        const cssFile = findExisting('theme.css', 'src/theme.css');
        if (cssFile) {
            lines.push(`import ${JSON.stringify(toPosix(join(themeDir, cssFile)))};`);
        }

        const layoutDir = existsSync(join(themeDir, 'layouts'))
            ? 'layouts'
            : (existsSync(join(themeDir, 'src', 'layouts')) ? 'src/layouts' : null);

        const layoutSlots = [
            ['admin', ['AdminLayout.vue', 'admin.vue']],
            ['reseller', ['ResellerLayout.vue', 'reseller.vue']],
            ['user', ['UserLayout.vue', 'user.vue']],
            ['authenticated', ['AuthenticatedLayout.vue', 'JupiterShell.vue', 'Shell.vue', 'authenticated.vue']],
            ['guest', ['GuestLayout.vue', 'guest.vue']],
            ['legal', ['LegalLayout.vue', 'legal.vue']],
        ];

        const layoutPairs = [];
        if (layoutDir) {
            for (const [slot, filenames] of layoutSlots) {
                const found = filenames.find((f) => existsSync(join(themeDir, layoutDir, f)));
                if (found) {
                    const ident = `__dpLayout_${slot}`;
                    lines.push(`import ${ident} from ${JSON.stringify(toPosix(join(themeDir, layoutDir, found)))};`);
                    layoutPairs.push(`    ${slot}: ${ident},`);
                }
            }
        }

        const partPairs = [];
        for (const part of PARTS) {
            const file = join(themeDir, 'parts', `${part}.vue`);
            if (existsSync(file)) {
                lines.push(`import __dpPart_${part} from ${JSON.stringify(toPosix(file))};`);
                partPairs.push(`    ${part.toLowerCase()}: __dpPart_${part},`);
            }
        }
        if (partPairs.length && layoutPairs.some((pair) => /^\s*(admin|reseller|user|authenticated):/.test(pair))) {
            console.warn('\nWarning: layouts/ replaces the whole signed-in layout, so parts/ is not used there. Keep one of the two.\n');
        }

        const pagesDir = existsSync(join(themeDir, 'pages'))
            ? 'pages'
            : (existsSync(join(themeDir, 'src', 'pages')) ? 'src/pages' : null);

        const pagePairs = [];
        if (pagesDir) {
            const absPagesRoot = join(themeDir, pagesDir);
            let idx = 0;
            const walkPages = (dir) => {
                for (const item of readdirSync(dir).sort()) {
                    if (item.startsWith('.')) continue;
                    const abs = join(dir, item);
                    const st = statSync(abs);
                    if (st.isDirectory()) {
                        if (item.toLowerCase() === 'components' || item.toLowerCase() === 'partials') continue;
                        walkPages(abs);
                    } else if (item.endsWith('.vue')) {
                        const relKey = toPosix(relative(absPagesRoot, abs)).replace(/\.vue$/i, '');
                        const ident = `__dpPage_${idx++}`;
                        lines.push(`import ${ident} from ${JSON.stringify(toPosix(abs))};`);
                        pagePairs.push(`    ${JSON.stringify(relKey)}: ${ident},`);
                    }
                }
            };
            walkPages(absPagesRoot);
        }

        lines.push('window.DPanel.registerTheme({');
        lines.push(`    id: ${JSON.stringify(manifest.id)},`);
        lines.push(`    api: ${Number(manifest.api || 1)},`);
        if (layoutPairs.length) {
            lines.push('    layouts: {');
            lines.push(...layoutPairs);
            lines.push('    },');
        }
        if (partPairs.length) {
            lines.push('    parts: {');
            lines.push(...partPairs);
            lines.push('    },');
        }
        if (pagePairs.length) {
            lines.push('    pages: {');
            lines.push(...pagePairs);
            lines.push('    },');
        }
        const runtime = designRuntime(resolveThemeDir(manifest.id).manifest.design, panelIcons());
        if (runtime) lines.push(`    design: ${JSON.stringify(runtime)},`);
        lines.push('});');

        return lines.join('\n');
    };

    const ALIAS_SHIM_MAP = {
        '@/Layouts/AuthenticatedLayout.vue': '\0dp-shim:auth-layout',
        '@/Layouts/AuthenticatedLayout': '\0dp-shim:auth-layout',
        '@/Layouts/GuestLayout.vue': '\0dp-shim:guest-layout',
        '@/Layouts/GuestLayout': '\0dp-shim:guest-layout',
        '@/Layouts/LegalLayout.vue': '\0dp-shim:legal-layout',
        '@/Layouts/LegalLayout': '\0dp-shim:legal-layout',
        '@/i18n': '\0dp-shim:i18n',
        '@/i18n/index': '\0dp-shim:i18n',
        '@/i18n/index.js': '\0dp-shim:i18n',
        '@/stores/panel': '\0dp-shim:panel-store',
        '@/stores/panel.js': '\0dp-shim:panel-store',
        '@/theme/composables': '\0dp-shim:theme-composables',
        '@/theme/composables.js': '\0dp-shim:theme-composables',
        '@/theme/registry': '\0dp-shim:theme-registry',
        '@/theme/registry.js': '\0dp-shim:theme-registry',
        axios: '\0dp-shim:axios',
    };

    return {
        name: 'dpanel-theme-virtual-runtime',
        enforce: 'pre',
        resolveId(source) {
            if (
                source === 'virtual:dpanel-theme-entry'
                || source.endsWith('/virtual:dpanel-theme-entry')
                || source.endsWith('\\virtual:dpanel-theme-entry')
            ) {
                return VIRTUAL_ENTRY;
            }
            if (source === DESIGN_CSS) return DESIGN_CSS;
            if (ALIAS_SHIM_MAP[source]) return ALIAS_SHIM_MAP[source];
            return null;
        },
        load(id) {
            if (id === VIRTUAL_ENTRY) {
                this.addWatchFile(join(themeDir, 'theme.json'));
                return buildVirtualEntry();
            }
            if (id === DESIGN_CSS) {
                // Read again on every build, so theme:dev picks up a new colour.
                this.addWatchFile(join(themeDir, 'theme.json'));
                return designCss(resolveThemeDir(manifest.id).manifest.design);
            }
            if (SHIMS.has(id)) return SHIMS.get(id);
            return null;
        },
    };
}

// The pieces a person cannot do without: leaving them out builds fine, but locks people out of the menu.
const NEEDED_SLOTS = { Sidebar: ['menu'], Topbar: ['toggle', 'actions'] };

/** Kit styles go only into themes that import from `@kit`. */
const usesKit = (themeDir) => ['parts', 'pages', 'layouts', 'components']
    .map((dir) => join(themeDir, dir))
    .filter(existsSync)
    .some((dir) => readdirSync(dir, { recursive: true }).some((file) => /\.(vue|js)$/.test(file) && readFileSync(join(dir, file), 'utf8').includes("'@kit/")));

function partWarnings(themeDir) {
    return Object.entries(NEEDED_SLOTS).flatMap(([part, slots]) => {
        const file = join(themeDir, 'parts', `${part}.vue`);
        if (!existsSync(file)) return [];
        const source = readFileSync(file, 'utf8');
        // A menu of its own, built from the panel's pages.
        const ownMenu = /\b(useDesk|usePanelMenu)\(/.test(source);

        return slots.filter((slot) => !(slot === 'menu' && ownMenu) && !new RegExp(`<slot\\s+name=["']${slot}["']`).test(source))
            .map((slot) => `parts/${part}.vue has no <slot name="${slot}" />, so people may not reach ${slot === 'actions' ? 'their account and log out' : 'the menu'}.`);
    });
}

// ---------------------------------------------------------------------------
// Command: build / dev <slug>
// ---------------------------------------------------------------------------
async function cmdBuild(slug, { watch = false } = {}) {
    const { dir: themeDir, manifest } = resolveThemeDir(slug);

    const customEntry = ['index.js', 'src/index.js']
        .map((rel) => join(themeDir, rel))
        .find((abs) => existsSync(abs));

    if (manifest.design && customEntry) {
        console.warn('\nWarning: this theme has its own index.js, so "design" and parts/ are not applied.\n');
    } else {
        partWarnings(themeDir).forEach((warning) => console.warn(`\nWarning: ${warning}`));
        designWarnings(manifest.design, panelIcons()).forEach((warning) => console.warn(`\nNote: ${warning}`));
        if (!manifest.entry?.js && designRuntime(manifest.design, panelIcons())) {
            die('This design changes menu icons or the navigation, which needs "js": "dist/theme.js" under "entry" in theme.json.');
        }
    }

    const entry = customEntry || 'virtual:dpanel-theme-entry';

    const tailwindConfig = {
        presets: [dpanelPreset],
        content: [
            toPosix(join(themeDir, '*.{vue,js,ts}')),
            toPosix(join(themeDir, 'layouts/**/*.{vue,js,ts}')),
            toPosix(join(themeDir, 'parts/**/*.{vue,js,ts}')),
            toPosix(join(themeDir, 'pages/**/*.{vue,js,ts}')),
            toPosix(join(themeDir, 'components/**/*.{vue,js,ts}')),
            toPosix(join(themeDir, 'src/**/*.{vue,js,ts}')),
            ...(usesKit(themeDir) ? [toPosix(join(KIT_LIB, '**/*.{vue,js}'))] : []),
        ],
    };

    const libGlobalName = `DPanelTheme_${slug.replace(/[^a-z0-9]/gi, '_')}`;

    await viteBuild({
        root: themeDir,
        configFile: false,
        define: {
            'process.env.NODE_ENV': JSON.stringify('production'),
        },
        resolve: {
            alias: {
                '@kit': KIT_LIB,
                '@': RESOURCES_JS,
            },
        },
        css: {
            postcss: {
                plugins: [
                    markUtilities(),
                    tailwindcss(tailwindConfig),
                    scopeUtilities(),
                    autoprefixer(),
                ],
            },
        },
        plugins: [
            createThemePlugin(themeDir, manifest),
            vue({
                template: {
                    compilerOptions: {
                        isCustomElement: (tag) => tag.startsWith('dengr-'),
                        nodeTransforms: [markThemedElements(themeDir), markThemedElements(KIT_LIB)],
                    },
                },
            }),
        ],
        build: {
            outDir: join(themeDir, 'dist'),
            emptyOutDir: true,
            cssCodeSplit: false,
            watch: watch ? {} : null,
            lib: {
                entry,
                name: libGlobalName,
                formats: ['iife'],
                fileName: () => 'theme.js',
                cssFileName: 'theme',
            },
            rollupOptions: {
                external: ['vue', '@inertiajs/vue3', 'vue-i18n'],
                output: {
                    globals: {
                        vue: 'DPanel.Vue',
                        '@inertiajs/vue3': 'DPanel.inertia',
                        'vue-i18n': 'DPanel.i18n',
                    },
                    assetFileNames: (assetInfo) => {
                        const name = assetInfo.names?.[0] || assetInfo.name || '';
                        if (name.endsWith('.css')) {
                            return 'theme.css';
                        }
                        return 'assets/[name]-[hash][extname]';
                    },
                },
            },
        },
    });

    // If a CSS-only theme did not declare entry.js, drop the unused theme.js wrapper.
    if (!watch && !manifest.entry?.js) {
        const jsOut = join(themeDir, 'dist', 'theme.js');
        if (existsSync(jsOut)) unlinkSync(jsOut);
    }

    if (!watch) {
        console.log(`\nTheme "${slug}" built to dpanel/themes/${slug}/dist/ — ready in Settings -> Appearance!\n`);
    }
}

// ---------------------------------------------------------------------------
// Command: pack <slug>
// ---------------------------------------------------------------------------
async function cmdPack(slug) {
    await cmdBuild(slug, { watch: false });
    const { dir: themeDir } = resolveThemeDir(slug);
    execFileSync(process.execPath, [join(KIT_DIR, 'pack.mjs'), themeDir], { stdio: 'inherit' });
}

// ---------------------------------------------------------------------------
// Main dispatcher
// ---------------------------------------------------------------------------
const [cmd, ...rest] = process.argv.slice(2);

switch (cmd) {
    case 'list':
        cmdList();
        break;
    case 'new':
        cmdNew(rest.find((arg) => !arg.startsWith('--')), { full: rest.includes('--full') });
        break;
    case 'part':
        cmdCopyParts(rest[0], rest.slice(1));
        break;
    case 'icons':
        cmdIcons();
        break;
    case 'pages':
        cmdPages(rest[0] || '');
        break;
    case 'page':
        cmdCopyPages(rest[0], rest.slice(1));
        break;
    case 'build':
        await cmdBuild(rest[0], { watch: false });
        break;
    case 'dev':
    case 'watch':
        await cmdBuild(rest[0], { watch: true });
        break;
    case 'pack':
        await cmdPack(rest[0]);
        break;
    default:
        console.log(`
dPanel Theme CLI — Easy WHMCS-style Theme Builder

Usage (from dpanel/):
  npm run theme:list                         List all themes in dpanel/themes/
  npm run theme:new <slug>                   Create a new theme folder (-- --full adds layouts and a dashboard page)
  npm run theme:part <slug> <Part>           Redesign only Sidebar, Topbar or Footer
  npm run theme:icons                        List the menu items whose icon theme.json can change
  npm run theme:pages [filter]               List all overridable dPanel pages
  npm run theme:page <slug> <Page/Name>      Copy a real dPanel page into your theme to redesign it
  npm run theme:build <slug>                 Build dist/theme.css & dist/theme.js
  npm run theme:dev <slug>                   Watch & auto-rebuild on every save
  npm run theme:pack <slug>                  Build & export uploadable release/<slug>-<ver>.zip
`);
        process.exit(cmd ? 1 : 0);
}
