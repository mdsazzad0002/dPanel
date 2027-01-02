# dPanel Theme Starter Template

This is the full example copied when you run:

```bash
cd dpanel
npm run theme:new my-theme -- --full
```

Without `--full` you get only `theme.json` and `theme.css`.

## Zero-Boilerplate Workflow (Run from `dpanel/`)

```bash
npm run theme:new my-theme                  # Creates dpanel/themes/my-theme/
npm run theme:part my-theme Sidebar         # Adds parts/Sidebar.vue (only without layouts/AuthenticatedLayout.vue)
npm run theme:pages                         # Lists all 132+ overridable dPanel pages
npm run theme:page my-theme Websites/List   # Copies a real page into pages/ ready to edit
npm run theme:build my-theme                # Builds dist/ -> appears in Settings → Appearance
npm run theme:dev my-theme                  # Auto-rebuilds on every save
npm run theme:pack my-theme                 # Exports release/my-theme-1.0.0.zip
```

For the full specification, CSS tokens (`--dp-*`), `window.DPanel` SDK API, and security rules, see [docs/theme-development.md](../../../../docs/theme-development.md).
