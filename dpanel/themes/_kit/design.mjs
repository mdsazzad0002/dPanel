/**
 * `design` in theme.json: checks it and turns it into CSS plus the few options
 * the panel needs at run time. app/Services/Themes/ThemeDesign.php checks the
 * same rules on upload; design-cases.json keeps the two in step.
 *
 * The CSS hangs on `data-dp-part`, `data-dp-icon` and `data-sidebar-active` in
 * the built-in signed-in layout, never on that layout's utility classes.
 */
import { buildPalette, channels, contrast, lightness, tint } from './palette.mjs';

export const OPTIONS = {
    radius: ['none', 'small', 'medium', 'large'],
    sidebar: ['light', 'dark', 'primary'],
    'background.pattern': ['none', 'dots', 'grid', 'glow'],
    'icons.style': ['tile', 'outline', 'solid', 'plain'],
    'icons.color': ['auto', 'neutral', 'primary'],
    'icons.variant': ['line', 'fill'],
    'layout.navigation': ['left', 'right', 'top'],
    'layout.sidebar_width': ['narrow', 'normal', 'wide'],
    'layout.content': ['full', 'boxed'],
    'layout.density': ['normal', 'compact'],
};

const COLOURS = ['primary', 'background.light', 'background.dark'];
const GROUPS = {
    background: ['light', 'dark', 'pattern', 'image'],
    icons: ['style', 'color', 'variant', 'menu'],
    layout: ['navigation', 'sidebar_width', 'content', 'density'],
};
const TOP_KEYS = ['primary', 'radius', 'sidebar', ...Object.keys(GROUPS)];

const HEX = /^#[0-9a-f]{6}$/i;
const MENU_KEY = /^[a-z0-9][a-z0-9._-]{0,79}$/;
const ICON_CLASS = /^bi-[a-z0-9]+(-[a-z0-9]+)*$/;
const FILE = /^(?!.*(^|\/)\.)[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)*$/;
const IMAGE = /\.(png|jpe?g|webp|avif|svg)$/i;
const MAX_MENU_ICONS = 200;

const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const isFile = (value, type) => typeof value === 'string' && value.length <= 255 && FILE.test(value) && type.test(value);

/** @returns {string[]} problems, empty when the design is fine */
export function designErrors(design) {
    if (design === undefined) return [];
    if (!isObject(design)) return ['design: must be an object such as {"primary": "#0d9488"}.'];

    const errors = [];
    const unknown = (keys, allowed, prefix) => keys.filter((key) => !allowed.includes(key))
        .forEach((key) => errors.push(`${prefix}.${key}: unknown key (supported: ${allowed.join(', ')}).`));
    const read = (path) => path.split('.').reduce((value, key) => (isObject(value) ? value[key] : undefined), design);

    unknown(Object.keys(design), TOP_KEYS, 'design');
    for (const [group, keys] of Object.entries(GROUPS)) {
        if (design[group] === undefined) continue;
        if (!isObject(design[group])) errors.push(`design.${group}: must be an object.`);
        else unknown(Object.keys(design[group]), keys, `design.${group}`);
    }
    for (const path of COLOURS) {
        const value = read(path);
        if (value !== undefined && !(typeof value === 'string' && HEX.test(value))) {
            errors.push(`design.${path}: must be a colour such as "#0d9488".`);
        }
    }
    for (const [path, allowed] of Object.entries(OPTIONS)) {
        const value = read(path);
        if (value !== undefined && !allowed.includes(value)) {
            errors.push(`design.${path}: must be one of ${allowed.join(', ')}.`);
        }
    }

    const image = read('background.image');
    if (image !== undefined && !isFile(image, IMAGE)) {
        errors.push('design.background.image: must be a png, jpg, webp, avif or svg file inside the theme, such as "images/background.webp".');
    }

    const menu = read('icons.menu');
    if (menu !== undefined) {
        if (!isObject(menu)) {
            errors.push('design.icons.menu: must be an object such as {"dashboard": "bi-house"}.');
        } else if (Object.keys(menu).length > MAX_MENU_ICONS) {
            errors.push(`design.icons.menu: at most ${MAX_MENU_ICONS} icons.`);
        } else {
            for (const [key, icon] of Object.entries(menu)) {
                if (!MENU_KEY.test(key)) errors.push(`design.icons.menu: "${key}" is not a menu item name.`);
                else if (!(typeof icon === 'string' && ICON_CLASS.test(icon)) && !isFile(icon, /\.svg$/i)) {
                    errors.push(`design.icons.menu.${key}: must be a Bootstrap icon such as "bi-house" or an .svg file inside the theme.`);
                }
            }
        }
    }

    return errors;
}

