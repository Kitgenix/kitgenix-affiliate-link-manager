# Kitgenix Affiliate Link Manager

## Overview

**Plugin Name:** Kitgenix Affiliate Link Manager
**Plugin URI:** https://wordpress.org/plugins/kitgenix-affiliate-link-manager/
**Description (from the main file docblock):** "Manage affiliate short links, branded redirects, and click tracking from one WordPress dashboard."
**Version:** 2.3.0 (constant `KitgenixAffiliateLinkManager_Version` / `KITGENIX_AFFILIATE_LINK_MANAGER_VERSION`, defined in `kitgenix-affiliate-link-manager.php`).
**Requires at least:** WordPress 6.0
**Tested up to:** WordPress 7.2 (declared only in `readme.txt`)
**Requires PHP:** 8.2
**Author:** Kitgenix (https://kitgenix.com/)
**License:** GPLv3 or later (https://www.gnu.org/licenses/gpl-3.0.html)
**Text Domain:** `kitgenix-affiliate-link-manager`
**Domain Path:** `/languages`
**WooCommerce:** not required. When present it is used to (1) broaden the management capability from `manage_options` to `manage_woocommerce` so shop managers can administer links, (2) provide an optional geolocation fallback for geo rules (`WC_Geolocation`), and (3) optionally attribute paid orders to a managed link and destination (`woo_attribution` setting, off by default). Order attribution only uses the CRUD order API, and the plugin declares compatibility with High-Performance Order Storage (`custom_order_tables`) and the Cart/Checkout blocks (`cart_checkout_blocks`) on `before_woocommerce_init`.

The plugin's core purpose is to let a WordPress site publish stable, first‑party short URLs (e.g. `example.com/go/product-name/`) that redirect to admin‑managed, changeable destination URLs, while recording aggregate (non‑personal) click analytics and periodically checking that destinations are still healthy.

Version 2.3.0 extends this from link management into content management. It adds a content index and raw-URL converter, keyword auto-linking, automatic disclosures, product boxes and comparison tables with Product/Review schema, geo/device rules, weighted rotation with conversion goals, and a content-health worklist.

## Architecture

### Folder / file layout

```
kitgenix-affiliate-link-manager.php        Main plugin bootstrap file (also hosts the shared "Kitgenix Hub" cross-plugin admin page)
uninstall.php                              WP_UNINSTALL_PLUGIN cleanup routine
readme.txt                                 WordPress.org plugin readme (SVN-style; its changelog lists only the current release)
CHANGELOG.md                               Full, human-maintained release history
languages/
  kitgenix-affiliate-link-manager.pot      Translation template (no .po/.mo files shipped)
includes/core/
  class-settings.php                       Reads/normalizes the single plugin settings option
  class-event-log.php                      Capped, auto-pruning admin activity log (options-backed)
  class-link-history.php                   Per-link destination change history (postmeta-backed) + restore
  class-affiliate-link-post-type.php       CPT + taxonomies + all link CRUD/import/export/query logic (the domain model)
  class-analytics.php                      Custom DB table + aggregate click analytics (snapshots, timelines, breakdowns)
  class-redirector.php                     Rewrite rule + template_redirect handler that performs the actual redirect
  class-health-checks.php                  Destination health checking (HTTP HEAD/GET probing) + WP-Cron scheduling
  class-rest-api.php                       REST API routes under kitgenix-affiliate-link-manager/v1
  class-block-editor.php                   Enqueues the block editor affiliate link picker (rich-text format)
  class-mmdb-reader.php                    Dependency-free MaxMind DB (.mmdb) reader for local GeoIP country lookups (2.3.0)
  class-geo-targeting.php                  Geo/device/OS rule parsing + matching, trusted country detection, CIDR helpers (2.3.0)
  class-variant-stats.php                  {prefix}kitgenix_aff_variant_stats: per-destination clicks/conversions/revenue + winner verdict (2.3.0)
  class-post-click-stats.php               {prefix}kitgenix_aff_post_clicks: clicks per referring post and link (2.3.0)
  class-conversion-tracking.php            Click references, token-protected postback route, optional WooCommerce attribution (2.3.0)
  class-content-index.php                  Per-post link index, raw affiliate URL detection, background scan, bulk convert + undo (2.3.0)
  class-auto-linker.php                    Keyword auto-linking on the_content (2.3.0)
  class-disclosure.php                     Automatic disclosure insertion, shortcode, compliance report (2.3.0)
  class-product-display.php                Product details, snapshot fetch, product box/comparison blocks + shortcodes, JSON-LD (2.3.0)
  class-insights.php                       Content-health worklist, health trend, email digest, dashboard widget (2.3.0)
  class-loader.php                         Central init() that wires up all Core classes on plugins_loaded
  class-cli-command.php                    WP-CLI `wp kitgenix-affiliate link ...` commands (only loaded when WP_CLI is true)
  class-cli-content-command.php            WP-CLI `wp kitgenix-affiliate content ...` commands (2.3.0, only loaded when WP_CLI is true)
includes/admin/
  class-admin-options.php                  register_setting()/sanitize_callback for the settings option
  class-settings-ui.php                    The main wp-admin UI: menu, tabs, Links tab, forms, tables, modal, link admin-post.php handlers (~3,100 lines)
  class-feature-ui.php                     2.3.0 admin UI: Content + Insights tabs, the new settings cards, extra link-form fields, feature admin-post handlers
assets/css/
  admin.css                                Plugin-specific admin page layout (links grid, campaign views, trend chart, product fields, etc.)
  frontend.css                             Front-end styles for disclosures, product boxes and comparison tables (enqueued only when one renders)
  block-editor.css                         Block editor link picker modal styles
  kitgenix-admin-ui.css                    Shared Kitgenix design system (CSS custom properties, topbar, cards, tables, toggles, modal, toasts) — intentionally kept byte-identical across all Kitgenix plugins
  kitgenix-hub.css                         Styles for the shared "Kitgenix" top-level hub page (plugin discovery grid)
assets/js/
  block-editor.js                          Block editor "Affiliate link" rich-text format + searchable picker modal (no build step)
  product-blocks.js                        Product Box, Comparison Table and Disclosure blocks (ServerSideRender previews, no build step)
  admin.js                                 Plugin-specific behaviour: auto-slug, inline validation, edit-modal data fill, copy-to-clipboard, bulk-action value toggle, select-all, media picker, lazy tabs
  kitgenix-admin-components.js             Shared component controller: toasts, modal open/close + focus trap, collapsible cards, copy-to-clipboard helper, live table search/pagination (shared across Kitgenix plugins)
  kitgenix-admin-tabs.js                   Shared topbar/tabs controller: tab switching, in-page settings search ("/" or Cmd/Ctrl+K), mobile hamburger menu, dropdowns, light/dark theme toggle (localStorage), notice relocation, sticky-offset measurement
assets/images/                             Logos, favicons, banners, screenshots, social icons (static assets, no PHP)
```

### Bootstrap sequence

All bootstrap code lives directly in `kitgenix-affiliate-link-manager.php` (no autoloader class — a flat `require_once` chain):

1. **File is loaded by WordPress.** `defined('ABSPATH') || exit;` guards direct access.
2. A handful of **shared, cross-plugin helper functions** are defined if not already defined by a sibling Kitgenix plugin (`kitgenix_get_admin_menu_icon()`, `kitgenix_ensure_admin_menu()`, `kitgenix_affiliate_link_manager_register_icons()`, `kitgenix_hub_get_wporg_active_installs()`, `kitgenix_hub_get_wporg_ratings()`, `kitgenix_hub_get_wporg_media()`, `kitgenix_render_admin_page()`, `kitgenix_affiliate_link_manager_register_admin_ui_style()`). These build/maintain a shared top-level **"Kitgenix" admin menu** (`admin_menu` priority 5) used by the whole Kitgenix plugin family, and a "Hub" page (`admin.php?page=kitgenix`) that lists other Kitgenix plugins (install/activate/open/review) using cached (`get_transient`/`set_transient`, 1-day TTL) WordPress.org `plugins_api()` lookups for install counts, ratings, and banner/icon media.
3. **WordPress 7.1 Icon Registration API** integration: on `init`, `kitgenix_affiliate_link_manager_register_icons()` calls `wp_register_icon_collection('kitgenix', …)` and `wp_register_icon('kitgenix/mark', …)` when those functions exist, exposing the brand SVG via `wp_get_icon()`/the `/wp-json/wp/v2/icons` REST endpoint. This is independent of (and does not replace) the classic `add_menu_page()` icon, which still uses a base64 data URI built by `kitgenix_get_admin_menu_icon()`.
4. Shared admin CSS (`kitgenix-admin-ui.css`) is registered on `admin_enqueue_scripts` priority 5; the Hub page's own CSS (`kitgenix-hub.css`) is enqueued only when `$_GET['page'] === 'kitgenix'`.
5. **Constants are defined** (guarded with `defined()` checks so re-inclusion or multi-load is harmless):
   - `KitgenixAffiliateLinkManager_Version` / `KITGENIX_AFFILIATE_LINK_MANAGER_VERSION` = `2.3.0`
   - `KITGENIX_AFFILIATE_LINK_MANAGER_FILE` = `__FILE__`
   - `KitgenixAffiliateLinkManager_Path` / `KITGENIX_AFFILIATE_LINK_MANAGER_DIR` = plugin dir path
   - `KitgenixAffiliateLinkManager_URL` = plugin dir URL
   - `KitgenixAffiliateLinkManager_Includes_Path` = `.../includes/`
6. **`require_once` chain** loads, in order: `core/class-settings.php`, `core/class-event-log.php`, `core/class-link-history.php`, `core/class-mmdb-reader.php`, `core/class-geo-targeting.php`, `core/class-affiliate-link-post-type.php`, `core/class-analytics.php`, `core/class-variant-stats.php`, `core/class-post-click-stats.php`, `core/class-conversion-tracking.php`, `core/class-auto-linker.php`, `core/class-disclosure.php`, `core/class-product-display.php`, `core/class-content-index.php`, `core/class-insights.php`, `core/class-redirector.php`, `core/class-health-checks.php`, `core/class-rest-api.php`, `core/class-block-editor.php`, `core/class-loader.php`, then conditionally `core/class-cli-command.php` and `core/class-cli-content-command.php` (only `if ( defined('WP_CLI') && WP_CLI )`), then `admin/class-admin-options.php`, `admin/class-settings-ui.php` and `admin/class-feature-ui.php`.
7. **Admin classes are initialized immediately** (not deferred to a hook): `Admin_Options::init()`, `Settings_UI::init()` and `Feature_UI::init()` are called at file-load time — they internally just register their own `admin_init`/`admin_menu`/`admin_post_*` hooks, so this is safe even though it runs before `plugins_loaded`.
8. On **`plugins_loaded`**, `Loader::init()` is called if the `Loader` class exists (defensive `class_exists` check with an `admin_notices` fallback error message if not — guards against a corrupted/partial install). `Loader::init()` calls, in order: `Affiliate_Link_Post_Type::init()`, `Analytics::init()`, `Variant_Stats::init()`, `Post_Click_Stats::init()`, `Conversion_Tracking::init()`, `Redirector::init()`, `Health_Checks::init()`, `Event_Log::init()`, `Rest_API::init()`, `Block_Editor::init()`, `Content_Index::init()`, `Auto_Linker::init()`, `Disclosure::init()`, `Product_Display::init()`, `Insights::init()`, and `CLI_Command::init()` if that class exists (which also registers the `content` command). It also hooks `update_option_kitgenix_affiliate_link_manager_settings` to flush rewrite rules when the redirect prefix changes.
9. **`register_activation_hook`**: validates minimum PHP (8.2) and WordPress (6.0) versions (deactivates itself and `wp_die()`s with an explanatory message if not met), then for the current site (or every site in the network if `$network_wide` is true) re-initializes the Loader, installs the analytics, variant-stats and post-clicks DB tables, schedules health checks, registers the rewrite rule, and calls `flush_rewrite_rules()`. It also sets a 2-minute transient `kitgenix_affiliate_link_manager_do_rewrite_flush` as a fallback (some hosts don't persist the activation-time flush reliably) and a 30-second transient `kitgenix_affiliate_link_manager_do_activation_redirect` to redirect the admin to the plugin's settings page after activation (skipped on bulk activation, detected via `$_GET['activate-multi']`).
10. **`register_deactivation_hook`**: clears the health-check cron hooks, the event-log prune cron hook, the content-scan cron hooks (`Content_Index::clear_scheduled()`) and the digest cron hook (`Insights::clear_scheduled()`), flushes rewrite rules, and deletes the activation-redirect transient. It does **not** delete any data (see Uninstall section).
11. A `plugin_action_links_{basename}` filter adds a "Settings" link on the Plugins screen.
12. On `before_woocommerce_init`, WooCommerce feature compatibility is declared for `custom_order_tables` (HPOS) and `cart_checkout_blocks`.

### Autoloading / class-loading approach

There is **no PSR-4 autoloader and no Composer**. Every class file is pulled in via an explicit `require_once` in the main plugin file, in a fixed, dependency-aware order. All classes live under the `KitgenixAffiliateLinkManager\Core` or `KitgenixAffiliateLinkManager\Admin` namespaces and use **static methods only** — nothing in the plugin is ever instantiated with `new` (except native WordPress/PHP objects like `\WP_Error`, `\WP_Post`, `\DateTimeImmutable`, and `Core\Mmdb_Reader`, which holds an open file handle and is created once per request by `Geo_Targeting::get_mmdb_reader()`). Every class exposes a static `init()` that self-registers its own WordPress hooks; classes are otherwise stateless (aside from a couple of static in-memory caches, e.g. `Analytics::$link_snapshots`).

### Key classes and responsibilities

| Class | File | Responsibility |
|---|---|---|
| `Core\Settings` | `class-settings.php` | Thin read layer over the single settings option: prefix, redirect status, links-per-page, health-check frequency/timeout, delete-on-uninstall flag, and `build_short_url()`. |
| `Core\Event_Log` | `class-event-log.php` | Capped (100 entries), auto-pruning (7/14/30-day retention) activity log stored in a WP option; records settings saves, link save/validation errors, nonce failures, health-check outcomes, and imports. Provides `get_category_and_note()` mapping structured event codes to human-readable severity/guidance. |
| `Core\Affiliate_Link_Post_Type` | `class-affiliate-link-post-type.php` | The domain model. Registers the `kitgenix_aff_link` CPT and its two taxonomies; owns all sanitization/validation, CRUD (`upsert_link`, `delete_link`, `duplicate_link`), schedule/rotation/fallback resolution (`resolve_redirect_destination`), click counting (`increment_clicks`, atomic SQL where possible), bulk group/tag assignment, CSV/JSON import (`import_links`) and export flattening, and `list_link_records()` (the in-PHP filter/search/sort engine used by REST, WP-CLI, and export). ~1,600 lines — the largest and most central class. |
| `Core\Analytics` | `class-analytics.php` | Creates/upgrades a custom DB table (`{prefix}kitgenix_aff_click_stats`), records one aggregate row per link/day/source/placement/referrer-host, and computes 7/30-day totals, 14-day timelines, and top-5 source/placement/referrer breakdowns — both per-link and site-wide (with a 5-minute transient cache for the site-wide "overview" snapshot). |
| `Core\Redirector` | `class-redirector.php` | Registers the rewrite rule/query var for `{prefix}/{slug}`, and on `template_redirect` resolves the slug (using a short-lived object-cache lookup), evaluates schedule/rotation/enabled state, applies developer filters, increments the click counter, fires an action, and issues the redirect (or a 404). |
| `Core\Health_Checks` | `class-health-checks.php` | HTTP HEAD/GET probing of primary/fallback/rotation destination URLs (manual redirect-following up to 5 hops, transport-error classification), storage of per-link health postmeta, a site-wide summary option, WP-Cron-driven batch checking with a resumable cursor, and on-demand single/all checks. |
| `Core\Link_History` | `class-link-history.php` | Records every primary-destination change (including the original address on create) into capped postmeta on the link, with user, time and source (`admin`/`rest`/`cli`/`import`/`duplicate`/`restore`). Resolves actor labels and restores an entry's address via `Affiliate_Link_Post_Type::update_destination()`. |
| `Core\Block_Editor` | `class-block-editor.php` | Enqueues `block-editor.js`/`block-editor.css` on `enqueue_block_editor_assets` for users with the picker capability, and localizes `kitgenixAffiliatePicker` (format name, REST path, Links-tab URL for managers). |
| `Core\Rest_API` | `class-rest-api.php` | Registers all REST routes under `kitgenix-affiliate-link-manager/v1`; thin controller layer over `Affiliate_Link_Post_Type` and `Health_Checks`. |
| `Core\Loader` | `class-loader.php` | Single `init()` entry point that wires every Core class together on `plugins_loaded`, plus a rewrite-flush-on-prefix-change listener. |
| `Core\CLI_Command` (`extends \WP_CLI_Command`) | `class-cli-command.php` | `wp kitgenix-affiliate link ...` subcommands mirroring the REST/admin capabilities, plus CSV/JSON file import/export. |
| `Admin\Admin_Options` | `class-admin-options.php` | `register_setting()` + the settings `sanitize_callback`, including reserved-prefix / page-slug-conflict warnings via `add_settings_error()`. |
| `Admin\Settings_UI` | `class-settings-ui.php` | The main wp-admin experience: menu registration, asset enqueueing, the tab shell (Links, Content, Insights, Settings, Support, Log), the Links/Settings/Log/Support tabs, the Add/Edit form and its duplicate Edit modal, CSV export, CSV/JSON import upload handling, and the link `admin_post_*` handlers. |
| `Admin\Feature_UI` | `class-feature-ui.php` | 2.3.0 admin UI: the Content and Insights tabs, the seven new settings cards, the extra link-form fields (weights, geo rules, click ID parameter, keywords, product details), the Destination Test Results panel, feature notices, and the feature `admin_post_*` handlers. |
| `Core\Geo_Targeting` | `class-geo-targeting.php` | Parses/validates geo, device and OS rules (text or JSON, max 25), matches them against the current request, detects device/OS from the user agent, and resolves the visitor country from a trusted `CF-IPCountry`, server GeoIP variables, a local `.mmdb` file or WooCommerce. Includes IPv4/IPv6 CIDR matching and the Cloudflare range list. |
| `Core\Mmdb_Reader` | `class-mmdb-reader.php` | Minimal MaxMind DB reader (24/28/32-bit records, IPv4 and IPv6 trees, pointer/map/array/number decoding) using `fseek`/`fread`, so the database is never loaded into memory. Verified against MaxMind's own Python reader. |
| `Core\Variant_Stats` | `class-variant-stats.php` | Daily clicks/conversions/revenue per link destination ("variant", keyed by a 12-character hash of the URL), the per-link report, and the plain-language verdict with a two-proportion z-test at 95% confidence. |
| `Core\Post_Click_Stats` | `class-post-click-stats.php` | Resolves the same-site referrer to a post ID and records daily clicks per post and link; feeds the worklist's traffic weighting and "clicks falling" issue. |
| `Core\Conversion_Tracking` | `class-conversion-tracking.php` | Builds/parses click references (`kalm{link_id}x{variant_key}`), decorates destinations with the link's click ID parameter, serves the token-protected `/postback` route, and (optionally) carries the reference through a first-party cookie into WooCommerce orders. |
| `Core\Content_Index` | `class-content-index.php` | Builds a per-post index (managed link IDs, auto-link IDs, product IDs, missing slugs, raw affiliate URLs, disclosure/product/schema flags) on save and in time-budgeted background batches of 50 posts; detects affiliate networks; proposes and performs bulk conversion with revisions; stores up to 50 conversion batches for undo. |
| `Core\Auto_Linker` | `class-auto-linker.php` | Builds a cached keyword map (longest keyword first) and links keyword mentions on `the_content` with per-post/per-keyword limits, skipping unsafe tags and links already present in the post. |
| `Core\Disclosure` | `class-disclosure.php` | Inserts the disclosure on `the_content` where needed, detects existing disclosures, renders the shortcode, and builds the compliance report. |
| `Core\Product_Display` | `class-product-display.php` | Product detail storage/sanitizing, merchant-page snapshot (JSON-LD Product → Open Graph fallback) and image sideload, block/shortcode rendering, Product/Review/ItemList JSON-LD on `wp_head`, and the missing-schema report. |
| `Core\Insights` | `class-insights.php` | Health-trend snapshots (180 days), the content-health worklist (scored issues × traffic, cached for an hour), overview counts, the email digest and the Dashboard widget. |
| `Core\CLI_Content_Command` | `class-cli-content-command.php` | `wp kitgenix-affiliate content ...` subcommands. |

## Features

Every feature below is implemented end-to-end in the classes listed; see "Data Flow" further down for the full request lifecycle.

- **Branded short links.** Each link is a private `kitgenix_aff_link` post. Its public URL is `home_url('/' . prefix . '/' . slug . '/')`, built by `Settings::build_short_url()`. The prefix is a single site-wide setting; the slug is per-link (auto-generated from the title via WordPress's own slug uniquification if left blank, or explicitly settable/validated for uniqueness against other links of the same post type).
- **Destination management.** `_kitgenix_affiliate_destination_url` postmeta stores the current destination; it can be changed at any time without changing the public slug.
- **Enable/disable.** `_kitgenix_affiliate_enabled` postmeta (defaults to enabled when absent) lets an admin 404 a link without deleting it.
- **Rel guidance.** `_kitgenix_affiliate_rel` stores one of `nofollow`, `sponsored`, `nofollow sponsored` (default), applied as the `rel` attribute on the admin-visible destination link and available in exports.
- **Scheduling (start/expiry).** `_kitgenix_affiliate_starts_at` / `_kitgenix_affiliate_expires_at` store Unix timestamps (parsed from ISO 8601, a site-local `datetime-local` string, or a raw numeric timestamp via `DateTimeImmutable`). `Affiliate_Link_Post_Type::get_redirect_state()` classifies a link as `disabled`, `scheduled`, `expired`, or `active` at request time.
- **Fallback URL.** `_kitgenix_affiliate_fallback_url` — used instead of the primary destination whenever the redirect state is `scheduled` or `expired`. A `disabled` link always 404s regardless of any fallback URL set — `Redirector::maybe_redirect()` intercepts the `disabled` state before the resolved fallback destination is ever used (see "Frontend Behavior"). If no fallback is set and the state isn't active, the visitor gets a 404.
- **Destination rotation.** `_kitgenix_affiliate_rotation_mode` (`none` | `sequential` | `random` | `weighted`) plus `_kitgenix_affiliate_rotation_destinations` (an array of extra URLs). The rotation pool is always the primary destination plus the extra URLs, deduplicated. Sequential rotation is `click_count % pool_size` (deterministic, not stateful/pointer-based); random uses `wp_rand()`. **Weighted** (2.3.0) reads `_kitgenix_affiliate_rotation_weights` (URL → weight 0–100, with the primary stored under a reserved key and set via the `primary_weight` field; extra URLs can carry an inline weight, e.g. `https://example.com/b 30`). `calculate_effective_weights()` shares any remaining percentage equally between unweighted destinations, and `pick_weighted_destination()` draws with `wp_rand()`.
- **Geo/device/OS rules (2.3.0).** `_kitgenix_affiliate_geo_rules` holds up to 25 `{match: country|device|os, values: [...], url}` rules (entered one per line as `country: GB, IE => https://…`, or as JSON). `resolve_redirect_destination()` evaluates them for active links *before* rotation, and the first match wins. Country codes are uppercased (`UK` → `GB`, `EU` = any member state); devices are `mobile`/`tablet`/`desktop`; OS values are `ios`/`android`/`windows`/`macos`/`linux`/`chromeos`. Country detection (`Geo_Targeting::get_visitor_country()`) follows the `geo_country_source` setting; in `auto` mode it tries a trusted `CF-IPCountry` → server variables (`GEOIP_COUNTRY_CODE`, `MM_COUNTRY_CODE`, `GEOIP2_COUNTRY_CODE`) → local `.mmdb` → `WC_Geolocation`. `CF-IPCountry` is only trusted when `REMOTE_ADDR` is in a Cloudflare range, when Kitgenix Turnstile's `Client_IP` resolved a different (proxied) client IP, or when `kitgenix_affiliate_trust_cloudflare_country` says so. The result lives only in a static for the request.
- **Conversion goals (2.3.0).** `_kitgenix_affiliate_click_id_param` names the network's sub-ID parameter; non-fallback redirects then append `kalm{link_id}x{variant_key}` (the variant key is the first 12 hex characters of a hash of the undecorated destination). `GET|POST /postback?token=…&ref=…&amount=…[&pixel=1]` records a conversion in `Variant_Stats` after a `hash_equals()` token check. With `woo_attribution` on, redirects to the site's own host set an HttpOnly, SameSite=Lax `kitgenix_aff_ref` cookie (1–90 days); the reference is copied to order meta `_kitgenix_affiliate_ref` at checkout (classic and Store API), the cookie is cleared, and the order total is recorded once as a conversion when it reaches processing/completed (guarded by `_kitgenix_affiliate_conversion_recorded`).
- **A/B winner report (2.3.0).** Any link with more than one possible destination (rotation pool > 1, geo rules, a click ID parameter, or an internal Woo destination) records per-destination daily clicks. `Variant_Stats::build_verdict()` turns the last 90 days into a sentence: no data, click split only, or "X is converting at N× Y" plus a 95% two-proportion z-test verdict (requires ≥30 clicks per side and ≥10 conversions in total).
- **Content index and bulk converter (2.3.0).** Every published post of the scanned types gets an index on `wp_after_insert_post`, and a background scan (cron, 50 posts per batch, time-budgeted) covers the rest; a weekly re-scan keeps it fresh, and a scan that stalls without WP-Cron is resumed from the admin tabs. Raw URLs are matched against built-in network patterns (Amazon with `tag=`, `amzn.to`, Awin, CJ, ShareASale, Impact, Rakuten, ClickBank, eBay Partner Network) plus `scan_custom_patterns`. `Content_Index::convert()` creates (or reuses by destination) managed links, rewrites matching `href`s, including `&amp;`/`&#038;` variants, writes the content directly with a revision saved first, records `scanner` destination history, and stores the batch for `undo()`, which restores the URLs and trashes created links that still have zero clicks.
- **Keyword auto-linking (2.3.0).** `_kitgenix_affiliate_keywords` (array) per link; `Auto_Linker::filter_content()` runs on `the_content` priority 12, in the main query for singular views only, splitting HTML with `wp_html_split()` and skipping `SKIP_TAGS` (links, headings, code, buttons, form controls, etc.) and `data-kitgenix-noautolink` regions. Inactive links without a fallback are skipped, as are links already present in the post.
- **Automatic disclosure (2.3.0).** `Disclosure::filter_content()` (`the_content` priority 20) adds the disclosure at top/bottom/both on posts of the configured types that contain managed links and no existing disclosure (shortcode, block, or a phrase from `disclosure_phrases`). The `[kitgenix_affiliate_disclosure]` shortcode and `kitgenix-affiliate/disclosure` block mark the post as disclosed so the automatic copy is not doubled.
- **Product boxes, comparison tables and schema (2.3.0).** `_kitgenix_affiliate_product` stores product details. `fetch_snapshot()` uses `wp_safe_remote_get()` (1 MB cap) and parses JSON-LD Product (including `@graph`) with an Open Graph fallback; images are sideloaded. Rendering is shared by the `kitgenix-affiliate/product-box` and `kitgenix-affiliate/comparison-table` blocks and the `[kitgenix_affiliate_product]` / `[kitgenix_affiliate_comparison]` shortcodes (max 6 items per table, 10 pros/cons/specs per list). With `structured_data_enabled`, `wp_head` outputs `Product` (with `Offer`, `Review`, `positiveNotes`/`negativeNotes`) or an `ItemList` for schema-ready links (price or rating present) used on the post, unless the post content already has Product/Review/ItemList JSON-LD.
- **Content health (2.3.0).** `Insights::get_worklist()` scores each indexed post: the sum of issue weights × (1 + log2(1 + affiliate clicks from the post in the last 30 days)). Issues are broken, missing link, expired, disabled, warning, not checked in `stale_after_days`, raw URLs, no disclosure, no schema (3+ links) and declining (≥10 clicks in the previous 30 days and a drop of 50% or more). `Health_Checks::rebuild_summary()` also stores a daily trend snapshot (180 days). An optional `wp_mail()` digest (daily/weekly) and a Dashboard widget summarise it.
- **Groups & tags.** Two custom (non-public, `show_ui => false`) taxonomies: `kitgenix_aff_group` (hierarchical, one term per link enforced in code even though WordPress itself would allow multiple) and `kitgenix_aff_tag` (flat, many per link).
- **Campaign notes.** `_kitgenix_affiliate_campaign_note` free-text field (sanitized with `sanitize_textarea_field`).
- **Click counting.** `_kitgenix_affiliate_clicks` postmeta, incremented via a raw SQL `UPDATE ... SET meta_value = CAST(meta_value AS UNSIGNED) + 1` for atomicity under concurrent traffic, with PHP-level fallbacks if the direct SQL path fails or the meta row doesn't exist yet. A derived option `kitgenix_affiliate_link_manager_total_clicks` caches the sum across all published links (kept in sync incrementally via `adjust_total_clicks()`, with a full recompute available via `refresh_total_clicks()`).
- **Aggregate click analytics.** Every click also inserts/increments a row in the custom `{prefix}kitgenix_aff_click_stats` table, keyed by link, date, a normalized "source" (from `utm_source`/`source`/`src`/`ref`/`referrer` query args or the referrer host), a normalized "placement" (from `placement`/`utm_content`/`utm_campaign`/`utm_medium`/`slot`/`variant`), and the referrer host. No IP address, full user-agent, full referrer URL, or cookie is stored.
- **Destination health checks.** Automatic (WP-Cron, configurable frequency) and on-demand (single link, or "run for all") HTTP checks of every destination URL a link could resolve to (primary + fallback + rotation pool), manually following redirects up to 5 hops, classifying results as `healthy` / `warning` (redirects) / `critical` (4xx/5xx, redirect loop, dead connection) / `unknown`, and distinguishing genuine dead links from WP's own SSRF-protection blocks or transient network errors.
- **CSV/JSON import & export.** Available from the admin Links tab, the REST API, and WP-CLI, all funneling through the same `Affiliate_Link_Post_Type::import_links()` / `list_link_records()` + `flatten_link_record_for_export()` code paths. CSV export neutralizes formula/DDE injection by prefixing values starting with `=`, `+`, `-`, `@`, a tab, or a carriage return with a literal apostrophe.
- **Bulk admin actions.** Enable, Disable, Set group…, Add tags…, Check destination health now, Reset clicks, Export CSV, Delete — all via one `admin_post_kitgenix_affiliate_link_bulk` handler keyed by a `bulk_action` select value.
- **REST API & WP-CLI** — see their own sections below.
- **Activity log.** A capped, human-readable event log with a reference table in the admin UI explaining what each event code means and whether it needs attention (deliberately distinguishing "stale nonce" from a real attack, and "transient network hiccup" from a genuinely broken link).
- **Kitgenix Hub.** A shared top-level "Kitgenix" admin page (defined in the main plugin file, present in every Kitgenix plugin) listing sibling Kitgenix plugins with install/activate/open/review actions and live WordPress.org metadata.

> **Note on disabled links:** `resolve_redirect_destination()` itself treats any non-`'active'` state (`disabled`, `scheduled`, or `expired`) identically and would return the fallback URL for all three if used alone. However, `Redirector::maybe_redirect()` — the actual request-handling entry point — checks for the `disabled` state first and renders a genuine 404 before the resolved fallback is ever consulted. So in practice a disabled link always 404s; the fallback URL only ever takes effect for `scheduled`/`expired` links.

## Admin Interface

### Menus

- **Top-level "Kitgenix" menu** (slug `kitgenix`, icon a base64-encoded SVG, position 58, capability `manage_woocommerce` if WooCommerce is active else `manage_options`) — registered once per site by whichever Kitgenix plugin loads first (`kitgenix_ensure_admin_menu()`, idempotent via `$admin_page_hooks` check). Its callback `kitgenix_render_admin_page()` renders the plugin-discovery Hub grid.
- **Submenu "Affiliate Links"** (page slug `kitgenix-affiliate-link-manager`, menu title "Affiliate Links", page title "Affiliate Link Manager") registered under `kitgenix` by `Settings_UI::register_menu()` at `admin_menu` priority 20, using the same capability logic (`Settings_UI::get_manage_capability()` — filterable via `kitgenix_affiliate_manage_capability`).

The single admin page (`Settings_UI::render_page()`) is a client-side-tabbed single-page app (tab state kept in the URL `?tab=` query var + `#kitgenix-tab-*` hash, synced by `kitgenix-admin-tabs.js`) with six tabs: **Links**, **Content**, **Insights**, **Settings**, **Support** and **Log**. The Content and Insights tabs are lazy: they render only when they are the active tab (`?tab=content|insights`). Otherwise a placeholder carries `data-kitgenix-lazy-url`, and `admin.js` navigates to it on click, so the heavy reports never slow down the Links tab.

#### Links tab (`render_links_tab()`)

- **Add/Edit Link card** — a form (`admin-post.php?action=kitgenix_affiliate_link_save`) with fields: Name (`title`, required), Slug (`slug`, optional/auto), Destination URL (`destination_url`, required, `type="url"`), Start date/time (`starts_at`, `datetime-local`), Expiry date/time (`expires_at`), Fallback URL (`fallback_url`), Rotation mode (`rotation_mode`: none/sequential/random), Additional rotation destinations (`rotation_destinations`, one URL per line, textarea), Link group (`group_name`, free text with a `<datalist>` of existing group names), Tags (`tag_names`, comma-separated), Campaign note (`campaign_note`, textarea), Link rel (`rel` select), Enabled (`enabled` toggle switch, defaults on), and — only in edit mode — Click count (`clicks`, numeric, lets an admin set an exact total e.g. when migrating from another tool). Since 2.3.0, `Feature_UI::render_link_fields()` adds: Primary weight (`primary_weight`), Geo & device rules (`geo_rules`, textarea), Click ID parameter (`click_id_param`), Keywords (`keywords`, comma-separated), and a collapsible **Product details** section (`render_product_fields()`: title, description, price, currency, rating, image with media picker, button text, badge, pros, cons, specs) with snapshot buttons on saved links. Rotation mode gains **Weighted split (A/B test)**. The form sets hidden `kitgenix_feature_fields`/`kitgenix_product_fields` flags so a form that does not render those fields cannot wipe them. Saved links also show a **Destination Test Results** panel (`render_link_panels()`).
- The same form is duplicated as a **modal dialog** (`#kitgenix-affiliate-edit-modal`, `role="dialog"` `aria-modal="true"`) populated client-side from the clicked row's `data-*` attributes (`kitgenix-admin-components.js` handles the modal mechanics/focus-trap; `admin.js`'s `bindModalEditor()` fills the fields) so editing from the table doesn't navigate away.
- **Import Links card** (collapsible) — uploads a `.csv`/`.json` file to `admin-post.php?action=kitgenix_affiliate_link_import`, with a "Match existing links by" select (`slug` / `id` / `none`).
- **Campaign views** — pill-style quick filters: "All links", one per existing group term (only if it has ≥1 link), "Ungrouped" (if any exist).
- **Analytics Snapshot panel** — site-wide 7/30-day totals, 14-day timeline summary, top sources/referrers/placements (from `Analytics::get_overview_snapshot()`).
- **All Links table** — server-paginated (`Settings::get_links_per_page()`, 10–200), server-searched (title/slug/destination/campaign-note/group-or-tag-term-name via a `posts_join`/`posts_where`/`posts_distinct` filter trio scoped to this specific `WP_Query`), sortable columns Name/Clicks (via `posts_clauses` for clicks, since it's postmeta), filterable by group/tag. Each row shows name, disabled/scheduled/expired/health-alert pills, destination (clickable, `rel` applied), short URL + Copy button, click count, and row actions: Edit, Duplicate, Check now (health), Reset clicks, Delete.
- **Bulk actions** (checkbox column + a `<select>`): Enable, Disable, Set group… (needs a text value), Add tags… (needs a text value), Check destination health now, Reset clicks, Export CSV, Delete.
- **"Run health check now"** button in the card header (checks every published link immediately, bypassing the cron cursor/batching).

#### Content tab (`Feature_UI::render_content_tab()`)

- **Content Scanner** card: scan status and progress, **Scan content** (`admin_post_kitgenix_affiliate_content_scan`), and counts of indexed posts, posts with managed links and posts with raw URLs.
- **Raw Affiliate URLs**: one row per raw URL (network, posts using it, editable proposed name, existing link match) with checkboxes and **Convert selected** (`admin_post_kitgenix_affiliate_content_convert`).
- **Recent Conversions** (collapsible): stored batches with an **Undo** action (`admin_post_kitgenix_affiliate_content_undo`).
- **Disclosure Compliance** (posts with affiliate links that will not show a disclosure; the full missing/auto/present report is available from `GET /insights/compliance` and `wp kitgenix-affiliate content compliance`) and **Structured Data** (posts with 3+ links and no product markup) cards.

#### Insights tab (`Feature_UI::render_insights_tab()`)

- **Content Insights** stat tiles: posts needing attention, with broken or missing links, with raw affiliate URLs, without a disclosure.
- **Needs Attention**: the ranked worklist, with issue badges and edit links.
- **Link Health Trend**: an inline SVG stacked column chart of healthy/warning/critical/unchecked links per day for the last 30 days (status colours, legend, `<title>` tooltips, a 2px gap between segments, `forced-color-adjust: none`) with a collapsible table view.
- **Rotation & Geo Tests**: each link with several destinations, its verdict and per-destination clicks/conversions/revenue. (Results are reset per link with **Start a fresh test** on the link's Destination Test Results panel, `admin_post_kitgenix_affiliate_reset_variant_stats`.)

#### Settings tab (`render_settings_tab()`)

Form posts to `options.php` (native WordPress Settings API) with `settings_fields('kitgenix_affiliate_link_manager_settings_group')` plus an *additional* custom nonce field (`kitgenix_affiliate_link_manager_settings_nonce`, action `kitgenix_affiliate_link_manager_settings_save`) checked inside the `sanitize_callback`. Fields (all stored inside the single array option `kitgenix_affiliate_link_manager_settings`):

| Field | Option key | Type / range | Default |
|---|---|---|---|
| Link prefix | `prefix` | text, `sanitize_title_with_dashes()`, trimmed of slashes | `go` |
| Redirect type | `redirect_status` | select: 307 (Temporary, recommended) / 302 / 301 | `307` |
| Links per page | `links_per_page` | number, 10–200 | `50` |
| Health check frequency | `health_check_frequency` | select: `thirty_minutes` / `hourly` / `twicedaily` / `daily` | `hourly` |
| Health check timeout | `health_check_timeout` | number (seconds), 3–30 | `8` |
| Data removal (uninstall) | `delete_data_on_uninstall` | toggle | off (`0`) |

Since 2.3.0, the tab is one form containing the original card plus seven `Feature_UI::render_settings_cards()` cards, and a second submit button sits at the bottom. `Admin_Options::sanitize()` rebuilds the whole option from the submitted form, so unticked checkbox groups are saved as empty arrays.

| Card | Option key | Type / range | Default |
|---|---|---|---|
| Disclosure & Compliance | `disclosure_enabled` | toggle | `0` |
| | `disclosure_text` | textarea (empty = translated default) | `''` |
| | `disclosure_position` | `top` / `bottom` / `both` | `top` |
| | `disclosure_style` | `box` / `plain` / `italic` | `box` |
| | `disclosure_post_types` | public post types | `['post']` |
| | `disclosure_phrases` | one phrase per line | "affiliate link", "we may earn", "as an amazon associate", … |
| Keyword Auto-linking | `autolink_enabled` | toggle | `0` |
| | `autolink_max_per_post` / `autolink_max_per_keyword` | numbers | `3` / `1` |
| | `autolink_post_types` | public post types | `['post']` |
| | `autolink_exclude_ids` | comma-separated IDs | `''` |
| | `autolink_case_sensitive` / `autolink_new_tab` | toggles | `0` / `0` |
| Content Scanning | `scan_post_types` | public post types | `['post','page']` |
| | `scan_custom_patterns` | one host or host/path per line | `''` |
| Geo & Device Targeting | `geo_country_source` | `auto` / `cloudflare` / `server` / `woocommerce` / `mmdb` / `off` | `auto` |
| | `geo_mmdb_path` | must end in `.mmdb` and contain no `..` (otherwise cleared with a warning); relative paths resolve against uploads | `''` |
| Conversion Tracking | `woo_attribution` | toggle | `0` |
| | `attribution_cookie_days` | 1–90 | `30` |
| | (postback URL + **Regenerate token**, `admin_post_kitgenix_affiliate_regenerate_postback_token`) | — | — |
| Content Health | `stale_after_days` | 1–90 | `7` |
| | `digest_frequency` | `off` / `daily` / `weekly` | `off` |
| | `digest_recipients` | emails (empty = admin email) | `''` |
| | `dashboard_widget` | toggle | `1` |
| | (**Send test digest**, `admin_post_kitgenix_affiliate_send_digest`) | — | — |
| Structured Data | `structured_data_enabled` | toggle | `0` |
| | `structured_data_currency` | ISO 4217 code | `USD` |

Saving triggers two settings-error warnings (non-blocking, just informational `add_settings_error()` calls) if the prefix is one of the reserved words `wp-admin`, `wp-json`, `wp-login`, `xmlrpc`, `feed`, or if a WordPress Page already exists at that slug.

#### Log tab (`render_log_tab()`)

- Auto-delete-logs-after select (7/14/30 days, option `kitgenix_affiliate_link_manager_log_retention_days`, saved via its own `admin_post_kitgenix_affiliate_link_manager_save_log_retention` handler) and a "Clear log" button (`admin_post_kitgenix_affiliate_link_manager_clear_event_log`).
- A searchable, client-side-paginated (`data-kitgenix-table-paginate="25"`) table of the last up-to-100 log entries: Time, Context, Outcome (colour-coded badge), Note.
- A static reference table (`render_log_code_reference_table()`) explaining each structured event category (e.g. `cached-or-expired-page`, `link-healthy`, `link-broken`, `validation-error`, `database-error`) in plain English and whether it needs action.

#### Support tab (`render_support_tab()`)

A single hero card: PayPal donate button (`https://www.paypal.com/donate/?hosted_button_id=KALF36K6JJ9B2`), "Leave a review", "Read the docs", and "Copy plugin link" (clipboard, with a `window.prompt` fallback for non-secure contexts). No dynamic data is fetched here (the 2.0.0 changelog entry describes a "live usage-stats card" from an earlier design iteration that is not present in the current code).

### Assets/behaviour common to the whole admin page

- A **sticky topbar** (logo, plugin name/version, tab links, a search box that filters the currently visible tab's `.kitgenix-card`/`.kitgenix-setting-row`/etc. elements by text match, a light/dark theme toggle persisted to `localStorage['kitgenixAdminTheme']`, a link back to the Kitgenix Hub, and a mobile hamburger menu).
- A **sidebar** (`render_sidebar()`) with "Need Help?" (docs + support links), Facebook group, and a social-icon grid.
- Every server-rendered admin notice type (2.3.0 feature notices use `kitgenix_feature` + `kitgenix_count`/`kitgenix_count2` and are rendered by `Feature_UI::render_notices()`; the originals are `kitgenix_saved`, `kitgenix_deleted`, `kitgenix_duplicated`, `kitgenix_reset`, `kitgenix_bulk_*`, `kitgenix_health_checked`, `kitgenix_health_check_all`, `kitgenix_import_*`, `kitgenix_error`) is read from `$_GET` (all `(int)`/`sanitize_text_field()` cast — no nonce needed since these are purely display flags, not state-changing) in `render_admin_notices()` and shown via the shared dismissible `.kitgenix-notice` component.
- A **health summary notice** (`render_health_summary_notice()`) surfaces critical/warning/pending counts site-wide with deep links to the affected links and a "Run health check now" action, whenever `Health_Checks::get_summary()` has anything to report.

## Hooks Reference

### WordPress/WooCommerce core hooks the plugin hooks INTO

| Hook | File:Line (approx) | Purpose |
|---|---|---|
| `admin_menu` (priority 5) | `kitgenix-affiliate-link-manager.php` | `kitgenix_ensure_admin_menu()` — create the shared top-level Kitgenix menu once. |
| `admin_menu` (priority 20) | `Settings_UI::register_menu()` | Register the "Affiliate Links" submenu. |
| `init` | `kitgenix-affiliate-link-manager.php` | Register the WP 7.1 icon collection/icon. |
| `init` | `Redirector::add_rewrite()` | Register the rewrite tag + rewrite rule for `{prefix}/{slug}`. |
| `init` | `Affiliate_Link_Post_Type::register_post_type()` / `register_taxonomies()` | Register CPT + taxonomies. |
| `init` | `Analytics::maybe_install_table()` (priority 1) | Create/upgrade the click-stats table if the stored DB version differs. |
| `init` | `Health_Checks::maybe_schedule_health_checks()` | (Re)schedule the health-check cron if unscheduled or the frequency setting changed. |
| `init` | `Event_Log::maybe_schedule_prune()` | Schedule the daily log-prune cron if not already scheduled. |
| `init` (priority 20) | `kitgenix-affiliate-link-manager.php` | One-time fallback `flush_rewrite_rules()` guarded by the `kitgenix_affiliate_link_manager_do_rewrite_flush` transient. |
| `admin_init` | `Admin_Options::register_settings()` | `register_setting()` for the settings option. |
| `admin_init` | `kitgenix-affiliate-link-manager.php` | Perform the post-activation redirect (guarded by transient, skipped on bulk activation). |
| `admin_enqueue_scripts` (priority 5) | `kitgenix-affiliate-link-manager.php` | Register the shared `kitgenix-admin-ui.css`. |
| `admin_enqueue_scripts` | `kitgenix-affiliate-link-manager.php` | Enqueue `kitgenix-hub.css` + Thickbox on the Hub page only. |
| `admin_enqueue_scripts` | `Settings_UI::enqueue_assets()` | Enqueue this plugin's admin CSS/JS, scoped to its own page hook. |
| `admin_post_kitgenix_affiliate_link_save` | `Settings_UI::handle_link_save()` | Create/update a link. |
| `admin_post_kitgenix_affiliate_link_delete` | `Settings_UI::handle_link_delete()` | Trash a link. |
| `admin_post_kitgenix_affiliate_link_duplicate` | `Settings_UI::handle_link_duplicate()` | Duplicate a link. |
| `admin_post_kitgenix_affiliate_link_reset_clicks` | `Settings_UI::handle_link_reset_clicks()` | Reset one link's click count/analytics. |
| `admin_post_kitgenix_affiliate_link_bulk` | `Settings_UI::handle_link_bulk()` | All bulk row-checkbox actions, including CSV export. |
| `admin_post_kitgenix_affiliate_link_check_health` | `Settings_UI::handle_link_check_health()` | On-demand single-link health check. |
| `admin_post_kitgenix_affiliate_run_health_checks_now` | `Settings_UI::handle_run_health_checks_now()` | On-demand all-links health check. |
| `admin_post_kitgenix_affiliate_link_import` | `Settings_UI::handle_link_import()` | CSV/JSON upload import. |
| `admin_post_kitgenix_affiliate_link_manager_clear_event_log` | `Settings_UI::handle_clear_event_log()` | Clear the activity log. |
| `admin_post_kitgenix_affiliate_link_manager_save_log_retention` | `Settings_UI::handle_save_log_retention()` | Save log retention days. |
| `update_option_kitgenix_affiliate_link_manager_settings` | `Loader::maybe_flush_rewrites()` | Flush rewrites if the `prefix` changed. |
| `update_option_kitgenix_affiliate_link_manager_settings` | `Settings_UI::on_settings_saved()` | Record a `settings-saved` event-log entry. |
| `template_redirect` | `Redirector::maybe_redirect()` | The actual short-link → destination redirect. |
| `query_vars` | `Redirector::add_query_vars()` | Register `kitgenix_affiliate_slug`. |
| `rest_api_init` | `Rest_API::register_routes()` | Register all REST routes. |
| `plugins_loaded` | `kitgenix-affiliate-link-manager.php` | `Loader::init()` — wire up every Core class. |
| `cron_schedules` | `Health_Checks::register_cron_schedules()` | Register the custom `kitgenix_affiliate_thirty_minutes` interval. |
| `posts_join` / `posts_where` / `posts_distinct` | `Settings_UI::render_links_tab()` (closures, added/removed per-request) | Extend the admin Links-tab `WP_Query` to search postmeta + taxonomy term names. |
| `posts_clauses` | `Settings_UI::render_links_tab()` (closure) | Sort the admin Links-tab query by click count (postmeta, cast to unsigned). |
| `allowed_redirect_hosts` | `Redirector::maybe_redirect()` (closure) | Allow the current destination's host through `wp_safe_redirect()` for that one request. |
| `plugin_action_links_{basename}` | `kitgenix-affiliate-link-manager.php` | Add a "Settings" row-action link on the Plugins list. |
| `register_activation_hook` | `kitgenix-affiliate-link-manager.php` | Version checks, table install, cron scheduling, rewrite flush, activation-redirect transient. |
| `register_deactivation_hook` | `kitgenix-affiliate-link-manager.php` | Clear health-check, log-prune, content-scan and digest cron, flush rewrites. |
| `before_woocommerce_init` | `kitgenix-affiliate-link-manager.php` | Declare HPOS + Cart/Checkout blocks compatibility. |
| `init` (priority 1) | `Variant_Stats::maybe_install_table()`, `Post_Click_Stats::maybe_install_table()` | Create/upgrade the 2.3.0 tables. |
| `init` | `Product_Display::register_blocks()` | Register the three server-rendered blocks and the `kitgenix-affiliate-product-blocks` editor script. |
| `init` | `Content_Index::maybe_schedule_weekly()`, `Insights::maybe_schedule_digest()` | Keep the weekly re-scan and digest cron in step with settings. |
| `wp_after_insert_post` (priority 20) | `Content_Index::on_post_saved()` | Re-index a post after it (and its meta/terms) is saved. |
| `transition_post_status` | `Content_Index::on_status_change()`, `Auto_Linker::on_link_status_change()` | Drop the index when a post leaves `publish`; refresh the keyword map when a link changes status. |
| `before_delete_post` | `Auto_Linker::on_link_deleted()`, `Post_Click_Stats::delete_post_rows()` | Refresh the keyword map; delete a deleted post's click rows. |
| `save_post_kitgenix_aff_link` | `Insights::flush_cache()` | Clear the cached worklist. |
| `update_option_kitgenix_affiliate_link_manager_settings` | `Auto_Linker::on_settings_updated()` | Rebuild the keyword map and schedule a re-scan when relevant settings change. |
| `the_content` (priority 12) | `Auto_Linker::filter_content()` | Keyword auto-linking. |
| `the_content` (priority 20) | `Disclosure::filter_content()` | Automatic disclosure. |
| `wp_enqueue_scripts` | `Disclosure::register_style()` | Register (not enqueue) `kitgenix-affiliate-frontend`. |
| `wp_head` (priority 30) | `Product_Display::output_structured_data()` | Product/Review JSON-LD. |
| `wp_dashboard_setup` | `Insights::register_dashboard_widget()` | Dashboard widget (when `dashboard_widget` is on). |
| `rest_api_init` | `Conversion_Tracking::register_routes()` | Register the public `/postback` route. |
| `woocommerce_checkout_order_processed`, `woocommerce_store_api_checkout_order_processed` | `Conversion_Tracking::attach_ref_to_order()` | Copy the attribution cookie's reference onto the order (only when `woo_attribution` is on). |
| `woocommerce_order_status_processing`, `woocommerce_order_status_completed` | `Conversion_Tracking::maybe_record_order_conversion()` | Record a paid order once as a conversion (only when `woo_attribution` is on). |
| `admin_post_kitgenix_affiliate_content_scan` / `_content_convert` / `_content_undo` | `Feature_UI` | Start a scan; convert raw URLs; undo a batch. |
| `admin_post_kitgenix_affiliate_send_digest` / `_regenerate_postback_token` / `_product_fetch` / `_reset_variant_stats` | `Feature_UI` | Send a test digest; rotate the postback token; fetch a product snapshot; clear a link's test results. |

### Custom filters the plugin defines (documented `apply_filters` calls)

| Filter | Args | Default | Where applied |
|---|---|---|---|
| `kitgenix_affiliate_destination_url` | `$destination, $post_id, $slug` | resolved destination | `Redirector::maybe_redirect()`, before the final redirect. |
| `kitgenix_affiliate_redirect_status` | `$status, $post_id, $slug, $destination` | `Settings::get_redirect_status()` (301/302/307) | `Redirector::maybe_redirect()`. |
| `kitgenix_affiliate_slug_cache_ttl` | `$ttl, $post_id, $slug` | `10 * MINUTE_IN_SECONDS` | `Redirector::maybe_redirect()` — TTL for the object-cache slug→post-ID lookup. |
| `kitgenix_affiliate_manage_capability` | `$capability` | `manage_woocommerce` or `manage_options` | `Rest_API::get_manage_capability()`, `Settings_UI::get_manage_capability()` — controls who can manage links via wp-admin and REST. |
| `kitgenix_affiliate_health_check_timeout` | `$timeout, $url` | `Settings::get_health_check_timeout()` (3–30s, admin-configurable) | `Health_Checks::perform_request()`. |
| `kitgenix_affiliate_max_import_items` | `$max` | `2000` | `Affiliate_Link_Post_Type::get_max_import_items()` — caps rows processed per import call. |
| `kitgenix_affiliate_picker_capability` | `$capability` | `edit_posts` | `Rest_API::picker_permission_callback()`, `Block_Editor::enqueue_assets()` — who can use the block editor link picker and its `/links/picker` route. |
| `kitgenix_affiliate_destination_history_limit` | `$max` | `50` | `Link_History::record_change()` — entries kept per link (oldest are dropped). |
| `kitgenix_affiliate_list_records_limit` | `$limit` | `5000` | `Affiliate_Link_Post_Type::list_link_records()` — caps records loaded by REST/CLI list/export/import-matching (the admin Links tab is unaffected; it uses SQL-level pagination via `WP_Query`). |
| `kitgenix_affiliate_redirect_no_cache` | `$send` | `true` | `Redirector::send_no_cache_headers()`. |
| `kitgenix_affiliate_rocket_cache_reject_uri` | `$patterns` | `['/{prefix}/(.*)$']` | `Redirector::exclude_from_wp_rocket()` — WP Rocket exclusion regexes for the redirect prefix. |
| `kitgenix_affiliate_network_patterns` | `$networks` | built-in list | `Content_Index::get_networks()` — `key => ['label' => …, 'hosts' => [regex, …], 'query' => [required query args]]`. |
| `kitgenix_affiliate_scan_post_types` | `$types` | `scan_post_types` setting | `Content_Index::get_post_types()`. |
| `kitgenix_affiliate_autolink_should_run` | `$should_run, $post` | main-query singular view of an enabled type | `Auto_Linker::filter_content()`. |
| `kitgenix_affiliate_autolink_excluded` | `$excluded, $post_id` | from `autolink_exclude_ids` | `Auto_Linker::is_post_excluded()`. |
| `kitgenix_affiliate_autolink_html` | `$html, $link_id, $text` | `<a href="{short_url}" class="kitgenix-affiliate-autolink" rel="…" data-kitgenix-affiliate-link="{id}">` | `Auto_Linker::build_anchor()`. |
| `kitgenix_affiliate_disclosure_phrases` | `$phrases` | `disclosure_phrases` setting | `Disclosure::get_phrases()`. |
| `kitgenix_affiliate_disclosure_html` | `$html, $style, $text` | rendered notice | `Disclosure::render()`. |
| `kitgenix_affiliate_disclosure_should_insert` | `$should_insert, $post, $content` | computed | `Disclosure::filter_content()`. |
| `kitgenix_affiliate_product_button_text` | `$text` | "Check price" | `Product_Display` default button label. |
| `kitgenix_affiliate_product_box_html` | `$html, $link_id, $product, $args` | rendered box | `Product_Display::render_box()`. |
| `kitgenix_affiliate_comparison_table_html` | `$html, $link_ids, $highlight_id` | rendered table | `Product_Display::render_table()`. |
| `kitgenix_affiliate_structured_data` | `$schema, $post, $link_ids` | Product/ItemList array | `Product_Display::build_schema_for_post()`; return a falsy value to output nothing. |
| `kitgenix_affiliate_schema_report_min_links` | `$min` | `3` | `Product_Display::get_missing_schema_report()`. |
| `kitgenix_affiliate_worklist_issue_types` | `$types` | `key => [label, weight]` | `Insights::get_issue_types()`. |
| `kitgenix_affiliate_post_traffic_estimate` | `$clicks, $post_id` | affiliate clicks from the post, last 30 days | `Insights::get_worklist()` — plug in analytics page views instead. |
| `kitgenix_affiliate_pre_visitor_country` | `null` | `null` | `Geo_Targeting::get_visitor_country()` — return a code to short-circuit. |
| `kitgenix_affiliate_visitor_country` | `$country, $source` | detected code or `''` | `Geo_Targeting::get_visitor_country()`. |
| `kitgenix_affiliate_trust_cloudflare_country` | `$trust, $remote_addr` | `false` (after the range/Turnstile checks) | `Geo_Targeting::can_trust_cloudflare_header()`. |
| `kitgenix_affiliate_cloudflare_ip_ranges` | `$ranges` | published Cloudflare IPv4/IPv6 ranges | `Geo_Targeting::get_cloudflare_ranges()`. |
| `kitgenix_affiliate_client_ip` | `$ip` | resolved client IP | `Geo_Targeting::get_client_ip()` (used for `.mmdb` lookups). |

### Custom actions the plugin fires

| Action | Args | Fired | Purpose |
|---|---|---|---|
| `kitgenix_affiliate_redirected` | `$post_id, $slug, $destination, $status` | `Redirector::maybe_redirect()`, immediately after click counting and just before `wp_safe_redirect()`/`exit` | Lets other code react to (or log/analyze) a completed redirect. |
| `kitgenix_affiliate_conversion_recorded` | `$link_id, $variant_key, $amount` | `Conversion_Tracking::handle_postback()` after a valid postback | Forward conversions elsewhere. |

## Shortcodes / Blocks / Widgets

Since 2.3.0 the plugin registers three **dynamic blocks** (server-rendered with `render_callback`; editor script `assets/js/product-blocks.js`, previews via `ServerSideRender`, link choice via `GET /links/picker`):

| Block | Attributes | Output |
|---|---|---|
| `kitgenix-affiliate/product-box` | `linkId`, `buttonText`, `showImage`, `showProsCons` | `Product_Display::render_box()` |
| `kitgenix-affiliate/comparison-table` | `linkIds`, `highlightId` | `Product_Display::render_table()` |
| `kitgenix-affiliate/disclosure` | `variant` (box/plain/italic; named `variant` to avoid the reserved `style` attribute) | `Disclosure::render()` |

Three **shortcodes** share the same renderers: `[kitgenix_affiliate_product id="123"]`, `[kitgenix_affiliate_comparison ids="12,15,18" highlight="15"]` and `[kitgenix_affiliate_disclosure]`.

One **Dashboard widget** (`kitgenix_affiliate_needs_attention`, "Affiliate links: needs attention", when the `dashboard_widget` setting is on, for users with the manage capability) summarises the worklist and link health.

It also registers one **rich-text format** in the block editor: `kitgenix-affiliate-link-manager/affiliate-link` (`assets/js/block-editor.js`). Its toolbar button (in the rich-text "More" menu) opens a modal that searches `GET /links/picker` and wraps the selection, or inserts the link name if nothing is selected, in:

```html
<a class="kitgenix-affiliate-link" href="{short_url}" rel="{link rel}[ noopener]" data-kitgenix-link-id="{id}" [target="_blank"]>…</a>
```

The `kitgenix-affiliate-link` class keeps it distinct from `core/link`, so the picker can later change or remove the link. The markup is plain HTML that passes `wp_kses_post`, so nothing extra is needed on the front end.

## Data Storage

### Custom database table

`{$wpdb->prefix}kitgenix_aff_click_stats` (created/upgraded via `dbDelta()` in `Analytics::install_table()`, tracked by option `kitgenix_affiliate_link_manager_analytics_db_version`, current schema version `1.1.1`):

```sql
CREATE TABLE {prefix}kitgenix_aff_click_stats (
    id               bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    link_id          bigint(20) unsigned NOT NULL,
    event_date       date NOT NULL,
    source_key       varchar(32)  NOT NULL DEFAULT 'direct',
    source_label     varchar(191) NOT NULL DEFAULT 'Direct',
    placement_key    varchar(32)  NOT NULL DEFAULT 'unassigned',
    placement_label  varchar(191) NOT NULL DEFAULT 'Unassigned',
    referrer_host    varchar(64)  NOT NULL DEFAULT '',
    clicks           bigint(20) unsigned NOT NULL DEFAULT 0,
    last_clicked_at  datetime NULL DEFAULT NULL,
    PRIMARY KEY  (id),
    UNIQUE KEY link_date_source_placement_referrer (link_id, event_date, source_key, placement_key, referrer_host),
    KEY link_id (link_id),
    KEY event_date (event_date),
    KEY source_key (source_key),
    KEY placement_key (placement_key),
    KEY referrer_host (referrer_host)
) {charset_collate};
```

Rows are upserted with `INSERT ... ON DUPLICATE KEY UPDATE clicks = clicks + 1` (one row per link/date/source/placement/referrer-host combination), so this table never stores per-visit records, IP addresses, cookies, or full user-agent/referrer strings — only aggregate daily counts.

`{$wpdb->prefix}kitgenix_aff_variant_stats` (2.3.0, `Variant_Stats::install_table()`, version option `kitgenix_affiliate_link_manager_variant_db_version` = `1.0.0`):

```sql
CREATE TABLE {prefix}kitgenix_aff_variant_stats (
    id           bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    link_id      bigint(20) unsigned NOT NULL,
    variant_key  char(12)       NOT NULL DEFAULT '',
    variant_url  varchar(2048)  NOT NULL DEFAULT '',
    event_date   date           NOT NULL,
    clicks       bigint(20) unsigned NOT NULL DEFAULT 0,
    conversions  bigint(20) unsigned NOT NULL DEFAULT 0,
    revenue      decimal(14,4)  NOT NULL DEFAULT 0,
    PRIMARY KEY  (id),
    UNIQUE KEY link_variant_date (link_id, variant_key, event_date),
    KEY link_id (link_id),
    KEY event_date (event_date)
) {charset_collate};
```

`{$wpdb->prefix}kitgenix_aff_post_clicks` (2.3.0, `Post_Click_Stats::install_table()`, version option `kitgenix_affiliate_link_manager_post_clicks_db_version` = `1.0.0`):

```sql
CREATE TABLE {prefix}kitgenix_aff_post_clicks (
    id          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    post_id     bigint(20) unsigned NOT NULL,
    link_id     bigint(20) unsigned NOT NULL,
    event_date  date NOT NULL,
    clicks      bigint(20) unsigned NOT NULL DEFAULT 0,
    PRIMARY KEY  (id),
    UNIQUE KEY post_link_date (post_id, link_id, event_date),
    KEY link_id (link_id),
    KEY event_date (event_date)
) {charset_collate};
```

Both are aggregate daily counters with no visitor data.

### Custom post type

`kitgenix_aff_link` (constant `Affiliate_Link_Post_Type::POST_TYPE`) — `public => false`, `show_ui => false`, `show_in_menu => false`, no rewrite, `exclude_from_search => true`, `supports => ['title']` only, `map_meta_cap => true`. Entirely managed through the plugin's own UI/API, never through the native `wp-admin/edit.php` screens.

### Taxonomies

- `kitgenix_aff_group` — hierarchical, non-public, no UI (`show_ui => false`). Code enforces "one primary group per link" convention even though the taxonomy itself would allow more (`wp_set_object_terms(..., false)` replaces rather than appends).
- `kitgenix_aff_tag` — flat, non-public, no UI. Many tags per link; bulk-add appends (`wp_set_object_terms(..., true)`).

### Postmeta keys (all on `kitgenix_aff_link` posts)

| Meta key | Constant | Type stored | Purpose |
|---|---|---|---|
| `_kitgenix_affiliate_destination_url` | `META_DESTINATION` | URL string | Primary destination. |
| `_kitgenix_affiliate_clicks` | `META_CLICKS` | int | Click counter. |
| `_kitgenix_affiliate_rel` | `META_REL` | string | `nofollow` / `sponsored` / `nofollow sponsored`. |
| `_kitgenix_affiliate_enabled` | `META_ENABLED` | `1`/`0` | Enabled flag (absent = enabled). |
| `_kitgenix_affiliate_campaign_note` | `META_CAMPAIGN_NOTE` | text | Free-text note. |
| `_kitgenix_affiliate_starts_at` | `META_STARTS_AT` | Unix timestamp (string) | Schedule start. |
| `_kitgenix_affiliate_expires_at` | `META_EXPIRES_AT` | Unix timestamp (string) | Schedule expiry. |
| `_kitgenix_affiliate_fallback_url` | `META_FALLBACK_URL` | URL string | Fallback destination. |
| `_kitgenix_affiliate_rotation_mode` | `META_ROTATION_MODE` | string | `none` / `sequential` / `random`. |
| `_kitgenix_affiliate_rotation_destinations` | `META_ROTATION_DESTINATIONS` | array of URL strings | Extra rotation pool URLs. |
| `_kitgenix_affiliate_health_status` | `Health_Checks::META_STATUS` | string | `unknown`/`healthy`/`warning`/`critical`. |
| `_kitgenix_affiliate_health_message` | `Health_Checks::META_MESSAGE` | text | Human-readable last result. |
| `_kitgenix_affiliate_health_checked_at` | `Health_Checks::META_CHECKED_AT` | Unix timestamp | Last check time. |
| `_kitgenix_affiliate_health_http_code` | `Health_Checks::META_HTTP_CODE` | int | Last observed HTTP status. |
| `_kitgenix_affiliate_health_final_url` | `Health_Checks::META_FINAL_URL` | URL string | URL reached after following redirects. |
| `_kitgenix_affiliate_health_redirect_hops` | `Health_Checks::META_REDIRECT_HOPS` | int | Redirect hop count observed. |
| `_kitgenix_affiliate_health_code` | `Health_Checks::META_CODE` | string | Structured event-log code for the last result. |
| `_kitgenix_affiliate_destination_history` | `Link_History::META_HISTORY` | array of `{id, time, user_id, source, from, to}` (oldest first, capped at 50) | Destination change history. An empty `from` marks the entry recorded at creation. Removed with the post. `source` gains `scanner` in 2.3.0. |
| `_kitgenix_affiliate_rotation_weights` | `META_ROTATION_WEIGHTS` | array URL → int (0–100), primary under a reserved key | Weighted rotation (2.3.0). |
| `_kitgenix_affiliate_geo_rules` | `META_GEO_RULES` | array of `{match, values, url}` (max 25) | Geo/device/OS rules (2.3.0). |
| `_kitgenix_affiliate_click_id_param` | `META_CLICK_ID_PARAM` | string matching `^[A-Za-z0-9_\-\[\]]{1,40}$` | Sub-ID parameter for conversion references (2.3.0). |
| `_kitgenix_affiliate_keywords` | `META_KEYWORDS` | array of strings | Auto-link keywords (2.3.0). |
| `_kitgenix_affiliate_product` | `Product_Display::META_PRODUCT` | array (title, description, price, currency, rating, image_id, image_url, button_text, badge, pros, cons, specs, fetched_at, source_url) | Product details (2.3.0). |

Post meta on **content** posts (any scanned post type, 2.3.0):

| Meta key | Purpose |
|---|---|
| `_kitgenix_aff_index` | The post's link index (`version`, `indexed_at`, `link_ids`, `autolink_ids`, `product_ids`, `missing_slugs`, `raw` URL → network, `has_disclosure`, `has_product`, `has_schema`). |
| `_kitgenix_aff_has_links` | `1` when the post has managed or raw affiliate links (used for fast `meta_query` lookups). |
| `_kitgenix_aff_raw_count` | Number of raw affiliate URLs in the post. |

WooCommerce order meta (only with `woo_attribution`): `_kitgenix_affiliate_ref`, `_kitgenix_affiliate_conversion_recorded`.

### Options

| Option name | Autoload | Purpose |
|---|---|---|
| `kitgenix_affiliate_link_manager_settings` | default | The single settings array (`prefix`, `redirect_status`, `links_per_page`, `delete_data_on_uninstall`, `health_check_frequency`, `health_check_timeout`). |
| `kitgenix_affiliate_link_manager_total_clicks` | `false` | Cached sum of all published links' click counts. |
| `kitgenix_affiliate_link_manager_analytics_db_version` | default | Tracks the click-stats table schema version for `dbDelta()` upgrades. |
| `kitgenix_affiliate_link_manager_health_summary` | `false` | Site-wide health rollup: `checked_at`, `total`, `unknown`/`healthy`/`warning`/`critical` counts, up to 5 `issues`. |
| `kitgenix_affiliate_link_manager_health_cursor` | `false` | Offset cursor for the batched cron health check (`Health_Checks::BATCH_SIZE = 10` per run). |
| `kitgenix_affiliate_link_manager_event_log` | `false` | The capped (100-entry) activity log array. |
| `kitgenix_affiliate_link_manager_log_retention_days` | default | 7 / 14 / 30 (default 30). |
| `kitgenix_affiliate_link_manager_variant_db_version`, `kitgenix_affiliate_link_manager_post_clicks_db_version` | `false` | Schema versions of the 2.3.0 tables. |
| `kitgenix_affiliate_link_manager_health_trend` | `false` | Daily `{healthy, warning, critical, unknown, total}` snapshots, last 180 days. |
| `kitgenix_affiliate_link_manager_scan_cursor`, `kitgenix_affiliate_link_manager_scan_status` | `false` | Background scan position and status/progress. |
| `kitgenix_affiliate_link_manager_conversions` | `false` | Last 50 conversion batches (for Recent Conversions and undo). |
| `kitgenix_affiliate_link_manager_keyword_map` | `false` | Cached keyword → link map for auto-linking. |
| `kitgenix_affiliate_link_manager_postback_token` | `false` | 32-character secret for `/postback`. |

The settings option also holds the 2.3.0 keys listed in the Settings-tab table above.

### Transients

| Transient | TTL | Purpose |
|---|---|---|
| `kitgenix_affiliate_link_manager_do_rewrite_flush` | 2 minutes | Fallback flag to flush rewrites on the next `init` after activation. |
| `kitgenix_affiliate_link_manager_do_activation_redirect` | 30 seconds | Triggers the post-activation redirect to the settings page. |
| `kitgenix_affiliate_link_manager_overview_snapshot` | 5 minutes (`Analytics::OVERVIEW_CACHE_TTL`) | Caches the site-wide analytics snapshot; explicitly cleared on every click record / analytics reset. |
| `kitgenix_affiliate_link_manager_worklist` | 1 hour | Cached Insights worklist; cleared when links or content change. |
| `kitgenix_hub_wporg_active_installs_v1`, `kitgenix_hub_wporg_ratings_v1`, `kitgenix_hub_wporg_media_v1` | 1 day (`DAY_IN_SECONDS`) | Cache WordPress.org `plugins_api()` lookups used by the shared Hub page. |

### Object cache

`Redirector::maybe_redirect()` caches successful slug→post-ID lookups in the `kitgenix_affiliate_link_manager` cache group under key `slug_map:{slug}`, TTL `10 * MINUTE_IN_SECONDS` by default (filterable). The cache entry is explicitly purged (`purge_redirect_cache_for_slug()`) whenever a link's slug changes, is saved, or `set_enabled()` is called — but note the *resolved destination itself is never cached*, only the slug→ID mapping, so schedule/rotation state is always evaluated live.

## AJAX / REST Endpoints

**No `admin-ajax.php` handlers exist** (`wp_ajax_*` is never registered) — all admin state-changing actions go through `admin-post.php` (see Hooks Reference table above), and all programmatic access goes through the REST API below.

### REST API — namespace `kitgenix-affiliate-link-manager/v1`

All routes except `/links/picker` and `/postback` share the same permission callback, `Rest_API::permission_callback()`, which requires `current_user_can()` the manage capability (`manage_woocommerce` if WooCommerce is active else `manage_options`, filterable via `kitgenix_affiliate_manage_capability`) and otherwise returns a `WP_Error` with `rest_authorization_required_code()` (typically 401/403). There is no anonymous/public REST access.

| Route | Method | Callback | Notes |
|---|---|---|---|
| `/links` | GET | `list_links` | Query params: `search`, `group`, `tag`, `enabled`, `orderby`, `order`, `per_page` (1–200, default 50), `page`. Response: `{items, pagination:{page, per_page, total_items, total_pages}}` plus `X-WP-Total`/`X-WP-TotalPages` headers. |
| `/links` | POST | `create_link` | Body params map 1:1 to link fields (`title`, `slug`, `destination_url`, `starts_at`, `expires_at`, `fallback_url`, `rotation_mode`, `rotation_destinations`/`rotation_urls`, `group_name`/`group`, `tag_names`/`tags`, `campaign_note`, `rel`, `enabled`, `clicks`). Returns 201 + the full link record, or a 400 `WP_Error` from validation. |
| `/links/export` | GET | `export_links` | Same filters as `/links`. Returns `{exported, headers, rows}` (flattened export rows, same shape as CSV/WP-CLI export). |
| `/links/import` | POST | `import_links` | Body: `{links: [...], match_existing: 'slug'|'id'|'none'}`. Returns `Affiliate_Link_Post_Type::import_links()`'s result: `{created, updated, failed, skipped, results}`. |
| `/links/{id}` | GET | `get_link` | 404 `WP_Error` if not found. |
| `/links/{id}` | PUT, PATCH | `update_link` | Partial update — only supplied params are changed (unset fields default to the link's current stored values). |
| `/links/{id}` | DELETE | `delete_link` | Trashes the post. Returns `{deleted: true, id}`. |
| `/links/{id}/disable` | POST | `disable_link` | Sets enabled = false. |
| `/links/{id}/enable` | POST | `enable_link` | Sets enabled = true. |
| `/links/{id}/duplicate` | POST | `duplicate_link` | Returns 201 + the new link record. |
| `/links/{id}/reset-clicks` | POST | `reset_link_clicks` | Zeroes clicks and per-link analytics. |
| `/links/{id}/check-health` | POST | `check_link_health` | Runs `Health_Checks::run_single_check()` synchronously, then returns the updated record. |
| `/links/{id}/history` | GET | `get_link_history` | Returns `{id, destination_url, items}`. Items are newest first: `{id, changed_at, user_id, user_name, source, from, to, restore_target, can_restore}`. |
| `/links/{id}/history/{entry}/restore` | POST | `restore_link_destination` | Restores the entry's `from` address (or `to` for the creation entry). Records a new `restore` history entry and a Log tab event, then returns the updated record. Returns 404 for an unknown entry. |
| `/links/{id}/variants` | GET | `get_link_variants` | 2.3.0. Per-destination clicks/conversions/revenue (90 days) and the verdict. |
| `/links/{id}/product/fetch` | POST | `fetch_link_product` | 2.3.0. Snapshot the destination page into the product details. Params: `overwrite`, `sideload`. |
| `/content/scan` | GET, POST | `get_content_scan` / `start_content_scan` | 2.3.0. Scan status + summary / start a scan (POST runs a short first batch in-request). |
| `/content/raw-links` | GET | `get_raw_links` | 2.3.0. Raw affiliate URLs with network, posts, proposed name and existing match. |
| `/content/convert` | POST | `convert_raw_links` | 2.3.0. Body `{urls: [...], names: {url: name}}`; returns the batch. |
| `/content/conversions` | GET | `get_conversion_batches` | 2.3.0. Recent batches. |
| `/content/conversions/{batch}/undo` | POST | `undo_conversion_batch` | 2.3.0. Undo a batch; 4xx `WP_Error` if unknown or already undone. |
| `/insights/worklist` | GET | `get_worklist` | 2.3.0. Ranked posts with issues and scores. |
| `/insights/compliance` | GET | `get_compliance` | 2.3.0. Every post with affiliate links and its disclosure status (`missing`/`auto`/`present`). |
| `/insights/structured-data` | GET | `get_structured_data_report` | 2.3.0. Posts with 3+ links and no product markup. |
| `/insights/health-trend` | GET | `get_health_trend` | 2.3.0. Daily trend snapshots. |
| `/postback` | GET, POST | `Conversion_Tracking::handle_postback` | 2.3.0. **Public, token-authenticated.** Params `token`, `ref`, optional `amount`, `pixel`. 403 for a bad token, 404 for an unknown reference; `{recorded}` or a 1×1 GIF. |
| `/links/picker` | GET | `picker_search` | **Different permission:** `picker_permission_callback()` requires `edit_posts` (filterable via `kitgenix_affiliate_picker_capability`). `search` matches title/slug; returns up to 20 `{id, title, slug, short_url, rel, redirect_state, group_name}`. Never includes destination URLs. |

Since 2.3.0, `PUT`/`PATCH /links/{id}` only touches the fields present in the request (including the new `primary_weight`, `rotation_weights`, `geo_rules`, `click_id_param`, `keywords` and a partially-mergeable `product` object), and create accepts the same fields.

A link record (returned by most endpoints) includes: `id`, `title`, `slug`, `short_url`, `destination_url`, `starts_at`, `expires_at`, `fallback_url`, `rotation_mode`, `rotation_destinations`, `rotation_weights`, `primary_weight`, `geo_rules`, `click_id_param`, `keywords`, `product`, `redirect_state`, `health_status`, `health_message`, `health_checked_at`, `health_http_code`, `health_final_url`, `health_redirect_hops`, `clicks_last_7_days`, `clicks_last_30_days`, `timeline_14_days`, `top_sources_30_days`, `top_placements_30_days`, `top_referrers_30_days`, `clicks`, `rel`, `enabled`, `group_name`, `group_slug`, `tag_names`, `tag_slugs`, `campaign_note`, `created`, `modified`.

## Cron / Scheduled Events

| Hook | Schedule | Registered by | Purpose |
|---|---|---|---|
| `kitgenix_affiliate_run_health_checks` | User-configurable: `kitgenix_affiliate_thirty_minutes` (custom, 30 min) / `hourly` / `twicedaily` / `daily` (default `hourly`) | `Health_Checks::maybe_schedule_health_checks()` on `init` | Batched health check — processes `BATCH_SIZE = 10` links per run using a persisted offset cursor (`kitgenix_affiliate_link_manager_health_cursor` option), wrapping back to 0 once it reaches the end, then rebuilds the site-wide summary. Re-scheduled automatically (old hook cleared, new one set) if the frequency setting changes. |
| `kitgenix_affiliate_run_health_checks_once` | Single event, ~1 minute after first activation if no summary exists yet | `Health_Checks::maybe_schedule_health_checks()` | One-time "prime the pump" check so a fresh install has health data quickly instead of waiting for the first full hourly/daily cycle. Shares the same handler as the recurring hook. |
| `kitgenix_affiliate_link_manager_prune_event_log` | `daily` | `Event_Log::maybe_schedule_prune()` on `init` | Removes log entries older than the configured retention window (7/14/30 days) even on a quiet site with no new events to trigger the inline prune-on-write check. |

| `kitgenix_affiliate_content_scan` | Single events, re-queued until the scan completes | `Content_Index::start_scan()` | Index the next batch of 50 posts (time-budgeted). If WP-Cron is not running, `maybe_continue_stalled_scan()` advances a stalled scan when the Content or Insights tab is opened. |
| `kitgenix_affiliate_content_rescan_weekly` | `weekly` | `Content_Index::maybe_schedule_weekly()` on `init` | Start a full re-scan. |
| `kitgenix_affiliate_send_digest` | `daily` / `weekly` per `digest_frequency` (unscheduled when `off`) | `Insights::maybe_schedule_digest()` on `init` | Email the content-health digest. |

`Health_Checks::clear_scheduled_health_checks()`, `Event_Log::clear_scheduled_prune()`, `Content_Index::clear_scheduled()` and `Insights::clear_scheduled()` are all called on `register_deactivation_hook`, so no cron jobs are left dangling after deactivation.

## Frontend Behavior

Before 2.3.0 the only front-end behaviour was the redirect. 2.3.0 adds opt-in output (see the Features section): auto-links and disclosures on `the_content`, product boxes/comparison tables/disclosures from blocks or shortcodes, and JSON-LD on `wp_head`. The `kitgenix-affiliate-frontend` stylesheet (`assets/css/frontend.css`) is registered on every page but only enqueued when one of those elements renders.

The redirect itself:

- On every request, `Redirector::maybe_redirect()` runs on `template_redirect` and checks the `kitgenix_affiliate_slug` query var (populated by the rewrite rule `^{prefix}/([^/]+)/?$`). If absent, the function returns immediately (no-op for all normal page requests).
- If present: the slug is sanitized (`sanitize_title()`), looked up (object-cache-first, then `get_page_by_path()`), and the redirect destination is resolved via `Affiliate_Link_Post_Type::resolve_redirect_destination()` (which accounts for enabled state, schedule window, and rotation).
- A `disabled` state or an unresolvable/invalid destination renders a genuine 404 (`status_header(404)`, `nocache_headers()`, includes the theme's 404 template if one exists, else echoes `"404 Not Found"`).
- Geo/device rules are evaluated inside `resolve_redirect_destination()` before rotation. If the link has a click ID parameter and the redirect is not using the fallback, the destination is decorated with the click reference *before* the `kitgenix_affiliate_destination_url` filter runs.
- Otherwise, the click is counted (`increment_clicks()` — this always happens, even for scheduled/expired/fallback redirects, since it's tied to the *link*, not the specific destination reached), the `kitgenix_affiliate_redirected` action fires, the destination's host is temporarily whitelisted into `allowed_redirect_hosts` for that one request, and `wp_safe_redirect($destination, $status)` is issued with `exit`.
- After counting, `Redirector::record_attribution()` records a per-destination click in `Variant_Stats` (only when the link has more than one possible destination, a click ID parameter, or an internal Woo destination), a per-referring-post click in `Post_Click_Stats`, and, with `woo_attribution`, sets the attribution cookie for internal destinations. Fallback redirects are not attributed.
- Admin CSS/JS never ships to the front end — `Settings_UI::enqueue_assets()` only fires on the plugin's own admin page hook.

## Assets

### CSS

| File | Enqueued on | Purpose |
|---|---|---|
| `assets/css/kitgenix-admin-ui.css` (~2,800 lines) | Every wp-admin page load (registered priority 5), enqueued on the plugin's own screen and the Hub screen | Shared Kitgenix design system: CSS custom properties (brand colors, spacing/radius scale, Manrope/Inter via Google Fonts `@import`), topbar, cards, settings rows, tables, toggles, modals, toasts, collapsible panels, pagination. Deliberately kept byte-identical across all Kitgenix plugins. |
| `assets/css/admin.css` (~320 lines) | Plugin's own settings page only | Plugin-specific layout: links grid, campaign-view pills, health-trend chart, product-detail fields, and other Affiliate-Link-Manager-specific tweaks layered on top of the shared design system. |
| `assets/css/frontend.css` (~290 lines) | Front end, only when a disclosure, product box or comparison table renders (handle `kitgenix-affiliate-frontend`); also the block `style` in the editor | Disclosure, product box and comparison table styles. Uses CSS custom properties so themes can override colours. |
| `assets/css/kitgenix-hub.css` (~420 lines) | Only when `$_GET['page'] === 'kitgenix'` (the shared Hub page) | Plugin-discovery grid styling for the Hub page. |
| `assets/css/block-editor.css` | Block editor only (`enqueue_block_editor_assets`, users with the picker capability) | Styles for the affiliate link picker modal. |

### JavaScript

| File | Enqueued on | Purpose |
|---|---|---|
| `assets/js/kitgenix-admin-tabs.js` (~500 lines) | Plugin's own settings page | Shared topbar/tab controller: tab switching (URL hash + `?tab=` sync), in-page search filtering the active tab's content ("/" or Cmd/Ctrl+K shortcut), mobile hamburger + dropdown menus, light/dark theme toggle (persisted to `localStorage`), moving WordPress admin notices above the custom topbar, and measuring the sticky topbar's real height for CSS (`--kitgenix-sticky-offset`). No dependencies declared. |
| `assets/js/kitgenix-admin-components.js` (~590 lines) | Plugin's own settings page, dependency of `admin.js` | Shared reusable component controller: toast notifications, modal open/close with a Tab/Shift+Tab focus trap and return-focus behaviour, collapsible/accordion cards, a generic copy-to-clipboard handler (`data-kitgenix-copy`), live client-side table search (`data-kitgenix-table-search`), and opt-in client-side table pagination (`data-kitgenix-table-paginate="N"`). Exposes `window.KitgenixAdminUI`. |
| `assets/js/admin.js` (~540 lines) | Plugin's own settings page, depends on `kitgenix-admin-components` (plus `wp_enqueue_media()` for the product image picker) | Plugin-specific behaviour: auto-slug-from-title (until the user types in the slug field manually), inline client-side validation of slug/destination-URL fields on both the main form and the modal form, filling the Edit modal from a row's `data-*` attributes on click (generic `data-kitgenix-fill` mapping for the 2.3.0 fields), copy-to-clipboard for short URLs (`data-kitgenix-copy-text`), bulk-action value-input show/hide, "select all" checkbox wiring, notice dismiss-button handling, the media-library image picker, and navigation to lazy tabs. |
| `assets/js/product-blocks.js` (~270 lines) | Block editor (registered as `kitgenix-affiliate-product-blocks`, attached as the blocks' `editor_script`). Deps: `wp-blocks`, `wp-element`, `wp-components`, `wp-block-editor`, `wp-server-side-render`, `wp-api-fetch`, `wp-i18n` | Product Box, Comparison Table and Disclosure block editors with a link search over `GET /links/picker` and live `ServerSideRender` previews. Plain ES5, no build step. |
| `assets/js/block-editor.js` | Block editor only (`enqueue_block_editor_assets`, users with the picker capability). Deps: `wp-api-fetch`, `wp-block-editor`, `wp-components`, `wp-element`, `wp-i18n`, `wp-rich-text`, `wp-url` | Registers the `kitgenix-affiliate-link-manager/affiliate-link` rich-text format and its searchable picker modal. Plain ES5 using `wp.element.createElement`, so no build step is needed. |

All three plugin-owned scripts/styles are cache-busted with `filemtime()` of the actual file (falling back to the plugin version constant if the file can't be stat'd).

## Internationalization

- **Text domain:** `kitgenix-affiliate-link-manager`, **Domain Path:** `/languages` (declared in the plugin header).
- No explicit `load_plugin_textdomain()` call was found in the codebase — as of WordPress 4.6+, translations for plugins hosted on WordPress.org are loaded automatically from translate.wordpress.org for the declared text domain, so this is consistent with the plugin's `Plugin URI` pointing at wordpress.org.
- `languages/kitgenix-affiliate-link-manager.pot` is present (generated by `wp i18n make-pot` / WP-CLI 2.12.0, `POT-Creation-Date: 2026-12-07`, `Project-Id-Version: ... 2.3.0`, 823 strings), in sync with the current code, including the strings in `block-editor.js` and `product-blocks.js`. Both scripts call `wp_set_script_translations()` and use the literal text domain in every `__()` call (a variable domain cannot be extracted, which kept the 2.2.0 picker untranslatable). **No `.po` or `.mo` files ship in the plugin** — translations are expected to come from WordPress.org's translation platform once the plugin is approved/updated there.
- All user-facing strings are wrapped in `__()`/`_e()`/`esc_html__()`/`_n()`/`_x()` etc. with the correct text domain throughout; translator comments (`/* translators: ... */`) are present ahead of every `sprintf()` with placeholders.

## Security

- **Capability checks.** The base capability is `manage_options`, widened to `manage_woocommerce` when WooCommerce is active (so WooCommerce Shop Managers, who don't have `manage_options`, can still manage links) — computed by `get_manage_capability()` in both `Rest_API` and `Settings_UI`, and filterable via `kitgenix_affiliate_manage_capability`. Every `admin_post_*` handler starts with `self::user_can_manage_links()` (`wp_die()` with "Forbidden" if not authorized), every REST route shares `Rest_API::permission_callback()`, and the top-level Hub page (`kitgenix_render_admin_page()`) checks `current_user_can('manage_options') || (WooCommerce && manage_woocommerce)`.
- **Nonces.** Every state-changing `admin_post_*` handler verifies a nonce before doing anything. The 2.3.0 `Feature_UI` handlers (`kitgenix_affiliate_content_scan`, `_content_convert`, `_content_undo`, `_send_digest`, `_regenerate_postback_token`, `_product_fetch`, `_reset_variant_stats`) check the capability and a `nonce` parameter created with the action name. The original handlers are `kitgenix_affiliate_link_save`, `kitgenix_affiliate_link_delete`, `kitgenix_affiliate_link_duplicate`, `kitgenix_affiliate_link_reset_clicks`, `kitgenix_affiliate_link_bulk`, `kitgenix_affiliate_link_check_health`, `kitgenix_affiliate_run_health_checks_now`, `kitgenix_affiliate_link_import`, `kitgenix_affiliate_link_manager_clear_event_log`, `kitgenix_affiliate_link_manager_save_log_retention`. A missing or failed nonce is both `wp_die()`'d *and* recorded to the event log via `log_nonce_invalid()` (categorized as a likely false-positive "cached-or-expired-page" event rather than an attack, since expired admin-page nonces are far more common than actual CSRF attempts). The Settings tab additionally layers a custom nonce (`kitgenix_affiliate_link_manager_settings_nonce`) on top of the native Settings API nonce, checked inside the `sanitize_callback` itself (`Admin_Options::sanitize()`) — carefully scoped to only reject requests that *do* include that field and fail verification, so that non-form `update_option()` calls (WP-CLI `option update`, another integration) aren't silently discarded.
- **Sanitization.** Consistent use of `sanitize_text_field()`, `sanitize_textarea_field()`, `sanitize_title()`/`sanitize_title_with_dashes()`, `sanitize_key()`, `esc_url_raw()`, `absint()`/`(int)` casts, and `wp_unslash()` before sanitizing `$_POST`/`$_GET`/`$_FILES` input. Destination/fallback/rotation URLs are additionally validated with `wp_http_validate_url()` before being accepted. Non-BMP characters (emoji) are stripped from titles pre-insert to avoid non-utf8mb4 database insert failures, with a friendly error message (`kitgenix_affiliate_db_charset`) if the database still rejects the write.
- **Escaping.** Consistent `esc_html()`/`esc_html__()`/`esc_attr()`/`esc_attr__()`/`esc_url()`/`esc_js()`/`esc_textarea()` on all dynamic output; `wp_kses()`/`wp_kses_post()` used for the few places composed HTML strings are echoed (Hub card badges/actions, pagination links, health-summary issue links). Raw `echo` of trusted static SVG icon markup is explicitly `phpcs:ignore`d with a comment explaining it contains no user input.
- **CSV export hardening.** `neutralize_csv_formula()` (duplicated identically in both `CLI_Command` and `Settings_UI`) prefixes any field beginning with `=`, `+`, `-`, `@`, a tab, or a carriage return with a literal apostrophe before writing it to CSV, preventing formula/DDE injection in Excel/Google Sheets when an export is later opened — notably protecting against a lower-privileged user (e.g. a Shop Manager) planting a malicious formula in a Name/Group/Tag/Note field that a higher-privileged admin later opens in a spreadsheet.
- **SSRF protections.** Health checks pass `reject_unsafe_urls => true` to `wp_remote_head()`/`wp_remote_get()` (WordPress's own private/loopback-address protection), classify that specific rejection as `health_check_blocked` (not a "dead link"), cap `limit_response_size` to 1024 bytes, and manually cap redirect-following at 5 hops (`redirection => 0` passed to the HTTP API, hops followed in a PHP loop) rather than trusting an unbounded automatic follow.
- **Open-redirect consideration.** The actual visitor-facing redirect in `Redirector::maybe_redirect()` deliberately does **not** rely on `wp_validate_redirect()`'s default same-site restriction — since sending visitors to external affiliate destinations is the entire point of the plugin, the destination's host is added to `allowed_redirect_hosts` for that single request just before calling `wp_safe_redirect()`. This is a legitimate design choice for this feature (destinations are always administrator/authorized-user-supplied, never visitor-supplied), but is worth flagging explicitly since it is the one place the plugin intentionally relaxes a WordPress core safety default.
- **File upload validation (import).** The CSV/JSON import handler checks `$_FILES` error codes, `is_uploaded_file()`, and restricts the accepted extension to `csv`/`json` before parsing.
- **Public postback route (2.3.0).** `/postback` is the only unauthenticated route. It requires the 32-character token (compared with `hash_equals()`), only accepts references that parse as `kalm{id}x{12 hex}` for an existing link, and can only increment aggregate conversion/revenue counters. The token is shown only to managers and can be rotated.
- **Product snapshot fetch (2.3.0).** Admin-initiated only. It uses `wp_safe_remote_get()` (which rejects private/loopback addresses) with a 1 MB `limit_response_size`. Parsed values are sanitised like manual input, image/source URLs are restricted to http(s) via `esc_url_raw()`, and sideloading requires `upload_files`.
- **Content rewriting (2.3.0).** Conversion only replaces exact `href` values of the selected URLs, saves a revision before writing, and records every batch for undo. Front-end auto-linking and disclosures never write to the database.
- **Geo detection (2.3.0).** A visitor cannot choose their own country: `CF-IPCountry` is ignored unless the connection comes from a Cloudflare range (or a trusted proxy configured in Kitgenix Turnstile). The `.mmdb` path setting must end in `.mmdb` and may not contain `..`.
- **Output.** Product/table/disclosure markup is escaped per field; JSON-LD is encoded with `JSON_HEX_TAG | JSON_HEX_AMP` so content cannot close the `<script>` element.
- **Direct DB queries.** All direct `$wpdb` queries (click recording/reset, analytics aggregation, atomic click increment) use `$wpdb->prepare()` with placeholders for values; the plugin-owned table name is passed through `esc_sql()` before interpolation into the SQL string (table names can't be parameterized via `%s`), each instance carrying an explanatory `phpcs:ignore` comment.

## Uninstall / Cleanup

### On deactivation (`register_deactivation_hook`)

- Clears both health-check cron hooks, the event-log prune cron hook, the content-scan/re-scan cron hooks and the digest cron hook.
- `flush_rewrite_rules()`.
- Deletes the activation-redirect transient.
- **No data is deleted.** Links, settings, logs, and analytics all survive a deactivate/reactivate cycle.

### On uninstall (`uninstall.php`, only runs when the plugin is deleted through wp-admin/WP-CLI, guarded by `defined('WP_UNINSTALL_PLUGIN')`)

Uninstall is **conservative by design** and split into two independently-gated phases:

1. **Link/analytics data deletion — opt-in only.** Checks the `delete_data_on_uninstall` flag inside the `kitgenix_affiliate_link_manager_settings` option (checking both the per-site option and, defensively, the network-wide `get_site_option()` in case a multisite admin set it there directly). Only if that flag is truthy: every `kitgenix_aff_link` post is permanently deleted in batches of 100 (`wp_delete_post($id, true)` — force-delete, bypassing Trash, which also removes product details and other link meta) and the `{prefix}kitgenix_aff_click_stats`, `{prefix}kitgenix_aff_variant_stats` and `{prefix}kitgenix_aff_post_clicks` tables are dropped, along with the two 2.3.0 table-version options, the postback token and the conversion batches. On multisite, this runs once per subsite via `switch_to_blog()`/`restore_current_blog()`.
2. **Plugin-owned settings/log/transient cleanup — always runs**, independent of the data-deletion flag, and — critically — **per-site on multisite** (looping every blog ID) rather than only the site `uninstall.php` happens to execute in, so no subsite is left with orphaned `wp_options` rows. Deletes options `kitgenix_affiliate_link_manager_settings`, `kitgenix_affiliate_link_manager_total_clicks`, `kitgenix_affiliate_link_manager_analytics_db_version`, `kitgenix_affiliate_link_manager_health_summary`, `kitgenix_affiliate_link_manager_health_cursor`, `kitgenix_affiliate_link_manager_event_log`, `kitgenix_affiliate_link_manager_log_retention_days`, and transients `kitgenix_affiliate_link_manager_do_activation_redirect`, `kitgenix_affiliate_link_manager_do_rewrite_flush`, `kitgenix_affiliate_link_manager_overview_snapshot`. Since 2.3.0 it also deletes `kitgenix_affiliate_link_manager_health_trend`, `_scan_cursor`, `_scan_status`, `_keyword_map`, the `_worklist` transient, the content-index post meta (`_kitgenix_aff_index`, `_kitgenix_aff_has_links`, `_kitgenix_aff_raw_count` via `delete_post_meta_by_key()`), and clears the content-scan and digest cron hooks. Post content is never modified on uninstall: URLs converted to short links stay converted, and WooCommerce order meta and sideloaded product images are left in place.
3. As a final defensive step, `delete_site_option()` is called for `kitgenix_affiliate_link_manager_settings`, `kitgenix_affiliate_link_manager_analytics_db_version`, `kitgenix_affiliate_link_manager_health_summary`, `kitgenix_affiliate_link_manager_health_cursor` — the plugin never writes these via `update_site_option()` itself, but this cleans them up in case a network admin ever set them directly (e.g. via WP-CLI).

The default (flag off) leaves affiliate link posts, their metadata/terms, and the click-stats table fully intact after uninstall — so reinstalling the plugin restores full history. The `readme.txt` documents this behaviour accurately under its "Uninstall" and FAQ sections.

## Known Limitations / TODOs

No literal `TODO`/`FIXME` code comments were found anywhere in the codebase. The following are gaps or notable design choices observed while reading the code, not flagged by the developers themselves:

- **Sequential rotation is stateless/deterministic**, computed as `click_count % pool_size` rather than a persisted rotation pointer. This means concurrent/simultaneous requests can land on the same destination more often than a true round-robin would, and adding/removing a rotation destination immediately reshuffles which clicks map to which pool index (no attempt at stability across pool-size changes).
- **No REST/CLI schema/argument validation via `register_rest_route`'s `args`.** All REST routes register with no `args` schema (no type/sanitize/validate callbacks declared at the route level) — validation happens entirely inside `Affiliate_Link_Post_Type::upsert_link()`, which is thorough, but means malformed REST requests don't get WordPress's standard REST argument-validation error responses; they instead surface as whatever `WP_Error` `upsert_link()` produces (still mapped to HTTP 400, so behavior is reasonable, just not using the schema-based REST convention).
- **CSV import tolerates ragged rows** (pads/truncates to the header's column count) rather than rejecting a malformed file outright — a deliberate trade-off documented in code comments (avoids a fatal on a hand-edited CSV with a stray comma) but means a badly malformed row could silently import with misaligned/blank fields instead of failing loudly.
- **The two `neutralize_csv_formula()`/`build_csv_row()` implementations are duplicated** verbatim between `Core\CLI_Command` and `Admin\Settings_UI` rather than factored into a shared helper (e.g. on `Affiliate_Link_Post_Type`) — a maintenance point where the two copies could drift.
- **No REST rate limiting or brute-force protection** beyond standard WordPress authentication/capability checks — acceptable for an authenticated management API but worth noting for very large, automated import/export workflows.
- **Object cache for slug lookups has no cross-request invalidation guarantee on non-persistent-cache sites** — `wp_cache_*` calls silently no-op to a per-request array cache when no persistent object cache plugin is installed, so the "TTL"/staleness concern only actually matters on sites running Redis/Memcached, but this isn't called out anywhere in the code or docs.
- **Converted content depends on the plugin.** After a bulk conversion, posts link to `/{prefix}/{slug}/`. If the plugin is removed, those links 404 unless the batch was undone first (undo keeps only the last 50 batches).
- **Schema duplicate detection is content-only.** JSON-LD is skipped when the post content already contains Product/Review/ItemList markup, but schema printed into `<head>` by SEO plugins (Yoast, Rank Math, …) is not detected, so a site could output two Product nodes if both are enabled for the same post.
- **Snapshot fetches can be blocked.** Large merchants (Amazon in particular) often refuse or captcha server-side requests; the fetch then fails cleanly and details must be entered by hand.
- **Background work relies on WP-Cron.** Scans, the weekly re-scan and the digest run on WP-Cron. A stalled scan resumes when an admin opens the Content/Insights tab, but the digest is only sent when cron runs.
- **Reports cap at 2,000 posts** (`Content_Index::MAX_POSTS_PER_REPORT`) per query to keep admin pages bounded on very large sites.
- **Referring-post attribution uses the `Referer` header**, so clicks from browsers/policies that strip it (or from AMP caches) are not attributed to a post; they still count in all other analytics.
- **Health-check timeout filter vs. setting overlap.** `kitgenix_affiliate_health_check_timeout` is still applied via `apply_filters()` even though a UI setting (`health_check_timeout`) was added in 2.0.0 specifically to replace the old "developer-only filter default" (per the changelog) — the filter now wraps the *setting's* value rather than a hardcoded default, so a site using the filter to force a fixed timeout will silently override the admin-configured setting; this is functionally fine but could confuse an admin who changes the setting and sees no effect if a filter is also active.
