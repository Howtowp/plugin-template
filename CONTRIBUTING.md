# Contributing

Plugins built from this template embed Bluwp **0.3.0** in `lib/bluwp`. The PHP namespace is `Howtowp\Bluwp`. The accepted line is `>= 0.3.0` and `< 0.4.0` (`HTW_*_BLUWP_MIN` / `HTW_*_BLUWP_BELOW`). `BluwpBridgeV1::consume()` still loads **one** copy for the whole site: the highest version on that line.

PHP stays 8.1 or newer. `readme.txt` stays `Tested up to: 7.1`. Do not add the IRANSansX font. Vazirmatn remains the bundled face. Posted arrays still go through `map_deep` before use.

## New plugin

```bash
./scripts/init.sh my-plugin "My Plugin" MyPlugin mp
cd my-plugin && composer install && composer test
php ../scripts/check-catalog.php
```

`use Howtowp\Bluwp\...` for framework classes. Do not add `class_alias` and do not point those imports at any other vendor prefix.

## What an existing plugin must change

Do this in every plugin that embeds Bluwp (including Pado, Smart Manager, and the payment gateway) and ship those updates together. A plugin left on the 0.2 line will refuse this 0.3.0 tree, and a plugin whose code still names the previous Bluwp vendor prefix will fatal if this tree is the copy that loads.

1. **Replace `lib/bluwp`.** Copy this template's tree, or run `./scripts/update-bluwp.sh` against a 0.3.x tree whose namespace is already `Howtowp\Bluwp`. `metadata.php` must say `0.3.0` (or any `0.3.x` below `0.4.0`). The `Version` header in `bluwp.php` must match `metadata.php`.
2. **Rename the PHP namespace everywhere outside that tree as well.** In the plugin's own PHP, tests, and stubs, change every Bluwp `namespace`, `use`, fully qualified class name, `@package` tag, and string class name so the root is `Howtowp\Bluwp`. The autoload prefix string is `Howtowp\\Bluwp`. Search for the previous PascalCase vendor prefix that used to sit in front of `\Bluwp`, and for its lower-case and upper-case spellings, and delete them. Do not add `class_alias`. Do not keep a second bridge.
3. **Move the version pin.** Set `HTW_*_BLUWP_MIN` to `0.3.0` and `HTW_*_BLUWP_BELOW` to `0.4.0`. Pass that minimum into `BluwpBridgeV1::consume( $file, $slug, $title, $minimum, $embedded_dir )`. `$file` is the real main file (`__FILE__` / the `HTW_*_FILE` constant), never a hardcoded filename.
4. **Update the words around the pin.** README, `readme.txt` description, `AI-GUIDE.md`, product copy, and CI checks that mention the Bluwp line should say `0.3` and `Howtowp\Bluwp`. A user-facing notice that names the compatible line must say `0.3`.
5. **Leave stored keys alone.** This rename does not change option names, transients, cron hooks, database table names, or user meta. In this framework those keys are `bluwp_*` (for example `bluwp_migrations` and `bluwp_oauth_…`) or the plugin slug (`{slug}_version`, `{slug}_migration_version`, and cron hooks such as `{slug}_sample`). They never included the vendor prefix, so existing sites keep their settings. Do not add a migration that rewrites them.
6. **Verify.** From the repo root, `php scripts/check-catalog.php`. Inside the plugin directory, `composer lint && composer phpcs && composer phpstan && composer test`. A case-insensitive search of the plugin must find no copy of the previous Bluwp vendor prefix.

`docs/migrating.md` is the longer layout checklist (admin UI, capability, HPOS). This file is only the namespace and version move.

## Strings and translations

English is the source language. Write every user-facing string as a literal inside a WordPress i18n function. The text domain is the plugin slug (`plugin-template` until `scripts/init.sh` renames it).

- PHP: `__()`, `esc_html__()`, `esc_attr__()`, `_x()`, `_n()`, and `sprintf()`. Put a `translators:` comment on the line above any string that contains a placeholder. Escape at output. Shared strings and the one customer override stay on `src/Text.php`; `catalog()` calls `__()` with a literal, and `text()` applies the override.
- React (`admin/`): `import { __, _x, _n, sprintf } from "@wordpress/i18n"`. The text domain argument is the slug literal, not a variable. Vite marks that package external as `wp.i18n`, and the build keeps the `.__()` calls so `wp i18n make-pot` can see them. The bundle is `assets/admin/screen.js` (a name ending in `admin.js` is mishandled by `make-json`).
- `src/Admin/AdminPage.php` enqueues `wp-i18n` and calls `wp_set_script_translations()`. On `init`, the main file calls `load_plugin_textdomain()` so the bundled `languages/` catalog is found. WordPress 6.7+ then loads the `.mo` just in time.
- The admin root gets `dir="rtl"` or `dir="ltr"` from `is_rtl()`. Prefer logical Tailwind utilities (`ms-`, `me-`, `ps-`, `pe-`, `start`, `end`). LTR uses a Latin system font. RTL uses Vazirmatn, family `HowToWP Sans`. Do not add IRANSansX.

