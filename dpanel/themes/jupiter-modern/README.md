# Jupiter Modern v2.0 — Full-Panel dPanel Theme

A cPanel Jupiter-inspired **full-panel** theme with **one unified layout** for Admin, Reseller & User (menus follow role permissions automatically), plus custom **Login** and **Legal** layouts and global styling across all 136+ pages.

## Clean Folder Structure (Zero Boilerplate)

```text
dpanel/themes/jupiter-modern/
├── theme.json          # Theme name, id, version
├── screenshot.jpg      # Preview image in Settings → Appearance
├── theme.css           # Global colors, surfaces, radii & shadows
├── layouts/            # 3 simple layouts: AuthenticatedLayout, GuestLayout, LegalLayout
├── pages/              # Optional custom page overrides (100% responsive)
│   ├── Auth/Login.vue
│   ├── Dashboard/Dashboard.vue
│   ├── Reseller/ResellerPanel.vue
│   ├── Settings/Branding/Index.vue
│   └── Users/IndividualUserPanel.vue
└── dist/               # Auto-generated build (served securely by dPanel)
```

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

# Export a distributable .zip (release/jupiter-modern-2.0.0.zip)
npm run theme:pack jupiter-modern
```