// :root:root outranks the panel's own utilities, in light and in dark mode.
const ROOT = ':root:root';
const DARK = `${ROOT}.dark`;
const LIGHT = `${ROOT}:not(.dark)`;
const SIDEBAR = ':is([data-dp-part="sidebar"], [data-dp-part="topnav"])';
const ACTIVE = '[data-sidebar-active="true"]';
const DESKTOP = '@media (min-width: 768px)';
const MOBILE = '@media (max-width: 767.98px)';
const DEFAULT_PRIMARY = '#3261c4';

const rule = (selector, declarations) => `${selector} {\n${Object.entries(declarations)
    .map(([name, value]) => `    ${name}: ${value};`).join('\n')}\n}\n`;
const inside = (query, css) => `${query} {\n${css}}\n`;
const rgb = (name, alpha) => `rgb(var(--dp-${name})${alpha ? ` / ${alpha}` : ''})`;

function primaryCss(primary) {
    const { shades } = buildPalette(primary);
    const at = (shade) => shades[shade].join(' ');
    const scale = ['blue', 'indigo'].flatMap((name) => Object.keys(shades).map((shade) => [`--dp-${name}-${shade}`, at(shade)]));

    return rule(':root', {
        ...Object.fromEntries(scale),
        '--dp-accent': at(600),
        '--dp-accent-2': at(600),
        '--dp-accent-hover': at(700),
        '--dp-accent-2-hover': at(700),
        '--dp-on-accent': '255 255 255',
        '--dp-accent-soft': at(300),
        '--dp-accent-pale': at(200),
        '--dp-link': at(700),
        '--dp-glow': at(500),
        '--dp-glow-2': at(600),
        ...Object.fromEntries(Object.entries({ hero: 0.19, 'hero-top': 0.2, 'hero-bottom': 0.15, 'hero-panel': 0.24, 'hero-panel-2': 0.18 })
            .map(([name, L]) => [`--dp-${name}`, tint(primary, L, 0.5, 0.05).join(' ')])),
    }) + rule('.dark', { '--dp-link': at(300) });
}

const RADII = {
    none: ['0', '0', '0', '0', '0', '0', '0'],
    small: ['0.0625rem', '0.125rem', '0.1875rem', '0.25rem', '0.375rem', '0.5rem', '0.75rem'],
    large: ['0.25rem', '0.375rem', '0.5rem', '0.75rem', '1rem', '1.375rem', '2rem'],
};
const radiusCss = (radius) => (RADII[radius] ? rule(':root', Object.fromEntries(
    ['-sm', '', '-md', '-lg', '-xl', '-2xl', '-3xl'].map((size, i) => [`--dp-radius${size}`, RADII[radius][i]]),
)) : '');

const PATTERNS = {
    dots: [`radial-gradient(${rgb('slate-400', 0.28)} 1px, transparent 1.5px)`, '22px 22px'],
    grid: [`linear-gradient(${rgb('slate-400', 0.13)} 1px, transparent 1px), linear-gradient(90deg, ${rgb('slate-400', 0.13)} 1px, transparent 1px)`, '40px 40px, 40px 40px'],
    glow: [`radial-gradient(70rem 32rem at 12% -12%, ${rgb('blue-400', 0.22)}, transparent 70%), radial-gradient(60rem 30rem at 100% 0%, ${rgb('blue-300', 0.16)}, transparent 70%)`, 'auto, auto'],
};