Regenerate after changing a string. WP-CLI must be on `PATH`. From the plugin directory:

```bash
npm run build
npm run i18n
```

`npm run i18n` (and `composer i18n`) writes `languages/{slug}.pot`, updates `languages/{slug}-fa_IR.po`, compiles the `.mo`, and builds the JS JSON. `npm run i18n:check` fails when the pot is stale. CI runs that check.

### Add a language

1. Copy `languages/plugin-template-fa_IR.po` to `languages/plugin-template-{locale}.po` (for example `plugin-template-ar.po`).
2. Set `Language:` and `Plural-Forms:` in the header. Translate every `msgstr`.
3. Run `npm run i18n` so the `.mo` and the JS JSON for that locale are compiled.
4. Commit the `.po`, `.mo`, and JSON. WordPress loads them when the site locale matches.

### Adopt this in an existing plugin

Do this in Pado, Smart Manager, and the payment gateway, then ship those updates together. A plugin that still prints Persian literals will stay Persian on an English site.

1. **Source language.** Replace hardcoded Persian (and any other locale) with English literals in `__()`, `esc_html__()`, `esc_attr__()`, `_x()`, or `_n()`. The text domain is that plugin's slug, a string literal. Keep one catalog for shared strings if the plugin has one; customer overrides stay user content, not translations.
2. **React admin.** Import `__`, `_x`, `_n`, and `sprintf` from `@wordpress/i18n`. Externalize that module as `wp.i18n`. Depend on `wp-i18n` and call `wp_set_script_translations( $handle, $slug, $dir . 'languages' )`. Name the built script so it does not end in `admin.js`.
3. **Catalog.** Add `Text Domain` and `Domain Path: /languages` to the plugin header. On `init`, call `load_plugin_textdomain()` with the bundled `languages` directory. Add `npm run i18n` / `composer i18n` as in this template. Commit `{slug}.pot`, `{slug}-fa_IR.po`, `{slug}-fa_IR.mo`, and the JS JSON. Move the old Persian copy into the `fa_IR` `msgstr` entries.
4. **Direction and type.** Set the admin root `dir` from `is_rtl()`. Use logical CSS (`ms-` / `me-` / `ps-` / `pe-` / `start` / `end`). LTR: a Latin system font. RTL: Vazirmatn as `HowToWP Sans`. Do not bundle IRANSansX.
5. **Bluwp.** If you edit the embedded tree, keep Bluwp's own text domain (`bluwp`) and its `lang/` catalog. Do not put those strings in the product text domain. Prefer `./scripts/update-bluwp.sh` for anything that is not a translation of a hardcoded Persian string.
6. **Verify.** `composer lint && composer phpcs && composer phpstan && composer test`, `php scripts/check-catalog.php`, `npm run build`, and `npm run i18n:check`. Open the screen once in `en_US` and once in `fa_IR`.

## Selling on wpland.org

The Howtowp GitHub repository stays the source of truth. One annotated `v*` tag builds two zips from that same tree. The existing release workflow publishes the howtowp zip on this repository. Then `scripts/publish-wpland-mirror.sh` runs `php scripts/build-brand.php` (PHP 8.1, no Composer dependency) for the `wpland` brand.

The script copies the shippable plugin into a temp directory and rewrites only what `brands/<id>.json` names: the plugin header (display name prefix/suffix, Author, Author URI, Plugin URI, Update URI), the readme title, Contributors line, and download FAQ, and `brand.php`. It does not change stored option or meta keys, the text domain, PHP namespaces, or `lib/bluwp`. The zip is `dist/<slug>-<brand>-<version>.zip`.

`brands/howtowp.json` matches the committed plugin (`default_locale` `fa_IR`, update server empty). `brands/wpland.json` is the English store (`default_locale` `en_US`, mirror `wpland/{slug}`). `{slug}` is the slug from `.release.yml`. Values we do not know yet are `TODO` or `https://wpland.org`. Fill those before the first tag you want on the English store. Change `mirror.repo` if the GitHub org is not `wpland`.

If the Actions secret `WPLAND_PUSH_TOKEN` is set (a fine-grained PAT or a GitHub App token with `contents:write` on the mirror org only), the script pushes the rewritten tree to the mirror repository's `main`, creates the same annotated tag, and attaches the zip to a GitHub Release there. If the secret is missing, the step warns and exits 0. The Howtowp release still stands. The script refuses to push when the mirror org is the source org, and it deletes a `.github` directory from the mirror tree. Nothing in the mirror pushes back. Create the empty mirror repository before the first tag. Do not force-push and do not move a tag that already exists there.

`workflow_dispatch` on the Release workflow does not publish the mirror. Only a push of an annotated `v*` tag does.

