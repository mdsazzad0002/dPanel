// Dengrweb shared UI as custom elements. No build step and no dependencies.
//
//   <dengr-apps>      grid button that opens the list of services
//   <dengr-services>  the same list, placed directly on the page
//   <dengr-signin>    "Sign in with Dengrweb Accounts" button
//
// Each element keeps its styles in a shadow root, so it looks the same on every site.

/** The services shown everywhere. Edit this list to add or change a service. */
export const services = [
    { key: 'search', name: 'Search', description: 'Find what matters', url: 'https://dengrweb.com', logo: 'https://dengrweb.com/pwa/icon-192.png', color: '#0c6650' },
    { key: 'accounts', name: 'Accounts', description: 'Your profile and sign-in', url: 'https://accounts.dengrweb.com', icon: 'accounts', color: '#059669' },
    { key: 'webmaster', name: 'Webmaster', description: 'Get your site indexed', url: 'https://webmaster.dengrweb.com', icon: 'chart', color: '#0d9488' },
    { key: 'ads', name: 'Ads', description: 'Advertise or earn', url: 'https://ads.dengrweb.com', icon: 'ads', color: '#d97706' },
    { key: 'panel', name: 'dPanel', description: 'Hosting control panel', url: 'https://dpanel.dengrweb.com', icon: 'panel', color: '#2563eb' },
    { key: 'lazytime', name: 'LazyTime', description: 'Watch and share videos', url: 'https://lazytime.dengrweb.com', icon: 'video', color: '#dc2626' },
    { key: 'about', name: 'About', description: 'Software solutions', url: 'https://about.dengrweb.com', icon: 'code', color: '#7c3aed' },
    { key: 'bdsoft', name: 'BD Soft', description: 'POS and business software', url: 'https://bdsofttechnology.com', icon: 'building', color: '#1e5a9e' },
    { key: 'products', name: 'Products', description: 'Software for every business', url: 'https://bdsofttechnology.com/products', icon: 'shop', color: '#db2777' },
    { key: 'downloads', name: 'Downloads', description: 'Free software and drivers', url: 'https://portal.likesoftbd.com/downloads', icon: 'download', color: '#4f46e5' },
];

/** Where the search box in <dengr-apps> sends what was typed. */
const SEARCH_URL = 'https://dengrweb.com/search';

/** How to reach support, shown under the services in <dengr-apps>. */
const support = [
    { name: 'Technical support', value: 'info@dengrweb.com', url: 'mailto:info@dengrweb.com', icon: 'mail' },
    { name: 'General hotline', value: '+880 1568-011083', url: 'tel:+8801568011083', icon: 'phone' },
];

/** The browser extension shown under the services in <dengr-apps>. */
const extension = {
    name: 'LazyTime Helper',
    description: 'Free browser extension for Chrome, Edge, Brave, Opera and Firefox',
    chrome: 'https://chromewebstore.google.com/detail/ngfidmpmhjiognlfnhhgpibkdfnpicmi',
    firefox: 'https://addons.mozilla.org/firefox/addon/lazytime-helper/',
    // For browsers that cannot install it (Safari, Chrome on a phone). Opens without signing in.
    help: 'https://lazytime.dengrweb.com/extension',
    benefits: ['Save videos from YouTube, Facebook, TikTok and more in one click', 'Record your screen with sound and camera', 'Save the images and videos on the page you have open', 'Block 18+ sites'],
};

