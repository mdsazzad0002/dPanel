# Jupiter Modern 3

White page, soft grey cards and one blue: grouped tools, a quick software install card and live server information. One layout serves Admin, Reseller and User (the menu follows their permissions), and the login, legal, reseller and user pages have their own design.

## What to change where

| To change | Edit |
|---|---|
| The blue | `design.primary` in `theme.json` |
| Greys, corners, borders | the `--jm-*` and `--dp-*` values at the top of `theme.css` |
| Which page is in which menu group, and the order | `lib/groups.js` (sidebar, dashboard and search all read it) |
| An icon | `lib/icons.js` |
| Words the panel does not translate | `lib/text.js` (en, bn, hi, ar, zh) |
| Sidebar, top bar, search | `components/Sidebar.vue`, `Topbar.vue`, `SearchBox.vue` |
| Install card and its picture | `components/QuickInstall.vue`, `BirdScene.vue` |
| Dashboard | `pages/Dashboard/Dashboard.vue`, `components/ToolCard.vue` |
| Login, privacy and terms pages | `pages/Auth/Login.vue`, `layouts/GuestLayout.vue`, `LegalLayout.vue` |

Then run `npm run theme:build jupiter-modern` in `dpanel/`. `dist/` is what the panel serves; never edit it by hand. A new panel page that is in no group shows up under "Advanced".

The Inter font in `fonts/` is under the SIL Open Font License (`fonts/LICENSE.txt`).

## Edit, Add Pages, Build & Pack (Run from `dpanel/`)

No per-theme `npm install` or config files needed — dPanel's built-in Theme CLI handles everything:

```bash
cd dpanel

# Copy ANY built-in dPanel page into jupiter-modern/pages/ ready to redesign
npm run theme:pages Websites
npm run theme:page jupiter-modern Websites/List

# Build dist/theme.css & dist/theme.js (auto-refreshes in Settings → Appearance)
npm run theme:build jupiter-modern

# Or auto-rebuild on every file save while designing
npm run theme:dev jupiter-modern

# Export a distributable .zip (release/jupiter-modern-3.0.0.zip)
npm run theme:pack jupiter-modern
```
