# dPanel Theme Development Guide (Theme API v1)

dPanel includes an uploadable `.zip` theme system under **Settings → Appearance**. Administrators can upload, update, enable/disable, set a server-wide default, and delete themes, while every signed-in user can choose their own preferred theme (or follow the server default). The built-in `default` theme is always preserved as an automatic fallback.

---

## 1. How Themes Work (Full-Panel WHMCS-Style Freedom)

A theme has **complete design freedom** over the entire panel while Laravel's backend (controllers, routes, APIs, auth, business logic) stays untouched. You can combine any of these layers (at least `entry.css` or `entry.js` is required):

| Layer | Provided by | What it changes |
|---|---|---|
| **Full-Panel Skin (CSS)** | `entry.css` (`dist/theme.css`) | Overrides `--dp-surface` (`bg-white`), all 16 `--dp-*` colour palettes, `--dp-radius-*`, `--dp-shadow-*`, `--dp-font-sans`, `--dp-font-mono`, and role/page CSS hooks (`html[data-dp-role]`, `html[data-dp-page]`). |
| **Sector & Shell Layouts (Vue)** | `entry.js` (`layouts.admin`, `layouts.reseller`, `layouts.user`, `layouts.authenticated`, `layouts.guest`, `layouts.legal`) | Replaces the shell (header, sidebar, footer) per role sector (**Admin**, **Reseller**, **User**) plus Login/Auth (`guest`) and Privacy/Terms (`legal`). |
| **Design without code** | `design` in `theme.json` | Main colour, page background, sidebar colour, icons, corners, and where the menu goes (left, right or top). See section 4. |
| **Layout parts (Vue)** | `parts/Sidebar.vue`, `parts/Topbar.vue`, `parts/Footer.vue` | Replaces one piece of the built-in signed-in layout; the rest stays default. |
| **WHMCS-Style Page Overrides (Vue)** | `entry.js` (`pages/<Folder>/<Page>.vue`) | Replaces **any or all of dPanel's 132+ Inertia pages** with 100% custom HTML/Vue/CSS — zero forced design system. Un-overridden pages automatically fall back to `default`. See [Theme Page Override Catalog](theme-pages.md). |

### Two Ways to Install a Theme

Themes live in two folders, both outside `dpanel/public/`:

| Folder | Holds | Written by |
|---|---|---|
| `dpanel/themes/<slug>/` | Themes shipped with dPanel and themes you build with the CLI | You, or the release. The installer makes it root-owned, so the panel only reads it |
| `dpanel/storage/app/themes/<slug>/` | Themes uploaded as `.zip` (`DPANEL_THEMES_UPLOAD_PATH`) | The panel |

If both hold the same `id`, the uploaded one is used. Deleting it brings the other one back. A theme in the root-owned folder cannot be deleted from the panel; disable it instead.

1. **WHMCS-Style Direct Folder (`dpanel/themes/<slug>/`)**: keep your theme's `theme.json`, sources, and built `dist/` together inside `dpanel/themes/<slug>/`. Open **Settings → Appearance** — dPanel automatically discovers it (`ThemeManager::syncFromDisk()`), skips `_kit/` and dotfiles, and refreshes its `{version}-{checksum8}` release tag whenever you rebuild `dist/`.
2. **Upload `.zip` in Settings → Appearance** (Admin account): validates via `ThemePackageInspector` and installs into `dpanel/storage/app/themes/<slug>/`.

---

## 2. Quick Start (Zero-Boilerplate CLI Workflow)

Every theme lives as a clean folder in **`dpanel/themes/<slug>/`** — **no `package.json`, no `vite.config.js`, no `tailwind.config.js`, and no per-theme `node_modules/` needed!** dPanel's built-in Theme CLI (`dpanel/themes/_kit/cli.mjs`) uses dPanel's own Vite + Vue + Tailwind toolchain automatically.