// 24x24 stroke icons (lucide style). Each value is the inner SVG markup.
export const icons = {
    ads: '<path d="M11 6a13 13 0 0 0 8.4-2.8A1 1 0 0 1 21 4v12a1 1 0 0 1-1.6.8A13 13 0 0 0 11 14H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z"/><path d="M6 14a12 12 0 0 0 2.4 7.2 2 2 0 0 0 3.2-2.4A8 8 0 0 1 10 14M8 6v8"/>',
    accounts: '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
    panel: '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12Z"/>',
    cloud: '<path d="M17.5 19a4.5 4.5 0 0 0 0-9 6 6 0 0 0-11.7 1.5A4 4 0 0 0 6 19Z"/>',
    shop: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>',
    docs: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
    chart: '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
    code: '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
    video: '<rect x="2" y="5" width="20" height="14" rx="3"/><path d="m10 9.5 4.5 2.5-4.5 2.5Z"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    building: '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2 21h20M8 7h4M8 11h4M8 15h4"/>',
    download: '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>',
    phone: '<path d="M21 16.5v3a2 2 0 0 1-2.2 2A17.5 17.5 0 0 1 2.5 5.2A2 2 0 0 1 4.5 3h3a1.5 1.5 0 0 1 1.5 1.2l.7 3a1.5 1.5 0 0 1-.4 1.4L7.8 10a14 14 0 0 0 6.2 6.2l1.4-1.5a1.5 1.5 0 0 1 1.4-.4l3 .7a1.5 1.5 0 0 1 1.2 1.5Z"/>',
    grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
    extension: '<path d="M9 4.5a2.5 2.5 0 0 1 5 0V6h4a1 1 0 0 1 1 1v4h.5a2.5 2.5 0 0 1 0 5H19v4a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-4h1.5a2.5 2.5 0 0 0 0-5H4V7a1 1 0 0 1 1-1h4Z"/>',
    check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    dots: '<circle cx="5" cy="5" r="2"/><circle cx="12" cy="5" r="2"/><circle cx="19" cy="5" r="2"/><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="12" cy="19" r="2"/><circle cx="19" cy="19" r="2"/>',
    arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
    close: '<path d="M18 6 6 18M6 6l12 12"/>',
};