function backgroundCss({ light, dark, pattern = 'none', image }) {
    const shell = '[data-dp-part="shell"]';
    let css = '';
    if (light) css += rule(`${LIGHT} ${shell}`, { '--dp-page': channels(light), 'background-color': rgb('page') });
    if (dark) {
        css += rule(`${DARK} ${shell}`, { '--dp-page': channels(dark), 'background-color': rgb('page') });
        // Cards, hover and borders in dark mode: steps up from the page, in its own hue.
        const step = (up) => tint(dark, lightness(dark) + up, 1.15).join(' ');
        css += rule('.dark', { '--dp-slate-950': channels(dark), '--dp-slate-900': step(0.045), '--dp-slate-800': step(0.105), '--dp-slate-700': step(0.18) });
    }
    if (image) {
        css += rule(`${LIGHT} ${shell}`, { '--dp-page': light ? channels(light) : 'var(--dp-slate-100)' });
        css += rule(`${DARK} ${shell}`, { '--dp-page': dark ? channels(dark) : 'var(--dp-slate-950)' });
    }

    const [images, sizes] = PATTERNS[pattern] ?? [];
    const layers = images ? [images] : [];
    const layerSizes = sizes ? [sizes] : [];
    if (image) {
        // The page colour over the picture keeps the text on it readable.
        layers.push(`linear-gradient(${rgb('page', 0.84)}, ${rgb('page', 0.84)}), url("./${image}")`);
        layerSizes.push('auto, cover');
    }
    if (layers.length) {
        css += rule(`${ROOT} ${shell}`, {
            'background-image': layers.join(', '),
            'background-size': layerSizes.join(', '),
            'background-position': 'center top',
            'background-attachment': 'fixed',
        });
    }

    return css;
}

/**
 * The sidebar's light classes read the slate scale, so a dark sidebar in light
 * mode is that scale turned around, tinted with the main colour.
 */
function sidebarCss(tone, primary) {
    if (tone !== 'dark' && tone !== 'primary') return '';
    const strong = tone === 'primary';
    const scale = (steps, [share, max] = strong ? [0.62, 0.12] : [0.14, 0.022]) => Object.fromEntries(
        Object.entries(steps).map(([name, L]) => [`--dp-${name}`, tint(primary, L, share, max).join(' ')]),
    );
    const other = ['blue', 'indigo', 'violet', 'sky', 'cyan', 'teal', 'emerald', 'amber', 'orange', 'red', 'rose', 'pink'];
    const light = {
        ...scale(strong
            ? { surface: 0.31, 'slate-50': 0.35, 'slate-100': 0.38, 'slate-200': 0.41, 'slate-300': 0.5, 'slate-400': 0.77, 'slate-500': 0.82, 'slate-600': 0.9, 'slate-700': 0.95, 'slate-800': 0.97, 'slate-900': 0.98 }
            : { surface: 0.21, 'slate-50': 0.25, 'slate-100': 0.28, 'slate-200': 0.3, 'slate-300': 0.4, 'slate-400': 0.66, 'slate-500': 0.73, 'slate-600': 0.83, 'slate-700': 0.9, 'slate-800': 0.94, 'slate-900': 0.97 }),
        // Read from the 300 and 950 shades, which this rule leaves alone.
        ...Object.fromEntries(other.flatMap((name) => [
            [`--dp-${name}-50`, `var(--dp-${name}-950)`],
            [`--dp-${name}-600`, `var(--dp-${name}-300)`],
        ])),
        '--dp-icon-ink': '11 18 32',
    };
    let css = rule(`${LIGHT} ${SIDEBAR}`, light);
    if (strong) {
        css += rule(`${DARK} ${SIDEBAR}`, scale({ 'slate-900': 0.23, 'slate-800': 0.3, 'slate-700': 0.34, 'slate-500': 0.72, 'slate-400': 0.78, 'slate-300': 0.87, 'slate-200': 0.93 }, [0.4, 0.06]));
    }
    const scope = `${strong ? ROOT : LIGHT} ${SIDEBAR}`;

    return css
        // dPanel's own logo is dark green; an uploaded logo keeps its colours.
        + rule(`${ROOT} ${SIDEBAR} [data-dp-logo]`, { filter: 'brightness(0) invert(1)' })
        + rule(`${scope} [data-dp-icon]`, { 'background-color': 'rgb(255 255 255 / 0.08)' })
        + rule(`${scope} :is(${ACTIVE}, [data-dp-tab="active"])`, { 'background-color': 'rgb(255 255 255 / 0.11)', 'border-color': rgb('blue-400'), color: '#fff' });
}

