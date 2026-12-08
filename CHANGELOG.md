# Changelog

## 2.3.0 – 8 December 2026

- **New:** Content scanner. A new Content tab indexes published posts and pages in the background and lists every raw affiliate URL that isn't a managed link yet. It recognises Amazon (tagged and short links), Awin, CJ, ShareASale, Impact, Rakuten, ClickBank and eBay Partner Network, plus your own host patterns. Posts are re-indexed on save and the site is re-scanned weekly.
- **New:** Bulk converter with undo. Select raw URLs, review the suggested names, and convert them into managed links (reusing an existing link with the same destination). The plugin then rewrites the URLs in every post that uses them and saves a revision of each post. Each batch appears under Recent Conversions with a one-click Undo, which restores the original URLs and trashes any created link that hasn't been clicked.
- **New:** Keyword auto-linking. Add keywords to a link and their first mentions in posts link to it when the page is shown. Stored content is never changed. Limits per post and per keyword are configurable, along with post types, exclusions, case sensitivity and new-tab behaviour. Headings, existing links, code, buttons and elements marked `data-kitgenix-noautolink` are skipped.
- **New:** Automatic affiliate disclosures. Add your disclosure at the top, bottom or both ends of posts that contain managed links, in a box, plain or italic style. Posts that already have a disclosure (shortcode, block or a matching phrase) are skipped. Includes an Affiliate Disclosure block, a `[kitgenix_affiliate_disclosure]` shortcode, and a compliance report (missing / auto-added / present) on the Content tab, REST API and WP-CLI.
- **New:** Product boxes and comparison tables. Each link can store product details: title, description, price, currency, rating, image, button text, badge, pros, cons and specs. Fill them in by hand, or take a one-off snapshot from the destination page's Product structured data or Open Graph tags; the image is copied into the Media Library. Show them with the Affiliate Product Box and Affiliate Comparison Table blocks or the `[kitgenix_affiliate_product]` and `[kitgenix_affiliate_comparison]` shortcodes. No live merchant API is used.
- **New:** Product and Review structured data (off by default). Adds Product JSON-LD, with an Offer and a Review including pros and cons, or an ItemList for several products. It is skipped on posts whose content already contains its own Product, Review or ItemList JSON-LD. A report lists posts with three or more affiliate links but no product schema.
- **New:** Geo and device rules. Up to 25 per-link rules send visitors to a different destination by country (including `EU`), device (mobile, tablet, desktop) or operating system (iOS, Android, Windows, macOS, Linux, ChromeOS), before rotation. Countries come from Cloudflare's `CF-IPCountry` header, which is only trusted from Cloudflare IP ranges or behind Kitgenix Turnstile's trusted proxy, from server GeoIP variables, from a local `.mmdb` country database (GeoLite2, DB-IP Lite, IP2Location LITE), or from WooCommerce geolocation. No external lookup is made and the country is never stored.
- **New:** Weighted split (A/B test) rotation mode, with a weight for the primary destination and an optional weight after each extra URL.
- **New:** Conversion goals. Set a click ID parameter on a link to add an anonymous reference to outgoing clicks, then paste the token-protected postback URL into your network to count conversions and revenue. A pixel mode is included. Optional WooCommerce attribution counts paid orders when a link points to your own store.
- **New:** Plain-language A/B winner report for rotated and geo-targeted links, on the link screen and the Insights tab, including whether the difference is statistically significant at 95% confidence.
- **New:** Insights tab. A ranked worklist of the posts that most need attention covers broken, expired, disabled, warning and unchecked links; missing links; raw URLs; missing disclosures; missing schema; and falling affiliate clicks. Posts are weighted by the affiliate clicks they send. The tab also has summary tiles, a health trend chart with a table view, and the test results.
- **New:** Content health email digest (daily or weekly, off by default) and a WordPress Dashboard widget.
- **New:** Aggregate click attribution per referring post, used to rank the worklist. It records a daily count per post and link only.
- **New:** REST routes for `/links/{id}/variants`, `/links/{id}/product/fetch`, `/content/scan`, `/content/raw-links`, `/content/convert`, `/content/conversions`, `/content/conversions/{batch}/undo`, `/insights/worklist`, `/insights/compliance`, `/insights/structured-data`, `/insights/health-trend` and the token-protected `/postback`.
- **New:** WP-CLI `wp kitgenix-affiliate content` command (`scan`, `raw-links`, `convert`, `undo`, `conversions`, `worklist`, `compliance`, `digest`). Also new: `variants` and `fetch-product` link subcommands, and `--primary-weight`, `--geo-rules`, `--keywords` and `--click-id-param` options on `create` and `update`.
- **Improved:** The Settings tab is now one form, with new cards for Disclosure & Compliance, Keyword Auto-linking, Content Scanning, Geo & Device Targeting, Conversion Tracking, Content Health and Structured Data.
- **Improved:** The Content and Insights tabs load only when opened, so the Links tab stays fast on large sites.
- **Improved:** Destination health checks now also check the destinations used by geo and device rules.
- **Improved:** Resetting a link's clicks also resets its A/B test results.
- **Improved:** CSV/JSON export and import include the new link fields: rotation weights, geo rules, click ID parameter, keywords and product details.
- **Improved:** REST link updates only change the fields you send. Product details can be partly updated.
- **Improved:** Destination History records changes made by the content converter as "Content scanner".
- **Improved:** Declared compatibility with WooCommerce High-Performance Order Storage and the Cart and Checkout blocks.
- **Improved:** Tested up to WordPress 7.2. The readme previously claimed WordPress 7.4, a version that does not exist yet, which the WordPress.org Plugin Check rejects. The "Tested up to" line is also removed from the main plugin file header, as Plugin Check now requires it to be declared only in `readme.txt`.
- **Fix:** The block editor link picker's labels ("Affiliate link", search, status names, etc.) could never be translated, because `block-editor.js` passed the text domain as a variable, which translation tools cannot read. It now uses the literal text domain, so these strings are in the `.pot` and in WordPress.org language packs.
- **Fix:** A previous version-bump pass had accidentally replaced every literal em dash ("—") in `DOCUMENTATION.md` with the version/date string. Restored (55 occurrences).
- **Dev:** New filters: `kitgenix_affiliate_network_patterns`, `kitgenix_affiliate_scan_post_types`, `kitgenix_affiliate_autolink_should_run`, `kitgenix_affiliate_autolink_excluded`, `kitgenix_affiliate_autolink_html`, `kitgenix_affiliate_disclosure_should_insert`, `kitgenix_affiliate_disclosure_html`, `kitgenix_affiliate_disclosure_phrases`, `kitgenix_affiliate_product_box_html`, `kitgenix_affiliate_comparison_table_html`, `kitgenix_affiliate_product_button_text`, `kitgenix_affiliate_structured_data`, `kitgenix_affiliate_schema_report_min_links`, `kitgenix_affiliate_worklist_issue_types`, `kitgenix_affiliate_post_traffic_estimate`, `kitgenix_affiliate_pre_visitor_country`, `kitgenix_affiliate_visitor_country`, `kitgenix_affiliate_trust_cloudflare_country`, `kitgenix_affiliate_cloudflare_ip_ranges` and `kitgenix_affiliate_client_ip`. New action: `kitgenix_affiliate_conversion_recorded`.
- **Dev:** New tables `{prefix}kitgenix_aff_variant_stats` and `{prefix}kitgenix_aff_post_clicks`, and new scheduled events `kitgenix_affiliate_content_scan`, `kitgenix_affiliate_content_rescan_weekly` and `kitgenix_affiliate_send_digest`. All are removed by deactivation or uninstall as appropriate.
- **Dev:** Added a dependency-free MaxMind DB (`.mmdb`) reader supporting 24, 28 and 32-bit records and IPv4 and IPv6 trees. It reads with seeks, so the database is never loaded into memory.
- **Dev:** Removed several unreferenced internal helper methods left over from earlier refactors (`Settings::get_delete_data_on_uninstall()`, `Health_Checks::get_health_code()`, `Event_Log::get_log_text()`, `Affiliate_Link_Post_Type::get_primary_group_slug()`, `Affiliate_Link_Post_Type::get_tag_slugs()`) that were no longer called anywhere in the plugin.
- **Dev:** Removed an unused duplicate brand icon file (`assets/images/logos/kitgenix-white-favixon.svg`, a typo'd duplicate of `kitgenix-white-favicon.svg`) and stray macOS `.DS_Store` files.
- **Documentation:** Updated the readme, `DOCUMENTATION.md` and the `.pot` translation template for the new features.
- **Dev:** Reviewed with the official WordPress.org Plugin Check tool. Flagged lines are fixed, or annotated where the code is already safe (multi-line escaped admin output, prepared queries with array arguments, and the standard `DONOTCACHEPAGE` constants). Number field limits are now escaped too.
- **Dev:** Release packages leave out development notes (`ROADMAP.md`, `DOCUMENTATION.md`, `YOUTUBE-SCRIPT.md`) through new `.distignore` and `.gitattributes` files.
- **Documentation:** Reorganised the readme to fit WordPress.org's length limits. Settings are summarised under Installation, and the developer, data, security and uninstall details are now FAQ entries.

## 2.2.0 – 30 October 2026

- **Fix:** Sequential rotation could stick to one destination on sites running a persistent object cache (Redis, Memcached). Clicks are counted with an atomic SQL update that bypasses WordPress's post meta cache, so `get_click_count()` could keep returning a stale value and `clicks % pool_size` kept choosing the same URL. The post's meta cache is now cleared immediately after each atomic click update.
- **Fix:** The network-wide click total (shown on the Links table and dashboard) could drift under concurrent traffic. It was previously read, incremented in PHP and written back as a single option, which could lose a click when two redirects landed at the same time. It's now updated with an atomic SQL increment on the option row itself, the same approach already used for each link's own click count.
- **Security/Improved:** Redirects are no longer cacheable by page caches and CDNs. A cached redirect would freeze rotation, scheduling and expiry at whatever destination was resolved on the first hit, skip click counting on every later visit, and let search engines index the short `/go/` URL. Redirect responses now send `Cache-Control: private, no-store, no-cache, max-age=0, must-revalidate` and `X-Robots-Tag: noindex, nofollow`, define the `DONOTCACHEPAGE`/`DONOTCACHEDB` constants several page-cache plugins (WP Super Cache, W3 Total Cache, Cache Enabler, Breeze and others) check directly, and exclude the redirect prefix from WP Rocket via its `rocket_cache_reject_uri` filter. Disable with the new `kitgenix_affiliate_redirect_no_cache` filter if a site has a reason to cache redirects.
- **New:** Added an Affiliate Link picker to the block editor. Choose "Affiliate link" from the rich-text toolbar's More menu to search saved links by name or slug and insert their branded short URL. The link's `rel` value is applied automatically, with an optional "Open in new tab" toggle. If no text is selected, the link name is inserted as the anchor text.
- **New:** Added `GET /links/picker` to the REST API. It is a lightweight name/slug search for the editor picker, available to users with `edit_posts` (filterable via `kitgenix_affiliate_picker_capability`). It returns names and short URLs only, never destination URLs.
- **New:** Added Destination History. Every destination change, including the original address when a link is created, is recorded with who made it, when, and where it came from (Admin, REST API, WP-CLI, Import, Duplicate or Restore). Up to 50 entries are kept per link, filterable via `kitgenix_affiliate_destination_history_limit`.
- **New:** The Edit Link screen now has a Destination History panel with one-click "Restore previous" and "Restore original" actions. A new "History" row action on the Links table opens it.
- **New:** Added `GET /links/{id}/history` and `POST /links/{id}/history/{entry}/restore` to the REST API.
- **New:** Added `history` and `restore-destination` WP-CLI subcommands.
- **Improved:** Destination restores are recorded in the Log tab.
- **Fix:** The shared "kitgenix" icon collection/icon was registered unconditionally on `init`, so on a site running more than one Kitgenix plugin, every plugin after the first to load triggered an "Icon collection is already registered" notice. It is now only registered if not already present.
- **Improved:** Raised the minimum PHP version to 8.2 (`Requires PHP: 8.2`). The activation check now also blocks activation on PHP versions below 8.2.
- **Improved:** Tested up to WordPress 7.4, and reviewed for compatibility with PHP 8.2 to 8.5. The full codebase passes syntax checks on PHP 8.5 and a PHPCompatibility scan for PHP 8.2–8.5, and uses no dynamic properties or functions deprecated in PHP 8.2–8.5.
- **Dev:** Removed the PluginScore verification code from the readme, as Kitgenix Plugin Score has been discontinued.
- **Dev:** Bumped the version to 2.2.0 across the plugin.
- **Documentation:** Shortened the readme's Description section and moved the detailed feature write-ups into a new Other Notes section, so the plugin directory no longer truncates the Description for exceeding the 2,500-character limit.
- **Documentation:** Regenerated the `.pot` translation template for 2.2.0.
- **Documentation:** The readme changelog now lists only the current release. The full release history is in `CHANGELOG.md`.

## 2.1.2 – 13 October 2026

- **Fix:** Bump version to 2.1.2 across the plugin.

## 2.1.1 – 13 October 2026

- **Fix:** Updated PluginScore Verification code.

## 2.1.0 – 13 October 2026

- **New:** Added a configurable log auto-delete setting (7/14/30 days) to automatically remove old event log entries.
- **New:** Added a "Request a Feature" button to the Need Help? sidebar, linking directly to this plugin's page on the Kitgenix roadmap (https://roadmap.kitgenix.com).
- **New:** Added a "Request a Feature" banner below the plugin grid on the Kitgenix Hub page, linking to the shared Kitgenix roadmap.

## 2.0.0 – 22 August 2026

- **New:** Redesigned the entire admin experience around the shared Kitgenix design system, with a sticky topbar, light/dark theme toggle, and in-page settings search using "/" or Cmd/Ctrl+K to filter the current tab.
- **New:** Added a Kitgenix Hub shortcut to the topbar plus a mobile-friendly hamburger menu with dropdown submenus for narrower screens.
- **New:** Added Image Optimizer to the Kitgenix Hub plugin discovery list.
- **New:** Added Enable and Disable actions to the Links tab bulk-actions menu alongside Delete, Reset Clicks, and Export CSV.
- **New:** Added CSV and JSON link importing directly to the Links tab, with matching options by slug, ID, or always creating a new link.
- **New:** Added a "Check now" row action for running an immediate destination health check on an individual affiliate link.
- **New:** Added a "Check destination health now" bulk action for checking selected links without waiting for the scheduled health check.
- **New:** Added a "Run health check now" action to the All Links card header and health summary notice for checking the entire link library on demand.
- **New:** Added "Set group…" and "Add tags…" bulk actions so large existing link libraries can be reorganised without editing links individually.
- **New:** Added configurable destination health-check frequency under Settings, with every 30 minutes, hourly, twice-daily, and daily scheduling options.
- **New:** Added a configurable health-check timeout between 3 and 30 seconds, replacing reliance on the previous developer-only `kitgenix_affiliate_health_check_timeout` filter default.
- **New:** Added a Click Count field to the Add/Edit Link form and modal so existing click totals can be migrated or set manually without using REST or WP-CLI.
- **New:** Added `POST /links/{id}/duplicate` to the REST API for duplicating affiliate links programmatically.
- **New:** Added `POST /links/{id}/reset-clicks` to the REST API for resetting an individual link's click count.
- **New:** Added `POST /links/{id}/check-health` to the REST API for running an on-demand destination health check.
- **New:** Added `duplicate`, `reset-clicks`, and `check-health` WP-CLI subcommands so these actions are available from command-line and automation workflows.
- **New:** REST and WP-CLI create/update operations now accept an explicit `clicks` value, matching the admin interface and CSV/JSON import functionality.
- **New:** Added a configurable per-import row limit across the admin UI, REST API, and WP-CLI import paths, defaulting to 2,000 rows and filterable through `kitgenix_affiliate_max_import_items`.
- **New:** Imports that exceed the configured row limit now report how many records were skipped rather than attempting an unbounded request that may time out or exhaust memory.
- **New:** On WordPress 7.1 and later, the Kitgenix brand icon is registered with the WordPress Icon Registration API as `kitgenix/mark` for discovery through `wp_get_icon()` and the icons REST endpoint.
- **Improved:** Rebuilt the Links tab and Add/Edit Link forms using the shared Kitgenix card and setting-row components.
- **Improved:** Replaced traditional checkboxes throughout the Links and settings interfaces with consistent toggle switches.
- **Improved:** Added a clearer empty-state interface when no affiliate links match the current search or filters.
- **Improved:** Redesigned admin notices as dismissible, colour-coded success, error, information, and warning banners used consistently across save confirmations, health warnings, and logs.
- **Improved:** Analytics Snapshot and per-link analytics now use stat tiles and collapsible panels for a more compact and scannable interface.
- **Improved:** The Log tab now displays entries in a searchable, paginated table containing time, context, outcome, and a plain-English note instead of a plain text block.
- **Improved:** Destination health checks now record whether a failure was caused by a dead destination, security-plugin block, or temporary network issue instead of collapsing every failure into one generic result.
- **Improved:** Link save, delete, and duplicate requests rejected by expired security tokens are now recorded in the Log tab instead of only displaying a temporary notice.
- **Improved:** Link validation and database errors are now recorded in the Log tab for easier diagnostics.
- **Improved:** Added a reference table to the Log tab explaining what each recorded category means and whether administrator action is required, including distinguishing routine stale security tokens from genuine problems.
- **Improved:** The Support tab is now three focused cards – a donate card with a collapsible monthly-amount picker, a "what your support funds" summary, and a "get involved" panel for reviews and plugin links.
- **Improved:** Restyled the Kitgenix Hub using the same colours, typography, spacing, and design tokens as the Affiliate Link Manager settings screens.
- **Improved:** The Kitgenix Hub now honours the light/dark theme preference already selected within the plugin instead of relying only on the operating system's colour preference.
- **Improved:** Updated the Kitgenix Hub listing from "MultiStore Sync" to "MultiStore for WooCommerce".
- **Improved:** The Edit Link modal and other shared Kitgenix dialogs now trap Tab and Shift+Tab keyboard focus inside the active modal, matching their `aria-modal="true"` accessibility semantics.
- **Performance:** Analytics Snapshot data – including global 7-day and 30-day totals, the 14-day timeline, and top sources, placements, and referrers – is now cached in a short-lived transient instead of rerunning multiple aggregate database queries on every admin page load.
- **Performance:** Analytics Snapshot caches are invalidated immediately when a new click is recorded or a link's analytics are reset so displayed statistics remain current.
- **Performance:** REST and WP-CLI link listing, export, and import matching now cap the number of records loaded per call to reduce worst-case memory usage on very large affiliate-link libraries.
- **Performance:** The REST/WP-CLI record limit defaults to 5,000 links and can be customised using the `kitgenix_affiliate_list_records_limit` filter.
- **Performance:** The admin Links tab remains unaffected by the new API record cap because it already performs SQL-level pagination.
- **Fix:** The settings sidebar now sticks directly beneath the topbar using its actual measured height rather than a fixed offset, preventing overlap when the topbar wraps at narrower desktop widths.
- **Fix:** Number inputs, including the Links Per Page setting, are no longer cramped to a fixed 50px width.
- **Fix:** The "Add Link" and "Save Settings" buttons now have appropriate spacing from the preceding form fields.
- **Fix:** Shared admin asset cache-busting now falls back safely when a file modification time cannot be read instead of referencing an undefined constant.
- **Fix:** CSV/JSON import no longer triggers a fatal error when a manually edited CSV row contains more columns than the header row; excess columns are now safely truncated before processing.
- **Fix:** CSV imports through both the admin UI and WP-CLI no longer re-process the header row as an additional data row.
- **Fix:** Corrected CSV import summaries that could previously report an unnecessary failed record, such as "created 5, failed 1" for a valid five-row file.
- **Fix:** Collapsible-card chevron icons now rotate correctly when Import Links, Link Analytics, and other collapsible cards are opened or closed.
- **Fix:** The Log tab's "Clear log" action is now available to WooCommerce shop managers, matching other link-management actions, instead of requiring administrator-only `manage_options`.
- **Fix:** The Settings save handler now rejects only submissions that actually contain a stale or forged settings-form nonce rather than discarding unrelated programmatic option updates that do not contain that field.
- **Fix:** Uninstall cleanup now runs separately for every site in a WordPress Multisite network so settings, logs, health state, and plugin transients are not left behind on subsites.
- **Security:** CSV exports now neutralise spreadsheet formula and DDE injection by prefixing potentially executable values with an apostrophe when a Name, Group, Tag, or Note starts with `=`, `+`, `-`, `@`, a tab character, or carriage return.
- **Security:** CSV export hardening prevents link values saved by lower-privileged users, such as WooCommerce shop managers, from being interpreted as spreadsheet formulas when a higher-privileged administrator later opens an export in Excel, Google Sheets, or similar software.
- **Compatibility:** Confirmed compatibility with WordPress 7.1.
- **Compatibility:** The WordPress admin menu icon continues to use the existing `add_menu_page()` icon implementation because the new WordPress Icon Registration API is not consumed by that API.
- **Compatibility:** Verified the plugin produces no PHP warnings, notices, or deprecation messages on PHP 8.1, 8.2, 8.3, or 8.4 across activation, administration, redirects, REST API requests, WP-CLI commands, cron processing, and uninstall.
- **Dev:** `Affiliate_Link_Post_Type::upsert_link()` now handles explicit click counts consistently across the admin UI, REST API, WP-CLI, and CSV/JSON import paths.
- **Dev:** Removed duplicated click-count update logic from the import implementation by consolidating it into `Affiliate_Link_Post_Type::upsert_link()`.
- **Dev:** Extracted shared modal open/close and keyboard focus-trap behaviour into `kitgenix-admin-components.js` for reuse by the Edit Link modal and other Kitgenix UI components.
- **Dev:** Added the `kitgenix_affiliate_max_import_items` filter for controlling the maximum number of rows processed by an individual import.
- **Dev:** Added the `kitgenix_affiliate_list_records_limit` filter for controlling maximum REST/WP-CLI link-record loads.
- **Dev:** Refreshed the Kitgenix logo, favicon, and WordPress.org listing assets, including plugin icons and banners, using the current brand asset set.
- **Dev:** Removed an unused CSS rule left over from the Log tab's previous plain-text layout.
- **Documentation:** Regenerated the plugin's `.pot` translation template, which had fallen several releases behind the current interface.
- **Documentation:** Expanded the readme Security & Privacy section to document the click-analytics data stored by the plugin.
- **Documentation:** Expanded the readme Uninstall section to document exactly which settings, logs, health-check data, analytics-related state, and transients are removed from each site under the applicable uninstall configuration.

## 1.1.3 – 26 May 2026

- **New:** Added a Log tab to the admin settings page. Records recent plugin activity (settings saves and key operations) with timestamps, context labels, and plain-English notes to aid troubleshooting.
- **Fix:** Resolved a missing class file include that would have caused a fatal error when visiting the Log tab.
- **Fix:** Activity log data is now fully cleaned up when the plugin is uninstalled.
- **Compatibility:** Confirmed compatibility with WordPress 7.0.

## 1.1.2 – 26 May 2026

- **Dev:** Skipped to be in line with other Kitgenix Plugins.

## 1.1.1 – 26 May 2026

- **Dev:** Skipped to be in line with other Kitgenix Plugins.

## 1.1.0 – 7 May 2026

- **New:** Added link groups so each affiliate link can be assigned to a reusable campaign view.
- **New:** Added link tags for labelling traffic sources, content types, and partner groupings.
- **New:** Added optional campaign notes to store placement context, reminders, or partner-specific details.
- **New:** Added campaign views and group/tag filters to the Links tab for faster navigation across large link libraries.
- **New:** Added a protected REST API for listing, creating, updating, disabling, importing, and exporting affiliate links outside wp-admin.
- **New:** Added WP-CLI commands for scripted link management, including create, update, enable, disable, import, and export workflows.
- **New:** Added JSON and CSV import-export support for automation pipelines and deployment tooling.
- **New:** Added per-link start dates and expiry dates so offers can go live and retire automatically.
- **New:** Added fallback URLs for links that are not live yet or have already expired.
- **New:** Added sequential and random destination rotation using the primary destination plus optional extra URLs.
- **New:** Added automated destination health checks for primary, fallback, and rotated URLs.
- **New:** Added dashboard alerts for broken offers, merchant-side 404s, and redirecting destinations.
- **New:** Added a daily analytics timeline for each link plus a global analytics snapshot inside the Links tab.
- **New:** Added source, referrer, and placement attribution using tracked short-link visits.
- **Improvement:** Added analytics summary fields to shared link records, REST responses, WP-CLI output, and CSV exports.
- **Improvement:** Search now matches campaign groups, tags, and campaign notes in addition to the existing link fields.
- **Improvement:** Duplicated links now retain their campaign metadata.
- **Improvement:** CSV exports now include link group, tags, and campaign note columns.
- **Improvement:** Added schedule and rotation fields to the admin editor, REST API, WP-CLI commands, and CSV exports.
- **Improvement:** Added destination health fields to shared link records, REST responses, WP-CLI output, and CSV exports.
- **Fix:** Prevented a PHP fatal when rendering affiliate-link 404 responses on themes that do not provide a 404 template.

## 1.0.1 – 19 March 2026

- **New:** Links list now supports pagination.
- **New:** Links list now supports server-side search (name, slug, destination).
- **New:** Links list now supports server-side sorting by Name, Slug, and Clicks.
- **New:** Added bulk actions for deleting links, resetting click counts, and exporting selected links to CSV.
- **New:** Added per-link actions to duplicate a link and reset its click count.
- **New:** Added a "Links per page" setting (10–200) to control list pagination size.
- **New:** Added an "Enabled" toggle per link to temporarily disable redirects without deleting the link.
- **Improvement:** Added inline validation for slug and destination URL fields in the admin UI.
- **Improvement:** Support tab click totals are calculated more efficiently on large sites.
- **Improvement:** Redirect handling now supports object-cache-friendly slug lookups for better performance on high-traffic links.
- **Improvement:** Settings now warn when the redirect prefix may conflict with WordPress/core URLs or an existing Page slug.
- **UI:** Improved the Kitgenix admin header layout for better alignment and less clutter.
- **UI:** Social links in admin headers now render as compact icon buttons with accessible labels.
- **UI:** Added responsive header helpers so titles/descriptions and actions/links lay out consistently.
- **UI:** Admin tables inside Kitgenix pages now use Kitgenix styling for a more consistent branded look.
- **UI:** Improved keyboard accessibility for the Edit Link modal with focus trapping and focus restoration.
- **Fix:** Added missing translators comments for pluralized admin notices.
- **Fix:** Hardened admin table escaping, pagination rendering, CSV export output, uninstall cleanup, and click-count bookkeeping to satisfy WordPress coding standards.
- **Fix:** Admin notices now display above the Kitgenix header using the WordPress standard notice area.
- **Fix:** Added defensive notice normalization to prevent notices being relocated into the header by other scripts.
- **Fix:** Added spacing between adjacent action links/buttons such as Edit/Delete.
- **Fix:** Click counting is now atomic to avoid missed increments under concurrent traffic.
- **Fix:** Admin link actions now permit WooCommerce managers when WooCommerce is installed.
- **Fix:** Escaped shared Kitgenix Hub card media output for WordPress coding standards compliance.
- **Dev:** Added a developer filter to tune redirect slug lookup cache TTL.
- **Dev:** Added developer hooks around redirects, including destination URL/status filters and a redirect action.
- **Dev:** Capability required to manage links is now filterable for developers.
- **Cleanup:** Added an optional "delete data on uninstall" setting for clean uninstalls.
- **Maintenance:** Updated the plugin Author URI to the public Kitgenix WordPress.org profile and replaced the old custom admin-menu icon CSS with the native Dashicons icon.

## 1.0.0 – 1 March 2026

- **New:** Initial release.
- **New:** Create and manage affiliate links with Name, Slug, and Destination URL.
- **New:** Redirect visitors via clean short URLs using `/go/{slug}` with a configurable prefix.
- **New:** Settings to configure the redirect prefix and redirect status (307/302/301).
- **New:** Click tracking per link.
- **New:** Optional per-link rel guidance (nofollow / sponsored / both) for SEO compliance.
- **New:** Admin UI for listing, adding, and editing affiliate links.
- **New:** Links are stored in a private custom post type.
- **New:** Redirect handling via WordPress rewrite rules.
- **Security:** Added capability checks and nonces for admin actions.
- **Security:** Added destination URL validation prior to redirect.
- **Security:** No external services and no tracking cookies.