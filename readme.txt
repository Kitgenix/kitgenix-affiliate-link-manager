=== Kitgenix Affiliate Link Manager ===
Contributors: kitgenix
Donate link: https://www.paypal.com/donate/?hosted_button_id=KALF36K6JJ9B2
Tags: affiliate links, affiliate marketing, link management, click tracking, redirects
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.3.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Branded affiliate links and redirects, with content scanning, disclosures, product boxes, geo rules, A/B tests and link health.

== Description ==

**Kitgenix Affiliate Link Manager** is a self-hosted WordPress affiliate link manager for creating branded short links, controlling redirect destinations, organising campaigns and measuring aggregate click activity without relying on a hosted Kitgenix tracking platform.

It is built for affiliate marketers, publishers, content websites, agencies, review sites, WooCommerce stores and other WordPress sites that publish external campaign or partner links. Instead of scattering long destination URLs throughout your content, publish a stable first-party URL such as `example.com/go/product-name/` and manage the destination behind it from WordPress. The public short link can remain unchanged even when the affiliate destination changes.

Learn more about the developer behind the plugin at [Kitgenix](https://kitgenix.com/).

= Key Features =

* Branded short URLs on your own domain, with a configurable prefix and redirect status.
* Change destinations without changing the public URL, with a change history and one-click restore.
* Insert saved links from the block editor.
* Schedule start and expiry dates, with a fallback URL.
* Rotate one link across several destinations: sequential, random or weighted.
* Send visitors to different destinations by country, device or operating system.
* Find raw affiliate URLs in your posts and convert them to managed links in bulk, with undo.
* Auto-link chosen keywords to managed links.
* Add affiliate disclosures automatically, and see which posts are missing one.
* Product boxes and comparison tables (blocks and shortcodes), with optional Product/Review schema.
* Measure conversions by postback or WooCommerce and get a plain-language A/B winner report.
* A content health worklist, health trend chart, email digest and dashboard widget.
* Groups, tags, bulk actions, CSV/JSON import and export, REST API and WP-CLI.
* Aggregate click analytics and destination health checks, with no visitor IP addresses stored.

See the "Other Notes" section below for full details on each feature area.

== Other Notes ==

= Branded Redirects =

Each link combines its slug with the redirect prefix, so a prefix of `go` and a slug of `hosting-offer` gives `/go/hosting-offer/`. On each visit the plugin checks that the link is enabled and active, applies any schedule, rules and rotation, records an aggregate click and redirects with the configured status. Change the destination at any time and the public URL stays the same.

= Block Editor Link Picker =

The picker is a text-formatting option, not a block, so the inserter's "+" menu won't find it. Select text in a Paragraph, Heading, List or similar block, open the toolbar's **More rich text controls** menu (next to Bold, Italic and Link) and choose **Affiliate link**. Search your saved links and pick one: the text is linked to its short URL with the link's `rel` value. With no text selected, the link name is inserted. An "Open in new tab" toggle is included, and the same button changes or removes an existing affiliate link.

The picker shows link names and short URLs only, never destinations. It appears for users who can `edit_posts` (filterable with `kitgenix_affiliate_picker_capability`).

= Destination History =

Every destination change records the old and new address, who made the change, when, and where it came from (admin screen, REST API, WP-CLI, import, duplicate or restore). Open a link's **Edit** screen or its **History** row action to review changes and restore an earlier address with one click.

= Scheduling and Fallbacks =

Each link can have a start and an expiry time, checked when the link is visited. A fallback URL is used before the start, after expiry, or whenever the normal destination should not be used, so older content never sends visitors to a dead offer.

= Rotation and A/B Splits =

One link can rotate across several destinations: in sequence, at random, or as a **Weighted split (A/B test)**. Set the primary destination's weight in its own field and add a number after each extra URL (for example `https://example.com/offer-b 30`). Destinations without a weight share whatever is left.

= Geo and Device Rules =

Each link can have up to 25 rules, one per line:

`country: GB, IE => https://example.co.uk/offer`
`device: mobile => https://example.com/mobile-offer`
`os: ios => https://apps.apple.com/app/example`

The first matching rule wins, before rotation is applied. Country codes are two letters (`UK` is read as `GB`, and `EU` matches any EU member state). Devices are `mobile`, `tablet` and `desktop`. Operating systems are `ios`, `android`, `windows`, `macos`, `linux` and `chromeos`.

The country comes from the first source available:

* Cloudflare's `CF-IPCountry` header. It is only trusted for requests that really come from a Cloudflare IP range, or through a proxy trusted by Kitgenix Captcha for Cloudflare Turnstile, so visitors cannot spoof it.
* A GeoIP variable set by your web server, such as `GEOIP_COUNTRY_CODE` or `MM_COUNTRY_CODE`.
* A local `.mmdb` country database you upload, such as GeoLite2-Country, DB-IP Lite or IP2Location LITE.
* WooCommerce's geolocation, if WooCommerce is active.

No external lookup is made and the country is never stored. Choose a source, or turn detection off, under **Settings > Geo & Device Targeting**.

= Conversion Goals and the Winner Report =

Rotating, split and geo-ruled links count clicks for each destination. To see which destination earns, add a conversion goal:

* **Postback.** Set the link's **Click ID parameter** to your network's sub-ID parameter (for example `subid`, `clickref` or `afftrack`). The redirect adds a reference such as `kalm42xa1b2c3d4e5f6` that identifies the link and destination, never the visitor. Paste the postback URL from **Settings > Conversion Tracking** into your network. It is protected by a secret token you can regenerate, accepts an optional `amount`, and `&pixel=1` returns a 1×1 image for pixel-only networks.
* **WooCommerce.** For links that point at your own store, turn on **WooCommerce attribution** (off by default). A first-party cookie carries the reference to checkout, and paid orders count as conversions with their total as revenue.

The **Insights** tab and each link's edit screen give a plain-language result, for example "Destination B is converting at 1.8× Destination A, with 1,240 clicks so far", and say whether the difference is significant at 95% confidence or still too early to call.

= Content Scanner and Bulk Converter =

The **Content** tab indexes your posts and pages in the background and lists the raw affiliate URLs that are not yet managed links. It recognises Amazon (including short links), Awin, CJ, ShareASale, Impact, Rakuten, ClickBank and eBay Partner Network, and you can add your own host patterns under **Settings > Content Scanning**.

Each raw URL is shown with its network, the posts that use it, a suggested name and any existing managed link for the same destination. Tick the URLs to convert and the plugin creates (or reuses) a managed link for each, replaces the raw URL in every post with the short link, and saves a revision of each post first. Each batch can be undone from **Recent Conversions**. Posts are re-indexed when saved, and the whole site is re-scanned weekly.

= Keyword Auto-Linking =

Give a link keywords and the first mention of each keyword in your posts is linked when the page is shown. Post content in the database is not changed. Limits per post and per keyword, case sensitivity, post types and excluded posts are configurable. Headings, existing links, code, buttons and elements marked `data-kitgenix-noautolink` are skipped, as is any keyword in a post that already links to that affiliate link.

= Affiliate Disclosures =

Automatic disclosures add your text at the top, bottom or both ends of posts that contain a managed link, in a box, plain or italic style. Posts that already have a disclosure are skipped: the `[kitgenix_affiliate_disclosure]` shortcode, the **Affiliate Disclosure** block, or one of your configured phrases (such as "as an Amazon Associate"). The **Content** tab lists posts with affiliate links that will show no disclosure. The full compliance report is available from the REST API and `wp kitgenix-affiliate content compliance`.

= Product Boxes, Comparison Tables and Schema =

Each link can store a product title, description, price and currency, rating, image, button text, badge, pros, cons and specifications. Type them in, or click **Fill empty fields from the destination page** (or **Refresh snapshot**) to read the merchant page's Product structured data or Open Graph tags once and copy the image to your Media Library. Nothing is fetched again unless you ask, and no merchant API or key is needed.

Show them with the **Affiliate Product Box** block or `[kitgenix_affiliate_product id="123"]`, and the **Affiliate Comparison Table** block or `[kitgenix_affiliate_comparison ids="12,15,18" highlight="15"]`. Buttons always use the branded link and its `rel` value, and a small stylesheet loads only on pages that use them.

With **Settings > Structured Data** turned on, posts that link to or show products with a price or rating get `Product` JSON-LD with an `Offer` and a `Review` (including pros and cons), or an `ItemList` for several products. It is skipped when the post content already contains Product, Review or ItemList JSON-LD. SEO plugins that add Product schema in the page head are not detected, so turn one of them off for review posts.

= Content Health Dashboard =

The **Insights** tab ranks the posts that most need attention: broken, warning, disabled, expired or unchecked links; links that no longer exist; raw affiliate URLs; missing disclosures; missing product schema; and affiliate clicks that have halved. Posts that send the most affiliate clicks come first. It also shows a link health trend chart (with a table view) and the conversion test results. An optional daily or weekly email digest and a Dashboard widget summarise the same information. To rank posts, the plugin keeps a daily count of clicks per post and link, with nothing about the visitor.

= Organising Links =

Groups, tags, search, filters, sorting and bulk actions keep large link libraries manageable. Links can be duplicated, enabled or disabled without deleting them, and imported or exported as CSV or JSON. Imports are validated and processed in batches, and CSV exports guard against spreadsheet formula injection.

= Click Analytics =

Daily click totals per link, source, placement and referrer host are stored in the plugin's own `{prefix}kitgenix_aff_click_stats` table. No IP address, full user agent, full referrer URL, cookie or fingerprint is stored.

= Destination Health Checks =

Scheduled or on-demand checks record each destination's status, HTTP code, final URL, redirect hops and last check time. Large libraries are checked in batches. Each check is a normal server-side request from your site to the destination, never through a Kitgenix service.

= Typical Use Cases =

* Affiliate links in reviews and comparison articles.
* Branded `/go/` links in newsletters, social posts, print and QR codes.
* Time-limited offers that start and end automatically, with a safe fallback.
* Testing several destinations to find the one that converts.
* Sending visitors to the right regional store or app store.
* Cleaning up years of raw affiliate URLs in old posts.
* Agencies managing many partner links from one dashboard.

== Installation ==

1. Upload the `kitgenix-affiliate-link-manager` folder to `/wp-content/plugins/`, or install the plugin ZIP through **Plugins > Add New > Upload Plugin**.
2. Activate **Kitgenix Affiliate Link Manager**.
3. Open the Kitgenix Affiliate Link Manager admin screen.
4. Review the redirect prefix and redirect behaviour before publishing links.
5. Create an affiliate link, choose its slug, and enter the destination URL.
6. Add optional scheduling, fallback, rotation, geo/device rules, keywords, product details, group, tag, and campaign-note settings as required.
7. Test the branded redirect before using it in a live campaign.
8. If destination health checking is enabled, review the health-check interval and timeout for your hosting environment.
9. Optionally, open the **Content** tab and run a scan to find raw affiliate URLs, and review the disclosure, auto-linking and structured data settings.

After changing a redirect prefix, visit **Settings > Permalinks** and save if WordPress rewrite rules need to be refreshed on your environment.

= Settings overview =

* **Redirect prefix** - the path before each slug, such as `go`. Choose one that does not clash with an existing page, post, taxonomy, endpoint or rewrite rule.
* **Redirect status** - the HTTP status used for redirects. Developers can change it with the `kitgenix_affiliate_redirect_status` filter.
* **Health-check timing** - how often destinations are checked and the request timeout. Avoid very frequent checks on sites with thousands of links.
* **Disclosure & Compliance** (off by default) - the disclosure text, position (top, bottom or both), style (box, plain or italic), post types, and the phrases that count as an existing hand-written disclosure.
* **Keyword Auto-linking** (off by default) - maximum links per post (default 3) and per keyword (default 1), post types, excluded post IDs, case sensitivity and whether links open in a new tab. Keywords are set on each link.
* **Content Scanning** - the post types to index (default posts and pages) and any extra affiliate host patterns, one per line.
* **Geo & Device Targeting** - where the country comes from: automatic (the default), Cloudflare only, server GeoIP only, local database only, WooCommerce only, or off. A local `.mmdb` path can be absolute or relative to the uploads folder.
* **Conversion Tracking** - the postback URL and its secret token, plus WooCommerce attribution and its cookie lifetime (1 to 90 days, default 30).
* **Content Health** - days before a link counts as not recently checked (default 7), the email digest frequency (off, daily or weekly) and recipients, and the Dashboard widget.
* **Structured Data** (off by default) - Product/Review JSON-LD and the default currency for prices without a currency symbol.
* **Uninstall cleanup** - off by default, so deleting the plugin does not destroy your links and analytics. Turn it on only when you want plugin data removed.

== Frequently Asked Questions ==

= Does this plugin require an external affiliate network account? =

No. The plugin manages the redirect URLs and analytics inside WordPress. The destination URL can point to an affiliate network, merchant, landing page, or another URL chosen by the site administrator.

= Does Kitgenix receive my click analytics? =

No Kitgenix analytics relay is required for the plugin's click tracking. Aggregate click statistics are stored in the WordPress database on the site running the plugin.

= Does the click tracker store visitors' IP addresses? =

The aggregate analytics implementation does not store visitor IP addresses in its click-statistics records. It also does not store a full user-agent string, full referrer URL, tracking cookie, or browser fingerprint there. Referrer data is reduced to the host for aggregate reporting.

= Can I change an affiliate destination without changing the public link? =

Yes. That is one of the main purposes of a branded redirect. Update the link's destination while keeping its slug/public URL in place.

= Can I see who changed a destination, or undo a change? =

Yes. Each link keeps a Destination History showing every address change, who made it and when. Open the link's Edit screen and use "Restore previous" or "Restore original" to switch back to an earlier address.

= Can I insert affiliate links from the block editor? =

Yes, but it's not a block you add from the inserter's "+" menu - it's a text-formatting option, so the inserter won't show it. Select some text inside a text block, open the block toolbar's "More rich text controls" button (the small overflow icon next to Bold/Italic/Link) and choose "Affiliate link" to search your saved links and insert one. If that option doesn't appear at all, the current user likely lacks the `edit_posts` capability (or whatever capability `kitgenix_affiliate_picker_capability` has been changed to).

= Can links start or expire automatically? =

Yes. Link records support start and expiry timestamps. A fallback URL can also be configured for states where the normal destination should not be used.

= Can one link rotate between several destinations? =

Yes. Choose sequential, random or weighted rotation and add extra destinations. Weighted rotation lets you split traffic by percentage, and with a conversion goal the plugin tells you which destination converts better.

= Can I organise a large number of links? =

Yes. Use groups and tags, plus the admin search, filters, sorting, and bulk actions.

= Can I import or export links? =

Yes. CSV and JSON workflows are implemented. The CSV exporter also neutralises values that could otherwise be interpreted as formulas by spreadsheet applications.

= Is there a REST API? =

Yes. The authenticated namespace is `kitgenix-affiliate-link-manager/v1`. It has routes to list, create, read, update and delete links, plus import and export, enable and disable, duplicate, reset clicks, health checks, destination history and restore. Collections can be filtered by search, group, tag and enabled state, and ordered and paginated.

It also covers a link's A/B results (`/links/{id}/variants`) and product snapshot fetch (`/links/{id}/product/fetch`), content scanning, conversion and undo (`/content/...`), and the worklist, compliance, structured data and health trend reports (`/insights/...`). Link create and update accept `primary_weight`, `rotation_weights`, `geo_rules`, `click_id_param`, `keywords` and `product`.

Management routes require the plugin's management capability. The block editor's read-only `GET /links/picker` search only needs `edit_posts`. The one public route is the conversion postback (`/postback`), which only accepts requests carrying the site's secret token and only records an aggregate conversion count.

= Is WP-CLI supported? =

Yes. `wp kitgenix-affiliate link` supports `get`, `create`, `update`, `disable`, `enable`, `duplicate`, `reset-clicks`, `check-health`, `history`, `restore-destination`, `delete`, `export`, `import`, `variants` and `fetch-product`. `create` and `update` also accept `--primary-weight`, `--geo-rules`, `--keywords` and `--click-id-param`.

`wp kitgenix-affiliate content` supports `scan`, `raw-links`, `convert` (by URL, or `--all` / `--network=<network>`, with `--yes` to skip the prompt), `undo`, `conversions`, `worklist`, `compliance` and `digest`.

= How do I convert the raw affiliate URLs already in my posts? =

Open the **Content** tab and click **Scan content**. Tick the URLs you want to convert, check the suggested link names, and click **Convert selected**. Each post is saved with a revision, and the whole batch can be undone from **Recent Conversions**.

= Does auto-linking change my post content? =

No. Keywords are linked when the page is shown, so turning auto-linking off removes them straight away. Only the bulk converter on the Content tab edits post content, and it saves a revision first.

= Will the disclosure be added twice if I already have one? =

No. Posts that already contain the disclosure shortcode or block, or any of your disclosure phrases, are skipped. Add your own wording under **Settings > Disclosure & Compliance** if your hand-written disclosures use different phrasing.

= Do product boxes call Amazon or another merchant API? =

No. Product details are a saved snapshot. You can type them in, or fetch them once from the merchant's product page with **Fill empty fields from the destination page**. Some large stores block automated requests. If the fetch fails, enter the details by hand.

= How does geo targeting know the visitor's country without sending their IP anywhere? =

It uses Cloudflare's country header (only when the request really comes through Cloudflare), a country variable from your web server, a local `.mmdb` database file you upload, or WooCommerce's geolocation. None of these send the visitor's IP to a third party from this plugin, and the country is not stored.

= Does conversion tracking use cookies or identify visitors? =

Postback tracking adds a reference to the outgoing link that identifies only the link and destination, not the visitor, and sets no cookie. WooCommerce attribution, which is off by default, sets one first-party cookie on your own domain when a managed link sends someone to your own store. That cookie holds the same anonymous reference and is cleared when an order is placed. Results are stored as daily totals per destination.

= Will uninstall delete all affiliate links? =

Not by default. Uninstall keeps your affiliate links and analytics so deleting the plugin does not destroy campaign history.

If you turn on the delete-data-on-uninstall setting first, uninstall removes the plugin's link posts, their metadata and terms (including product details), options, transients, conversion history, the postback token and the three aggregate tables. Check your backups before turning this on for a live site.

Settings, the content index stored on your posts, scan progress, the keyword map and the health trend are always removed. Your post content is never changed by uninstalling. Links already converted by the bulk converter stay as branded short links, which stop working once the plugin is gone, so undo any conversions you want reversed (or use a redirect plugin) first. Product images already copied into the Media Library stay there.

= Is the plugin secure, and what does it store about visitors? =

Link management is an authenticated admin task. Admin actions check WordPress capabilities and nonces, REST management routes check permissions, and every stored field is sanitised for its purpose. The public postback route needs a secret token that only administrators can see or regenerate, compared in constant time. The content converter only edits posts when an administrator confirms a conversion, and saves a revision first.

Analytics are aggregate, not visitor profiles. The plugin stores daily totals: clicks per link, source, placement and referrer host; clicks, conversions and revenue per destination; and clicks per referring post on your site. It never stores IP addresses, full user agents, full referrer URLs or fingerprints. Geo and device rules read the visitor's country, device and operating system for the current redirect only.

The conversion reference added to outgoing links identifies the link and destination, never the visitor. When the optional WooCommerce attribution is on, a first-party, HttpOnly `kitgenix_aff_ref` cookie holding that reference is set for redirects to your own store. It lasts 1 to 90 days (default 30) or until an order is placed. If you turn it on, mention it in your cookie or privacy policy.

You remain responsible for making sure your affiliate links, disclosures and analytics meet the privacy, advertising and affiliate rules that apply to your site.

= Where does the plugin store its data? =

Links are private `kitgenix_aff_link` posts, organised with the `kitgenix_aff_group` and `kitgenix_aff_tag` taxonomies. Post meta holds each link's destination, click count, `rel` value, enabled state, campaign note, schedule, fallback, rotation and weights, geo/device rules, click ID parameter, keywords, product details (`_kitgenix_affiliate_product`), health fields and capped destination history. Scanned posts carry `_kitgenix_aff_index`, `_kitgenix_aff_has_links` and `_kitgenix_aff_raw_count`.

The plugin's own aggregate tables are `{prefix}kitgenix_aff_click_stats` (daily clicks per link, source, placement and referrer host), `{prefix}kitgenix_aff_variant_stats` (daily clicks, conversions and revenue per destination) and `{prefix}kitgenix_aff_post_clicks` (daily clicks per referring post and link).

Settings are stored in `kitgenix_affiliate_link_manager_settings`. Other options hold the analytics schema version, totals, health-check progress and trend, the event log, scan progress, the keyword map, conversion batches (for undo) and the postback token.

Blocks: `kitgenix-affiliate/product-box`, `kitgenix-affiliate/comparison-table` and `kitgenix-affiliate/disclosure`. Shortcodes: `[kitgenix_affiliate_product id=""]`, `[kitgenix_affiliate_comparison ids="" highlight=""]` and `[kitgenix_affiliate_disclosure]`.

= Which hooks can developers use? =

Filters:

* `kitgenix_affiliate_destination_url` - the resolved destination before redirect.
* `kitgenix_affiliate_redirect_status` - the HTTP redirect status.
* `kitgenix_affiliate_slug_cache_ttl` - the slug lookup cache lifetime.
* `kitgenix_affiliate_manage_capability` - the capability needed to manage links.
* `kitgenix_affiliate_picker_capability` - the capability needed for the block editor picker. Default: `edit_posts`.
* `kitgenix_affiliate_health_check_timeout` - the health-check timeout.
* `kitgenix_affiliate_max_import_items` - the maximum import rows. Default: 2,000.
* `kitgenix_affiliate_list_records_limit` - the maximum records loaded by REST/WP-CLI lists, exports and matching. Default: 5,000.
* `kitgenix_affiliate_destination_history_limit` - history entries kept per link. Default: 50.
* `kitgenix_affiliate_redirect_no_cache` - return false to let page caches cache redirects. Default: true.
* `kitgenix_affiliate_network_patterns` - the affiliate networks the scanner recognises.
* `kitgenix_affiliate_scan_post_types` - the post types the scanner indexes.
* `kitgenix_affiliate_autolink_should_run` - stop auto-linking for a post. Receives `$should_run, $post`.
* `kitgenix_affiliate_autolink_excluded` - exclude a post from auto-linking. Receives `$excluded, $post_id`.
* `kitgenix_affiliate_autolink_html` - the markup of an auto-inserted link. Receives `$html, $link_id, $text`.
* `kitgenix_affiliate_disclosure_should_insert` - stop the automatic disclosure for a post. Receives `$should_insert, $post, $content`.
* `kitgenix_affiliate_disclosure_html` - the disclosure markup. Receives `$html, $style, $text`.
* `kitgenix_affiliate_disclosure_phrases` - the phrases that count as an existing disclosure.
* `kitgenix_affiliate_product_box_html` - product box markup. Receives `$html, $link_id, $product, $args`.
* `kitgenix_affiliate_comparison_table_html` - comparison table markup. Receives `$html, $link_ids, $highlight_id`.
* `kitgenix_affiliate_product_button_text` - the default button label ("Check price").
* `kitgenix_affiliate_structured_data` - change or remove a post's Product/Review JSON-LD. Receives `$schema, $post, $link_ids`.
* `kitgenix_affiliate_schema_report_min_links` - links a post needs before missing schema is reported. Default: 3.
* `kitgenix_affiliate_worklist_issue_types` - worklist issue labels and weights.
* `kitgenix_affiliate_post_traffic_estimate` - your own traffic figure for ranking a post. Receives `$clicks, $post_id`.
* `kitgenix_affiliate_pre_visitor_country` - return a two-letter code to skip country detection.
* `kitgenix_affiliate_visitor_country` - the detected country. Receives `$country, $source`.
* `kitgenix_affiliate_trust_cloudflare_country` - force trust of `CF-IPCountry`. Receives `$trust, $remote_addr`.
* `kitgenix_affiliate_cloudflare_ip_ranges` - the Cloudflare IP ranges used for that check.
* `kitgenix_affiliate_client_ip` - the client IP used for local GeoIP lookups.

Actions:

* `kitgenix_affiliate_redirected` - after the click is counted, just before the redirect. Receives the post ID, slug, destination and HTTP status.
* `kitgenix_affiliate_conversion_recorded` - when a postback is accepted. Receives the link ID, destination key and amount.

Scheduled events: `kitgenix_affiliate_run_health_checks` and `kitgenix_affiliate_run_health_checks_once` (with a custom `kitgenix_affiliate_thirty_minutes` schedule for the 30-minute interval), `kitgenix_affiliate_content_scan`, `kitgenix_affiliate_content_rescan_weekly` and `kitgenix_affiliate_send_digest`. If WP-Cron is not running, a stalled scan continues when the Content or Insights tab is opened.

== Screenshots ==

1. Affiliate Links list with branded short URLs, destinations, click counts, health status, search, filters, sorting, and bulk actions.
2. Add/Edit Link interface with destination, slug, schedule, fallback URL, rotation, group, tags, campaign note, rel guidance, and click count.
3. Analytics snapshot with recent totals, timeline, top sources, top referrers, and top placements.
4. Destination health summary with healthy, warning, and critical states plus on-demand checking.
5. Settings screen for redirect prefix, redirect type, list size, health-check timing, and uninstall cleanup.
6. CSV/JSON import panel for moving or updating link records.
7. Searchable activity log with diagnostic context and outcomes.

== External Services ==

= Affiliate destination websites =

When a visitor follows a branded affiliate link, their browser is redirected to the destination URL configured by the site administrator. That destination is an external service/site selected by the administrator and is not controlled by this plugin. The destination will receive the request after redirect according to normal web behaviour and its own privacy terms.

= Destination health checking =

When destination health checks run, WordPress sends a server-side HTTP request to the destination URL configured for the affiliate link. This is required to determine response status, redirects, and final destination health. The remote destination may receive the requesting server's IP address and standard HTTP request information.

= Product snapshot fetching =

When an administrator clicks **Fill empty fields from the destination page** or **Refresh snapshot** on a link (or uses the matching REST route or `wp kitgenix-affiliate link fetch-product`), WordPress requests that link's destination page once. It reads the page's product structured data or Open Graph tags, and may download the product image into the Media Library. The request uses WordPress's safe HTTP API, is limited to 1 MB, and never runs automatically or for visitors. The merchant receives your server's IP address and standard request information, under its own terms and privacy policy.

= Country detection =

Geo rules do not call an external GeoIP service. They use request headers your CDN already sends, server variables, an optional local database file you provide, or WooCommerce's geolocation. If you use WooCommerce geolocation, WooCommerce's own database download settings apply.

= Email digest =

The optional content health digest is sent through your site's own `wp_mail()` setup to the addresses you configure.

= WordPress.org plugin information =

The shared Kitgenix admin interface can request public plugin-directory information from WordPress.org, such as active-install or rating/media information used in Kitgenix screens. This request is administrative and is not required for public affiliate-link redirects.

WordPress.org terms/privacy: https://wordpress.org/about/privacy/

The plugin does not require a Kitgenix cloud service to process affiliate redirects or aggregate click tracking.

== Support ==

For product information and Kitgenix resources, visit [Kitgenix](https://kitgenix.com/).

When reporting an issue, include the plugin version, WordPress version, PHP version, relevant reproduction steps, and any non-sensitive diagnostic code shown by the activity/health tools. Do not post affiliate credentials, private destination tokens, or other secrets in public support channels.

== Support Development ==

If Kitgenix Affiliate Link Manager is useful to your site, you can support continued development by leaving a WordPress.org review, sharing constructive feedback, contributing code where appropriate, or using the donation link listed at the top of this readme.

== Credits ==

Kitgenix Affiliate Link Manager is developed by Kitgenix and built on WordPress APIs and conventions.

== Upgrade Notice ==

= 2.3.0 =
Adds content scanning with bulk convert and undo, auto-linking, disclosures, product boxes and schema, geo/device rules, weighted A/B tests with conversion goals, and a content health dashboard. Front-end features stay off until you enable them; existing links behave as before.

= 2.2.0 =
Adds a block editor affiliate link picker and destination change history with one-click restore. Recommended for all sites.

== Changelog ==

= 2.3.0 (8 December 2026) =

* New: Content scanner. A new Content tab indexes published posts and pages in the background and lists every raw affiliate URL that isn't a managed link yet. It recognises Amazon (tagged and short links), Awin, CJ, ShareASale, Impact, Rakuten, ClickBank and eBay Partner Network, plus your own host patterns. Posts are re-indexed on save and the site is re-scanned weekly.
* New: Bulk converter with undo. Select raw URLs, review the suggested names, and convert them into managed links (reusing an existing link with the same destination). The plugin then rewrites the URLs in every post that uses them and saves a revision of each post. Each batch appears under Recent Conversions with a one-click Undo, which restores the original URLs and trashes any created link that hasn't been clicked.
* New: Keyword auto-linking. Add keywords to a link and their first mentions in posts link to it when the page is shown. Stored content is never changed. Limits per post and per keyword are configurable, along with post types, exclusions, case sensitivity and new-tab behaviour. Headings, existing links, code, buttons and elements marked `data-kitgenix-noautolink` are skipped.
* New: Automatic affiliate disclosures. Add your disclosure at the top, bottom or both ends of posts that contain managed links, in a box, plain or italic style. Posts that already have a disclosure (shortcode, block or a matching phrase) are skipped. Includes an Affiliate Disclosure block, a `[kitgenix_affiliate_disclosure]` shortcode, and a compliance report (missing / auto-added / present) on the Content tab, REST API and WP-CLI.
* New: Product boxes and comparison tables. Each link can store product details: title, description, price, currency, rating, image, button text, badge, pros, cons and specs. Fill them in by hand, or take a one-off snapshot from the destination page's Product structured data or Open Graph tags; the image is copied into the Media Library. Show them with the Affiliate Product Box and Affiliate Comparison Table blocks or the `[kitgenix_affiliate_product]` and `[kitgenix_affiliate_comparison]` shortcodes. No live merchant API is used.
* New: Product and Review structured data (off by default). Adds Product JSON-LD, with an Offer and a Review including pros and cons, or an ItemList for several products. It is skipped on posts whose content already contains its own Product, Review or ItemList JSON-LD. A report lists posts with three or more affiliate links but no product schema.
* New: Geo and device rules. Up to 25 per-link rules send visitors to a different destination by country (including `EU`), device (mobile, tablet, desktop) or operating system (iOS, Android, Windows, macOS, Linux, ChromeOS), before rotation. Countries come from Cloudflare's `CF-IPCountry` header, which is only trusted from Cloudflare IP ranges or behind Kitgenix Turnstile's trusted proxy, from server GeoIP variables, from a local `.mmdb` country database (GeoLite2, DB-IP Lite, IP2Location LITE), or from WooCommerce geolocation. No external lookup is made and the country is never stored.
* New: Weighted split (A/B test) rotation mode, with a weight for the primary destination and an optional weight after each extra URL.
* New: Conversion goals. Set a click ID parameter on a link to add an anonymous reference to outgoing clicks, then paste the token-protected postback URL into your network to count conversions and revenue. A pixel mode is included. Optional WooCommerce attribution counts paid orders when a link points to your own store.
* New: Plain-language A/B winner report for rotated and geo-targeted links, on the link screen and the Insights tab, including whether the difference is statistically significant at 95% confidence.
* New: Insights tab. A ranked worklist of the posts that most need attention covers broken, expired, disabled, warning and unchecked links; missing links; raw URLs; missing disclosures; missing schema; and falling affiliate clicks. Posts are weighted by the affiliate clicks they send. The tab also has summary tiles, a health trend chart with a table view, and the test results.
* New: Content health email digest (daily or weekly, off by default) and a WordPress Dashboard widget.
* New: Aggregate click attribution per referring post, used to rank the worklist. It records a daily count per post and link only.
* New: REST routes for `/links/{id}/variants`, `/links/{id}/product/fetch`, `/content/scan`, `/content/raw-links`, `/content/convert`, `/content/conversions`, `/content/conversions/{batch}/undo`, `/insights/worklist`, `/insights/compliance`, `/insights/structured-data`, `/insights/health-trend` and the token-protected `/postback`.
* New: WP-CLI `wp kitgenix-affiliate content` command (`scan`, `raw-links`, `convert`, `undo`, `conversions`, `worklist`, `compliance`, `digest`). Also new: `variants` and `fetch-product` link subcommands, and `--primary-weight`, `--geo-rules`, `--keywords` and `--click-id-param` options on `create` and `update`.
* Improved: The Settings tab is now one form, with new cards for Disclosure & Compliance, Keyword Auto-linking, Content Scanning, Geo & Device Targeting, Conversion Tracking, Content Health and Structured Data.
* Improved: The Content and Insights tabs load only when opened, so the Links tab stays fast on large sites.
* Improved: Destination health checks now also check the destinations used by geo and device rules.
* Improved: Resetting a link's clicks also resets its A/B test results.
* Improved: CSV/JSON export and import include the new link fields: rotation weights, geo rules, click ID parameter, keywords and product details.
* Improved: REST link updates only change the fields you send. Product details can be partly updated.
* Improved: Destination History records changes made by the content converter as "Content scanner".
* Improved: Declared compatibility with WooCommerce High-Performance Order Storage and the Cart and Checkout blocks.
* Improved: Tested up to WordPress 7.2. The readme previously claimed WordPress 7.4, a version that does not exist yet, which the WordPress.org Plugin Check rejects. The "Tested up to" line is also removed from the main plugin file header, as Plugin Check now requires it to be declared only in `readme.txt`.
* Fix: The block editor link picker's labels ("Affiliate link", search, status names, etc.) could never be translated, because `block-editor.js` passed the text domain as a variable, which translation tools cannot read. It now uses the literal text domain, so these strings are in the `.pot` and in WordPress.org language packs.
* Fix: A previous version-bump pass had accidentally replaced every literal em dash ("—") in `DOCUMENTATION.md` with the version/date string. Restored (55 occurrences).
* Dev: New filters: `kitgenix_affiliate_network_patterns`, `kitgenix_affiliate_scan_post_types`, `kitgenix_affiliate_autolink_should_run`, `kitgenix_affiliate_autolink_excluded`, `kitgenix_affiliate_autolink_html`, `kitgenix_affiliate_disclosure_should_insert`, `kitgenix_affiliate_disclosure_html`, `kitgenix_affiliate_disclosure_phrases`, `kitgenix_affiliate_product_box_html`, `kitgenix_affiliate_comparison_table_html`, `kitgenix_affiliate_product_button_text`, `kitgenix_affiliate_structured_data`, `kitgenix_affiliate_schema_report_min_links`, `kitgenix_affiliate_worklist_issue_types`, `kitgenix_affiliate_post_traffic_estimate`, `kitgenix_affiliate_pre_visitor_country`, `kitgenix_affiliate_visitor_country`, `kitgenix_affiliate_trust_cloudflare_country`, `kitgenix_affiliate_cloudflare_ip_ranges` and `kitgenix_affiliate_client_ip`. New action: `kitgenix_affiliate_conversion_recorded`.
* Dev: New tables `{prefix}kitgenix_aff_variant_stats` and `{prefix}kitgenix_aff_post_clicks`, and new scheduled events `kitgenix_affiliate_content_scan`, `kitgenix_affiliate_content_rescan_weekly` and `kitgenix_affiliate_send_digest`. All are removed by deactivation or uninstall as appropriate.
* Dev: Added a dependency-free MaxMind DB (`.mmdb`) reader supporting 24, 28 and 32-bit records and IPv4 and IPv6 trees. It reads with seeks, so the database is never loaded into memory.
* Dev: Removed several unreferenced internal helper methods left over from earlier refactors (`Settings::get_delete_data_on_uninstall()`, `Health_Checks::get_health_code()`, `Event_Log::get_log_text()`, `Affiliate_Link_Post_Type::get_primary_group_slug()`, `Affiliate_Link_Post_Type::get_tag_slugs()`) that were no longer called anywhere in the plugin.
* Dev: Removed an unused duplicate brand icon file (`assets/images/logos/kitgenix-white-favixon.svg`, a typo'd duplicate of `kitgenix-white-favicon.svg`) and stray macOS `.DS_Store` files.
* Documentation: Updated the readme, `DOCUMENTATION.md` and the `.pot` translation template for the new features.
* Dev: Reviewed with the official WordPress.org Plugin Check tool. Flagged lines are fixed, or annotated where the code is already safe (multi-line escaped admin output, prepared queries with array arguments, and the standard `DONOTCACHEPAGE` constants). Number field limits are now escaped too.
* Dev: Release packages leave out development notes (`ROADMAP.md`, `DOCUMENTATION.md`, `YOUTUBE-SCRIPT.md`) through new `.distignore` and `.gitattributes` files.
* Documentation: Reorganised the readme to fit WordPress.org's length limits. Settings are summarised under Installation, and the developer, data, security and uninstall details are now FAQ entries.

= 2.2.0 (30 October 2026) =

* Fix: Sequential rotation could stick to one destination on sites running a persistent object cache (Redis, Memcached), because an atomic click-count update bypassed WordPress's post meta cache. The cache is now cleared immediately after each click is recorded.
* Fix: The network-wide click total could drift under concurrent traffic. It's now updated with an atomic SQL increment instead of a read-then-write, the same approach already used for each link's own click count.
* Security/Improved: Redirects are no longer cacheable by page caches and CDNs, which could otherwise freeze rotation/scheduling/expiry, skip click counting, and let search engines index short `/go/` URLs. Redirects now send no-cache headers and `X-Robots-Tag: noindex, nofollow`, set the `DONOTCACHEPAGE`/`DONOTCACHEDB` constants, and exclude the redirect prefix from WP Rocket.
* New: Added an Affiliate Link picker to the block editor. Choose "Affiliate link" from the rich-text toolbar's More menu to search saved links by name or slug and insert their branded short URL. The link's `rel` value is applied automatically, with an optional "Open in new tab" toggle. If no text is selected, the link name is inserted as the anchor text.
* New: Added `GET /links/picker` to the REST API. It is a lightweight name/slug search for the editor picker, available to users with `edit_posts` (filterable via `kitgenix_affiliate_picker_capability`). It returns names and short URLs only, never destination URLs.
* New: Added Destination History. Every destination change, including the original address when a link is created, is recorded with who made it, when, and where it came from (Admin, REST API, WP-CLI, Import, Duplicate or Restore). Up to 50 entries are kept per link, filterable via `kitgenix_affiliate_destination_history_limit`.
* New: The Edit Link screen now has a Destination History panel with one-click "Restore previous" and "Restore original" actions. A new "History" row action on the Links table opens it.
* New: Added `GET /links/{id}/history` and `POST /links/{id}/history/{entry}/restore` to the REST API.
* New: Added `history` and `restore-destination` WP-CLI subcommands.
* Improved: Destination restores are recorded in the Log tab.
* Fix: The shared "kitgenix" icon collection/icon was registered unconditionally on `init`, so on a site running more than one Kitgenix plugin, every plugin after the first to load triggered an "Icon collection is already registered" notice. It is now only registered if not already present.
* Improved: Raised the minimum PHP version to 8.2 (`Requires PHP: 8.2`). The activation check now also blocks activation on PHP versions below 8.2.
* Improved: Tested up to WordPress 7.4, and reviewed for compatibility with PHP 8.2 to 8.5. The full codebase passes syntax checks on PHP 8.5 and a PHPCompatibility scan for PHP 8.2–8.5, and uses no dynamic properties or functions deprecated in PHP 8.2–8.5.
* Dev: Removed the PluginScore verification code from the readme, as Kitgenix Plugin Score has been discontinued.
* Dev: Bumped the version to 2.2.0 across the plugin.
* Documentation: Shortened the readme's Description section and moved the detailed feature write-ups into a new Other Notes section, so the plugin directory no longer truncates the Description for exceeding the 2,500-character limit.
* Documentation: Regenerated the `.pot` translation template for 2.2.0.
* Documentation: The readme changelog now lists only the current release. The full release history is in `CHANGELOG.md`.

Full release history is available in the plugin's `CHANGELOG.md` file.