```bash
cd dpanel

# 1. Create a brand-new theme folder (dpanel/themes/my-theme/)
npm run theme:new my-theme

#    Change "design" in its theme.json: colour, background, icons, menu position. That alone is a complete theme.

# 2. Redesign only the sidebar, top bar or footer (optional)
npm run theme:part my-theme Sidebar

# 3. See all 136+ overridable pages (optional filter)
npm run theme:pages Websites

# 4. Copy ANY real dPanel page into your theme so you can redesign its HTML/CSS
#    while keeping 100% of its backend logic working!
npm run theme:page my-theme Auth/Login Websites/List

# 5. Build (activates immediately in Settings → Appearance)
npm run theme:build my-theme

# 6. Or watch & auto-rebuild every time you save a file
npm run theme:dev my-theme

# 7. Export a validated .zip for sharing/uploading to other servers
npm run theme:pack my-theme
```

### Clean Theme Folder Layout (`dpanel/themes/<slug>/`)

```text
dpanel/themes/my-theme/
├── theme.json            # Theme ID, name, version, metadata
├── screenshot.jpg        # Optional preview image (<= 1 MB)
├── theme.css             # Global colors, surfaces, radii & CSS tokens
├── parts/                # Optional Sidebar.vue, Topbar.vue, Footer.vue
├── layouts/              # 3 optional shells: AuthenticatedLayout.vue (Admin/Reseller/User), GuestLayout.vue, LegalLayout.vue
├── pages/                # Optional custom pages (auto-discovered, e.g. Auth/Login.vue, Websites/List.vue)
└── dist/                 # Auto-generated by `npm run theme:build` (never edit manually)
```

`npm run theme:new my-theme -- --full` also adds example layouts and a dashboard page.

> Keep sources in the folders above. When a theme has both `pages/` and `src/pages/`, only `pages/` is built.

> **Tip — Never guess page names:** Enable **Page Inspector** in **Settings → Appearance** (Admin account) or append `?theme_debug=1` to any URL. A compact badge will show the exact page path (e.g. `Websites/List`) and a one-click **Copy** button for `npm run theme:page <slug> <Page>` on every page!
>
> **Automatic fallback:** Any page you don't put in `pages/` automatically uses dPanel's default page inside your theme's layout and CSS — and if any custom page throws an error, `ThemeBoundary` safely falls back to `default` instead of crashing the panel.

---

## 3. Package Structure & `theme.json`

### Archive layout

`theme.json` must live either at the archive root or inside a single top-level wrapper folder (e.g. `my-theme-1.0.0/theme.json`).

```text
aurora-1.0.0.zip
├── theme.json            # Required manifest (<= 64 KB)
├── screenshot.jpg        # Optional preview card image (<= 1 MB, recommended 1200x750)
├── dist/
│   ├── theme.css         # Optional stylesheet (Skin)
│   ├── theme.js          # Optional pre-built IIFE JS bundle (Layouts / Pages)
│   └── assets/           # Optional fonts, images, icons referenced via relative URLs
├── README.md             # Optional
└── LICENSE               # Optional
```

### `theme.json` schema (strict — unknown keys are rejected)

```json
{
  "id": "jupiter-modern",
  "name": "Jupiter Modern",
  "version": "2.0.0",
  "api": 1,
  "panel": ">=0.7.0",
  "description": "Full-panel hosting theme covering Admin, Reseller, User, Login and Legal.",
  "author": "Your Name",
  "homepage": "https://example.com",
  "license": "MIT",
  "screenshot": "screenshot.jpg",
  "color_modes": ["light", "dark"],
  "design": { "primary": "#4f46e5" },
  "entry": {
    "css": "dist/theme.css",
    "js": "dist/theme.js"
  },
  "provides": [
    "skin",
    "layouts.admin",
    "layouts.reseller",
    "layouts.user",
    "layouts.guest",
    "layouts.legal",
    "pages.dashboard",
    "pages.*"
  ]
}
```

