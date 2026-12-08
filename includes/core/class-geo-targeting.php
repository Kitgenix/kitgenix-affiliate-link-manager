<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Geo and device-aware destination rules.
 *
 * Each link can carry an ordered list of rules. The first rule that matches the
 * visitor's country, device type or operating system wins; otherwise the normal
 * destination/rotation logic applies.
 *
 * Rule shape: [ 'match' => 'country'|'device'|'os', 'values' => string[], 'url' => string ]
 * Text shape (admin textarea / CSV): "country: US, CA => https://example.com/"
 */
final class Geo_Targeting {

    public const MAX_RULES = 25;

    /** @var string|null Cached per request. */
    private static ?string $visitor_country = null;

    /** @var Mmdb_Reader|false|null */
    private static $mmdb_reader = null;

    /**
     * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/). Used to decide
     * whether a CF-IPCountry header really came from Cloudflare rather than a visitor.
     *
     * @return string[]
     */
    public static function get_cloudflare_ranges(): array {
        $ranges = [
            '173.245.48.0/20',
            '103.21.244.0/22',
            '103.22.200.0/22',
            '103.31.4.0/22',
            '141.101.64.0/18',
            '108.162.192.0/18',
            '190.93.240.0/20',
            '188.114.96.0/20',
            '197.234.240.0/22',
            '198.41.128.0/17',
            '162.158.0.0/15',
            '104.16.0.0/13',
            '104.24.0.0/14',
            '172.64.0.0/13',
            '131.0.72.0/22',
            '2400:cb00::/32',
            '2606:4700::/32',
            '2803:f800::/32',
            '2405:b500::/32',
            '2405:8100::/32',
            '2a06:98c0::/29',
            '2c0f:f248::/32',
        ];

        /**
         * Filter the IP ranges treated as Cloudflare edge servers.
         *
         * @param string[] $ranges CIDR ranges.
         */
        return (array) \apply_filters( 'kitgenix_affiliate_cloudflare_ip_ranges', $ranges );
    }