const CSS = `
:host { display: inline-block; font-family: inherit; --surface: #f3f6f5; --card: #fff; --line: rgb(15 40 32 / .09); --hover: rgb(15 40 32 / .06); --ink: #10201a; --muted: #5b6b64; --accent: #047857; --accent-hover: #065f46; --shadow: 0 1px 2px rgb(15 40 32 / .06); }
:host([hidden]) { display: none; }
:host(dengr-services), :host([block]) { display: block; }
.dark { --surface: #111916; --card: #1a2420; --line: rgb(220 255 240 / .09); --hover: rgb(220 255 240 / .08); --ink: #eef5f2; --muted: #9db0a8; --shadow: none; }
* { box-sizing: border-box; }
button { font: inherit; cursor: pointer; }
:focus-visible { outline: 2px solid #10b981; outline-offset: 2px; }
svg { fill: none; stroke: currentColor; stroke-width: 1.75; stroke-linecap: round; stroke-linejoin: round; }

.trigger { display: inline-flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; padding: 0; border: 0; border-radius: 99px; background: transparent; color: var(--muted); transition: background-color .15s, color .15s; }
.trigger:hover, .trigger[aria-expanded=true] { background: var(--hover); color: var(--ink); }
.trigger svg { width: 20px; height: 20px; fill: currentColor; stroke: none; }

dialog { position: fixed; inset: 0 0 0 auto; width: min(100%, 24rem); max-width: none; height: 100dvh; max-height: none; margin: 0; padding: 0; overflow: hidden; border: 0; border-radius: 1.5rem 0 0 1.5rem; background: var(--surface); color: var(--ink); box-shadow: -24px 0 64px -12px rgb(5 25 18 / .3); transform: translateX(100%); transition: transform .32s cubic-bezier(.32, .72, 0, 1), overlay .32s allow-discrete, display .32s allow-discrete; }
dialog[open] { display: flex; flex-direction: column; transform: none; }
dialog:focus { outline: none; }
dialog::backdrop { background: rgb(5 25 18 / .3); opacity: 0; transition: opacity .3s, overlay .32s allow-discrete, display .32s allow-discrete; }
dialog[open]::backdrop { opacity: 1; }
@starting-style {
    dialog[open] { transform: translateX(100%); }
    dialog[open]::backdrop { opacity: 0; }
}
header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1.125rem 1rem .25rem 1.5rem; }
h2 { margin: 0; font-size: 1.25rem; font-weight: 650; line-height: 1.75rem; letter-spacing: -.015em; }
.close { display: inline-flex; width: 2.25rem; height: 2.25rem; flex-shrink: 0; align-items: center; justify-content: center; padding: 0; border: 0; border-radius: 99px; background: transparent; color: var(--muted); transition: background-color .15s, color .15s; }
.close:hover { background: var(--hover); color: var(--ink); }
.close svg { width: 18px; height: 18px; stroke-width: 2; }
.search { position: relative; margin: 0; padding: .75rem 1rem; }
.search input { display: block; width: 100%; height: 3rem; margin: 0; border: 1px solid var(--line); border-radius: 99px; background: var(--card); padding: 0 3.25rem 0 2.875rem; font: inherit; font-size: 1rem; color: var(--ink); appearance: none; box-shadow: var(--shadow); }
.search input::placeholder { color: var(--muted); opacity: 1; }
.search input:focus { border-color: #10b981; outline: 3px solid rgb(16 185 129 / .22); outline-offset: 0; }
.search > svg { position: absolute; left: 2rem; top: 1.6875rem; width: 18px; height: 18px; color: var(--muted); stroke-width: 2; pointer-events: none; }
.search button { position: absolute; right: 1.375rem; top: 1.125rem; display: inline-flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; padding: 0; border: 0; border-radius: 99px; background: var(--accent); color: #fff; transition: background-color .15s, opacity .15s, transform .15s, visibility .15s; }
.search button:hover { background: var(--accent-hover); }
.search button svg { width: 18px; height: 18px; stroke-width: 2.25; }
.search input:placeholder-shown ~ button { visibility: hidden; opacity: 0; transform: scale(.8); }
.body { display: flex; flex: 1; min-height: 0; flex-direction: column; overflow-y: auto; overscroll-behavior: contain; padding: 0 1rem max(1rem, env(safe-area-inset-bottom)); }
.body > * { flex-shrink: 0; }

ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(6.5rem, 1fr)); gap: .25rem; margin: 0; padding: 0; list-style: none; }
.tile { display: flex; height: 100%; flex-direction: column; align-items: center; border-radius: 1.125rem; padding: .875rem .5rem; text-align: center; text-decoration: none; color: inherit; transition: background-color .15s; }
.tile:hover { background: var(--hover); }
.tile[aria-current] { background: color-mix(in srgb, #10b981 13%, transparent); }
.icon { display: inline-flex; width: 3.25rem; height: 3.25rem; flex-shrink: 0; align-items: center; justify-content: center; overflow: hidden; border-radius: 1.0625rem; background: linear-gradient(160deg, color-mix(in srgb, var(--tile) 84%, white), var(--tile)); color: #fff; font-size: 1rem; font-weight: 700; transition: transform .25s cubic-bezier(.2, .9, .3, 1); }
.tile:hover .icon { transform: translateY(-2px); }
.tile:active .icon { transform: scale(.94); }
.icon svg { width: 25px; height: 25px; }
.icon.logo { background: color-mix(in srgb, var(--tile) 14%, var(--card)); }
.icon img { width: 100%; height: 100%; object-fit: cover; }
.name { margin-top: .625rem; font-size: .8125rem; font-weight: 600; line-height: 1.125rem; color: var(--ink); }
.desc { margin-top: .125rem; font-size: .75rem; line-height: 1.35; color: var(--muted); text-wrap: balance; }
.empty { margin: 0; padding: 2rem 0; text-align: center; font-size: .875rem; color: var(--muted); }
dialog .list { border: 1px solid var(--line); border-radius: 1.375rem; background: var(--card); padding: .375rem; box-shadow: var(--shadow); }
/* The panel shows names only. Descriptions stay for screen readers, and as a tooltip. */
dialog .desc { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
dialog .tile { position: relative; }

.support { margin-top: .75rem; border: 1px solid var(--line); border-radius: 1.375rem; background: var(--card); padding: .375rem; box-shadow: var(--shadow); }
.support h3 { padding: .625rem .75rem .375rem; font-size: .875rem; line-height: 1.25rem; }
.contact { display: flex; align-items: center; gap: .75rem; border-radius: 1rem; padding: .5rem .75rem; color: var(--ink); text-decoration: none; transition: background-color .15s; }
.contact:hover { background: var(--hover); }
.contact > svg { width: 20px; height: 20px; flex-shrink: 0; color: #10b981; }
.contact span { display: block; font-size: .75rem; line-height: 1.125rem; color: var(--muted); }
.contact strong { display: block; font-size: .875rem; font-weight: 600; line-height: 1.25rem; overflow-wrap: anywhere; }

/* Sits at the bottom of the panel when there is room to spare. */
.body::before { content: ''; order: 1; flex: 1 0 .75rem; }
.extension { order: 2; border-radius: 1.375rem; background: #063d2e; padding: 1.125rem; color: #fff; }
.about { display: flex; align-items: center; gap: .875rem; }
.about .icon { width: 2.75rem; height: 2.75rem; border-radius: .9375rem; background: #a7f3d0; color: #063d2e; }
h3 { margin: 0; font-size: 1rem; font-weight: 650; line-height: 1.375rem; letter-spacing: -.01em; }
.about p { margin: .125rem 0 0; font-size: .75rem; line-height: 1.4; color: #b5d9cb; }
.extension ul { display: block; margin: .875rem 0 1rem; }
.extension li { display: flex; gap: .625rem; padding: .1875rem 0; font-size: .8125rem; line-height: 1.25rem; color: #e3f5ed; }
.extension li svg { width: 14px; height: 1.25rem; flex-shrink: 0; color: #6ee7b7; stroke-width: 2.5; }
.get { display: flex; min-height: 2.75rem; align-items: center; justify-content: center; border-radius: 99px; background: #fff; font-size: .875rem; font-weight: 650; color: #063d2e; text-decoration: none; transition: background-color .15s; }
.get:hover { background: #d1fae5; }

.signin { display: inline-flex; min-height: 2.75rem; align-items: center; justify-content: center; gap: .625rem; border-radius: 99px; background: var(--accent); padding: 0 1.375rem 0 .625rem; font-size: .875rem; font-weight: 600; color: #fff; text-decoration: none; transition: background-color .15s; }
:host([block]) .signin { display: flex; }
.signin:hover { background: var(--accent-hover); }
.mark { display: inline-flex; width: 1.75rem; height: 1.75rem; align-items: center; justify-content: center; border-radius: 99px; background: rgb(255 255 255 / .18); }
.mark svg { width: 15px; height: 15px; stroke-width: 2; }

@media (max-width: 24rem) { dialog { border-radius: 0; } }
@media (prefers-reduced-motion: reduce) { *, dialog, dialog::backdrop { transition: none; } }
`;