| Field | Required | Rules |
|---|---|---|
| `id` | Yes | 2–63 chars matching `^[a-z0-9][a-z0-9-]{1,62}$`. Cannot be reserved (`default`, `staging`, `assets`, `api`, `system`, `themes`, `admin`). Re-uploading the same `id` updates the installed theme in place. |
| `name` | Yes | Display name, 1–80 chars, cannot contain `<` or `>`. |
| `version` | Yes | SemVer (`1.0.0`, `1.2.0-beta.1`), max 32 chars. |
| `api` | Yes | Integer matching the panel's supported Theme API version (currently `1`). |
| `panel` | No | Version constraint matched against dPanel's `config('app.version')` (currently `0.7`), e.g. `">=0.7.0"` or `">=0.7 <2.0"`. Omit to allow any dPanel version supporting the same `api`. |
| `description` | No | Up to 500 chars. |
| `author` | No | Up to 100 chars. |
| `homepage` | No | Valid `https://` or `http://` URL (max 255 chars). |
| `license` | No | License string (e.g. `MIT`), max 64 chars. |
| `screenshot` | No | Safe relative path to a `png`, `jpg`, `jpeg`, `webp`, `gif`, or `avif` image (<= 1 MB). |
| `color_modes` | No | Non-empty list of `"light"` and/or `"dark"`. Defaults to `["light", "dark"]`. |
| `design` | No | Colour, background, icons and structure. Read by the theme CLI, see section 4. dPanel versions without this feature refuse a theme that has it. |
| `entry` | Yes | Object with optional `css` (`.css`) and/or `js` (`.js`/`.mjs`) relative paths. At least one must be provided and must exist in the `.zip`. |
| `provides` | No | Capabilities shown as badges on the Appearance page: `"skin"`, `"layouts.authenticated"`, `"layouts.admin"`, `"layouts.reseller"`, `"layouts.user"`, `"layouts.guest"`, `"layouts.legal"`, `"pages.dashboard"`, `"pages.*"`, or `"pages.<ComponentName>"`. |

---

## 4. Design Tokens, Surface/Radius/Shadow & DOM Hooks (`theme.css`)

dPanel exposes CSS custom properties in `dpanel/resources/css/theme-tokens.css` so a single `theme.css` can re-skin every un-overridden page cleanly:

- **Surface background:** `--dp-surface` (RGB channels, default `255 255 255`) — controls all `bg-white` cards/surfaces across 126+ pages while keeping `text-white` crisp `#ffffff` on buttons/badges.
- **16 Tailwind colour palettes** (RGB channels `R G B`, shades `50`–`950` so `/opacity` modifiers work):
  - Neutrals: `slate`, `gray`
  - Accents & status: `blue`, `indigo`, `violet`, `purple`, `sky`, `cyan`, `teal`, `emerald`, `green`, `amber`, `orange`, `red`, `rose`, `pink`
- **Border radius scale:** `--dp-radius-sm`, `--dp-radius`, `--dp-radius-md`, `--dp-radius-lg`, `--dp-radius-xl`, `--dp-radius-2xl`, `--dp-radius-3xl`.
- **Box shadow scale:** `--dp-shadow-sm`, `--dp-shadow`, `--dp-shadow-md`, `--dp-shadow-lg`, `--dp-shadow-xl`, `--dp-shadow-2xl`.
- **Typography & branding:** `--dp-font-sans` (default `'Figtree'`), `--dp-font-mono`, and `--brand-color` (set by **Settings → Branding**).
- **Live DOM attributes on `<html>`** (updated on first paint & every Inertia visit):
  - `data-dp-theme="<slug>"`
  - `data-dp-role="admin|reseller|user|guest"`
  - `data-dp-page="<Inertia component name, e.g. Websites/List>"`

### Colour, background, icons and structure without code (`design`)

Everything here goes in `theme.json`; `npm run theme:build` turns it into CSS and the few options the panel reads. Every key is optional, and a key you leave out keeps the panel's own look.

```json
"design": {
    "primary": "#1d5bd6",
    "radius": "small",
    "sidebar": "#1f2d4d",
    "topbar": "light",
    "active": "bar",
    "cards": "shadow",
    "background": { "light": "#f4f6f9", "dark": "#0b0f17", "pattern": "dots", "image": "images/background.webp" },
    "icons": {
        "style": "outline",
        "color": "neutral",
        "variant": "fill",
        "menu": { "dashboard": "bi-house", "web-management": "icons/globe.svg" }
    },
    "layout": { "navigation": "left", "sidebar_width": "narrow", "content": "boxed", "density": "compact" }
}
```

