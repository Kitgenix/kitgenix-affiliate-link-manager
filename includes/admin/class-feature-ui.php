<?php
namespace KitgenixAffiliateLinkManager\Admin;

defined( 'ABSPATH' ) || exit;

use KitgenixAffiliateLinkManager\Core\Affiliate_Link_Post_Type;
use KitgenixAffiliateLinkManager\Core\Content_Index;
use KitgenixAffiliateLinkManager\Core\Conversion_Tracking;
use KitgenixAffiliateLinkManager\Core\Disclosure;
use KitgenixAffiliateLinkManager\Core\Event_Log;
use KitgenixAffiliateLinkManager\Core\Geo_Targeting;
use KitgenixAffiliateLinkManager\Core\Insights;
use KitgenixAffiliateLinkManager\Core\Product_Display;
use KitgenixAffiliateLinkManager\Core\Rest_API;
use KitgenixAffiliateLinkManager\Core\Settings;
use KitgenixAffiliateLinkManager\Core\Variant_Stats;

/**
 * Admin screens and fields for the 2.3.0 features: the Content and Insights tabs, the extra
 * settings cards, the extra link fields (keywords, geo/device rules, weights, click ID,
 * product details) and their admin-post handlers.
 */
final class Feature_UI {

    private const PAGE_SLUG = 'kitgenix-affiliate-link-manager';