/** Creates an element. Text is always set as text, never as HTML. */
const el = (tag, attributes = {}, ...children) => {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) if (value != null) node.setAttribute(name, value);
    node.append(...children.filter((child) => child != null));
    return node;
};
const svg = (name) => {
    const holder = document.createElement('template');
    holder.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icons[name]}</svg>`;
    return holder.content.firstChild;
};
/** An http(s) URL, or null. Keeps javascript: links out of lists loaded from elsewhere. */
const webUrl = (value) => {
    try {
        const url = new URL(value, location.href);
        return /^https?:$/.test(url.protocol) ? url : null;
    } catch {
        return null;
    }
};
const initials = (name) => name.split(/\s+/).map((word) => word[0] ?? '').join('').slice(0, 2).toUpperCase();

const tile = (service) => {
    const url = webUrl(service.url);
    if (!url || !service.name) return null;
    const logo = service.logo && webUrl(service.logo);
    const icon = el('span', { class: logo ? 'icon logo' : 'icon' }, logo ? el('img', { src: logo.href, alt: '' }) : Object.hasOwn(icons, service.icon ?? '') ? svg(service.icon) : initials(service.name));
    icon.style.setProperty('--tile', service.color || '#64748b');
    return el('li', {}, el('a', { class: 'tile', href: url.href, target: '_blank', rel: 'noopener', title: service.description, 'aria-current': url.origin === location.origin ? 'page' : null },
        icon, el('span', { class: 'name' }, service.name), service.description ? el('span', { class: 'desc' }, service.description) : null));
};

const supportCard = () => el('section', { class: 'support', 'aria-label': 'Support' }, el('h3', {}, 'Support'),
    ...support.map(({ name, value, url, icon }) => el('a', { class: 'contact', href: url }, svg(icon), el('div', {}, el('span', {}, name), el('strong', {}, value)))));

/** The store for this browser, and the text of the button that goes there. */
const extensionStore = () => {
    const agent = navigator.userAgent;
    // Firefox installs add-ons on Android too. On iPhone and iPad it calls itself FxiOS and cannot.
    if (/Firefox\//.test(agent)) return [extension.firefox, 'Add to Firefox'];
    if (!/Chrome\//.test(agent) || /Android|Mobile/.test(agent)) return [extension.help, 'See how to get it'];
    // Edge, Opera and Brave install from the Chrome store as well.
    const browser = /Edg\//.test(agent) ? 'Edge' : /OPR\//.test(agent) ? 'Opera' : navigator.brave ? 'Brave' : 'Chrome';
    return [extension.chrome, `Add to ${browser}`];
};

/**
 * LazyTime Helper puts these two elements in every page it runs on: its download buttons,
 * and the style of its ad blocker. Keep the ids the same in the extension's content.js and adblock.js.
 */
const extensionInstalled = () => document.querySelector('#lazytime-saver, #lazytime-adblock') !== null;

const extensionCard = () => {
    const [store, label] = extensionStore();
    return el('section', { class: 'extension', 'aria-label': extension.name },
        el('div', { class: 'about' }, el('span', { class: 'icon' }, svg('extension')), el('div', {}, el('h3', {}, extension.name), el('p', {}, extension.description))),
        el('ul', {}, ...extension.benefits.map((benefit) => el('li', {}, svg('check'), el('span', {}, benefit)))),
        el('a', { class: 'get', href: store, target: '_blank', rel: 'noopener' }, label));
};

// Lists loaded with src="" are fetched once per page, however many elements use them.
const loaded = new Map();
const load = (src) => {
    if (!loaded.has(src)) {
        loaded.set(src, fetch(src, { credentials: 'omit' }).then((response) => (response.ok ? response.json() : null)).then((list) => (Array.isArray(list) ? list : null)).catch(() => null));
    }
    return loaded.get(src);
};

// On a server there is no HTMLElement. Importing this file there must still work.
class DengrElement extends (globalThis.HTMLElement ?? class {}) {
    #root;
    #watcher;

    connectedCallback() {
        if (!this.#root) {
            // A property set before this file loaded would hide the setter below.
            if (Object.hasOwn(this, 'services')) {
                const value = this.services;
                delete this.services;
                this.services = value;
            }
            this.#root = el('div');
            this.attachShadow({ mode: 'open' }).append(el('style', {}, CSS), this.#root);
        }
        this.#watcher = new MutationObserver(() => this.#theme());
        this.#watcher.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });
        this.update();
    }

    disconnectedCallback() {
        this.#watcher?.disconnect();
    }

    attributeChangedCallback() {
        if (this.#root && this.isConnected) this.update();
    }

    /** theme="light|dark|system", or follow the page: class="dark" or data-theme="dark" on <html>. */
    #theme() {
        const page = document.documentElement;
        const theme = this.getAttribute('theme');
        const dark = theme === 'system' ? matchMedia('(prefers-color-scheme: dark)').matches : theme ? theme === 'dark' : page.classList.contains('dark') || page.dataset.theme === 'dark';
        this.#root.classList.toggle('dark', dark);
    }

    update() {
        this.#theme();
        this.#root.replaceChildren(...this.render());
    }
}

class ServiceList extends DengrElement {
    #own = null;
    #fetched = null;

    /** Set a list from JavaScript. null goes back to src="" or the built-in list. */
    set services(list) {
        this.#own = Array.isArray(list) ? list : null;
        this.fill();
    }

    get services() {
        return this.#own ?? this.#fetched ?? services;
    }

    update() {
        super.update();
        const src = this.getAttribute('src');
        this.#fetched = null;
        this.fill();
        // Until the list arrives, or if it cannot be loaded, the built-in list is shown.
        if (src) load(src).then((list) => {
            if (this.getAttribute('src') !== src) return;
            this.#fetched = list;
            this.fill();
        });
    }

    fill() {
        const tiles = this.services.map(tile).filter(Boolean);
        this.shadowRoot?.querySelector('.list')?.replaceChildren(tiles.length ? el('ul', {}, ...tiles) : el('p', { class: 'empty' }, 'No services yet.'));
    }
}

class DengrServices extends ServiceList {
    static observedAttributes = ['src', 'theme'];

    render() {
        return [el('div', { class: 'list' })];
    }
}

class DengrApps extends ServiceList {
    static observedAttributes = ['src', 'theme', 'heading', 'label'];
    #overflow = '';

    render() {
        const heading = this.getAttribute('heading') ?? 'Services';
        const trigger = el('button', { type: 'button', class: 'trigger', part: 'trigger', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', 'aria-label': this.getAttribute('label') ?? 'Open services' }, svg('dots'));
        const close = el('button', { type: 'button', class: 'close', 'aria-label': 'Close' }, svg('close'));
        const input = el('input', { type: 'text', placeholder: 'Search dengrweb.com', 'aria-label': 'Search dengrweb.com', autocomplete: 'off', enterkeyhint: 'search' });
        const search = el('form', { class: 'search', role: 'search' }, svg('search'), input, el('button', { type: 'submit', 'aria-label': 'Search' }, svg('arrow')));
        const dialog = el('dialog', { 'aria-label': heading, tabindex: '-1' },
            el('header', {}, el('h2', {}, heading), close), search, el('div', { class: 'body' }, el('div', { class: 'list' }), supportCard(), extensionCard()));
        trigger.addEventListener('click', () => this.open());
        close.addEventListener('click', () => dialog.close());
        // Not a plain form action: a site's form-action policy could block that.
        search.addEventListener('submit', (event) => {
            event.preventDefault();
            const query = input.value.trim();
            if (query) window.open(`${SEARCH_URL}?q=${encodeURIComponent(query)}`, '_blank', 'noopener');
            else input.focus();
        });
        // Outside the shadow root a key press does not look like typing, so it could set off the page's shortcuts.
        input.addEventListener('keydown', (event) => event.stopPropagation());
        // A click on the backdrop reports the dialog itself as its target.
        dialog.addEventListener('click', (event) => event.target === dialog && dialog.close());
        dialog.addEventListener('close', () => this.#closed());
        this.#release();
        return [trigger, dialog];
    }

    open() {
        const dialog = this.shadowRoot?.querySelector('dialog');
        if (!dialog || dialog.open) return;
        // Still locked when reopened before the last close event arrived.
        if (!this.#locked) this.#overflow = document.documentElement.style.overflow;
        this.#locked = true;
        // Asked on opening, because the extension adds its elements while the page loads.
        this.shadowRoot.querySelector('.extension').hidden = extensionInstalled();
        document.documentElement.style.overflow = 'hidden';
        this.shadowRoot.querySelector('.trigger').setAttribute('aria-expanded', 'true');
        dialog.showModal();
        dialog.focus();
    }

    close() {
        this.shadowRoot?.querySelector('dialog')?.close();
    }

    disconnectedCallback() {
        super.disconnectedCallback();
        this.#release();
    }

    #locked = false;
    #release() {
        if (this.#locked) document.documentElement.style.overflow = this.#overflow;
        this.#locked = false;
    }

    #closed() {
        // The event comes a moment after closing. By then the panel may be open again.
        if (this.shadowRoot.querySelector('dialog').open) return;
        this.#release();
        this.shadowRoot.querySelector('.trigger').setAttribute('aria-expanded', 'false');
    }
}

class DengrSignin extends DengrElement {
    static observedAttributes = ['href', 'label', 'theme'];

    render() {
        // /auth/dauth/redirect is the route the dengrweb/dauth Laravel package adds.
        const url = webUrl(this.getAttribute('href') ?? '/auth/dauth/redirect');
        return [el('a', { class: 'signin', part: 'button', href: url?.href }, el('span', { class: 'mark' }, svg('accounts')), el('span', {}, this.getAttribute('label') ?? 'Sign in with Dengrweb Accounts'))];
    }
}

if (globalThis.customElements) {
    for (const [name, element] of [['dengr-apps', DengrApps], ['dengr-services', DengrServices], ['dengr-signin', DengrSignin]]) {
        if (!customElements.get(name)) customElements.define(name, element);
    }
}