| Key | Values (default first) | What it does |
|---|---|---|
| `primary` | `#rrggbb` | The main colour: buttons, links, active menu items, badges, dashboard highlights |
| `radius` | `medium`, `none`, `small`, `large` | Corners of cards, buttons and fields |
| `sidebar` | `light`, `dark`, `primary`, or a dark `#rrggbb` | Colour of the sidebar (or top menu) in light mode. `primary` and colourful values also tint it in dark mode |
| `topbar` | Same as `sidebar` | Colour of the bar with search and profile, and of its menus |
| `active` | `soft`, `bar`, `solid` | The current menu item: a light tint, a line at its edge, or filled with the main colour |
| `cards` | `outline`, `shadow`, `flat` | The edge of cards: a thin line, a soft shadow, or nothing |
| `background.light`, `background.dark` | `#rrggbb` | Page colour per mode. `dark` also sets the cards and borders of dark mode to match |
| `background.pattern` | `none`, `dots`, `grid`, `glow` | Drawn on the page background |
| `background.image` | A png, jpg, webp, avif or svg file in the theme | Covers the page, under a layer of the page colour so text stays readable. It is built into `theme.css`, so keep it under about 300 KB |
| `icons.style` | `tile`, `outline`, `solid`, `plain` | The box around menu and dashboard icons |
| `icons.color` | `auto`, `neutral`, `primary` | `auto` keeps one colour per menu group |
| `icons.variant` | `line`, `fill` | `fill` uses the filled version of every icon that has one |
| `icons.menu` | Menu item to icon | A [Bootstrap icon](https://icons.getbootstrap.com) (`bi-…`) or your own `.svg`, shown in the text colour. `npm run theme:icons` lists the menu items |
| `layout.navigation` | `left`, `right`, `top` | Where the menu is on a wide screen. Phones always get the drawer |
| `layout.sidebar_width` | `normal`, `narrow`, `wide` | 18, 16 or 20 rem |
| `layout.content` | `full`, `boxed` | `boxed` stops the page at 84 rem and centres it |
| `layout.density` | `normal`, `compact` | `compact` fits more menu items and tools on the screen |

- `primary` becomes shade `600` of both `--dp-blue-*` and `--dp-indigo-*`, which the panel uses together, and sets `--dp-accent*`, `--dp-link`, `--dp-glow*` and `--dp-hero*`. If white button text would be hard to read on it, a darker shade is used and the CLI says so. Red, amber and emerald keep their meaning (error, warning, success).
- Changing menu icons or using `"navigation": "top"` needs `"js": "dist/theme.js"` under `entry`; the rest works with `css` alone.
- These options style the built-in signed-in layout. A theme with its own `layouts/AuthenticatedLayout.vue` still gets the colours and corners, and the icons wherever it uses the panel's menu.
- To go further in `theme.css`, use the hooks `[data-dp-part="shell|sidebar|topbar|topnav|content|main"]`, `[data-dp-icon]`, `[data-dp-tile]` and `[data-sidebar-active="true"]`. Variables need only `:root`; for another property that `design` also sets, add `!important`.
- A mistake in `design` stops `theme:build`, and the panel refuses the upload, with the name of the wrong key.

### Bundled themes

Each has its own menu and its own dashboard, not only its own colours. Copy the one closest to what you want.

| Theme | Menu | Dashboard | Familiar if you come from |
|---|---|---|---|
| `harbor-navy` | Short list; the pages of the current group below it | Tools in panels that fold, facts in tables on the right | cPanel |
| `violet-host` | A group opens in place of the menu | Rings for the plan's use, tools in tabs | hPanel |
| `nova` | Floating card with a board of icons | Colourful counters, every tool an app icon | CyberPanel |
| `graphite` | Every page in sight, compact | One sheet with tabs | Plesk |
| `blueprint` | A tree with a filter | Plain links in columns | DirectAdmin |
| `evergreen` | One line per group, its pages as tabs under the top bar | Gauges and big numbers first | aaPanel |
| `azure-one` | A rail of icons, the pages beside it | Large and small blocks | 1Panel |
| `corporate` | Two columns | One searchable table of all tools | |
| `midnight-desk` | Sections with the account's use below | Task search and an attention list | BHPanel |
| `jupiter-modern` | Groups | Tool cards, quick install and live server cards | |

They only share a layout style with those products and contain none of their logos, icons or code.

### Shared pieces for a menu or dashboard of your own (`@kit`)

The first eight are short because they get their data from `dpanel/themes/_kit/lib/`. A theme imports it as `@kit/…`; the build puts what is used into the theme's own `dist/`.

| Import | Gives |
|---|---|
| `useDesk()` from `@kit/desk` | `menu` and `groups`: the pages this user may open, each group with `label`, `icon`, `tone`, `active`, `href`, `items`. Also `find(route)`, `activeGroup`, `t`, `text` |
| `filterGroups(groups, query)`, `useActiveInView()`, `TONES` from `@kit/desk` | Search in the groups, scroll a long menu to the current page, the colours of the groups |
| `useDashboard()` from `@kit/dashboard` | All of `useDesk()` and `usage`, `load`, `loadTitle`, `facts`, `services`, `alerts`, `greeting`, `user`. Lists are empty until the numbers arrive |
| `@kit/MeterBar.vue`, `@kit/MeterRing.vue`, `@kit/DashboardAlerts.vue`, `@kit/IconRail.vue` | A bar, a ring, the warnings, and the menu when it is collapsed |

Which page is in which group is in `_kit/lib/groups.js`. A page that is in no list goes to "System", so a new page is never lost. After a change there, build every theme that uses it.

### Layout parts (`parts/`)

`npm run theme:part my-theme Sidebar Topbar Footer` adds working examples. A part receives the panel's own pieces as slots, so you place them instead of rebuilding them:

| Part | Slots |
|---|---|
| `Sidebar.vue` | `logo`, `menu`, `footer` (version and light/dark button). Inside the panel's sidebar, which handles width, collapsing and the mobile drawer |
| `Topbar.vue` | `toggle` (menu buttons), `search`, `actions` (language, notifications, quick actions, profile) |
| `Footer.vue` | `version`, `links` |

```vue
<template>
    <div class="dark flex min-h-0 flex-1 flex-col bg-slate-900">
        <slot name="logo" />
        <slot name="menu" />
        <slot name="footer" />
    </div>
</template>
```

- Leave a slot out to hide that piece. Keep `toggle` and `menu`: without them, people on a phone cannot open the menu.
- For your own buttons, `usePanelShell()` gives `collapsed`, `openSidebar()`, `closeSidebar()`, `toggleSidebar()` and `openSearch()`.
- Parts work inside the built-in layout. A theme with `layouts/AuthenticatedLayout.vue` replaces that layout, so its parts are not used.
- If a part throws an error, the panel falls back to the default theme.
- `theme:build` warns when `Sidebar.vue` has no `menu` slot, or `Topbar.vue` no `toggle` or `actions`: people could not reach the menu or log out.
- The palette button in `actions` opens **Settings → Appearance**. A theme with its own `layouts/` adds it with `const { ThemeButton } = window.DPanel.components`, as `<ThemeButton class="inline-flex" />`.

### Example `theme.css`

```css
@tailwind components;
@tailwind utilities;

:root {
    --dp-surface: 255 255 255;
    --dp-font-sans: 'Inter';
    --dp-radius-2xl: 0.75rem;
    --dp-indigo-600: 14 165 233;
}

.dark {
    --dp-surface: 14 21 40;
    --dp-slate-900: 11 16 30;
    --dp-slate-950: 5 8 18;
}

html[data-dp-role="reseller"] {
    --dp-indigo-600: 124 58 237;
}
```

### Important Tailwind rules

1. **You do not need a `tailwind.config.js`.** The CLI uses `dpanel/themes/_kit/tailwind-preset.js`, which configures `darkMode: 'class'`, shares the exact `--dp-*` tokens, and sets **`corePlugins: { preflight: false }`** so your theme CSS never resets dPanel's built-in base styles or form controls.
2. **Never include `@tailwind base;`** in `theme.css` — only `@tailwind components;` and `@tailwind utilities;`.
3. **Single color-mode themes:** If `theme.json` sets `"color_modes": ["dark"]` (or `["light"]`), dPanel temporarily locks `<html class="dark">` while your theme is active and hides the light/dark toggle — **without overwriting `localStorage['dpanel-theme']`**. When the user switches back to `default`, their personal light/dark choice is preserved.

---

## 5. `window.DPanel` Theme SDK (API v1)

dPanel exposes a frozen global SDK on `window.DPanel` before your `theme.js` script executes. TypeScript declarations are provided in `dpanel/themes/_kit/types/dpanel-theme.d.ts`.

### 5.1 Build

`npm run theme:build <slug>` needs no config file in the theme. It shares the panel's Vue, Inertia and `vue-i18n` through `window.DPanel`, so a theme does not ship its own copies.

### 5.2 `DPanel.registerTheme(definition)` & WHMCS-Style Page Auto-Discovery

The CLI writes this call for you from `layouts/`, `parts/` and `pages/` (see [docs/theme-pages.md](theme-pages.md) for the page names and their props). Write it yourself only for a custom entry file, `index.js` in the theme folder. `design` and `parts/` are then not applied automatically.

```js
const pages = window.DPanel.helpers.collectPages(
    import.meta.glob('./pages/**/*.vue', { eager: true }),
);

window.DPanel.registerTheme({
    id: 'jupiter-modern',      // Must match theme.json "id"
    api: 1,                    // Must match window.DPanel.apiVersion
    layouts: {
        admin: AdminLayout,    // Optional: Admin / Superadmin sector
        reseller: ResellerLayout, // Optional: Reseller sector
        user: UserLayout,      // Optional: General User sector
        authenticated: BaseLayout, // Fallback for any signed-in sector
        guest: GuestLayout,    // Login, Register, 2FA, Password Reset
        legal: LegalLayout,    // Privacy Policy, Terms & Conditions
    },
    parts: { sidebar: Sidebar, topbar: Topbar, footer: Footer }, // Optional
    pages,                     // Overrides ANY matching Inertia page!
    setup({ app, pinia }) {},  // Optional hook before Vue mounts
});
```

Built-in page aliases: `dashboard` → `Dashboard/Dashboard`, `admin` → `Users/Manage`, `reseller` → `Reseller/ResellerPanel`, `userPanel` → `Users/IndividualUserPanel`, `login` → `Auth/Login`, `register` → `Auth/Register`, `profile` → `Profile/Edit`, `appearance` → `Settings/Appearance/Index`.

### 5.3 Reusable `DPanel.layouts`, `DPanel.components` & `DPanel.helpers`

- **`DPanel.layouts`**: `{ AuthenticatedLayout, GuestLayout, LegalLayout }` — active theme resolvers so an overridden page can wrap itself in the active sector layout (or skip layouts entirely for a 100% standalone page).
- **`DPanel.helpers`**: `{ collectPages(globModules, prefix?), resolveRoleSector(roles, hasUser) }`.
- **`DPanel.components`** (all optional):

| Component | Purpose |
|---|---|
| `ApplicationLogo` | Renders server/reseller branding logo (respects Settings → Branding) |
| `SidebarNav` | Ready-made collapsible navigation tree (`:collapsed="boolean"`) |
| `TopbarProfileMenu` | Account dropdown with 2FA status, profile/security/appearance links, dark-mode toggle (`:show-theme-toggle`), and logout |
| `ImpersonationBanner` | Admin-impersonation warning banner with "Back to Admin" action |
| `ColorModeToggle` | Light/dark toggle button (auto-hides on single color-mode themes) |
| `LanguageSwitch` | Panel language picker (`en`, `bn`, `hi`, `ar`, `zh`) |
| `Dropdown` / `DropdownLink` | Accessible dropdown menu primitives |
| `Modal` | Accessible modal dialog (`:show`, `maxWidth`, `@close`) |
| `FloatingTaskQueue` | Background server-task progress widget |

### 5.4 Reusable `DPanel.composables`

Access via `const { usePanelMenu, usePanelRoute, ... } = window.DPanel.composables;`:

| Composable | Returned API |
|---|---|
| `usePanelRoute()` | `{ panelRoute(name, params?), panelToken, isRouteActive(routeName) }` — automatically prepends `/dpt{token}`! |
| `usePanelShell()` | `{ collapsed, openSidebar, closeSidebar, toggleSidebar, openSearch }` — for `parts/*.vue`. |
| `usePanelMenu()` | `{ menuItems, visibleMenu, sectionLabel, resolveItemRouteName, isItemActive }` — filtered by roles, permissions, add-ons, and OS capabilities. |
| `useBranding()` | `{ appName, appVersion, brandColor, logoUrl }` |
| `useColorMode()` | `{ colorMode, isDark, canToggle, forcedMode, toggle, setMode }` |
| `usePanelAuth()` | `{ user, roles, permissions, impersonation, sector, hasRole, hasPermission }` |
| `usePanelNotifications(pollMs?)` | `{ notifications, unreadCount, fetchNotifications, markAsRead, markAllAsRead, clearNotifications, startPolling, stopPolling }` |

### 5.5 Layout slot requirements

- **`layouts.admin` / `reseller` / `user` / `authenticated`** must render `<slot name="header" />` and the default `<slot />` (plus `<ImpersonationBanner />`).
- **`layouts.guest`** and **`layouts.legal`** must render `<slot />`.

---

## 6. Asset URLs, Caching & Reload Behavior

- Theme files live outside `dpanel/public/` (see section 1) and are served publicly via `ThemeAssetController` at:
  `/themes/{slug}/{version}-{checksum8}/{path}`
  (where `checksum8` is the first 8 hex characters of the uploaded `.zip` SHA-256 or built `dist/` hash).
- **Strict public asset boundary:** `ThemeAssetController` ONLY serves files inside `dist/` plus the exact declared `screenshot` and `entry.css`/`entry.js`. Development files inside `dpanel/themes/{slug}/` (`layouts/`, `parts/`, `pages/`, `theme.css`, `release/`, `theme.json`) always return `404`.
- Because the release tag includes both `version` and `checksum8`:
  - Current release assets are served with `Cache-Control: public, max-age=31536000, immutable`.
  - Re-uploading or rebuilding even the same `version` with modified CSS/JS generates a new URL and busts browser/proxy caches immediately.
  - Relative URLs inside `theme.css` (e.g. `url('./assets/font.woff2')`) automatically resolve under the same `{version}-{checksum8}` prefix.
- `public/sw.js` (Service Worker) explicitly bypasses `/themes/` so uploaded theme assets are never pinned in the SW cache.
- Switching themes in **Settings → Appearance** (or crossing login/logout between a Guest theme and User theme) performs a clean `window.location.reload()` so the previous theme's CSS and JS are cleanly evicted from memory.

---

## 7. Security & Package Inspection Rules

Every uploaded `.zip` is scanned by `App\Services\Themes\ThemePackageInspector` before any file is installed:

- **Admin-only uploads:** Only users with `role:admin` can upload, update, enable/disable, delete, or change the server default theme.
- **Size & zip-bomb limits** (configurable in `config/dpanel.php`):
  - Archive size ≤ 20 MB
  - Total extracted size ≤ 100 MB (enforced during streaming, not trusting ZIP headers alone)
  - File count ≤ 2,000
  - Compression ratio ≤ 100:1 for entries > 1 MB
  - Screenshot ≤ 1 MB
- **Path traversal & symlink blocks:** Entries containing `..`, leading `/` or `\`, drive letters (`C:`), control/NUL bytes, or Unix symlinks (`S_IFLNK`) are rejected. Post-extraction `realpath()` checks guarantee containment.
- **Strict extension allowlist:**
  `json`, `css`, `js`, `mjs`, `map`, `png`, `jpg`, `jpeg`, `webp`, `gif`, `avif`, `svg`, `ico`, `woff`, `woff2`, `ttf`, `otf`, `txt`, `md` (plus extensionless `LICENSE`, `README`, `NOTICE`, `CHANGELOG`).
- **Blocked files & double extensions:** `.php*`, `.phtml`, `.phar`, `.sh`, `.bash`, `.py`, `.pl`, `.rb`, `.cgi`, `.exe`, `.htaccess`, `.user.ini`, `.env` — checked across **all dot-separated filename segments** (so `shell.php.png` is rejected). macOS `__MACOSX/` and `.DS_Store` entries are safely ignored.
- **Content inspection:** Rejects `<?php`, `<?=`, `#!` shebangs, and active SVG payloads (`<script`, `<foreignObject`, `on*=`, `javascript:`, `vbscript:`). SVG files are also served with `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox`.
- **Same-origin JS trust:** Because `theme.js` executes inside the panel's browser origin with the signed-in user's permissions, only install themes from trusted authors and verify the SHA-256 checksum displayed during packing.

---

## 8. Error Handling, Automatic Fallback & Debugging

dPanel protects users from broken themes at four layers:

1. **Server-side (`ThemeResolver`):** Disabled, deleted, API-mismatched, panel-version-mismatched, or missing-file themes automatically resolve to the server default → built-in `default`.
2. **Script/CSS load guard (`loader.js`):** If `theme.css` or `theme.js` fails to load, throws during evaluation, registers the wrong `id`/`api`, or does not call `registerTheme()` within 5 seconds, dPanel removes the theme `<link>`/`<script>` and falls back to `default`.
3. **Runtime error boundary (`ThemeBoundary.vue`):** Any Vue render/setup/lifecycle exception inside a theme layout or page override is caught by `onErrorCaptured`, switches immediately to the built-in default layout/page, marks `<slug>@<release>` broken in `sessionStorage` for the current tab, and reports the error to `POST /dpt{token}/settings/appearance/themes/{slug}/report` so Admins see it under **Last reported error** in **Settings → Appearance**.
4. **Emergency Safe Mode:** Append `?theme=default` to any panel URL (e.g. `/dpt<token>/settings/appearance?theme=default` or `/login?theme=default`) to force the built-in default theme unconditionally.

---

## 9. Versioning & Updating Themes

- Keep the same `id` in `theme.json`, bump `version` (e.g. `1.0.0` → `1.1.0`), run `npm run theme:pack <slug>` from `dpanel/`, and upload the new `.zip` in **Settings → Appearance** (or, for a theme in `dpanel/themes/`, just run `npm run theme:build <slug>`).
- dPanel atomically swaps the new files into `dpanel/storage/app/themes/{slug}/` (rolling back to the previous version if anything fails), clears `last_error`, and generates a fresh `{version}-{checksum8}` release tag.
- All users who had selected that theme immediately receive the updated version on their next page load.

---

## 10. Pre-Release QA Checklist

Before shipping or sharing a theme `.zip`:

- [ ] `npm run theme:pack <slug>` completes cleanly with zero forbidden-file warnings.
- [ ] Uploads and installs as Admin; re-uploading updates in place without errors.
- [ ] Tested on **Login** (`GuestLayout`), **Dashboard** (`pages.dashboard` if overridden), **Websites**, **Settings → Appearance**, and **Profile** pages.
- [ ] Tested in both **Light** and **Dark** color modes (or verified single-mode lock does not overwrite `localStorage['dpanel-theme']` after switching back to `default`).
- [ ] Tested on mobile viewport (`375px` width) — sidebar drawer opens/closes cleanly.
- [ ] Tested with multiple languages (`en`, `bn`, and RTL `ar`) — all text uses `t(...)` or panel props, no overflow.
- [ ] Tested as a non-admin user (only permitted menu items appear via `usePanelMenu()`).
- [ ] Verified `?theme=default` safe mode works cleanly.
- [ ] Verified deleting the theme resets affected users cleanly back to `default`.