    public static function init(): void {
        \add_action( 'admin_post_kitgenix_affiliate_content_scan', [ __CLASS__, 'handle_content_scan' ] );
        \add_action( 'admin_post_kitgenix_affiliate_content_convert', [ __CLASS__, 'handle_content_convert' ] );
        \add_action( 'admin_post_kitgenix_affiliate_content_undo', [ __CLASS__, 'handle_content_undo' ] );
        \add_action( 'admin_post_kitgenix_affiliate_send_digest', [ __CLASS__, 'handle_send_digest' ] );
        \add_action( 'admin_post_kitgenix_affiliate_regenerate_postback_token', [ __CLASS__, 'handle_regenerate_token' ] );
        \add_action( 'admin_post_kitgenix_affiliate_product_fetch', [ __CLASS__, 'handle_product_fetch' ] );
        \add_action( 'admin_post_kitgenix_affiliate_reset_variant_stats', [ __CLASS__, 'handle_reset_variant_stats' ] );
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private static function can_manage(): bool {
        return \current_user_can( Rest_API::get_manage_capability() );
    }

    private static function tab_url( string $tab, array $args = [] ): string {
        return \add_query_arg( array_merge( [ 'page' => self::PAGE_SLUG, 'tab' => $tab ], $args ), \admin_url( 'admin.php' ) );
    }

    private static function action_url( string $action, array $args = [] ): string {
        return \add_query_arg(
            array_merge(
                [
                    'action' => $action,
                    'nonce'  => \wp_create_nonce( $action ),
                ],
                $args
            ),
            \admin_url( 'admin-post.php' )
        );
    }

    /**
     * Capability + nonce gate shared by every handler.
     */
    private static function verify( string $action, string $field = 'nonce' ): void {
        if ( ! self::can_manage() ) {
            \wp_die( \esc_html__( 'Forbidden', 'kitgenix-affiliate-link-manager' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- This is the nonce check.
        $nonce = isset( $_REQUEST[ $field ] ) ? \sanitize_text_field( \wp_unslash( $_REQUEST[ $field ] ) ) : '';
        if ( $nonce === '' || ! \wp_verify_nonce( $nonce, $action ) ) {
            Event_Log::record(
                $action,
                'error',
                \__( 'A security token for this admin action was missing or did not verify.', 'kitgenix-affiliate-link-manager' ),
                'nonce_invalid'
            );
            \wp_die( \esc_html__( 'Invalid nonce', 'kitgenix-affiliate-link-manager' ) );
        }
    }

    private static function redirect( string $url ): void {
        \wp_safe_redirect( $url );
        exit;
    }

    private static function card_head( string $title, string $description = '', string $actions = '' ): string {
        return '<div class="kitgenix-card-head"><div class="kitgenix-card-head-main"><div class="kitgenix-card-head-text">'
            . '<h2>' . \esc_html( $title ) . '</h2>'
            . ( $description !== '' ? '<p>' . \esc_html( $description ) . '</p>' : '' )
            . '</div></div>'
            . ( $actions !== '' ? '<div class="kitgenix-card-head-actions">' . $actions . '</div>' : '' )
            . '</div>';
    }

    private static function empty_state( string $title, string $text ): string {
        return '<div class="kitgenix-empty-state"><p class="kitgenix-empty-state-title"><strong>' . \esc_html( $title ) . '</strong></p><p class="kitgenix-muted">' . \esc_html( $text ) . '</p></div>';
    }

    private static function name( string $key ): string {
        return Settings::OPTION_NAME . '[' . $key . ']';
    }

    private static function toggle_row( string $key, string $label, string $toggle_label, string $description = '' ): void {
        $id = 'kitgenix_affiliate_' . $key;
        echo '<div class="kitgenix-setting-row">'
            . '<div class="kitgenix-setting-row-label"><label for="' . \esc_attr( $id ) . '">' . \esc_html( $label ) . '</label>'
            . ( $description !== '' ? '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p>' : '' )
            . '</div>'
            . '<div class="kitgenix-setting-row-control"><label class="kitgenix-toggle">'
            . '<input type="checkbox" id="' . \esc_attr( $id ) . '" class="kitgenix-toggle-input" name="' . \esc_attr( self::name( $key ) ) . '" value="1"' . \checked( Settings::get_bool( $key ), true, false ) . ' />'
            . '<span class="kitgenix-toggle-track"><span class="kitgenix-toggle-thumb"></span></span>'
            . '<span class="kitgenix-toggle-label">' . \esc_html( $toggle_label ) . '</span>'
            . '</label></div></div>';
    }

    private static function number_row( string $key, string $label, string $description, int $min, int $max ): void {
        $id = 'kitgenix_affiliate_' . $key;
        echo '<div class="kitgenix-setting-row">'
            . '<div class="kitgenix-setting-row-label"><label for="' . \esc_attr( $id ) . '">' . \esc_html( $label ) . '</label>'
            . '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p></div>'
            . '<div class="kitgenix-setting-row-control"><input type="number" id="' . \esc_attr( $id ) . '" name="' . \esc_attr( self::name( $key ) ) . '" value="' . \esc_attr( (string) Settings::get_int( $key, $min, $max ) ) . '" min="' . \esc_attr( (string) $min ) . '" max="' . \esc_attr( (string) $max ) . '" step="1" class="small-text" /></div>'
            . '</div>';
    }

    /**
     * @param array<string,string> $options
     */
    private static function select_row( string $key, string $label, string $description, array $options ): void {
        $id      = 'kitgenix_affiliate_' . $key;
        $current = (string) Settings::get( $key );
        $html    = '';
        foreach ( $options as $value => $text ) {
            $html .= '<option value="' . \esc_attr( $value ) . '"' . \selected( $current, $value, false ) . '>' . \esc_html( $text ) . '</option>';
        }

        echo '<div class="kitgenix-setting-row">'
            . '<div class="kitgenix-setting-row-label"><label for="' . \esc_attr( $id ) . '">' . \esc_html( $label ) . '</label>'
            . ( $description !== '' ? '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p>' : '' )
            . '</div>'
            . '<div class="kitgenix-setting-row-control"><select id="' . \esc_attr( $id ) . '" name="' . \esc_attr( self::name( $key ) ) . '">' . $html . '</select></div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Options escaped above.
            . '</div>';
    }

    private static function textarea_row( string $key, string $label, string $description, string $value, int $rows = 4, string $placeholder = '' ): void {
        $id = 'kitgenix_affiliate_' . $key;
        echo '<div class="kitgenix-setting-row kitgenix-setting-row-stacked">'
            . '<div class="kitgenix-setting-row-label"><label for="' . \esc_attr( $id ) . '">' . \esc_html( $label ) . '</label>'
            . '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p></div>'
            . '<div class="kitgenix-setting-row-control"><textarea id="' . \esc_attr( $id ) . '" name="' . \esc_attr( self::name( $key ) ) . '" rows="' . (int) $rows . '" class="large-text"' . ( $placeholder !== '' ? ' placeholder="' . \esc_attr( $placeholder ) . '"' : '' ) . '>' . \esc_textarea( $value ) . '</textarea></div>'
            . '</div>';
    }

    private static function text_row( string $key, string $label, string $description, string $placeholder = '', string $class = 'regular-text' ): void {
        $id = 'kitgenix_affiliate_' . $key;
        echo '<div class="kitgenix-setting-row">'
            . '<div class="kitgenix-setting-row-label"><label for="' . \esc_attr( $id ) . '">' . \esc_html( $label ) . '</label>'
            . '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p></div>'
            . '<div class="kitgenix-setting-row-control"><input type="text" id="' . \esc_attr( $id ) . '" name="' . \esc_attr( self::name( $key ) ) . '" value="' . \esc_attr( (string) Settings::get( $key ) ) . '" class="' . \esc_attr( $class ) . '"' . ( $placeholder !== '' ? ' placeholder="' . \esc_attr( $placeholder ) . '"' : '' ) . ' /></div>'
            . '</div>';
    }

    private static function post_types_row( string $key, string $label, string $description ): void {
        $selected = Settings::get_post_types( $key );
        $types    = \get_post_types( [ 'public' => true ], 'objects' );
        $html     = '';
        foreach ( $types as $type ) {
            if ( $type->name === 'attachment' || $type->name === Affiliate_Link_Post_Type::POST_TYPE ) {
                continue;
            }
            $html .= '<label class="kitgenix-checkbox-inline" style="display:inline-flex;align-items:center;gap:6px;margin:0 16px 6px 0;">'
                . '<input type="checkbox" name="' . \esc_attr( self::name( $key ) ) . '[]" value="' . \esc_attr( $type->name ) . '"' . \checked( \in_array( $type->name, $selected, true ), true, false ) . ' /> '
                . \esc_html( (string) $type->labels->name ) . '</label>';
        }

        // An empty hidden value keeps the key present when every box is unticked.
        echo '<div class="kitgenix-setting-row kitgenix-setting-row-stacked">'
            . '<div class="kitgenix-setting-row-label"><span class="kitgenix-setting-row-title"><strong>' . \esc_html( $label ) . '</strong></span>'
            . '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p></div>'
            . '<div class="kitgenix-setting-row-control"><input type="hidden" name="' . \esc_attr( self::name( $key ) ) . '[]" value="" />' . $html . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
            . '</div>';
    }

    // ---------------------------------------------------------------------
    // Settings cards (rendered inside the single settings <form>)
    // ---------------------------------------------------------------------

    public static function render_settings_cards(): void {
        // Disclosure.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-disclosure">' . self::card_head( \__( 'Disclosure & Compliance', 'kitgenix-affiliate-link-manager' ), \__( 'Automatically add an affiliate disclosure to posts that contain managed links. Posts that already have a disclosure are left alone.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes.
        self::toggle_row( 'disclosure_enabled', \__( 'Automatic disclosure', 'kitgenix-affiliate-link-manager' ), \__( 'Add the disclosure to posts with affiliate links', 'kitgenix-affiliate-link-manager' ), \__( 'Only posts that contain a managed short link, product box or comparison table get it.', 'kitgenix-affiliate-link-manager' ) );
        self::textarea_row( 'disclosure_text', \__( 'Disclosure text', 'kitgenix-affiliate-link-manager' ), \__( 'Basic formatting and links are allowed. Use the [kitgenix_affiliate_disclosure] shortcode or the Affiliate disclosure block to place it by hand.', 'kitgenix-affiliate-link-manager' ), Settings::get_disclosure_text(), 3 );
        self::select_row(
            'disclosure_position',
            \__( 'Position', 'kitgenix-affiliate-link-manager' ),
            \__( 'The FTC expects the disclosure before the first affiliate link, so "top" is the safest choice.', 'kitgenix-affiliate-link-manager' ),
            [
                'top'    => \__( 'Top of the post (recommended)', 'kitgenix-affiliate-link-manager' ),
                'bottom' => \__( 'Bottom of the post', 'kitgenix-affiliate-link-manager' ),
                'both'   => \__( 'Top and bottom', 'kitgenix-affiliate-link-manager' ),
            ]
        );
        self::select_row(
            'disclosure_style',
            \__( 'Style', 'kitgenix-affiliate-link-manager' ),
            '',
            [
                'box'    => \__( 'Box', 'kitgenix-affiliate-link-manager' ),
                'plain'  => \__( 'Plain text', 'kitgenix-affiliate-link-manager' ),
                'italic' => \__( 'Italic note', 'kitgenix-affiliate-link-manager' ),
            ]
        );
        self::post_types_row( 'disclosure_post_types', \__( 'Post types', 'kitgenix-affiliate-link-manager' ), \__( 'Where the automatic disclosure may be added.', 'kitgenix-affiliate-link-manager' ) );
        self::textarea_row( 'disclosure_phrases', \__( 'Existing disclosure phrases', 'kitgenix-affiliate-link-manager' ), \__( 'One per line. A post containing any of these phrases counts as already disclosed (case-insensitive).', 'kitgenix-affiliate-link-manager' ), (string) Settings::get( 'disclosure_phrases' ), 4 );
        echo '</div></div></div>';

        // Auto-linking.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-autolink">' . self::card_head( \__( 'Keyword Auto-linking', 'kitgenix-affiliate-link-manager' ), \__( 'Turn keywords in your posts into managed affiliate links. Add keywords to each link in the Links tab.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes.
        self::toggle_row( 'autolink_enabled', \__( 'Auto-linking', 'kitgenix-affiliate-link-manager' ), \__( 'Link keywords automatically when posts are displayed', 'kitgenix-affiliate-link-manager' ), \__( 'Your stored post content is never changed; links are added as the page is shown. Text in headings, existing links, code, buttons and product boxes is skipped.', 'kitgenix-affiliate-link-manager' ) );
        self::number_row( 'autolink_max_per_post', \__( 'Maximum links per post', 'kitgenix-affiliate-link-manager' ), \__( 'Total auto-links added to one post (1–50).', 'kitgenix-affiliate-link-manager' ), 1, 50 );
        self::number_row( 'autolink_max_per_keyword', \__( 'Maximum links per keyword', 'kitgenix-affiliate-link-manager' ), \__( 'How many times the same keyword may be linked in one post (1–10).', 'kitgenix-affiliate-link-manager' ), 1, 10 );
        self::post_types_row( 'autolink_post_types', \__( 'Post types', 'kitgenix-affiliate-link-manager' ), \__( 'Where keywords may be auto-linked.', 'kitgenix-affiliate-link-manager' ) );
        self::text_row( 'autolink_exclude_ids', \__( 'Excluded posts', 'kitgenix-affiliate-link-manager' ), \__( 'Comma-separated post or page IDs that should never be auto-linked.', 'kitgenix-affiliate-link-manager' ), '12, 345' );
        self::toggle_row( 'autolink_case_sensitive', \__( 'Case sensitive', 'kitgenix-affiliate-link-manager' ), \__( 'Only match keywords with exactly the same capitalization', 'kitgenix-affiliate-link-manager' ) );
        self::toggle_row( 'autolink_new_tab', \__( 'New tab', 'kitgenix-affiliate-link-manager' ), \__( 'Open auto-links in a new tab', 'kitgenix-affiliate-link-manager' ) );
        echo '</div></div></div>';

        // Scanning.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-scanning">' . self::card_head( \__( 'Content Scanning', 'kitgenix-affiliate-link-manager' ), \__( 'Which content the scanner indexes for managed links and raw affiliate URLs. The results power the Content and Insights tabs.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes.
        self::post_types_row( 'scan_post_types', \__( 'Post types to scan', 'kitgenix-affiliate-link-manager' ), \__( 'Published content of these types is indexed when saved and in a weekly background scan.', 'kitgenix-affiliate-link-manager' ) );
        self::textarea_row( 'scan_custom_patterns', \__( 'Extra affiliate patterns', 'kitgenix-affiliate-link-manager' ), \__( 'Amazon, Awin, CJ, ShareASale, Impact, Rakuten, ClickBank and eBay are built in. Add more, one per line: a domain (partner.example.com), a domain with path (example.com/ref), or a regular expression wrapped in slashes.', 'kitgenix-affiliate-link-manager' ), (string) Settings::get( 'scan_custom_patterns' ), 3, "partners.example.com\n/example\\.com\\/aff\\//" );
        echo '</div></div></div>';

        // Geo.
        $country = Geo_Targeting::get_visitor_country();
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-geo">' . self::card_head( \__( 'Geo & Device Targeting', 'kitgenix-affiliate-link-manager' ), \__( 'Where visitor countries come from for geo rules. Device and operating system rules need no setup.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes.
        self::select_row(
            'geo_country_source',
            \__( 'Country source', 'kitgenix-affiliate-link-manager' ),
            \__( 'Automatic tries Cloudflare\'s CF-IPCountry header (only trusted when the request really came through Cloudflare), then server GeoIP variables, then a local GeoIP database, then WooCommerce geolocation.', 'kitgenix-affiliate-link-manager' ),
            [
                'auto'        => \__( 'Automatic (recommended)', 'kitgenix-affiliate-link-manager' ),
                'cloudflare'  => \__( 'Cloudflare header only', 'kitgenix-affiliate-link-manager' ),
                'server'      => \__( 'Server GeoIP variables only', 'kitgenix-affiliate-link-manager' ),
                'mmdb'        => \__( 'Local GeoIP database only', 'kitgenix-affiliate-link-manager' ),
                'woocommerce' => \__( 'WooCommerce geolocation only', 'kitgenix-affiliate-link-manager' ),
                'off'         => \__( 'Off (ignore country rules)', 'kitgenix-affiliate-link-manager' ),
            ]
        );
        self::text_row( 'geo_mmdb_path', \__( 'GeoIP database file', 'kitgenix-affiliate-link-manager' ), \__( 'Optional. Path to a MaxMind-format .mmdb country database (e.g. GeoLite2-Country.mmdb or DB-IP Lite). Relative paths are read from the uploads folder.', 'kitgenix-affiliate-link-manager' ), 'kitgenix/GeoLite2-Country.mmdb', 'large-text' );
        echo '<p class="description">' . \esc_html( Geo_Targeting::describe_country_source() ) . ' '
            . \esc_html(
                $country !== ''
                    ? sprintf( /* translators: %s: two-letter country code. */ \__( 'Your country right now: %s.', 'kitgenix-affiliate-link-manager' ), $country )
                    : \__( 'Your country could not be detected on this request.', 'kitgenix-affiliate-link-manager' )
            ) . '</p>';
        echo '</div></div></div>';

        // Conversions.
        $woo_active = class_exists( 'WooCommerce' );
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-conversions">' . self::card_head( \__( 'Conversion Tracking', 'kitgenix-affiliate-link-manager' ), \__( 'Report sales back to the plugin so rotation tests can pick a winner by conversions, not just clicks.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes.
        echo '<div class="kitgenix-setting-row kitgenix-setting-row-stacked">'
            . '<div class="kitgenix-setting-row-label"><label for="kitgenix_affiliate_postback_url">' . \esc_html__( 'Postback / pixel URL', 'kitgenix-affiliate-link-manager' ) . '</label>'
            . '<p class="kitgenix-setting-row-desc">' . \esc_html__( 'Set a "Click ID parameter" on a link (e.g. subid). Each click then carries a unique reference. Paste this URL into your network\'s postback settings, replacing {ref} with the network\'s sub-ID macro and {amount} with its commission or sale macro. Add &pixel=1 to use it as an image pixel.', 'kitgenix-affiliate-link-manager' ) . '</p>'
            . '</div>'
            . '<div class="kitgenix-setting-row-control"><input type="text" id="kitgenix_affiliate_postback_url" class="large-text code" readonly value="' . \esc_attr( Conversion_Tracking::get_postback_url() ) . '" onclick="this.select();" />'
            . '<p><a class="button" href="' . \esc_url( self::action_url( 'kitgenix_affiliate_regenerate_postback_token' ) ) . '" onclick="return confirm(\'' . \esc_js( \__( 'Generate a new secret? Postbacks using the old URL will stop working.', 'kitgenix-affiliate-link-manager' ) ) . '\');">' . \esc_html__( 'Generate new secret', 'kitgenix-affiliate-link-manager' ) . '</a></p>'
            . '</div></div>';
        self::toggle_row(
            'woo_attribution',
            \__( 'WooCommerce attribution', 'kitgenix-affiliate-link-manager' ),
            \__( 'Credit WooCommerce orders to the link and destination the shopper clicked', 'kitgenix-affiliate-link-manager' ),
            $woo_active
                ? \__( 'For links that point to products in this store. A first-party cookie holds an anonymous click reference (no personal data); paid orders are credited with their total.', 'kitgenix-affiliate-link-manager' )
                : \__( 'WooCommerce is not active on this site.', 'kitgenix-affiliate-link-manager' )
        );
        self::number_row( 'attribution_cookie_days', \__( 'Attribution window', 'kitgenix-affiliate-link-manager' ), \__( 'Days an order can still be credited after the click (1–90).', 'kitgenix-affiliate-link-manager' ), 1, 90 );
        echo '</div></div></div>';

        // Content health.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-health">' . self::card_head( \__( 'Content Health', 'kitgenix-affiliate-link-manager' ), \__( 'How the Insights worklist judges your content, and how you hear about problems.', 'kitgenix-affiliate-link-manager' ), '<a class="button" href="' . \esc_url( self::action_url( 'kitgenix_affiliate_send_digest' ) ) . '">' . \esc_html__( 'Send test digest', 'kitgenix-affiliate-link-manager' ) . '</a>' ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes; actions escaped inline.
        self::number_row( 'stale_after_days', \__( 'Stale after', 'kitgenix-affiliate-link-manager' ), \__( 'Days without a successful health check before a link counts as stale (1–90).', 'kitgenix-affiliate-link-manager' ), 1, 90 );
        self::select_row(
            'digest_frequency',
            \__( '"Needs attention" email', 'kitgenix-affiliate-link-manager' ),
            \__( 'A short email listing the posts to fix first. Nothing is sent when nothing needs attention.', 'kitgenix-affiliate-link-manager' ),
            [
                'off'    => \__( 'Off', 'kitgenix-affiliate-link-manager' ),
                'daily'  => \__( 'Daily', 'kitgenix-affiliate-link-manager' ),
                'weekly' => \__( 'Weekly', 'kitgenix-affiliate-link-manager' ),
            ]
        );
        self::text_row( 'digest_recipients', \__( 'Recipients', 'kitgenix-affiliate-link-manager' ), \__( 'Comma-separated email addresses. Leave empty to use the site admin email.', 'kitgenix-affiliate-link-manager' ), (string) \get_option( 'admin_email' ), 'large-text' );
        self::toggle_row( 'dashboard_widget', \__( 'Dashboard widget', 'kitgenix-affiliate-link-manager' ), \__( 'Show "Affiliate links: needs attention" on the WordPress dashboard', 'kitgenix-affiliate-link-manager' ) );
        echo '</div></div></div>';

        // Structured data.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-settings-schema">' . self::card_head( \__( 'Structured Data', 'kitgenix-affiliate-link-manager' ), \__( 'Output schema.org Product and Review markup for links with product details, so search engines can show prices and ratings.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body"><div class="kitgenix-settings-group">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_head escapes.
        self::toggle_row( 'structured_data_enabled', \__( 'Product markup', 'kitgenix-affiliate-link-manager' ), \__( 'Add Product/Review JSON-LD to posts that use links with a price or rating', 'kitgenix-affiliate-link-manager' ), \__( 'Turn this off if your SEO plugin already outputs product schema for these posts.', 'kitgenix-affiliate-link-manager' ) );
        self::text_row( 'structured_data_currency', \__( 'Default currency', 'kitgenix-affiliate-link-manager' ), \__( 'Three-letter code used when a price has no currency symbol, e.g. USD, GBP, EUR.', 'kitgenix-affiliate-link-manager' ), 'USD', 'small-text' );
        echo '</div></div></div>';
    }

    // ---------------------------------------------------------------------
    // Link form fields
    // ---------------------------------------------------------------------

    private static function field_row( string $id, string $label, string $description, string $control, bool $stacked = true ): string {
        return '<div class="kitgenix-setting-row' . ( $stacked ? ' kitgenix-setting-row-stacked' : '' ) . '">'
            . '<div class="kitgenix-setting-row-label"><label for="' . \esc_attr( $id ) . '">' . \esc_html( $label ) . '</label>'
            . ( $description !== '' ? '<p class="kitgenix-setting-row-desc">' . \esc_html( $description ) . '</p>' : '' )
            . '</div><div class="kitgenix-setting-row-control">' . $control . '</div></div>';
    }

    /**
     * Keywords, geo/device rules, primary weight and click ID fields.
     *
     * @param string $context 'page' (add/edit form) or 'modal' (quick-edit modal, filled by JS).
     */
    public static function render_link_fields( int $link_id, string $context = 'page' ): void {
        $modal  = $context === 'modal';
        $prefix = $modal ? 'kitgenix_affiliate_modal_' : 'kitgenix_affiliate_';

        $keywords = ! $modal && $link_id ? implode( "\n", Affiliate_Link_Post_Type::get_keywords( $link_id ) ) : '';
        $geo      = ! $modal && $link_id ? Geo_Targeting::rules_to_text( Affiliate_Link_Post_Type::get_geo_rules( $link_id ) ) : '';
        $weight   = ! $modal && $link_id ? Affiliate_Link_Post_Type::get_primary_weight( $link_id ) : null;
        $click    = ! $modal && $link_id ? Affiliate_Link_Post_Type::get_click_id_param( $link_id ) : '';
        $fill     = static fn( string $attr ): string => $modal ? ' data-kitgenix-fill="' . \esc_attr( $attr ) . '"' : '';

        echo '<input type="hidden" name="kitgenix_feature_fields" value="1" />';
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- field_row() and card_head() escape their label and description; every control and attribute below is built from esc_attr()/esc_url()/esc_textarea()/esc_html() values.

        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field_row escapes; control built with esc_* below.
            $prefix . 'primary_weight',
            \__( 'Primary destination weight', 'kitgenix-affiliate-link-manager' ),
            \__( 'For weighted rotation: the share of traffic the primary destination gets, e.g. 70. Give other destinations a weight by adding it after the URL, e.g. "https://example.com/b 30". Destinations without a weight share what is left.', 'kitgenix-affiliate-link-manager' ),
            '<input type="number" id="' . \esc_attr( $prefix . 'primary_weight' ) . '" name="primary_weight" min="0" max="1000" step="1" class="small-text" value="' . \esc_attr( null === $weight ? '' : (string) $weight ) . '"' . $fill( 'primary-weight' ) . ' />',
            false
        );

        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            $prefix . 'geo_rules',
            \__( 'Geo & device rules', 'kitgenix-affiliate-link-manager' ),
            \__( 'Optional. One rule per line, checked from the top; the first match wins and everyone else gets the normal destination. Match on country (two-letter codes, EU for all EU countries), device (mobile, tablet, desktop) or os (ios, android, windows, macos, linux).', 'kitgenix-affiliate-link-manager' ),
            '<textarea id="' . \esc_attr( $prefix . 'geo_rules' ) . '" name="geo_rules" rows="3" class="large-text code" placeholder="' . \esc_attr( "country: GB, IE => https://example.co.uk/product\ncountry: EU => https://example.de/product\nos: ios => https://apps.apple.com/app/id123" ) . '"' . $fill( 'geo-rules' ) . '>' . \esc_textarea( $geo ) . '</textarea>'
        );

        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            $prefix . 'click_id_param',
            \__( 'Click ID parameter', 'kitgenix-affiliate-link-manager' ),
            \__( 'Optional. Your network\'s sub-ID parameter (e.g. subid, sid, clickref, u1). Each click gets an anonymous reference so postback conversions are credited to the right destination.', 'kitgenix-affiliate-link-manager' ),
            '<input type="text" id="' . \esc_attr( $prefix . 'click_id_param' ) . '" name="click_id_param" class="regular-text code" value="' . \esc_attr( $click ) . '" placeholder="subid"' . $fill( 'click-id-param' ) . ' />',
            false
        );

        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            $prefix . 'keywords',
            \__( 'Auto-link keywords', 'kitgenix-affiliate-link-manager' ),
            Settings::get_bool( 'autolink_enabled' )
                ? \__( 'One keyword or phrase per line (up to 20). Matching text in your posts becomes this link.', 'kitgenix-affiliate-link-manager' )
                : \__( 'One keyword or phrase per line (up to 20). Turn on keyword auto-linking in Settings for these to take effect.', 'kitgenix-affiliate-link-manager' ),
            '<textarea id="' . \esc_attr( $prefix . 'keywords' ) . '" name="keywords" rows="2" class="large-text" placeholder="' . \esc_attr__( "best running shoes\ntrail shoes", 'kitgenix-affiliate-link-manager' ) . '"' . $fill( 'keywords' ) . '>' . \esc_textarea( $keywords ) . '</textarea>'
        );
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * data-* attributes for a links-table row's quick-edit trigger.
     */
    public static function row_data_attributes( int $link_id ): string {
        $weight = Affiliate_Link_Post_Type::get_primary_weight( $link_id );

        return ' data-keywords="' . \esc_attr( implode( "\n", Affiliate_Link_Post_Type::get_keywords( $link_id ) ) ) . '"'
            . ' data-geo-rules="' . \esc_attr( Geo_Targeting::rules_to_text( Affiliate_Link_Post_Type::get_geo_rules( $link_id ) ) ) . '"'
            . ' data-primary-weight="' . \esc_attr( null === $weight ? '' : (string) $weight ) . '"'
            . ' data-click-id-param="' . \esc_attr( Affiliate_Link_Post_Type::get_click_id_param( $link_id ) ) . '"';
    }

    /**
     * Product details section of the add/edit form.
     */
    public static function render_product_fields( int $link_id ): void {
        $product = $link_id ? Product_Display::get_product( $link_id ) : Product_Display::get_empty_product();
        $image   = Product_Display::get_image_url( $product, 'thumbnail' );

        echo '<input type="hidden" name="kitgenix_product_fields" value="1" />';
        echo '<input type="hidden" name="product[fetched_at]" value="' . \esc_attr( (string) (int) $product['fetched_at'] ) . '" />';
        echo '<input type="hidden" name="product[source_url]" value="' . \esc_attr( (string) $product['source_url'] ) . '" />';

        echo '<details class="kitgenix-affiliate-product-fields"' . ( Product_Display::is_empty( $product ) ? '' : ' open' ) . '>';
        echo '<summary><strong>' . \esc_html__( 'Product details', 'kitgenix-affiliate-link-manager' ) . '</strong> <span class="kitgenix-muted">' . \esc_html__( 'Used by product boxes, comparison tables and structured data', 'kitgenix-affiliate-link-manager' ) . '</span></summary>';

        if ( $link_id ) {
            echo '<p class="kitgenix-button-group">'
                . '<a class="button" href="' . \esc_url( self::action_url( 'kitgenix_affiliate_product_fetch', [ 'link_id' => $link_id ] ) ) . '">' . \esc_html__( 'Fill empty fields from the destination page', 'kitgenix-affiliate-link-manager' ) . '</a> '
                . '<a class="button" href="' . \esc_url( self::action_url( 'kitgenix_affiliate_product_fetch', [ 'link_id' => $link_id, 'overwrite' => 1 ] ) ) . '" onclick="return confirm(\'' . \esc_js( \__( 'Replace the title, description, price, rating and image with what the merchant page shows now?', 'kitgenix-affiliate-link-manager' ) ) . '\');">' . \esc_html__( 'Refresh snapshot', 'kitgenix-affiliate-link-manager' ) . '</a>'
                . '</p>';
            if ( ! empty( $product['fetched_at'] ) ) {
                echo '<p class="description">' . \esc_html(
                    sprintf(
                        /* translators: %s: date and time. */
                        \__( 'Snapshot taken %s. It is never refreshed automatically.', 'kitgenix-affiliate-link-manager' ),
                        \wp_date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), (int) $product['fetched_at'] )
                    )
                ) . '</p>';
            }
        } else {
            echo '<p class="description">' . \esc_html__( 'Save the link first to fetch details from the destination page automatically.', 'kitgenix-affiliate-link-manager' ) . '</p>';
        }

