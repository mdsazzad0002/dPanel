# Dengrweb UI

The Dengrweb services switcher and sign-in button, for any website. They are standard HTML tags (custom elements), so they work in plain HTML, Blade, WordPress, Vue and React. There is one file, no build step and no dependencies.

| Tag | What it shows |
| --- | --- |
| `<dengr-apps>` | Grid button that opens the list of services, a search box for dengrweb.com, the support contacts and the LazyTime Helper extension |
| `<dengr-services>` | The same list, directly on the page (home page, footer) |
| `<dengr-signin>` | "Sign in with Dengrweb Accounts" button |

Open `demo.html` through a local web server to see all three.

## Where this sits next to `dengrweb/dauth`

The two packages are installed together in most apps, so each thing lives in **one** of them only:

| | `dengrweb/ui` (this package) | `dengrweb/dauth` |
| --- | --- | --- |
| The switcher and sign-in **button** | `<dengr-apps>`, `<dengr-services>`, `<dengr-signin>` | — (its `<DAppSwitcher>` and `<DSignInButton>` are superseded by these) |
| The **services list** | the `services` array in `dengr-ui.js`, or a JSON URL given as `src` | — (its `config/dauth.php` copy is only for apps still on the Vue components) |
| Signing in: routes, OAuth, users, sessions | — | all of it |
| The `dauth` Inertia prop and `useDAuth()` | — | all of it |

So an app takes its **UI from here** and its **auth from `dengrweb/dauth`**, and nothing is defined twice. Keeping
a second list in `config/dauth.php` is what let the two drift apart before: Ads was added here and was missing there.

Where the list must come from the server instead of this file, serve it as JSON and point the tag at it, rather
than copying it into the app:

```html
<dengr-apps src="/dengr/services.json"></dengr-apps>
```

## Plain HTML, Blade or WordPress

Copy `dengr-ui.js` to the site's public folder, then:

```html
<script type="module" src="/js/dengr-ui.js"></script>

<dengr-apps></dengr-apps>
<dengr-signin href="/auth/dauth/redirect"></dengr-signin>
```

## Vue, React or any Vite app

The repository is private, so the machine that installs it needs GitHub access to it.

```bash
npm install github:mdsazzad0002/deng_ui_d#v0.1.0
```

```bash
composer config repositories.dengrweb-ui git https://github.com/mdsazzad0002/deng_ui_d.git
composer require dengrweb/ui:^0.1
```

Or copy the folder into the project and run `npm install ./packages/dengr-ui`. Then import it once:

```js
import '@dengrweb/ui';                      // npm
import '../../vendor/dengrweb/ui/dengr-ui.js'; // Composer, from resources/js
```

In Vue, tell the compiler that these tags are not Vue components:

```js
// vite.config.js
vue({ template: { compilerOptions: { isCustomElement: (tag) => tag.startsWith('dengr-') } } })
```

## Options

| Attribute | Tags | Meaning |
| --- | --- | --- |
| `src` | apps, services | URL of a JSON list to use instead of the built-in one |
| `theme` | all | `light`, `dark` or `system`. Without it, the tag follows `class="dark"` or `data-theme="dark"` on `<html>` |
| `heading`, `label` | apps | Panel title, and the button's name for screen readers |
| `href`, `label`, `block` | signin | Where it goes (default `/auth/dauth/redirect`), its text, and full width |

From JavaScript: `element.services = [...]` sets a list, and `open()` / `close()` control `<dengr-apps>`.

## The services list

Edit `services` at the top of `dengr-ui.js`. Each site shows the change after it gets the new file.

To change every site at once, put the list in one JSON file and point each tag to it with `src`. That address must allow other sites to read it (`Access-Control-Allow-Origin: *`). If it cannot be loaded, the built-in list is shown.

```json
[{ "name": "Mail", "description": "Your mailbox", "url": "https://mail.example.com", "icon": "mail", "color": "#e11d48" }]
```

Icons: ads, accounts, panel, mail, chat, cloud, shop, docs, chart, code, video, calendar, building, download, phone. Or set `logo` to an image URL.

Services, search results and the extension store open in a new tab. The sign-in button stays in the same tab.

## Support

`<dengr-apps>` shows the support email and hotline under the services. Edit `support` at the top of `dengr-ui.js` to change them.

## The browser extension

`<dengr-apps>` shows LazyTime Helper under the services, with what it does and a button for the visitor's browser: the Chrome Web Store for Chrome, Edge, Brave and Opera, Firefox Add-ons for Firefox, and the help page for browsers that cannot install it. The card is hidden when the extension is already installed: the extension leaves `#lazytime-saver` or `#lazytime-adblock` in the page, and the panel looks for them when it opens.

Edit `extension` at the top of `dengr-ui.js` to change the text or the links.

## Signing in

This package only draws the button. The login itself comes from `dengrweb/dauth` (Laravel) or your own OAuth code.