/** The theme's own .svg icons; each gets a class that paints it in the text colour. */
const iconFiles = (menu = {}) => [...new Set(Object.values(menu).filter((value) => value.endsWith('.svg')))];
const iconClassFor = (file, files) => `dp-theme-icon-${files.indexOf(file) + 1}`;

function iconsCss({ style = 'tile', color = 'auto', menu }) {
    const icon = '[data-dp-icon]';
    let css = '';
    if (color !== 'auto') {
        const primary = { color: rgb('blue-600'), 'background-color': rgb('blue-500', 0.12) };
        const primaryDark = { color: rgb('blue-400'), 'background-color': rgb('blue-400', 0.14) };
        const neutral = { color: rgb('slate-600'), 'background-color': rgb('slate-100') };
        const neutralDark = { color: rgb('slate-300'), 'background-color': rgb('slate-800') };
        css += rule(`${ROOT} ${icon}`, color === 'primary' ? primary : neutral);
        css += rule(`${DARK} ${icon}`, color === 'primary' ? primaryDark : neutralDark);
        css += rule(`${ROOT} ${ACTIVE} ${icon}`, primary) + rule(`${DARK} ${ACTIVE} ${icon}`, primaryDark);
        css += rule(`${ROOT} ${ACTIVE}`, { color: rgb('blue-700'), 'border-color': rgb('blue-500'), 'background-color': rgb('blue-500', 0.1) });
        css += rule(`${DARK} ${ACTIVE}`, { color: rgb('blue-300'), 'border-color': rgb('blue-400'), 'background-color': rgb('blue-400', 0.12) });
    }
    const shape = {
        plain: { 'background-color': 'transparent' },
        outline: { 'background-color': 'transparent', 'box-shadow': 'inset 0 0 0 1px color-mix(in srgb, currentColor 32%, transparent)' },
        solid: { 'background-color': 'currentColor' },
    }[style];
    // Strong enough to win over the tile colours above and in sidebarCss().
    const shapeCss = shape ? rule(`${ROOT}${ROOT} ${icon}`, shape) : '';
    const ink = style === 'solid'
        ? rule(':root', { '--dp-icon-ink': '255 255 255' }) + rule('.dark', { '--dp-icon-ink': '11 18 32' })
            + rule(`${ROOT} ${icon} > i`, { color: rgb('icon-ink') })
        : '';

    const files = iconFiles(menu);
    const own = files.map((file) => rule(`.${iconClassFor(file, files)}::before`, {
        content: '""',
        display: 'inline-block',
        width: '1em',
        height: '1em',
        'vertical-align': '-0.125em',
        'background-color': 'currentColor',
        '-webkit-mask': `url("./${file}") center / contain no-repeat`,
        mask: `url("./${file}") center / contain no-repeat`,
    })).join('');

    return { colour: css, shape: shapeCss + ink + own };
}