        echo '<div class="kitgenix-settings-group">';

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- field_row() and card_head() escape their label and description; every control and attribute below is built from esc_attr()/esc_url()/esc_textarea()/esc_html() values.
        $text = static function ( string $key, string $label, string $description = '', string $class = 'regular-text', string $placeholder = '' ) use ( $product ): void {
            echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
                'kitgenix_affiliate_product_' . $key,
                $label,
                $description,
                '<input type="text" id="' . \esc_attr( 'kitgenix_affiliate_product_' . $key ) . '" name="' . \esc_attr( 'product[' . $key . ']' ) . '" value="' . \esc_attr( (string) $product[ $key ] ) . '" class="' . \esc_attr( $class ) . '"' . ( $placeholder !== '' ? ' placeholder="' . \esc_attr( $placeholder ) . '"' : '' ) . ' />',
                false
            );
        };
        $lines = static function ( string $key, string $label, string $description, string $placeholder ) use ( $product ): void {
            echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
                'kitgenix_affiliate_product_' . $key,
                $label,
                $description,
                '<textarea id="' . \esc_attr( 'kitgenix_affiliate_product_' . $key ) . '" name="' . \esc_attr( 'product[' . $key . ']' ) . '" rows="3" class="large-text" placeholder="' . \esc_attr( $placeholder ) . '">' . \esc_textarea( implode( "\n", (array) $product[ $key ] ) ) . '</textarea>'
            );
        };

        $text( 'title', \__( 'Product name', 'kitgenix-affiliate-link-manager' ), \__( 'Leave empty to use the link name.', 'kitgenix-affiliate-link-manager' ), 'large-text' );
        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            'kitgenix_affiliate_product_description',
            \__( 'Short description', 'kitgenix-affiliate-link-manager' ),
            '',
            '<textarea id="kitgenix_affiliate_product_description" name="product[description]" rows="3" class="large-text">' . \esc_textarea( (string) $product['description'] ) . '</textarea>'
        );
        $text( 'price', \__( 'Price', 'kitgenix-affiliate-link-manager' ), \__( 'Shown exactly as typed, e.g. £49.99. Boxes show the date a fetched price was captured.', 'kitgenix-affiliate-link-manager' ), 'regular-text', '£49.99' );
        $text( 'currency', \__( 'Currency code', 'kitgenix-affiliate-link-manager' ), \__( 'Optional, for structured data. Detected from the price symbol when empty.', 'kitgenix-affiliate-link-manager' ), 'small-text', 'GBP' );
        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            'kitgenix_affiliate_product_rating',
            \__( 'Your rating', 'kitgenix-affiliate-link-manager' ),
            \__( 'Out of 5. Used for the star display and Review markup.', 'kitgenix-affiliate-link-manager' ),
            '<input type="number" id="kitgenix_affiliate_product_rating" name="product[rating]" min="0" max="5" step="0.1" class="small-text" value="' . \esc_attr( (string) $product['rating'] ) . '" />',
            false
        );

        echo self::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            'kitgenix_affiliate_product_image_url',
            \__( 'Image', 'kitgenix-affiliate-link-manager' ),
            \__( 'Choose from the media library, or paste an image URL. Fetched images are copied into your media library.', 'kitgenix-affiliate-link-manager' ),
            '<div class="kitgenix-affiliate-product-image" data-kitgenix-media-field>'
                . '<img src="' . \esc_url( $image ) . '" alt="" width="80" height="80" style="object-fit:contain;' . ( $image === '' ? 'display:none;' : '' ) . '" data-kitgenix-media-preview />'
                . '<input type="hidden" name="product[image_id]" value="' . \esc_attr( (string) (int) $product['image_id'] ) . '" data-kitgenix-media-id />'
                . '<p><button type="button" class="button" data-kitgenix-media-choose>' . \esc_html__( 'Choose image', 'kitgenix-affiliate-link-manager' ) . '</button> '
                . '<button type="button" class="button-link" data-kitgenix-media-remove' . ( $image === '' ? ' style="display:none;"' : '' ) . '>' . \esc_html__( 'Remove', 'kitgenix-affiliate-link-manager' ) . '</button></p>'
                . '<input type="url" id="kitgenix_affiliate_product_image_url" name="product[image_url]" value="' . \esc_attr( (string) $product['image_url'] ) . '" class="large-text" placeholder="https://" />'
                . '</div>'
        );

        $text( 'button_text', \__( 'Button text', 'kitgenix-affiliate-link-manager' ), \__( 'Defaults to "Check price".', 'kitgenix-affiliate-link-manager' ), 'regular-text', \__( 'Check price', 'kitgenix-affiliate-link-manager' ) );
        $text( 'badge', \__( 'Badge', 'kitgenix-affiliate-link-manager' ), \__( 'Optional label such as "Best value".', 'kitgenix-affiliate-link-manager' ) );
        $lines( 'pros', \__( 'Pros', 'kitgenix-affiliate-link-manager' ), \__( 'One per line (up to 10).', 'kitgenix-affiliate-link-manager' ), \__( "Great battery life\nLightweight", 'kitgenix-affiliate-link-manager' ) );
        $lines( 'cons', \__( 'Cons', 'kitgenix-affiliate-link-manager' ), \__( 'One per line (up to 10).', 'kitgenix-affiliate-link-manager' ), \__( 'No charger included', 'kitgenix-affiliate-link-manager' ) );
        $lines( 'specs', \__( 'Comparison rows', 'kitgenix-affiliate-link-manager' ), \__( 'One "Label: value" per line. Rows with the same label line up in comparison tables.', 'kitgenix-affiliate-link-manager' ), "Weight: 250 g\nBattery: 20 h\nWaterproof: Yes" );

        echo '</div></details>';
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Read the 2.3.0 link fields from a submitted link form.
     *
     * @return array<string,mixed> Extra keys for upsert_link().
     */
    public static function collect_link_fields_from_post(): array {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Called from handle_link_save() after its nonce check.
        $data = [];

        if ( ! empty( $_POST['kitgenix_feature_fields'] ) ) {
            $data['keywords']       = isset( $_POST['keywords'] ) ? \sanitize_textarea_field( \wp_unslash( $_POST['keywords'] ) ) : '';
            $data['geo_rules']      = isset( $_POST['geo_rules'] ) ? \sanitize_textarea_field( \wp_unslash( $_POST['geo_rules'] ) ) : '';
            $data['click_id_param'] = isset( $_POST['click_id_param'] ) ? \sanitize_text_field( \wp_unslash( $_POST['click_id_param'] ) ) : '';
            $data['primary_weight'] = isset( $_POST['primary_weight'] ) ? \sanitize_text_field( \wp_unslash( $_POST['primary_weight'] ) ) : '';
        }

        if ( ! empty( $_POST['kitgenix_product_fields'] ) && isset( $_POST['product'] ) && is_array( $_POST['product'] ) ) {
            // Each field is sanitized individually by Product_Display::sanitize_product().
            $raw     = \wp_unslash( $_POST['product'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $product = [];
            foreach ( [ 'title', 'price', 'currency', 'rating', 'image_url', 'button_text', 'badge', 'source_url' ] as $key ) {
                $product[ $key ] = isset( $raw[ $key ] ) ? \sanitize_text_field( (string) $raw[ $key ] ) : '';
            }
            foreach ( [ 'description', 'pros', 'cons', 'specs' ] as $key ) {
                $product[ $key ] = isset( $raw[ $key ] ) ? \sanitize_textarea_field( (string) $raw[ $key ] ) : '';
            }
            $product['image_id']   = isset( $raw['image_id'] ) ? \absint( $raw['image_id'] ) : 0;
            $product['fetched_at'] = isset( $raw['fetched_at'] ) ? \absint( $raw['fetched_at'] ) : 0;
            $data['product']       = $product;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return $data;
    }

    /**
     * Rotation/geo test report shown on the link edit screen.
     */
    public static function render_link_panels( int $link_id ): void {
        $report  = Variant_Stats::get_link_report( $link_id );
        $verdict = Variant_Stats::build_verdict( $report );
        if ( count( $report ) < 2 && empty( $report[0]['clicks'] ) && Affiliate_Link_Post_Type::get_click_id_param( $link_id ) === '' ) {
            return;
        }

        $badges = [
            'winner' => 'success',
            'early'  => 'warn',
            'tie'    => 'neutral',
            'clicks' => 'neutral',
            'none'   => 'muted',
        ];

        echo '<div class="kitgenix-card" id="kitgenix-affiliate-rotation-report" data-kitgenix-collapsible>'
            . '<button type="button" class="kitgenix-collapsible-trigger" aria-expanded="true"><span class="kitgenix-card-head-main"><span class="kitgenix-card-head-text">'
            . '<span class="kitgenix-collapsible-title">' . \esc_html__( 'Destination Test Results', 'kitgenix-affiliate-link-manager' ) . '</span>'
            . '<span class="kitgenix-collapsible-desc">' . \esc_html(
                sprintf(
                    /* translators: %d: number of days. */
                    \__( 'Clicks and conversions per destination over the last %d days.', 'kitgenix-affiliate-link-manager' ),
                    Variant_Stats::REPORT_DAYS
                )
            ) . '</span>'
            . '</span></span>'
            . '<svg class="kitgenix-collapsible-chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            . '</button><div class="kitgenix-collapsible-panel"><div class="kitgenix-card-body">';

        echo '<p><span class="kitgenix-badge ' . \esc_attr( $badges[ $verdict['level'] ] ?? 'neutral' ) . '">' . \esc_html( self::verdict_label( $verdict['level'] ) ) . '</span> ' . \esc_html( $verdict['message'] ) . '</p>';

        echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
            . '<th scope="col">' . \esc_html__( 'Destination', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Weight', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Clicks', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Conversions', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Conversion rate', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Revenue', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '</tr></thead><tbody>';
        foreach ( $report as $row ) {
            $is_winner = $verdict['winner'] !== '' && $verdict['winner'] === $row['key'];
            echo '<tr>'
                . '<td><strong>' . \esc_html( (string) $row['label'] ) . '</strong>' . ( $is_winner ? ' <span class="kitgenix-badge success">' . \esc_html__( 'Leading', 'kitgenix-affiliate-link-manager' ) . '</span>' : '' ) . '<br /><code class="kitgenix-muted" style="word-break:break-all;">' . \esc_html( (string) $row['url'] ) . '</code></td>'
                . '<td>' . \esc_html( null === $row['weight'] ? '–' : \number_format_i18n( (float) $row['weight'], 0 ) . '%' ) . '</td>'
                . '<td>' . \esc_html( \number_format_i18n( (int) $row['clicks'] ) ) . '</td>'
                . '<td>' . \esc_html( \number_format_i18n( (int) $row['conversions'] ) ) . '</td>'
                . '<td>' . \esc_html( \number_format_i18n( (float) $row['conversion_rate'], 2 ) . '%' ) . '</td>'
                . '<td>' . \esc_html( \number_format_i18n( (float) $row['revenue'], 2 ) ) . '</td>'
                . '</tr>';
        }
        echo '</tbody></table></div>';

        if ( Affiliate_Link_Post_Type::get_click_id_param( $link_id ) !== '' ) {
            echo '<p class="description">' . \esc_html__( 'Conversions arrive through the postback URL in Settings → Conversion Tracking.', 'kitgenix-affiliate-link-manager' ) . '</p>';
        }

        echo '<p><a class="button button-link-delete" href="' . \esc_url( self::action_url( 'kitgenix_affiliate_reset_variant_stats', [ 'link_id' => $link_id ] ) ) . '" onclick="return confirm(\'' . \esc_js( \__( 'Clear the test results for this link and start a fresh test?', 'kitgenix-affiliate-link-manager' ) ) . '\');">' . \esc_html__( 'Start a fresh test', 'kitgenix-affiliate-link-manager' ) . '</a></p>';

        echo '</div></div></div>';
    }

    private static function verdict_label( string $level ): string {
        switch ( $level ) {
            case 'winner':
                return \__( 'Winner', 'kitgenix-affiliate-link-manager' );
            case 'early':
                return \__( 'Too early', 'kitgenix-affiliate-link-manager' );
            case 'tie':
                return \__( 'Tied', 'kitgenix-affiliate-link-manager' );
            case 'clicks':
                return \__( 'Clicks only', 'kitgenix-affiliate-link-manager' );
            default:
                return \__( 'No test', 'kitgenix-affiliate-link-manager' );
        }
    }

    // ---------------------------------------------------------------------
    // Notices
    // ---------------------------------------------------------------------

    public static function render_notices(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only flags set by our own redirects.
        $code  = isset( $_GET['kitgenix_feature'] ) ? \sanitize_key( \wp_unslash( $_GET['kitgenix_feature'] ) ) : '';
        $count = isset( $_GET['kitgenix_count'] ) ? (int) $_GET['kitgenix_count'] : 0;
        $extra = isset( $_GET['kitgenix_count2'] ) ? (int) $_GET['kitgenix_count2'] : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( $code === '' ) {
            return;
        }

        $messages = [
            /* translators: %d: posts scanned. */
            'scan_done'     => sprintf( \_n( 'Content scan finished: %d post indexed.', 'Content scan finished: %d posts indexed.', $count, 'kitgenix-affiliate-link-manager' ), $count ),
            /* translators: %d: posts scanned so far. */
            'scan_running'  => sprintf( \__( 'Content scan started: %d posts indexed so far. The rest continues in the background.', 'kitgenix-affiliate-link-manager' ), $count ),
            /* translators: 1: links converted, 2: posts updated. */
            'converted'     => sprintf( \__( 'Converted %1$d link(s); %2$d post(s) updated. You can undo this under Recent conversions.', 'kitgenix-affiliate-link-manager' ), $count, $extra ),
            /* translators: 1: posts restored, 2: links trashed. */
            'undone'        => sprintf( \__( 'Conversion undone: %1$d post(s) restored and %2$d unused link(s) moved to the Trash.', 'kitgenix-affiliate-link-manager' ), $count, $extra ),
            'digest_sent'   => \__( 'Test digest sent.', 'kitgenix-affiliate-link-manager' ),
            'digest_failed' => \__( 'The digest could not be sent. Check that this site can send email.', 'kitgenix-affiliate-link-manager' ),
            'token'         => \__( 'A new postback secret was generated. Update the postback URL in your affiliate networks.', 'kitgenix-affiliate-link-manager' ),
            'fetched'       => \__( 'Product details updated from the destination page. Check them before publishing.', 'kitgenix-affiliate-link-manager' ),
            'variants'      => \__( 'Test results cleared. A fresh test starts with the next click.', 'kitgenix-affiliate-link-manager' ),
        ];

        if ( isset( $messages[ $code ] ) ) {
            $type = $code === 'digest_failed' ? 'error' : 'success';
            echo '<div class="kitgenix-notice kitgenix-notice-' . \esc_attr( $type ) . '" role="status"><div class="kitgenix-notice-body"><p class="kitgenix-notice-text">' . \esc_html( $messages[ $code ] ) . '</p></div>'
                . '<button type="button" class="kitgenix-notice-close" aria-label="' . \esc_attr__( 'Dismiss', 'kitgenix-affiliate-link-manager' ) . '">&times;</button></div>';
        }
    }

    // ---------------------------------------------------------------------
    // Content tab
    // ---------------------------------------------------------------------

    public static function render_content_tab(): void {
        Content_Index::maybe_continue_stalled_scan();
        $status  = Content_Index::get_status();
        $summary = Content_Index::get_summary();
        $state   = (string) ( $status['state'] ?? '' );

        // Scan card.
        $scan_form = '<form method="post" action="' . \esc_url( \admin_url( 'admin-post.php' ) ) . '" style="display:inline;">'
            . '<input type="hidden" name="action" value="kitgenix_affiliate_content_scan" />'
            . '<input type="hidden" name="nonce" value="' . \esc_attr( \wp_create_nonce( 'kitgenix_affiliate_content_scan' ) ) . '" />'
            . '<button type="submit" class="button button-primary">' . \esc_html( $state === '' ? \__( 'Scan content', 'kitgenix-affiliate-link-manager' ) : \__( 'Rescan content', 'kitgenix-affiliate-link-manager' ) ) . '</button></form>';

        echo '<div class="kitgenix-card">' . self::card_head( \__( 'Content Scanner', 'kitgenix-affiliate-link-manager' ), \__( 'Finds the managed links and raw affiliate URLs in your published content. Posts are re-indexed whenever they are saved, and everything is rescanned weekly.', 'kitgenix-affiliate-link-manager' ), $scan_form ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.

        if ( $state === '' ) {
            echo self::empty_state( \__( 'Not scanned yet', 'kitgenix-affiliate-link-manager' ), \__( 'Run the first scan to see which posts use affiliate links, convert raw affiliate URLs into managed links and fill the Insights worklist.', 'kitgenix-affiliate-link-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        } else {
            $tiles = [
                [ \__( 'Posts with affiliate links', 'kitgenix-affiliate-link-manager' ), \number_format_i18n( (int) $summary['posts_with_links'] ) ],
                [ \__( 'Posts with raw affiliate URLs', 'kitgenix-affiliate-link-manager' ), \number_format_i18n( (int) $summary['posts_with_raw'] ) ],
                [
                    $state === 'running' ? \__( 'Scan in progress', 'kitgenix-affiliate-link-manager' ) : \__( 'Last full scan', 'kitgenix-affiliate-link-manager' ),
                    $state === 'running'
                        ? sprintf( '%s / %s', \number_format_i18n( (int) ( $status['scanned'] ?? 0 ) ), \number_format_i18n( (int) ( $status['total'] ?? 0 ) ) )
                        : ( ! empty( $status['finished_at'] ) ? \human_time_diff( (int) $status['finished_at'] ) . ' ' . \__( 'ago', 'kitgenix-affiliate-link-manager' ) : '–' ),
                ],
            ];
            echo '<div class="kitgenix-stat-grid">';
            foreach ( $tiles as [ $label, $value ] ) {
                echo '<div class="kitgenix-stat-tile"><div class="kitgenix-stat-tile-head"><span class="kitgenix-stat-tile-label">' . \esc_html( $label ) . '</span></div><div class="kitgenix-stat-tile-value">' . \esc_html( $value ) . '</div></div>';
            }
            echo '</div>';
        }
        echo '</div></div>';

        if ( $state === '' ) {
            return;
        }

        self::render_unmanaged_card();
        self::render_conversions_card();
        self::render_compliance_card();
        self::render_schema_card();
    }

    private static function render_unmanaged_card(): void {
        $items = Content_Index::get_unmanaged_links();

        echo '<div class="kitgenix-card" id="kitgenix-affiliate-unmanaged">' . self::card_head( \__( 'Raw Affiliate URLs', 'kitgenix-affiliate-link-manager' ), \__( 'Affiliate URLs pasted straight into your posts. Convert them into managed links to get click tracking, health checks, scheduling and one-place updates. Each conversion can be undone.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.

        if ( empty( $items ) ) {
            echo self::empty_state( \__( 'No raw affiliate URLs found', 'kitgenix-affiliate-link-manager' ), \__( 'Every affiliate link the scanner recognised is already managed by this plugin.', 'kitgenix-affiliate-link-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
            echo '</div></div>';
            return;
        }

        $shown = array_slice( $items, 0, 200 );

        echo '<form method="post" action="' . \esc_url( \admin_url( 'admin-post.php' ) ) . '">'
            . '<input type="hidden" name="action" value="kitgenix_affiliate_content_convert" />'
            . '<input type="hidden" name="nonce" value="' . \esc_attr( \wp_create_nonce( 'kitgenix_affiliate_content_convert' ) ) . '" />';

        echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
            . '<td class="check-column"><input type="checkbox" aria-label="' . \esc_attr__( 'Select all', 'kitgenix-affiliate-link-manager' ) . '" onclick="var c=this.checked;this.closest(\'table\').querySelectorAll(\'tbody input[type=checkbox]\').forEach(function(b){b.checked=c;});" /></td>'
            . '<th scope="col">' . \esc_html__( 'Affiliate URL', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Used in', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Will become', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '</tr></thead><tbody>';

        foreach ( $shown as $i => $item ) {
            $posts = array_slice( (array) $item['post_ids'], 0, 3 );
            $used  = [];
            foreach ( $posts as $post_id ) {
                $used[] = '<a href="' . \esc_url( (string) \get_edit_post_link( (int) $post_id ) ) . '">' . \esc_html( \get_the_title( (int) $post_id ) ?: '#' . (int) $post_id ) . '</a>';
            }
            $more = count( (array) $item['post_ids'] ) - count( $posts );

            if ( (int) $item['existing_link'] > 0 ) {
                $target = '<span class="kitgenix-badge neutral">' . \esc_html__( 'Existing link', 'kitgenix-affiliate-link-manager' ) . '</span> <code>' . \esc_html( Settings::build_short_url( (string) $item['proposed_slug'] ) ) . '</code>';
            } else {
                $target = '<span class="kitgenix-badge success">' . \esc_html__( 'New link', 'kitgenix-affiliate-link-manager' ) . '</span> <code>' . \esc_html( Settings::build_short_url( (string) $item['proposed_slug'] ) ) . '</code>'
                    . '<br /><label class="screen-reader-text" for="kitgenix-convert-name-' . (int) $i . '">' . \esc_html__( 'Link name', 'kitgenix-affiliate-link-manager' ) . '</label>'
                    . '<input type="text" id="kitgenix-convert-name-' . (int) $i . '" name="names[' . (int) $i . ']" value="' . \esc_attr( (string) $item['proposed_name'] ) . '" class="regular-text" style="margin-top:4px;" />';
            }

            echo '<tr>'
                . '<th scope="row" class="check-column"><input type="checkbox" name="urls[' . (int) $i . ']" value="' . \esc_attr( (string) $item['url'] ) . '" aria-label="' . \esc_attr__( 'Convert this URL', 'kitgenix-affiliate-link-manager' ) . '" /></th>'
                . '<td><span class="kitgenix-badge muted">' . \esc_html( (string) $item['network_label'] ) . '</span> '
                . ( $item['text'] !== '' ? '<strong>' . \esc_html( (string) $item['text'] ) . '</strong>' : '' )
                . '<br /><code class="kitgenix-muted" style="word-break:break-all;">' . \esc_html( \wp_html_excerpt( (string) $item['url'], 120, '…' ) ) . '</code></td>'
                . '<td>' . implode( ', ', $used ) . ( $more > 0 ? ' ' . \esc_html( sprintf( /* translators: %d: number of other posts. */ \__( '+%d more', 'kitgenix-affiliate-link-manager' ), $more ) ) : '' ) . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
                . '<td>' . $target . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
                . '</tr>';
        }
        echo '</tbody></table></div>';

        if ( count( $items ) > count( $shown ) ) {
            echo '<p class="description">' . \esc_html( sprintf( /* translators: %d: number shown. */ \__( 'Showing the %d most-used URLs. Convert these, then the rest will appear.', 'kitgenix-affiliate-link-manager' ), count( $shown ) ) ) . '</p>';
        }

        echo '<p class="description">' . \esc_html__( 'Converting rewrites the URL inside each post to the new short link and saves a revision first. The original URL becomes the link\'s destination.', 'kitgenix-affiliate-link-manager' ) . '</p>';
        echo '<div class="kitgenix-button-group"><button type="submit" class="button button-primary" onclick="return confirm(\'' . \esc_js( \__( 'Convert the selected URLs and update the posts that use them?', 'kitgenix-affiliate-link-manager' ) ) . '\');">' . \esc_html__( 'Convert selected', 'kitgenix-affiliate-link-manager' ) . '</button></div>';
        echo '</form></div></div>';
    }

    private static function render_conversions_card(): void {
        $batches = array_reverse( Content_Index::get_batches() );
        if ( empty( $batches ) ) {
            return;
        }

        echo '<div class="kitgenix-card" data-kitgenix-collapsible>'
            . '<button type="button" class="kitgenix-collapsible-trigger" aria-expanded="false"><span class="kitgenix-card-head-main"><span class="kitgenix-card-head-text">'
            . '<span class="kitgenix-collapsible-title">' . \esc_html__( 'Recent Conversions', 'kitgenix-affiliate-link-manager' ) . '</span>'
            . '<span class="kitgenix-collapsible-desc">' . \esc_html__( 'Undo puts the original URLs back into your posts and trashes links the conversion created, if they have not been clicked since.', 'kitgenix-affiliate-link-manager' ) . '</span>'
            . '</span></span>'
            . '<svg class="kitgenix-collapsible-chevron" width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            . '</button><div class="kitgenix-collapsible-panel" hidden><div class="kitgenix-card-body">';

        echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
            . '<th scope="col">' . \esc_html__( 'When', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'URLs', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Posts updated', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '<th scope="col">' . \esc_html__( 'Status', 'kitgenix-affiliate-link-manager' ) . '</th>'
            . '</tr></thead><tbody>';

        foreach ( array_slice( $batches, 0, 20 ) as $batch ) {
            $ok     = count( array_filter( (array) $batch['items'], static fn( $i ) => ! empty( $i['link_id'] ) ) );
            $failed = count( (array) $batch['items'] ) - $ok;
            $status = ! empty( $batch['undone'] )
                ? '<span class="kitgenix-badge muted">' . \esc_html__( 'Undone', 'kitgenix-affiliate-link-manager' ) . '</span>'
                : '<a class="button button-small" href="' . \esc_url( self::action_url( 'kitgenix_affiliate_content_undo', [ 'batch' => (string) $batch['id'] ] ) ) . '" onclick="return confirm(\'' . \esc_js( \__( 'Undo this conversion?', 'kitgenix-affiliate-link-manager' ) ) . '\');">' . \esc_html__( 'Undo', 'kitgenix-affiliate-link-manager' ) . '</a>';

            echo '<tr>'
                . '<td>' . \esc_html( \wp_date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), (int) $batch['time'] ) ) . '</td>'
                . '<td>' . \esc_html( \number_format_i18n( $ok ) ) . ( $failed > 0 ? ' <span class="kitgenix-badge danger">' . \esc_html( sprintf( /* translators: %d: failures. */ \__( '%d failed', 'kitgenix-affiliate-link-manager' ), $failed ) ) . '</span>' : '' ) . '</td>'
                . '<td>' . \esc_html( \number_format_i18n( (int) $batch['posts'] ) ) . '</td>'
                . '<td>' . $status . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
                . '</tr>';
        }

        echo '</tbody></table></div></div></div></div>';
    }

    private static function render_compliance_card(): void {
        $rows    = Disclosure::get_compliance_report( true );
        $enabled = Settings::get_bool( 'disclosure_enabled' );

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- field_row() and card_head() escape their label and description; every control and attribute below is built from esc_attr()/esc_url()/esc_textarea()/esc_html() values.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-compliance">' . self::card_head(
            \__( 'Disclosure Compliance', 'kitgenix-affiliate-link-manager' ),
            $enabled
                ? \__( 'Posts with affiliate links that will not show a disclosure: either their post type is not covered by automatic insertion, or they only contain raw (unmanaged) affiliate URLs.', 'kitgenix-affiliate-link-manager' )
                : \__( 'Posts with affiliate links and no disclosure. Turn on automatic disclosure in Settings to cover posts with managed links in one step.', 'kitgenix-affiliate-link-manager' )
        ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

        if ( empty( $rows ) ) {
            echo self::empty_state( \__( 'All covered', 'kitgenix-affiliate-link-manager' ), \__( 'Every scanned post with affiliate links has a disclosure or gets one automatically.', 'kitgenix-affiliate-link-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        } else {
            echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
                . '<th scope="col">' . \esc_html__( 'Post', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Managed links', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Raw affiliate URLs', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '</tr></thead><tbody>';
            foreach ( array_slice( $rows, 0, 100 ) as $row ) {
                echo '<tr><td><a href="' . \esc_url( $row['edit_url'] ) . '">' . \esc_html( (string) $row['title'] ?: '#' . (int) $row['post_id'] ) . '</a> <span class="kitgenix-badge danger">' . \esc_html__( 'Missing disclosure', 'kitgenix-affiliate-link-manager' ) . '</span></td>'
                    . '<td>' . \esc_html( \number_format_i18n( (int) $row['managed_links'] ) ) . '</td>'
                    . '<td>' . \esc_html( \number_format_i18n( (int) $row['raw_links'] ) ) . '</td></tr>';
            }
            echo '</tbody></table></div>';
            if ( count( $rows ) > 100 ) {
                echo '<p class="description">' . \esc_html( sprintf( /* translators: %d: total rows. */ \__( 'Showing 100 of %d posts.', 'kitgenix-affiliate-link-manager' ), count( $rows ) ) ) . '</p>';
            }
        }

        echo '</div></div>';
    }

    private static function render_schema_card(): void {
        $rows    = Product_Display::get_missing_schema_report();
        $enabled = Settings::get_bool( 'structured_data_enabled' );

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- field_row() and card_head() escape their label and description; every control and attribute below is built from esc_attr()/esc_url()/esc_textarea()/esc_html() values.
        echo '<div class="kitgenix-card" id="kitgenix-affiliate-schema-report">' . self::card_head(
            \__( 'Structured Data', 'kitgenix-affiliate-link-manager' ),
            $enabled
                ? \__( 'Posts with several affiliate links that get no Product/Review markup because none of their links has a price or rating yet.', 'kitgenix-affiliate-link-manager' )
                : \__( 'Posts with several affiliate links and no product markup. Turn on Product markup in Settings, then add a price or rating to the links.', 'kitgenix-affiliate-link-manager' )
        ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

        if ( empty( $rows ) ) {
            echo self::empty_state( \__( 'Nothing missing', 'kitgenix-affiliate-link-manager' ), \__( 'Every link-heavy post already has product markup.', 'kitgenix-affiliate-link-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        } else {
            echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
                . '<th scope="col">' . \esc_html__( 'Post', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Managed links', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Add product details to', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '</tr></thead><tbody>';
            foreach ( array_slice( $rows, 0, 100 ) as $row ) {
                $links = [];
                foreach ( array_slice( (array) $row['links_to_fill'], 0, 4 ) as $link_id ) {
                    $links[] = '<a href="' . \esc_url( self::tab_url( 'links', [ 'kitgenix_action' => 'edit', 'link_id' => (int) $link_id ] ) ) . '">' . \esc_html( \get_the_title( (int) $link_id ) ?: '#' . (int) $link_id ) . '</a>';
                }
                echo '<tr><td><a href="' . \esc_url( $row['edit_url'] ) . '">' . \esc_html( (string) $row['title'] ?: '#' . (int) $row['post_id'] ) . '</a></td>'
                    . '<td>' . \esc_html( \number_format_i18n( (int) $row['managed_links'] ) ) . '</td>'
                    . '<td>' . ( $links ? implode( ', ', $links ) : \esc_html__( 'Turn on Product markup in Settings', 'kitgenix-affiliate-link-manager' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
            }
            echo '</tbody></table></div>';
        }

        echo '</div></div>';
    }

    // ---------------------------------------------------------------------
    // Insights tab
    // ---------------------------------------------------------------------

    public static function render_insights_tab(): void {
        Content_Index::maybe_continue_stalled_scan();
        if ( empty( Content_Index::get_status() ) ) {
            echo '<div class="kitgenix-card">' . self::card_head( \__( 'Content Insights', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
                . self::empty_state( \__( 'Scan your content first', 'kitgenix-affiliate-link-manager' ), \__( 'The worklist ranks posts by how much affiliate traffic they send and what is wrong with their links. It needs one content scan to get started.', 'kitgenix-affiliate-link-manager' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
                . '<p><a class="button button-primary" href="' . \esc_url( self::tab_url( 'content' ) ) . '">' . \esc_html__( 'Go to Content', 'kitgenix-affiliate-link-manager' ) . '</a></p>'
                . '</div></div>';
            return;
        }

        $worklist = Insights::get_worklist();
        $overview = Insights::get_overview();

        echo '<div class="kitgenix-card">' . self::card_head( \__( 'Needs Attention', 'kitgenix-affiliate-link-manager' ), \__( 'Posts ranked by priority: what is wrong with their affiliate links, weighted by how many affiliate clicks the post sent in the last 30 days. Fix from the top down.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.

        $tiles = [
            [ \__( 'Posts needing attention', 'kitgenix-affiliate-link-manager' ), $overview['needs_attention'] ],
            [ \__( 'With broken or missing links', 'kitgenix-affiliate-link-manager' ), $overview['broken_posts'] ],
            [ \__( 'With raw affiliate URLs', 'kitgenix-affiliate-link-manager' ), $overview['unmanaged_posts'] ],
            [ \__( 'Without a disclosure', 'kitgenix-affiliate-link-manager' ), $overview['no_disclosure'] ],
        ];
        echo '<div class="kitgenix-stat-grid">';
        foreach ( $tiles as [ $label, $value ] ) {
            echo '<div class="kitgenix-stat-tile"><div class="kitgenix-stat-tile-head"><span class="kitgenix-stat-tile-label">' . \esc_html( $label ) . '</span></div><div class="kitgenix-stat-tile-value">' . \esc_html( \number_format_i18n( (int) $value ) ) . '</div></div>';
        }
        echo '</div>';

        if ( empty( $worklist ) ) {
            echo self::empty_state( \__( 'Nothing needs attention', 'kitgenix-affiliate-link-manager' ), \__( 'All scanned posts have healthy, managed and disclosed affiliate links.', 'kitgenix-affiliate-link-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        } else {
            $severe = [ 'broken', 'missing_link', 'expired', 'disabled' ];
            echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
                . '<th scope="col">' . \esc_html__( 'Priority', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Post', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Affiliate clicks (30 days)', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'What to fix', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '</tr></thead><tbody>';

            foreach ( array_slice( $worklist, 0, 50 ) as $row ) {
                $issues = [];
                foreach ( $row['issues'] as $issue ) {
                    $class    = \in_array( $issue['code'], $severe, true ) ? 'danger' : ( $issue['weight'] >= 3 ? 'warn' : 'neutral' );
                    $label    = $issue['count'] > 1 ? $issue['label'] . ' ×' . $issue['count'] : $issue['label'];
                    $issues[] = '<span class="kitgenix-badge ' . \esc_attr( $class ) . '">' . \esc_html( $label ) . '</span>';
                }

                $change = '';
                if ( $row['previous'] > 0 ) {
                    $pct    = (int) round( ( $row['clicks'] - $row['previous'] ) / $row['previous'] * 100 );
                    $change = ' <span class="kitgenix-muted">(' . \esc_html( ( $pct > 0 ? '+' : '' ) . $pct . '%' ) . ')</span>';
                }

                echo '<tr>'
                    . '<td><strong>' . \esc_html( \number_format_i18n( (int) $row['score'] ) ) . '</strong></td>'
                    . '<td><a href="' . \esc_url( $row['edit_url'] ) . '"><strong>' . \esc_html( (string) $row['title'] ?: '#' . (int) $row['post_id'] ) . '</strong></a><br /><a class="kitgenix-muted" href="' . \esc_url( $row['view_url'] ) . '" target="_blank" rel="noopener noreferrer">' . \esc_html__( 'View', 'kitgenix-affiliate-link-manager' ) . '</a></td>'
                    . '<td>' . \esc_html( \number_format_i18n( (int) $row['clicks'] ) ) . $change . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
                    . '<td>' . implode( ' ', $issues ) . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
                    . '</tr>';
            }
            echo '</tbody></table></div>';
            echo '<p class="description">' . \esc_html__( 'Clicks are attributed to the post the visitor came from. The list refreshes hourly and whenever content or links change.', 'kitgenix-affiliate-link-manager' ) . '</p>';
        }
        echo '</div></div>';

        // Trend.
        echo '<div class="kitgenix-card">' . self::card_head( \__( 'Link Health Trend', 'kitgenix-affiliate-link-manager' ), \__( 'How many of your links were healthy, showing warnings or broken on each day over the last 30 days.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        echo Insights::render_trend_chart( 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_* in Insights.
        echo '</div></div>';

        // Tests.
        $tests = Variant_Stats::get_test_link_ids( 50 );
        $rows  = [];
        foreach ( $tests as $link_id ) {
            $report = Variant_Stats::get_link_report( (int) $link_id );
            if ( count( $report ) < 2 ) {
                continue;
            }
            $rows[] = [
                'id'      => (int) $link_id,
                'verdict' => Variant_Stats::build_verdict( $report ),
                'clicks'  => array_sum( array_column( $report, 'clicks' ) ),
            ];
        }

        echo '<div class="kitgenix-card">' . self::card_head( \__( 'Rotation & Geo Tests', 'kitgenix-affiliate-link-manager' ), \__( 'Links that split visitors between destinations, with a plain-language verdict on which destination is winning.', 'kitgenix-affiliate-link-manager' ) ) . '<div class="kitgenix-card-body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        if ( empty( $rows ) ) {
            echo self::empty_state( \__( 'No tests running', 'kitgenix-affiliate-link-manager' ), \__( 'Add rotation destinations (optionally with weights such as 70/30) or geo/device rules to a link to start comparing destinations.', 'kitgenix-affiliate-link-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
        } else {
            usort( $rows, static fn( $a, $b ) => $b['clicks'] <=> $a['clicks'] );
            echo '<div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr>'
                . '<th scope="col">' . \esc_html__( 'Link', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '<th scope="col">' . \esc_html__( 'Verdict', 'kitgenix-affiliate-link-manager' ) . '</th>'
                . '</tr></thead><tbody>';
            foreach ( $rows as $row ) {
                $level = (string) $row['verdict']['level'];
                echo '<tr><td><a href="' . \esc_url( self::tab_url( 'links', [ 'kitgenix_action' => 'edit', 'link_id' => $row['id'] ] ) . '#kitgenix-affiliate-rotation-report' ) . '"><strong>' . \esc_html( \get_the_title( $row['id'] ) ) . '</strong></a></td>'
                    . '<td><span class="kitgenix-badge ' . \esc_attr( $level === 'winner' ? 'success' : ( $level === 'early' ? 'warn' : 'neutral' ) ) . '">' . \esc_html( self::verdict_label( $level ) ) . '</span> ' . \esc_html( (string) $row['verdict']['message'] ) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div></div>';
    }

    // ---------------------------------------------------------------------
    // Handlers
    // ---------------------------------------------------------------------

    public static function handle_content_scan(): void {
        self::verify( 'kitgenix_affiliate_content_scan' );

        $status = Content_Index::start_scan( 8.0 );
        $code   = ( $status['state'] ?? '' ) === 'complete' ? 'scan_done' : 'scan_running';

        self::redirect( self::tab_url( 'content', [ 'kitgenix_feature' => $code, 'kitgenix_count' => (int) ( $status['scanned'] ?? 0 ) ] ) );
    }

    public static function handle_content_convert(): void {
        self::verify( 'kitgenix_affiliate_content_convert' );

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
        // Not run through sanitize_text_field(): that strips %-encoded octets and would stop
        // the URL matching what is in the post. Only exact matches from the scanner are used.
        $urls  = isset( $_POST['urls'] ) && is_array( $_POST['urls'] ) ? array_map( static fn( $u ) => \trim( \wp_check_invalid_utf8( (string) $u ) ), \wp_unslash( $_POST['urls'] ) ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $names = isset( $_POST['names'] ) && is_array( $_POST['names'] ) ? array_map( 'sanitize_text_field', \wp_unslash( $_POST['names'] ) ) : [];
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        // URLs are matched against the scanner's own list inside convert(), never used raw.
        $selected  = [];
        $overrides = [];
        foreach ( $urls as $i => $url ) {
            if ( $url === '' ) {
                continue;
            }
            $selected[] = $url;
            if ( isset( $names[ $i ] ) ) {
                $overrides[ $url ] = (string) $names[ $i ];
            }
        }

        $result = Content_Index::convert( $selected, $overrides );
        if ( $result instanceof \WP_Error ) {
            self::redirect( self::tab_url( 'content', [ 'kitgenix_error' => $result->get_error_message() ] ) );
        }

        $converted = count( array_filter( (array) $result['items'], static fn( $i ) => ! empty( $i['link_id'] ) ) );
        $errors    = array_values( array_filter( array_map( static fn( $i ) => (string) ( $i['error'] ?? '' ), (array) $result['items'] ) ) );

        $args = [
            'kitgenix_feature' => 'converted',
            'kitgenix_count'   => $converted,
            'kitgenix_count2'  => (int) $result['posts'],
        ];
        if ( $errors ) {
            $args['kitgenix_error'] = $errors[0];
        }

        self::redirect( self::tab_url( 'content', $args ) );
    }

    public static function handle_content_undo(): void {
        self::verify( 'kitgenix_affiliate_content_undo' );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
        $batch  = isset( $_GET['batch'] ) ? \sanitize_key( \wp_unslash( $_GET['batch'] ) ) : '';
        $result = Content_Index::undo( $batch );

        if ( $result instanceof \WP_Error ) {
            self::redirect( self::tab_url( 'content', [ 'kitgenix_error' => $result->get_error_message() ] ) );
        }

        self::redirect( self::tab_url( 'content', [ 'kitgenix_feature' => 'undone', 'kitgenix_count' => (int) $result['posts'], 'kitgenix_count2' => (int) $result['links'] ] ) );
    }

    public static function handle_send_digest(): void {
        self::verify( 'kitgenix_affiliate_send_digest' );
        $sent = Insights::send_digest( true );
        self::redirect( self::tab_url( 'settings', [ 'kitgenix_feature' => $sent ? 'digest_sent' : 'digest_failed' ] ) . '#kitgenix-affiliate-settings-health' );
    }

    public static function handle_regenerate_token(): void {
        self::verify( 'kitgenix_affiliate_regenerate_postback_token' );
        Conversion_Tracking::regenerate_token();
        Event_Log::record( 'postback-token', 'success', \__( 'The conversion postback secret was regenerated.', 'kitgenix-affiliate-link-manager' ) );
        self::redirect( self::tab_url( 'settings', [ 'kitgenix_feature' => 'token' ] ) . '#kitgenix-affiliate-settings-conversions' );
    }

    public static function handle_product_fetch(): void {
        self::verify( 'kitgenix_affiliate_product_fetch' );

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified above.
        $link_id   = isset( $_GET['link_id'] ) ? (int) $_GET['link_id'] : 0;
        $overwrite = ! empty( $_GET['overwrite'] );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $back = self::tab_url( 'links', [ 'kitgenix_action' => 'edit', 'link_id' => $link_id ] );
        if ( ! Affiliate_Link_Post_Type::get_link_post( $link_id ) ) {
            self::redirect( self::tab_url( 'links', [ 'kitgenix_error' => \__( 'Link not found.', 'kitgenix-affiliate-link-manager' ) ] ) );
        }

        $result = Product_Display::fetch_and_save( $link_id, $overwrite, \current_user_can( 'upload_files' ) );
        if ( $result instanceof \WP_Error ) {
            self::redirect( \add_query_arg( 'kitgenix_error', $result->get_error_message(), $back ) );
        }

        self::redirect( \add_query_arg( 'kitgenix_feature', 'fetched', $back ) );
    }

    public static function handle_reset_variant_stats(): void {
        self::verify( 'kitgenix_affiliate_reset_variant_stats' );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
        $link_id = isset( $_GET['link_id'] ) ? (int) $_GET['link_id'] : 0;
        if ( $link_id > 0 && Affiliate_Link_Post_Type::get_link_post( $link_id ) ) {
            Variant_Stats::reset_link( $link_id );
        }

        self::redirect( self::tab_url( 'links', [ 'kitgenix_action' => 'edit', 'link_id' => $link_id, 'kitgenix_feature' => 'variants' ] ) );
    }
}
