<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

class Settings {

    public const OPTION_NAME = 'kitgenix_affiliate_link_manager_settings';

    /**
     * Default values for every setting introduced in 2.3.0. Older keys keep their
     * own inline defaults in the getters below for backwards compatibility.
     *
     * @return array<string,mixed>
     */
    public static function get_defaults(): array {
        return [
            // Disclosure & compliance.
            'disclosure_enabled'     => 0,
            // Empty means "use get_default_disclosure_text()" – translated lazily so reading
            // settings before `init` never triggers WordPress 6.7's early-translation notice.
            'disclosure_text'        => '',
            'disclosure_position'    => 'top',
            'disclosure_style'       => 'box',
            'disclosure_post_types'  => [ 'post' ],
            'disclosure_phrases'     => "affiliate link\naffiliate links\nwe may earn\nearn a commission\nas an amazon associate\ndisclosure",

            // Keyword auto-linking.
            'autolink_enabled'          => 0,
            'autolink_max_per_post'     => 3,
            'autolink_max_per_keyword'  => 1,
            'autolink_post_types'       => [ 'post' ],
            'autolink_exclude_ids'      => '',
            'autolink_case_sensitive'   => 0,
            'autolink_new_tab'          => 0,

            // Content scanning.
            'scan_post_types'        => [ 'post', 'page' ],
            'scan_custom_patterns'   => '',

            // Geo & device targeting.
            'geo_country_source'     => 'auto',
            'geo_mmdb_path'          => '',

            // Conversion tracking.
            'woo_attribution'        => 0,
            'attribution_cookie_days' => 30,

            // Content health.
            'stale_after_days'       => 7,
            'digest_frequency'       => 'off',
            'digest_recipients'      => '',
            'dashboard_widget'       => 1,

            // Structured data.
            'structured_data_enabled'  => 0,
            'structured_data_currency' => 'USD',
        ];
    }

    public static function get_default_disclosure_text(): string {
        return \__( 'This post contains affiliate links. If you buy through them, we may earn a commission at no extra cost to you.', 'kitgenix-affiliate-link-manager' );
    }

    public static function get_disclosure_text(): string {
        $text = \trim( (string) self::get( 'disclosure_text' ) );
        return $text !== '' ? $text : self::get_default_disclosure_text();
    }

    public static function get_settings(): array {
        $settings = \get_option( self::OPTION_NAME, [] );
        return \is_array( $settings ) ? $settings : [];
    }

    /**
     * Read one setting, falling back to the 2.3.0 defaults when unset.
     *
     * @return mixed
     */
    public static function get( string $key ) {
        $settings = self::get_settings();
        if ( array_key_exists( $key, $settings ) ) {
            return $settings[ $key ];
        }

        $defaults = self::get_defaults();
        return $defaults[ $key ] ?? null;
    }

    public static function get_bool( string $key ): bool {
        return ! empty( self::get( $key ) );
    }

    public static function get_int( string $key, int $min, int $max ): int {
        $value = (int) self::get( $key );
        return max( $min, min( $max, $value ) );
    }

    /**
     * @return string[]
     */
    public static function get_post_types( string $key ): array {
        $value = self::get( $key );
        if ( ! is_array( $value ) ) {
            $value = [];
        }

        $clean = [];
        foreach ( $value as $post_type ) {
            $post_type = \sanitize_key( (string) $post_type );
            if ( $post_type !== '' && $post_type !== Affiliate_Link_Post_Type::POST_TYPE ) {
                $clean[ $post_type ] = $post_type;
            }
        }

        return array_values( $clean );
    }

    /**
     * Split a newline/comma separated textarea setting into trimmed, non-empty lines.
     *
     * @return string[]
     */
    public static function get_lines( string $key, bool $allow_commas = false ): array {
        $raw   = (string) self::get( $key );
        $lines = \preg_split( $allow_commas ? '/[\r\n,]+/' : '/[\r\n]+/', $raw );
        $lines = is_array( $lines ) ? $lines : [];

        $clean = [];
        foreach ( $lines as $line ) {
            $line = \trim( (string) $line );
            if ( $line !== '' ) {
                $clean[] = $line;
            }
        }

        return array_values( array_unique( $clean ) );
    }