### How the WooCommerce store delivers the zip

Pick one. The template does not ship a license server.

1. **License Manager for WooCommerce, plus a small update endpoint (the one to use when customers should update from the dashboard).** Sell the mirror zip as a downloadable WooCommerce product on wpland.org. [License Manager for WooCommerce](https://wordpress.org/plugins/license-manager-for-woocommerce/) issues a key per order and can record which site activated it. It does not, by itself, speak the plugin update API. Add one REST route on the store, for example a small custom plugin, that checks the key and then returns the JSON below with an https URL of the zip (the GitHub Release asset on the mirror, or the file saved on the product). Put that route's origin in `update_server_url` and ship a new brand build. Leave the field empty until the route exists. An empty value keeps the client off, including on every howtowp build.

2. **Downloadable product only.** Leave `update_server_url` empty. Customers download the zip from their WooCommerce account and upload it, the same way howtowp.ir works today. No update client runs.

3. **Kits that do not fit this template.** The YahnisElsts plugin-update-checker library, and any code that rewrites the plugin update transient, is what Plugin Check reports as a third-party updater. Freemius moves licensing off the store. This template uses the core `update_plugins_{hostname}` hook (WordPress 5.8+, so it is fine on 6.5+ and on the template's 6.8 baseline). Plugin Check still flags the `Update URI` header for plugins that are submitted to WordPress.org. These plugins are not on WordPress.org, and `.github/workflows/plugin-check.yml` already ignores `plugin_updater_detected` for that header. The client does not hook the transient and does not bundle an updater library.

The client calls:

`GET {update_server_url}/wp-json/htw-brand/v1/updates/{slug}?version={version}&locale={locale}`

Optional header `X-HTW-License` when `htw_pt_update_license` returns a key of 8–128 letters, digits, `_`, or `-`. The template does not save that key. `htw_pt_update_request_url` can replace the whole URL; the replacement must be https.

`200` JSON, after `map_deep( ..., 'sanitize_text_field' )`:

- `version` — newer than the installed copy, or no update is offered
- `package` — public https URL of the zip (http and local hosts are dropped)
- `url` — https details page
- `tested`, `requires`, `requires_php` — optional `x.y` or `x.y.z`
- `sections.description`, `sections.changelog` — plain text

Any other HTTP status, invalid JSON, or a package that is not public https means no update. The last good body is kept in the transient `htw_pt_brand_update` for the details modal. Translation packs from the remote are ignored. The plugin already ships `languages/`.

## Adopt the wpland brand build in an existing plugin

Do this in Pado, Smart Manager, and the payment gateway when those products should also be sold on wpland.org. Ship it with the plugin's own version bump. Do not rename option names, user meta, table names, cron hooks, the text domain, or the Bluwp namespace while you do it.

1. **Copy the brand tooling.** From this template take `brands/howtowp.json`, `brands/wpland.json`, `scripts/build-brand.php`, `scripts/publish-wpland-mirror.sh`, and the `wpland-mirror` job in `.github/workflows/release.yml`. Keep the existing Howtowp release job. `init.sh` renames the slug inside those files when you are still on the template; an existing product should set `{slug}` or its real slug, and the mirror repo, by hand.
2. **Add `brand.php`.** Generate it with `php scripts/build-brand.php --brand=howtowp` and copy `brand.php` from that tree into the plugin root, or copy this template's file and set the URLs. Replace hardcoded `howtowp.ir` links in the plugin's own PHP with `Brand::url()`. Copy `src/Support/Brand.php` and `src/Support/UpdateChecker.php` and require them from the main file after the PHP/WordPress version gate. Fix the namespace if it is not `HowToWP\PluginTemplate`.
3. **Leave identity fields alone.** The text domain, `HTW_*_SLUG`, option keys, and `lib/bluwp` stay as they are. The brand script rewrites the header, readme contributors/title/download line, and `brand.php` only. Plugin Check still wants `Tested up to: 7.1`, PHP 8.1 syntax, and `map_deep` on posted arrays. Do not add IRANSansX.
4. **Fill the wpland placeholders.** In `brands/wpland.json` set the author (it ships as `TODO`), the real support, docs, plugin, and license URLs under `https://wpland.org`, a display-name prefix or suffix if the English title differs, and `mirror.repo` if the org is not `wpland`. Leave `update_server_url` empty until the endpoint in the section above answers. Create that empty GitHub repository.
5. **Secret.** Add `WPLAND_PUSH_TOKEN` to the Howtowp repository's Actions secrets. Scope it to the mirror org, `contents:write` only. Do not commit the token. Do not put it in the mirror.
6. **Verify.** `php scripts/check-catalog.php` and `php scripts/build-brand.php --brand=wpland`. The wpland tree's `lib/bluwp` and text domain match the source. `composer lint && composer phpcs && composer phpstan && composer test`. Tag only when the owner asks, with an annotated `v*` tag on the Howtowp `main` branch.
