# Changelog

All notable changes to this project. Format: [Keep a Changelog](https://keepachangelog.com), versioning: [SemVer](https://semver.org).
The WordPress-facing changelog lives in `plugin-template/readme.txt`.

## [Unreleased]

## [0.5.0] - 2026-12-01
### Added
- `brands/howtowp.json` and `brands/wpland.json`. `php scripts/build-brand.php --brand=<id>` (PHP 8.1) copies the shippable plugin, rewrites only the headers, readme contributors and download line, and `brand.php`, then writes `dist/<slug>-<brand>-<version>.zip`. Option keys, the text domain, namespaces, and Bluwp are not rewritten.
- On an annotated `v*` tag, after the Howtowp release, the workflow builds the wpland brand. When `WPLAND_PUSH_TOKEN` is set it pushes that tree to the mirror repo's `main`, creates the same tag, and attaches the zip to a GitHub Release. A missing secret skips the mirror with a warning. The mirror does not push back.
- Optional update client using the core `update_plugins_{hostname}` hook and the brand update server URL. It stays off when that URL is empty. The JSON body is sanitized with `map_deep()`.
### Changed
- Store URLs are read from `brand.php` instead of being hardcoded only in the plugin header. The howtowp copy still has an empty update server URL, so howtowp.ir does not offer in-dashboard updates.

## [0.4.0] - 2026-11-21
### Added
- English is the source language. Persian (`fa_IR`) ships in `languages/` (`plugin-template.pot`, `plugin-template-fa_IR.po`, `.mo`, and the JS JSON for `assets/admin/screen.js`).
- `npm run i18n` and `composer i18n` rebuild the pot, update the po, compile the mo, and run `wp i18n make-json`. CI checks that the pot matches a fresh extraction.
- The admin root sets `dir` from `is_rtl()`. LTR uses a Latin system font. RTL keeps Vazirmatn (`HowToWP Sans`). IRANSansX is not bundled.
### Changed
- User-facing PHP and React strings go through WordPress i18n (`__()`, `esc_html__()`, `@wordpress/i18n`) with the text domain equal to the slug. `src/Text.php` still catalogs shared strings and customer overrides; its values are English msgids.
- Embedded Bluwp Jalali month names use the `bluwp` text domain. Their Persian is in `lib/bluwp/lang/bluwp-fa_IR.po`.
- The admin bundle is `assets/admin/screen.js` so `wp i18n make-json` does not treat the filename as a minified script.
- Embedded Bluwp is 0.3.0. Its PHP namespace is `Howtowp\Bluwp`. The template pin is `>= 0.3.0 < 0.4.0` (`HTW_PT_BLUWP_MIN` / `HTW_PT_BLUWP_BELOW`).
- Option names, transients, cron hooks, table names, and user meta were not renamed. They already use `bluwp_` or the plugin slug, so existing sites keep their settings without a data migration.

## [0.3.0] - 2026-11-14
### Changed
- The starter now follows the Bluwp layout used by How to WP plugins: `bootstrap/`, `pages/`, `routes/`, `app/`, `src/Text.php`, `hooks/early/`, `crons/`, `database/migrations/`.
- Admin UI is a JSON schema rendered by a React app (VibeFarsi, Tailwind) in `assets/admin`. React is WordPress's copy (`wp-element`). IranSans is not bundled; Vazirmatn (OFL) is the default face.
- Bluwp 0.2.1 is embedded in `lib/bluwp` and booted with `BluwpBridgeV1::consume()`. There is no `Requires Plugins: bluwp`. A standalone Bluwp plugin on the same line is preferred when it is already active.
- The sample settings page and its REST route share `HTW_PT_CAPABILITY` and require a `wp_rest` nonce. WooCommerce HPOS/blocks compatibility uses `HTW_PT_FILE`, not a hardcoded filename.
- The previous sample block, Settings API page, and Abilities sample are no longer in the skeleton. Abilities stay documented as optional in `docs/abilities.md`.
### Added
- `scripts/check-catalog.php` keeps the plugin header, readme Stable tag, `package.json`, and `AI-GUIDE.md` `Plugin-Version` aligned. `product.json` still has no version field.
- CI lints PHP on 8.1 and runs the catalog check, and still runs Plugin Check.
- `docs/design-system.md` and `docs/migrating.md`.

## [0.2.0]
- Added `docs/security-rules.md` (the Persian Security & Standards ruleset, adapted to `src/` PSR-4, PHP 8.1 / WP 6.8, Abilities API, `wp_add_inline_script` / `wp_interactivity_state`), the condensed `.cursor/rules/wordpress.mdc`, and the Definition of Done in `AGENTS.md`.
- Added "Silence is golden" `index.php` to the plugin root and every subfolder; `build/` gets them via the npm `postbuild` script (`bin/add-index.js`).
- PHPCS: WordPress-Extra + WordPress-Docs + PHPCompatibilityWP (`testVersion 8.1-`, `minimum_wp_version 6.8`), warning above 120 characters.
- Templates receive their data as `$args` instead of `extract()`; settings sanitizer and structure tests tightened.

## [0.1.0]
- Initial template: project layout, PSR-4 modules, Settings API, REST, Abilities API sample, AI stub, WooCommerce HPOS declaration, interactive block, release + Plugin Check workflows.