    public static function get_prefix(): string {
        $settings = self::get_settings();
        $prefix   = isset( $settings['prefix'] ) ? (string) $settings['prefix'] : 'go';
        $prefix   = trim( $prefix );
        $prefix   = trim( $prefix, "/" );

        $prefix = \sanitize_title_with_dashes( $prefix );
        if ( $prefix === '' ) {
            $prefix = 'go';
        }

        return $prefix;
    }

    public static function get_redirect_status(): int {
        $settings = self::get_settings();
        $status   = isset( $settings['redirect_status'] ) ? (int) $settings['redirect_status'] : 307;
        return \in_array( $status, [ 301, 302, 307 ], true ) ? $status : 307;
    }

    public static function get_links_per_page(): int {
        $settings = self::get_settings();
        $per_page = isset( $settings['links_per_page'] ) ? (int) $settings['links_per_page'] : 50;

        if ( $per_page < 10 ) {
            $per_page = 10;
        }
        if ( $per_page > 200 ) {
            $per_page = 200;
        }

        return $per_page;
    }

    public static function get_health_check_frequency(): string {
        $settings  = self::get_settings();
        $frequency = isset( $settings['health_check_frequency'] ) ? \sanitize_key( (string) $settings['health_check_frequency'] ) : 'hourly';

        return \in_array( $frequency, [ 'thirty_minutes', 'hourly', 'twicedaily', 'daily' ], true ) ? $frequency : 'hourly';
    }

    public static function get_health_check_timeout(): int {
        $settings = self::get_settings();
        $timeout  = isset( $settings['health_check_timeout'] ) ? (int) $settings['health_check_timeout'] : 8;

        if ( $timeout < 3 ) {
            $timeout = 3;
        }
        if ( $timeout > 30 ) {
            $timeout = 30;
        }

        return $timeout;
    }

    public static function build_short_url( string $slug ): string {
        $slug   = \sanitize_title( $slug );
        $prefix = self::get_prefix();
        $path = $prefix . '/' . $slug;
        if ( function_exists( 'user_trailingslashit' ) ) {
            $path = \user_trailingslashit( $path );
        }
        return \home_url( '/' . ltrim( $path, '/' ) );
    }

    /**
     * Absolute base of every short URL (e.g. https://example.com/go/), used to
     * recognise managed links inside post content.
     */
    public static function get_short_url_base(): string {
        return \trailingslashit( \home_url( '/' . self::get_prefix() ) );
    }

    /**
     * Pull the link slug out of a URL when it is one of this site's short URLs.
     * Accepts absolute URLs on the site host and root-relative "/go/slug" paths.
     */
    public static function extract_slug_from_short_url( string $url ): string {
        $url = \html_entity_decode( \trim( $url ), ENT_QUOTES );
        if ( $url === '' ) {
            return '';
        }

        $parts = \wp_parse_url( $url );
        if ( ! is_array( $parts ) ) {
            return '';
        }

        if ( ! empty( $parts['host'] ) ) {
            $site_host = (string) \wp_parse_url( \home_url( '/' ), PHP_URL_HOST );
            $host      = strtolower( (string) $parts['host'] );
            $site_host = strtolower( $site_host );
            if ( $host !== $site_host && 'www.' . $host !== $site_host && $host !== 'www.' . $site_host ) {
                return '';
            }
        } elseif ( empty( $parts['path'] ) || strpos( (string) $parts['path'], '/' ) !== 0 ) {
            return '';
        }

        $path      = isset( $parts['path'] ) ? (string) $parts['path'] : '';
        $home_path = (string) \wp_parse_url( \home_url( '/' ), PHP_URL_PATH );
        $home_path = '/' . trim( $home_path, '/' );
        $home_path = $home_path === '/' ? '' : $home_path;

        if ( $home_path !== '' && strpos( $path, $home_path . '/' ) === 0 ) {
            $path = substr( $path, strlen( $home_path ) );
        }

        $prefix = self::get_prefix();
        if ( ! \preg_match( '#^/' . \preg_quote( $prefix, '#' ) . '/([^/?\#]+)/?$#', $path, $matches ) ) {
            return '';
        }

        return \sanitize_title( \rawurldecode( $matches[1] ) );
    }
}
