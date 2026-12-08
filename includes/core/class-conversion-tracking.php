<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Conversion goals for the rotation winner report.
 *
 * Two privacy-friendly attribution paths, both aggregate:
 *
 * 1. Postback / pixel: when a link has a "click ID parameter" (e.g. subid, clickref),
 *    the redirect appends a reference such as "kalm42xa1b2c3d4e5f6" that identifies the
 *    link and destination – never the visitor. The affiliate network echoes it back to a
 *    secret postback URL when a sale happens.
 *
 * 2. WooCommerce: when a managed link points at this site's own store, a first-party
 *    cookie carries the same reference into checkout so paid orders count as conversions.
 *    Off by default.
 */
final class Conversion_Tracking {

    public const OPTION_TOKEN = 'kitgenix_affiliate_link_manager_postback_token';
    public const COOKIE_NAME  = 'kitgenix_aff_ref';
    public const ORDER_META_REF      = '_kitgenix_affiliate_ref';
    public const ORDER_META_RECORDED = '_kitgenix_affiliate_conversion_recorded';

    public static function init(): void {
        \add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );

        if ( Settings::get_bool( 'woo_attribution' ) ) {
            \add_action( 'woocommerce_checkout_order_processed', [ __CLASS__, 'attach_ref_to_order' ], 10, 1 );
            \add_action( 'woocommerce_store_api_checkout_order_processed', [ __CLASS__, 'attach_ref_to_order' ], 10, 1 );
            \add_action( 'woocommerce_order_status_processing', [ __CLASS__, 'maybe_record_order_conversion' ], 10, 1 );
            \add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'maybe_record_order_conversion' ], 10, 1 );
        }
    }

    public static function get_token(): string {
        $token = (string) \get_option( self::OPTION_TOKEN, '' );
        if ( strlen( $token ) < 20 ) {
            $token = self::regenerate_token();
        }

        return $token;
    }

    public static function regenerate_token(): string {
        $token = \wp_generate_password( 32, false, false );
        \update_option( self::OPTION_TOKEN, $token, false );
        return $token;
    }

    public static function get_postback_url(): string {
        return \add_query_arg(
            [
                'token' => self::get_token(),
                'ref'   => '{subid}',
            ],
            \rest_url( 'kitgenix-affiliate-link-manager/v1/postback' )
        );
    }

    public static function build_click_ref( int $link_id, string $url ): string {
        return 'kalm' . $link_id . 'x' . Variant_Stats::variant_key( $url );
    }

    /**
     * @return array{link_id:int,variant_key:string}|null
     */
    public static function parse_click_ref( string $ref ): ?array {
        $ref = \trim( $ref );
        // Networks sometimes prepend/append their own text to a sub-ID; look for ours inside it.
        if ( ! \preg_match( '/kalm(\d{1,20})x([a-f0-9]{12})/i', $ref, $matches ) ) {
            return null;
        }

        return [
            'link_id'     => (int) $matches[1],
            'variant_key' => strtolower( $matches[2] ),
        ];
    }

    /**
     * Append the click reference to the destination when the link has a click ID parameter.
     */
    public static function decorate_destination( int $link_id, string $destination ): string {
        $param = Affiliate_Link_Post_Type::get_click_id_param( $link_id );
        if ( $param === '' || $destination === '' ) {
            return $destination;
        }

        return \add_query_arg( $param, self::build_click_ref( $link_id, $destination ), $destination );
    }

    public static function is_internal_destination( string $url ): bool {
        $host      = strtolower( (string) \wp_parse_url( $url, PHP_URL_HOST ) );
        $site_host = strtolower( (string) \wp_parse_url( \home_url( '/' ), PHP_URL_HOST ) );
        if ( $host === '' || $site_host === '' ) {
            return false;
        }

        return $host === $site_host || $host === 'www.' . $site_host || 'www.' . $host === $site_host;
    }

    /**
     * Set the first-party attribution cookie for internal WooCommerce destinations.
     */
    public static function maybe_set_attribution_cookie( int $link_id, string $variant_url ): void {
        if ( ! Settings::get_bool( 'woo_attribution' ) || ! class_exists( 'WooCommerce' ) || \headers_sent() ) {
            return;
        }

        if ( ! self::is_internal_destination( $variant_url ) ) {
            return;
        }

        $days = Settings::get_int( 'attribution_cookie_days', 1, 90 );
        $ref  = self::build_click_ref( $link_id, $variant_url );

        setcookie(
            self::COOKIE_NAME,
            $ref,
            [
                'expires'  => time() + $days * DAY_IN_SECONDS,
                'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
                'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
                'secure'   => \is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]
        );
    }

    /**
     * @param int|\WC_Order $order_or_id
     */
    public static function attach_ref_to_order( $order_or_id ): void {
        if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! function_exists( 'wc_get_order' ) ) {
            return;
        }

        $order = is_object( $order_or_id ) ? $order_or_id : \wc_get_order( (int) $order_or_id );
        if ( ! $order || ! is_callable( [ $order, 'update_meta_data' ] ) ) {
            return;
        }

        $ref    = \sanitize_text_field( \wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) );
        $parsed = self::parse_click_ref( $ref );
        if ( null === $parsed || ! ( Affiliate_Link_Post_Type::get_link_post( $parsed['link_id'] ) instanceof \WP_Post ) ) {
            return;
        }

        $order->update_meta_data( self::ORDER_META_REF, 'kalm' . $parsed['link_id'] . 'x' . $parsed['variant_key'] );
        $order->save();

        // One order per click-through; clear the cookie so a later unrelated order is not attributed.
        if ( ! \headers_sent() ) {
            setcookie( self::COOKIE_NAME, '', time() - HOUR_IN_SECONDS, defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
        }

        // Orders paid instantly may already be in processing/completed.
        if ( is_callable( [ $order, 'is_paid' ] ) && $order->is_paid() ) {
            self::maybe_record_order_conversion( (int) $order->get_id() );
        }
    }

    public static function maybe_record_order_conversion( int $order_id ): void {
        if ( ! function_exists( 'wc_get_order' ) ) {
            return;
        }

        $order = \wc_get_order( $order_id );
        if ( ! $order || $order->get_meta( self::ORDER_META_RECORDED ) ) {
            return;
        }

        $parsed = self::parse_click_ref( (string) $order->get_meta( self::ORDER_META_REF ) );
        if ( null === $parsed ) {
            return;
        }

        if ( Variant_Stats::record_conversion( $parsed['link_id'], $parsed['variant_key'], (float) $order->get_total() ) ) {
            $order->update_meta_data( self::ORDER_META_RECORDED, time() );
            $order->save();
        }
    }

    public static function register_routes(): void {
        \register_rest_route(
            'kitgenix-affiliate-link-manager/v1',
            '/postback',
            [
                'methods'             => [ 'GET', 'POST' ],
                'callback'            => [ __CLASS__, 'handle_postback' ],
                // Public by design (affiliate networks call it); authenticated by the secret token below.
                'permission_callback' => '__return_true',
                'args'                => [
                    'token'  => [ 'type' => 'string', 'required' => true ],
                    'ref'    => [ 'type' => 'string', 'required' => true ],
                    'amount' => [ 'type' => 'string', 'required' => false ],
                    'pixel'  => [ 'type' => 'string', 'required' => false ],
                ],
            ]
        );
    }

    /**
     * @return \WP_REST_Response|\WP_Error|void
     */
    public static function handle_postback( \WP_REST_Request $request ) {
        $token = (string) $request->get_param( 'token' );
        if ( $token === '' || ! hash_equals( self::get_token(), $token ) ) {
            return new \WP_Error( 'kitgenix_affiliate_postback_forbidden', \__( 'Invalid postback token.', 'kitgenix-affiliate-link-manager' ), [ 'status' => 403 ] );
        }

        $parsed = self::parse_click_ref( (string) $request->get_param( 'ref' ) );
        if ( null === $parsed || ! ( Affiliate_Link_Post_Type::get_link_post( $parsed['link_id'] ) instanceof \WP_Post ) ) {
            return new \WP_Error( 'kitgenix_affiliate_postback_unknown_ref', \__( 'Unknown click reference.', 'kitgenix-affiliate-link-manager' ), [ 'status' => 404 ] );
        }

        $amount = (string) $request->get_param( 'amount' );
        $amount = is_numeric( str_replace( ',', '.', $amount ) ) ? (float) str_replace( ',', '.', $amount ) : 0.0;

        $recorded = Variant_Stats::record_conversion( $parsed['link_id'], $parsed['variant_key'], $amount );

        /**
         * Fires after a conversion postback is accepted.
         *
         * @param int    $link_id
         * @param string $variant_key
         * @param float  $amount
         */
        \do_action( 'kitgenix_affiliate_conversion_recorded', $parsed['link_id'], $parsed['variant_key'], $amount );

        if ( \rest_sanitize_boolean( $request->get_param( 'pixel' ) ) ) {
            \nocache_headers();
            header( 'Content-Type: image/gif' );
            // 1x1 transparent GIF.
            echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Static image bytes.
            exit;
        }

        return new \WP_REST_Response( [ 'recorded' => (bool) $recorded ], 200 );
    }
}
