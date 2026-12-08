<?php
namespace KitgenixAffiliateLinkManager\Admin;

defined( 'ABSPATH' ) || exit;

use KitgenixAffiliateLinkManager\Core\Settings;

class Admin_Options {

    public static function init(): void {
        \add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
    }

    public static function register_settings(): void {
        \register_setting(
            'kitgenix_affiliate_link_manager_settings_group',
            Settings::OPTION_NAME,
            [
                'type'              => 'array',
                'description'       => \__( 'Kitgenix Affiliate Link Manager Settings', 'kitgenix-affiliate-link-manager' ),
                'sanitize_callback' => [ __CLASS__, 'sanitize' ],
                'show_in_rest'      => false,
                'default'           => [],
            ]
        );
    }

    public static function sanitize( $settings ): array {
        // This sanitize_callback runs on every update_option() call for this option, not just
        // submissions through options.php (e.g. WP-CLI `option update`, a future REST route, or
        // another integration calling update_option() directly) – options.php already verifies
        // its own Settings API nonce before invoking this callback, so only reject here when our
        // extra form nonce field is present and fails to verify (a stale/forged form submission);
        // a request with no nonce field at all simply isn't our settings form and should still be
        // sanitized normally rather than silently discarded.
        if ( isset( $_POST['kitgenix_affiliate_link_manager_settings_nonce'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below
            $nonce = \sanitize_text_field( \wp_unslash( $_POST['kitgenix_affiliate_link_manager_settings_nonce'] ) );
            if ( ! \wp_verify_nonce( $nonce, 'kitgenix_affiliate_link_manager_settings_save' ) ) {
                return (array) \get_option( Settings::OPTION_NAME, [] );
            }
        }

        $settings = \is_array( $settings ) ? $settings : [];
        $clean    = [];

        $prefix = isset( $settings['prefix'] ) ? (string) $settings['prefix'] : 'go';
        $prefix = trim( $prefix );
        $prefix = trim( $prefix, "/" );
        $prefix = \sanitize_title_with_dashes( $prefix );
        if ( $prefix === '' ) {
            $prefix = 'go';
        }
        $clean['prefix'] = $prefix;

        // Warn for prefixes that commonly conflict with WordPress routes or existing pages.
        $reserved = [
            'wp-admin',
            'wp-json',
            'wp-login',
            'xmlrpc',
            'feed',
        ];
        if ( \in_array( $prefix, $reserved, true ) ) {
            \add_settings_error(
                Settings::OPTION_NAME,
                'kitgenix_affiliate_prefix_reserved',
                \__( 'Warning: that prefix may conflict with WordPress core URLs. If redirects do not work, choose a different prefix and re-save Permalinks.', 'kitgenix-affiliate-link-manager' ),
                'warning'
            );
        }

        $page_conflict = \get_page_by_path( $prefix, OBJECT, 'page' );
        if ( $page_conflict instanceof \WP_Post ) {
            \add_settings_error(
                Settings::OPTION_NAME,
                'kitgenix_affiliate_prefix_page_conflict',
                \__( 'Warning: a Page already uses that slug. The redirect prefix may conflict with existing site URLs.', 'kitgenix-affiliate-link-manager' ),
                'warning'
            );
        }

        $status = isset( $settings['redirect_status'] ) ? (int) $settings['redirect_status'] : 307;
        $clean['redirect_status'] = \in_array( $status, [ 301, 302, 307 ], true ) ? $status : 307;

        $per_page = isset( $settings['links_per_page'] ) ? (int) $settings['links_per_page'] : 50;
        if ( $per_page < 10 ) {
            $per_page = 10;
        }
        if ( $per_page > 200 ) {
            $per_page = 200;
        }
        $clean['links_per_page'] = $per_page;

        $clean['delete_data_on_uninstall'] = ! empty( $settings['delete_data_on_uninstall'] ) ? 1 : 0;

        $frequency = isset( $settings['health_check_frequency'] ) ? \sanitize_key( (string) $settings['health_check_frequency'] ) : 'hourly';
        $clean['health_check_frequency'] = \in_array( $frequency, [ 'thirty_minutes', 'hourly', 'twicedaily', 'daily' ], true ) ? $frequency : 'hourly';

        $timeout = isset( $settings['health_check_timeout'] ) ? (int) $settings['health_check_timeout'] : 8;
        if ( $timeout < 3 ) {
            $timeout = 3;
        }
        if ( $timeout > 30 ) {
            $timeout = 30;
        }
        $clean['health_check_timeout'] = $timeout;

        return array_merge( $clean, self::sanitize_feature_settings( $settings ) );
    }

    /**
     * Sanitize the settings added in 2.3.0 (disclosure, auto-linking, scanning, geo,
     * conversions, content health digest and structured data).
     *
     * @param array<string,mixed> $settings Raw submitted settings.
     * @return array<string,mixed>
     */
    private static function sanitize_feature_settings( array $settings ): array {
        $clean = [];

        $clamp = static function ( $value, int $min, int $max, int $fallback ): int {
            if ( ! is_numeric( $value ) ) {
                return $fallback;
            }
            return max( $min, min( $max, (int) $value ) );
        };

        $choice = static function ( $value, array $allowed, string $fallback ): string {
            $value = \sanitize_key( (string) $value );
            return \in_array( $value, $allowed, true ) ? $value : $fallback;
        };

        $post_types = static function ( $value ): array {
            $value = is_array( $value ) ? $value : [];
            $out   = [];
            foreach ( $value as $post_type ) {
                $post_type = \sanitize_key( (string) $post_type );
                if ( $post_type !== '' && \post_type_exists( $post_type ) ) {
                    $out[] = $post_type;
                }
            }
            return array_values( array_unique( $out ) );
        };

        $lines = static function ( $value, int $max_lines = 200 ): string {
            $rows = \preg_split( '/[\r\n]+/', (string) $value );
            $rows = is_array( $rows ) ? $rows : [];
            $out  = [];
            foreach ( $rows as $row ) {
                $row = \trim( \sanitize_text_field( $row ) );
                if ( $row !== '' ) {
                    $out[] = $row;
                }
                if ( count( $out ) >= $max_lines ) {
                    break;
                }
            }
            return implode( "\n", array_unique( $out ) );
        };

        // Disclosure.
        $clean['disclosure_enabled']    = ! empty( $settings['disclosure_enabled'] ) ? 1 : 0;
        $disclosure_text                = isset( $settings['disclosure_text'] ) ? \trim( \wp_kses_post( (string) $settings['disclosure_text'] ) ) : '';
        $clean['disclosure_text']       = $disclosure_text !== '' ? $disclosure_text : Settings::get_default_disclosure_text();
        $clean['disclosure_position']   = $choice( $settings['disclosure_position'] ?? '', [ 'top', 'bottom', 'both' ], 'top' );
        $clean['disclosure_style']      = $choice( $settings['disclosure_style'] ?? '', [ 'box', 'plain', 'italic' ], 'box' );
        $clean['disclosure_post_types'] = $post_types( $settings['disclosure_post_types'] ?? [] );
        $clean['disclosure_phrases']    = $lines( $settings['disclosure_phrases'] ?? '', 50 );

        // Auto-linking.
        $clean['autolink_enabled']         = ! empty( $settings['autolink_enabled'] ) ? 1 : 0;
        $clean['autolink_max_per_post']    = $clamp( $settings['autolink_max_per_post'] ?? null, 1, 50, 3 );
        $clean['autolink_max_per_keyword'] = $clamp( $settings['autolink_max_per_keyword'] ?? null, 1, 10, 1 );
        $clean['autolink_post_types']      = $post_types( $settings['autolink_post_types'] ?? [] );
        $exclude_ids                       = array_filter( array_map( 'absint', \preg_split( '/[\s,]+/', (string) ( $settings['autolink_exclude_ids'] ?? '' ) ) ?: [] ) );
        $clean['autolink_exclude_ids']     = implode( ', ', array_values( array_unique( $exclude_ids ) ) );
        $clean['autolink_case_sensitive']  = ! empty( $settings['autolink_case_sensitive'] ) ? 1 : 0;
        $clean['autolink_new_tab']         = ! empty( $settings['autolink_new_tab'] ) ? 1 : 0;

        // Content scanning.
        $clean['scan_post_types']      = $post_types( $settings['scan_post_types'] ?? [] );
        $clean['scan_custom_patterns'] = $lines( $settings['scan_custom_patterns'] ?? '', 100 );

        // Geo & device targeting.
        $clean['geo_country_source'] = $choice( $settings['geo_country_source'] ?? '', [ 'auto', 'cloudflare', 'server', 'woocommerce', 'mmdb', 'off' ], 'auto' );
        $mmdb_path                   = isset( $settings['geo_mmdb_path'] ) ? \trim( \sanitize_text_field( (string) $settings['geo_mmdb_path'] ) ) : '';
        if ( $mmdb_path !== '' && ( \strtolower( (string) pathinfo( $mmdb_path, PATHINFO_EXTENSION ) ) !== 'mmdb' || \strpos( $mmdb_path, '..' ) !== false ) ) {
            \add_settings_error(
                Settings::OPTION_NAME,
                'kitgenix_affiliate_mmdb_path_invalid',
                \__( 'The GeoIP database path must point to a .mmdb file. The previous value was cleared.', 'kitgenix-affiliate-link-manager' ),
                'warning'
            );
            $mmdb_path = '';
        }
        $clean['geo_mmdb_path'] = $mmdb_path;

        // Conversion tracking.
        $clean['woo_attribution']         = ! empty( $settings['woo_attribution'] ) ? 1 : 0;
        $clean['attribution_cookie_days'] = $clamp( $settings['attribution_cookie_days'] ?? null, 1, 90, 30 );

        // Content health.
        $clean['stale_after_days']  = $clamp( $settings['stale_after_days'] ?? null, 1, 90, 7 );
        $clean['digest_frequency']  = $choice( $settings['digest_frequency'] ?? '', [ 'off', 'daily', 'weekly' ], 'off' );
        $recipients                 = \preg_split( '/[\s,;]+/', (string) ( $settings['digest_recipients'] ?? '' ) );
        $recipients                 = is_array( $recipients ) ? $recipients : [];
        $valid_recipients           = [];
        foreach ( $recipients as $recipient ) {
            $recipient = \sanitize_email( $recipient );
            if ( $recipient !== '' && \is_email( $recipient ) ) {
                $valid_recipients[] = $recipient;
            }
        }
        $clean['digest_recipients'] = implode( ', ', array_values( array_unique( $valid_recipients ) ) );
        $clean['dashboard_widget']  = ! empty( $settings['dashboard_widget'] ) ? 1 : 0;

        // Structured data.
        $clean['structured_data_enabled']  = ! empty( $settings['structured_data_enabled'] ) ? 1 : 0;
        $currency                          = \strtoupper( \preg_replace( '/[^A-Za-z]/', '', (string) ( $settings['structured_data_currency'] ?? '' ) ) );
        $clean['structured_data_currency'] = strlen( $currency ) === 3 ? $currency : 'USD';

        return $clean;
    }
}