function layoutCss({ navigation = 'left', sidebar_width: width = 'normal', content = 'full', density = 'normal' }) {
    const aside = `${ROOT} [data-dp-part="sidebar"]`;
    const column = `${ROOT} [data-dp-part="content"]`;
    const open = ':not([data-dp-collapsed])';
    const size = { narrow: '16rem', normal: '18rem', wide: '20rem' }[width];
    let css = '';
    if (navigation === 'right') {
        css += rule(aside, { left: 'auto', right: '0', 'border-right-width': '0', 'border-left-width': '1px' });
        css += inside(MOBILE, rule(`${aside}:not([data-dp-open])`, { transform: 'translateX(100%)' }));
        css += inside(DESKTOP, rule(column, { 'padding-left': '0', 'padding-right': '5rem' }) + rule(`${column}${open}`, { 'padding-right': size }));
    } else if (navigation === 'left' && width !== 'normal') {
        css += inside(DESKTOP, rule(`${column}${open}`, { 'padding-left': size }));
    }
    if (navigation !== 'top' && width !== 'normal') {
        css += inside(DESKTOP, rule(`${aside}${open}`, { width: size }));
    }
    if (content === 'boxed') {
        css += rule(`${ROOT} [data-dp-part="main"]`, { 'max-width': '84rem', 'margin-inline': 'auto' });
    }
    if (density === 'compact') {
        css += rule(`${ROOT} [data-dp-part="main"]`, { 'padding-block': '1rem' });
        css += rule(`${ROOT} [data-dp-part="sidebar"] nav :is(a, button)`, { 'padding-block': '0.1875rem' });
        css += rule(`${ROOT} [data-dp-tile]`, { height: '3.25rem' });
    }

    return css;
}

/** @returns {string} the CSS for a valid `design`; file names in it are relative to the theme folder */
export function designCss(design = {}) {
    const { primary, radius, background = {}, sidebar, icons = {}, layout = {} } = design;
    const icon = iconsCss(icons);

    return [
        primary ? primaryCss(primary) : '',
        radiusCss(radius),
        backgroundCss(background),
        icon.colour,
        sidebarCss(sidebar, primary ?? DEFAULT_PRIMARY),
        icon.shape,
        layoutCss(layout),
    ].join('');
}

/** Bootstrap icons used in the panel menu that also exist filled. */
const filledIcons = (menuIcons, known) => Object.fromEntries(
    menuIcons.filter((name) => !name.endsWith('-fill') && known.has(`${name}-fill`)).map((name) => [name, `${name}-fill`]),
);

/**
 * What the panel needs from JavaScript: another navigation and other icons.
 * @returns {object|null} `design` for registerTheme(), or null when CSS is enough
 */
export function designRuntime(design = {}, { menuIcons = [], known = new Set() } = {}) {
    const runtime = {};
    if (design.layout?.navigation === 'top') runtime.navigation = 'top';
    const menu = design.icons?.menu ?? {};
    const files = iconFiles(menu);
    const own = Object.entries(menu).map(([key, icon]) => [key, icon.endsWith('.svg') ? iconClassFor(icon, files) : `bi ${icon}`]);
    if (own.length) runtime.menuIcons = Object.fromEntries(own);
    if (design.icons?.variant === 'fill') {
        runtime.iconVariants = filledIcons(menuIcons, known);
    }

    return Object.keys(runtime).length ? runtime : null;
}

/** @returns {string[]} files of the theme that `design` points to */
export const designFiles = (design = {}) => [design.background?.image, ...iconFiles(design.icons?.menu)].filter(Boolean);

/** @returns {string[]} things that work but look wrong */
export function designWarnings(design = {}, { known = new Set(), menuKeys = new Set() } = {}) {
    const warnings = [];
    const { primary, background = {}, icons = {} } = design;
    const parts = (hex) => channels(hex).split(' ').map(Number);
    if (primary && buildPalette(primary).adjusted) {
        warnings.push(`${primary} is too light behind white text, so buttons use a darker shade of it.`);
    }
    if (background.light && contrast(parts(background.light), [91, 104, 124]) < 4.5) {
        warnings.push(`design.background.light ${background.light} is dark for a light page: grey text on it will be hard to read.`);
    }
    if (background.dark && contrast(parts(background.dark), [148, 163, 184]) < 4.5) {
        warnings.push(`design.background.dark ${background.dark} is light for a dark page: grey text on it will be hard to read.`);
    }
    for (const [key, icon] of Object.entries(icons.menu ?? {})) {
        if (!menuKeys.has(key)) warnings.push(`design.icons.menu: the panel menu has no "${key}".`);
        if (!icon.endsWith('.svg') && !known.has(icon)) warnings.push(`design.icons.menu.${key}: Bootstrap Icons has no "${icon}".`);
    }

    return warnings;
}
