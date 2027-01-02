# Midnight Desk

Deep navy desk that starts from the task. Works in light and dark mode, and for Admin, Reseller and User.

| To change | Edit |
|---|---|
| The blue | `design.primary` in `theme.json` |
| Other colours | the `--md-*` values at the top of `theme.css` |
| Which page is in which group, its icon and colour | `lib/groups.js` |
| Words the panel does not translate | `lib/text.js` (en, bn, hi, ar, zh) |
| Sidebar, top bar, page search | `components/` |
| Dashboard, and what counts as "needs attention" | `pages/Dashboard/Dashboard.vue` |

Then run `npm run theme:build midnight-desk` in `dpanel/`. Never edit `dist/` by hand.

The Plus Jakarta Sans font in `fonts/` is under the SIL Open Font License (`fonts/LICENSE.txt`).