    /**
     * @return string[]
     */
    public static function get_eu_countries(): array {
        return [ 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE' ];
    }

    /**
     * @return array<string,string> Value => label.
     */
    public static function get_device_values(): array {
        return [
            'mobile'  => \__( 'Mobile', 'kitgenix-affiliate-link-manager' ),
            'tablet'  => \__( 'Tablet', 'kitgenix-affiliate-link-manager' ),
            'desktop' => \__( 'Desktop', 'kitgenix-affiliate-link-manager' ),
        ];
    }

    /**
     * @return array<string,string> Value => label.
     */
    public static function get_os_values(): array {
        return [
            'ios'      => 'iOS',
            'android'  => 'Android',
            'windows'  => 'Windows',
            'macos'    => 'macOS',
            'linux'    => 'Linux',
            'chromeos' => 'ChromeOS',
        ];
    }

    /**
     * Normalise rules from an array or the text format.
     *
     * @param mixed $raw
     * @param bool  $valid Set to false when any rule is malformed.
     * @return array<int,array{match:string,values:string[],url:string}>
     */
    public static function normalize_rules( $raw, ?bool &$valid = null ): array {
        $valid = true;

        if ( is_string( $raw ) ) {
            $trimmed = \trim( $raw );
            if ( $trimmed === '' ) {
                return [];
            }

            $decoded = $trimmed[0] === '[' ? \json_decode( $trimmed, true ) : null;
            if ( is_array( $decoded ) ) {
                $raw = $decoded;
            } else {
                $raw = \preg_split( '/\r\n|\r|\n|\s\|\s/', $trimmed );
            }
        }

        if ( ! is_array( $raw ) ) {
            return [];
        }

        $rules = [];
        foreach ( $raw as $item ) {
            if ( is_string( $item ) ) {
                $item = \trim( $item );
                if ( $item === '' || strpos( $item, '#' ) === 0 ) {
                    continue;
                }

                $parsed = self::parse_rule_line( $item );
                if ( null === $parsed ) {
                    $valid = false;
                    return [];
                }
                $item = $parsed;
            }

            if ( ! is_array( $item ) ) {
                continue;
            }

            $rule = self::normalize_rule( $item );
            if ( null === $rule ) {
                $valid = false;
                return [];
            }

            $rules[] = $rule;
            if ( count( $rules ) >= self::MAX_RULES ) {
                break;
            }
        }

        return $rules;
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function parse_rule_line( string $line ): ?array {
        if ( ! \preg_match( '/^(country|countries|device|devices|os)\s*[:=]\s*(.+?)\s*(?:=>|->)\s*(\S+)$/i', $line, $matches ) ) {
            return null;
        }

        return [
            'match'  => $matches[1],
            'values' => $matches[2],
            'url'    => $matches[3],
        ];
    }

    /**
     * @param array<string,mixed> $item
     * @return array{match:string,values:string[],url:string}|null
     */
    private static function normalize_rule( array $item ): ?array {
        $match = strtolower( (string) ( $item['match'] ?? $item['type'] ?? '' ) );
        $match = rtrim( $match, 's' );
        if ( $match === 'countrie' ) {
            $match = 'country';
        }
        if ( $match === 'o' ) {
            $match = 'os';
        }

        if ( ! \in_array( $match, [ 'country', 'device', 'os' ], true ) ) {
            return null;
        }

        $values = $item['values'] ?? [];
        if ( is_string( $values ) ) {
            $values = \preg_split( '/[\s,]+/', $values );
        }
        if ( ! is_array( $values ) ) {
            return null;
        }

        $clean_values = [];
        foreach ( $values as $value ) {
            $value = \trim( (string) $value );
            if ( $value === '' ) {
                continue;
            }

            if ( $match === 'country' ) {
                $value = strtoupper( $value );
                if ( $value === 'UK' ) {
                    $value = 'GB';
                }
                if ( ! \preg_match( '/^[A-Z]{2}$/', $value ) ) {
                    return null;
                }
            } else {
                $value   = strtolower( $value );
                $allowed = $match === 'device' ? array_keys( self::get_device_values() ) : array_keys( self::get_os_values() );
                if ( $value === 'mac' || $value === 'osx' ) {
                    $value = 'macos';
                }
                if ( ! \in_array( $value, $allowed, true ) ) {
                    return null;
                }
            }

            $clean_values[ $value ] = $value;
        }

        if ( empty( $clean_values ) ) {
            return null;
        }

        $url = \esc_url_raw( \trim( (string) ( $item['url'] ?? '' ) ) );
        if ( $url === '' || ! \wp_http_validate_url( $url ) ) {
            return null;
        }

        return [
            'match'  => $match,
            'values' => array_values( $clean_values ),
            'url'    => $url,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rules
     */
    public static function rules_to_text( array $rules ): string {
        $lines = [];
        foreach ( $rules as $rule ) {
            if ( ! is_array( $rule ) || empty( $rule['match'] ) || empty( $rule['url'] ) ) {
                continue;
            }
            $values  = isset( $rule['values'] ) && is_array( $rule['values'] ) ? $rule['values'] : [];
            $lines[] = $rule['match'] . ': ' . implode( ', ', $values ) . ' => ' . $rule['url'];
        }

        return implode( "\n", $lines );
    }

    /**
     * Return the index of the first rule matching the current visitor, or null.
     *
     * @param array<int,array<string,mixed>> $rules
     */
    public static function match_rules( array $rules, ?array $context = null ): ?int {
        $context = $context ?? [];

        foreach ( $rules as $index => $rule ) {
            $match  = (string) ( $rule['match'] ?? '' );
            $values = isset( $rule['values'] ) && is_array( $rule['values'] ) ? $rule['values'] : [];

            if ( $match === 'country' ) {
                if ( ! array_key_exists( 'country', $context ) ) {
                    $context['country'] = self::get_visitor_country();
                }
                $country = (string) $context['country'];
                if ( $country === '' ) {
                    continue;
                }
                if ( \in_array( $country, $values, true ) || ( \in_array( 'EU', $values, true ) && \in_array( $country, self::get_eu_countries(), true ) ) ) {
                    return (int) $index;
                }
            } elseif ( $match === 'device' ) {
                if ( ! array_key_exists( 'device', $context ) ) {
                    $context['device'] = self::detect_device( self::get_user_agent() );
                }
                if ( \in_array( (string) $context['device'], $values, true ) ) {
                    return (int) $index;
                }
            } elseif ( $match === 'os' ) {
                if ( ! array_key_exists( 'os', $context ) ) {
                    $context['os'] = self::detect_os( self::get_user_agent() );
                }
                if ( $context['os'] !== '' && \in_array( (string) $context['os'], $values, true ) ) {
                    return (int) $index;
                }
            }
        }

        return null;
    }

    private static function get_user_agent(): string {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised below; only pattern-matched, never stored.
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
        return substr( \sanitize_text_field( $ua ), 0, 512 );
    }

    public static function detect_device( string $user_agent ): string {
        if ( $user_agent === '' ) {
            return 'desktop';
        }

        if ( \preg_match( '/iPad|Tablet|PlayBook|Silk|Kindle|Nexus (7|9|10)|SM-T\d|Android(?!.*Mobile)/i', $user_agent ) ) {
            return 'tablet';
        }

        if ( \preg_match( '/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|BB10|Opera Mini|IEMobile/i', $user_agent ) ) {
            return 'mobile';
        }

        return 'desktop';
    }

    public static function detect_os( string $user_agent ): string {
        if ( $user_agent === '' ) {
            return '';
        }

        $patterns = [
            'ios'      => '/iPhone|iPad|iPod/i',
            'android'  => '/Android/i',
            'chromeos' => '/CrOS/i',
            'windows'  => '/Windows/i',
            'macos'    => '/Macintosh|Mac OS X/i',
            'linux'    => '/Linux|X11/i',
        ];

        foreach ( $patterns as $os => $pattern ) {
            if ( \preg_match( $pattern, $user_agent ) ) {
                return $os;
            }
        }

        return '';
    }

    /**
     * The visitor's real IP. Reuses the Kitgenix Turnstile plugin's trusted-proxy aware
     * resolver when it is installed, so proxy trust is configured in exactly one place.
     */
    public static function get_client_ip(): string {
        $ip = '';
        if ( class_exists( '\\KitgenixCaptchaForCloudflareTurnstile\\Core\\Client_IP' ) && is_callable( [ '\\KitgenixCaptchaForCloudflareTurnstile\\Core\\Client_IP', 'get' ] ) ) {
            $ip = (string) \KitgenixCaptchaForCloudflareTurnstile\Core\Client_IP::get();
        }

        if ( $ip === '' || $ip === '0.0.0.0' ) {
            $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        }

        /**
         * Filter the client IP used for GeoIP lookups. It is never stored.
         *
         * @param string $ip
         */
        $ip = (string) \apply_filters( 'kitgenix_affiliate_client_ip', $ip );

        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
    }

    private static function get_remote_addr(): string {
        $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
    }

    /**
     * Whether the CF-IPCountry header can be trusted for this request: either the
     * connection itself comes from a Cloudflare edge IP, or the Turnstile plugin has been
     * told this server sits behind a trusted proxy and resolved a different client IP.
     */
    public static function can_trust_cloudflare_header(): bool {
        $remote = self::get_remote_addr();
        if ( $remote === '' ) {
            return false;
        }

        foreach ( self::get_cloudflare_ranges() as $range ) {
            if ( self::ip_in_cidr( $remote, (string) $range ) ) {
                return true;
            }
        }

        if ( class_exists( '\\KitgenixCaptchaForCloudflareTurnstile\\Core\\Client_IP' ) && is_callable( [ '\\KitgenixCaptchaForCloudflareTurnstile\\Core\\Client_IP', 'get' ] ) ) {
            $resolved = (string) \KitgenixCaptchaForCloudflareTurnstile\Core\Client_IP::get();
            if ( $resolved !== '' && $resolved !== '0.0.0.0' && $resolved !== $remote ) {
                return true;
            }
        }

        /**
         * Force trust (or distrust) of the CF-IPCountry header.
         *
         * @param bool   $trust
         * @param string $remote REMOTE_ADDR.
         */
        return (bool) \apply_filters( 'kitgenix_affiliate_trust_cloudflare_country', false, $remote );
    }

    private static function normalize_country( $value ): string {
        $value = strtoupper( \trim( (string) $value ) );
        // XX = unknown, T1 = Tor on Cloudflare.
        if ( ! \preg_match( '/^[A-Z]{2}$/', $value ) || \in_array( $value, [ 'XX', 'T1', 'ZZ' ], true ) ) {
            return '';
        }

        return $value;
    }

    private static function country_from_cloudflare(): string {
        if ( empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) || ! self::can_trust_cloudflare_header() ) {
            return '';
        }

        return self::normalize_country( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );
    }

    /**
     * Country codes set by the web server itself (mod_geoip, nginx geoip2, hosting
     * platforms). These are not HTTP_* headers, so visitors cannot spoof them.
     */
    private static function country_from_server(): string {
        foreach ( [ 'GEOIP_COUNTRY_CODE', 'MM_COUNTRY_CODE', 'GEOIP2_COUNTRY_CODE' ] as $key ) {
            if ( ! empty( $_SERVER[ $key ] ) ) {
                $country = self::normalize_country( \sanitize_text_field( \wp_unslash( $_SERVER[ $key ] ) ) );
                if ( $country !== '' ) {
                    return $country;
                }
            }
        }

        return '';
    }

    private static function country_from_woocommerce(): string {
        if ( ! class_exists( '\\WC_Geolocation' ) || ! is_callable( [ '\\WC_Geolocation', 'geolocate_ip' ] ) ) {
            return '';
        }

        $ip = self::get_client_ip();
        if ( $ip === '' ) {
            return '';
        }

        // Third argument false: local database only, never WooCommerce's remote API fallback.
        $result = \WC_Geolocation::geolocate_ip( $ip, true, false );
        return is_array( $result ) ? self::normalize_country( $result['country'] ?? '' ) : '';
    }

    public static function get_mmdb_reader(): ?Mmdb_Reader {
        if ( false === self::$mmdb_reader ) {
            return null;
        }
        if ( self::$mmdb_reader instanceof Mmdb_Reader ) {
            return self::$mmdb_reader;
        }

        $path = self::resolve_mmdb_path( (string) Settings::get( 'geo_mmdb_path' ) );
        if ( $path === '' ) {
            self::$mmdb_reader = false;
            return null;
        }

        try {
            self::$mmdb_reader = new Mmdb_Reader( $path );
        } catch ( \Throwable $e ) {
            self::$mmdb_reader = false;
            return null;
        }

        return self::$mmdb_reader;
    }

    /**
     * Resolve a configured database path: absolute paths are used as-is, relative ones are
     * treated as relative to the uploads directory.
     */
    public static function resolve_mmdb_path( string $path ): string {
        $path = \trim( $path );
        if ( $path === '' ) {
            return '';
        }

        if ( ! \path_is_absolute( $path ) ) {
            $uploads = \wp_upload_dir( null, false );
            $path    = \trailingslashit( (string) ( $uploads['basedir'] ?? '' ) ) . ltrim( $path, '/' );
        }

        return is_readable( $path ) ? $path : '';
    }

    private static function country_from_mmdb(): string {
        $reader = self::get_mmdb_reader();
        $ip     = self::get_client_ip();
        if ( ! $reader || $ip === '' ) {
            return '';
        }

        try {
            return self::normalize_country( $reader->get_country_code( $ip ) );
        } catch ( \Throwable $e ) {
            return '';
        }
    }

    /**
     * Two-letter country code for the current visitor, or '' when unknown. Nothing is
     * stored; the value only lives for the current request.
     */
    public static function get_visitor_country(): string {
        if ( null !== self::$visitor_country ) {
            return self::$visitor_country;
        }

        /**
         * Short-circuit country detection (e.g. with a custom GeoIP service).
         *
         * @param string|null $country Return a two-letter code to skip built-in detection.
         */
        $pre = \apply_filters( 'kitgenix_affiliate_pre_visitor_country', null );
        if ( is_string( $pre ) ) {
            self::$visitor_country = self::normalize_country( $pre );
            return self::$visitor_country;
        }

        $source  = (string) Settings::get( 'geo_country_source' );
        $country = '';

        switch ( $source ) {
            case 'off':
                break;
            case 'cloudflare':
                $country = self::country_from_cloudflare();
                break;
            case 'server':
                $country = self::country_from_server();
                break;
            case 'woocommerce':
                $country = self::country_from_woocommerce();
                break;
            case 'mmdb':
                $country = self::country_from_mmdb();
                break;
            default:
                $country = self::country_from_cloudflare();
                if ( $country === '' ) {
                    $country = self::country_from_server();
                }
                if ( $country === '' ) {
                    $country = self::country_from_mmdb();
                }
                if ( $country === '' ) {
                    $country = self::country_from_woocommerce();
                }
                break;
        }

        /**
         * Filter the detected visitor country.
         *
         * @param string $country Two-letter code or ''.
         * @param string $source  Configured detection source.
         */
        self::$visitor_country = self::normalize_country( \apply_filters( 'kitgenix_affiliate_visitor_country', $country, $source ) );

        return self::$visitor_country;
    }

    /**
     * Human-readable description of how country detection is currently working, for the
     * Settings screen.
     */
    public static function describe_country_source(): string {
        $parts = [];
        if ( self::can_trust_cloudflare_header() && ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
            $parts[] = \__( 'Cloudflare country header detected on this request.', 'kitgenix-affiliate-link-manager' );
        }
        if ( self::country_from_server() !== '' ) {
            $parts[] = \__( 'Server-provided GeoIP country detected.', 'kitgenix-affiliate-link-manager' );
        }
        if ( self::resolve_mmdb_path( (string) Settings::get( 'geo_mmdb_path' ) ) !== '' ) {
            $parts[] = self::get_mmdb_reader()
                ? \__( 'Local GeoIP database loaded.', 'kitgenix-affiliate-link-manager' )
                : \__( 'Local GeoIP database found but could not be read.', 'kitgenix-affiliate-link-manager' );
        }
        if ( class_exists( '\\WC_Geolocation' ) ) {
            $parts[] = \__( 'WooCommerce geolocation is available as a fallback.', 'kitgenix-affiliate-link-manager' );
        }
        if ( class_exists( '\\KitgenixCaptchaForCloudflareTurnstile\\Core\\Client_IP' ) ) {
            $parts[] = \__( 'Using the Turnstile plugin\'s trusted proxy settings for the visitor IP.', 'kitgenix-affiliate-link-manager' );
        }

        if ( empty( $parts ) ) {
            return \__( 'No country source detected yet. Country rules will be skipped until one is available; device and OS rules still work.', 'kitgenix-affiliate-link-manager' );
        }

        return implode( ' ', $parts );
    }

    public static function ip_in_cidr( string $ip, string $cidr ): bool {
        if ( strpos( $cidr, '/' ) === false ) {
            return strcasecmp( $ip, $cidr ) === 0;
        }

        [ $subnet, $mask ] = explode( '/', $cidr, 2 );
        $ip_bin     = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
        $subnet_bin = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
        if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
            return false;
        }

        $mask = (int) $mask;
        $bits = strlen( $ip_bin ) * 8;
        if ( $mask < 0 || $mask > $bits ) {
            return false;
        }

        $full = intdiv( $mask, 8 );
        if ( $full > 0 && substr( $ip_bin, 0, $full ) !== substr( $subnet_bin, 0, $full ) ) {
            return false;
        }

        $rest = $mask % 8;
        if ( $rest === 0 ) {
            return true;
        }

        $byte_mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
        return ( ord( $ip_bin[ $full ] ) & $byte_mask ) === ( ord( $subnet_bin[ $full ] ) & $byte_mask );
    }

    /**
     * Reset per-request caches (used by tests and WP-CLI).
     */
    public static function reset(): void {
        self::$visitor_country = null;
        self::$mmdb_reader     = null;
    }
}
