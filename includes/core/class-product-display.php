<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Product boxes, comparison tables and schema.org structured data.
 *
 * Product details live on the link itself (entered by hand or captured once from the
 * merchant page as a snapshot). Nothing is fetched while visitors browse: there is no live
 * price API, so pages stay fast and never break because a merchant API is down.
 */
final class Product_Display {

    public const META_PRODUCT          = '_kitgenix_affiliate_product';
    public const BLOCK_PRODUCT_BOX     = 'kitgenix-affiliate/product-box';
    public const BLOCK_COMPARISON      = 'kitgenix-affiliate/comparison-table';
    public const BLOCK_DISCLOSURE      = 'kitgenix-affiliate/disclosure';
    public const SHORTCODE_PRODUCT     = 'kitgenix_affiliate_product';
    public const SHORTCODE_COMPARISON  = 'kitgenix_affiliate_comparison';
    public const MAX_LIST_ITEMS        = 10;
    public const MAX_COMPARISON_ITEMS  = 6;
    public const FETCH_MAX_BYTES       = 1048576;

    public static function init(): void {
        \add_action( 'init', [ __CLASS__, 'register_blocks' ] );
        \add_shortcode( self::SHORTCODE_PRODUCT, [ __CLASS__, 'shortcode_product' ] );
        \add_shortcode( self::SHORTCODE_COMPARISON, [ __CLASS__, 'shortcode_comparison' ] );
        \add_action( 'wp_head', [ __CLASS__, 'output_structured_data' ], 30 );
    }

    // ---------------------------------------------------------------------
    // Data
    // ---------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    public static function get_empty_product(): array {
        return [
            'title'       => '',
            'description' => '',
            'price'       => '',
            'currency'    => '',
            'rating'      => '',
            'image_id'    => 0,
            'image_url'   => '',
            'button_text' => '',
            'badge'       => '',
            'pros'        => [],
            'cons'        => [],
            'specs'       => [],
            'fetched_at'  => 0,
            'source_url'  => '',
        ];
    }

    /**
     * @param mixed $value
     * @return string[]
     */
    private static function sanitize_lines( $value ): array {
        if ( is_string( $value ) ) {
            $value = \preg_split( '/\r\n|\r|\n|\s\|\s/', $value );
        }
        if ( ! is_array( $value ) ) {
            return [];
        }

        $lines = [];
        foreach ( $value as $line ) {
            $line = \trim( \sanitize_text_field( (string) $line ) );
            if ( $line !== '' ) {
                $lines[] = function_exists( 'mb_substr' ) ? \mb_substr( $line, 0, 160 ) : substr( $line, 0, 160 );
            }
            if ( count( $lines ) >= self::MAX_LIST_ITEMS ) {
                break;
            }
        }

        return $lines;
    }

    private static function cut( string $value, int $length ): string {
        return function_exists( 'mb_substr' ) ? \mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
    }

    /**
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    public static function sanitize_product( array $raw ): array {
        $product = self::get_empty_product();

        $product['title']       = self::cut( \sanitize_text_field( (string) ( $raw['title'] ?? '' ) ), 200 );
        $product['description'] = self::cut( \sanitize_textarea_field( (string) ( $raw['description'] ?? '' ) ), 600 );
        $product['price']       = self::cut( \sanitize_text_field( (string) ( $raw['price'] ?? '' ) ), 40 );
        $currency               = strtoupper( \sanitize_text_field( (string) ( $raw['currency'] ?? '' ) ) );
        $product['currency']    = \preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : '';
        $product['button_text'] = self::cut( \sanitize_text_field( (string) ( $raw['button_text'] ?? '' ) ), 60 );
        $product['badge']       = self::cut( \sanitize_text_field( (string) ( $raw['badge'] ?? '' ) ), 40 );
        $product['pros']        = self::sanitize_lines( $raw['pros'] ?? [] );
        $product['cons']        = self::sanitize_lines( $raw['cons'] ?? [] );
        $product['specs']       = self::sanitize_lines( $raw['specs'] ?? [] );
        $product['image_id']    = max( 0, (int) ( $raw['image_id'] ?? 0 ) );
        $product['fetched_at']  = max( 0, (int) ( $raw['fetched_at'] ?? 0 ) );

        // Display-only URLs: esc_url_raw() limited to http(s). No DNS lookup here – the
        // sideloader validates the address again (wp_safe_remote_get) before downloading.
        $product['image_url']  = \esc_url_raw( \trim( (string) ( $raw['image_url'] ?? '' ) ), [ 'http', 'https' ] );
        $product['source_url'] = \esc_url_raw( \trim( (string) ( $raw['source_url'] ?? '' ) ), [ 'http', 'https' ] );

        $rating = \trim( str_replace( ',', '.', (string) ( $raw['rating'] ?? '' ) ) );
        if ( $rating !== '' && is_numeric( $rating ) ) {
            $product['rating'] = (string) round( max( 0.0, min( 5.0, (float) $rating ) ), 1 );
        }

        if ( $product['image_id'] > 0 && ! \wp_attachment_is_image( $product['image_id'] ) ) {
            $product['image_id'] = 0;
        }

        return $product;
    }

    /**
     * @param array<string,mixed> $product
     */
    public static function is_empty( array $product ): bool {
        foreach ( [ 'title', 'description', 'price', 'rating', 'image_url', 'button_text', 'badge' ] as $key ) {
            if ( (string) ( $product[ $key ] ?? '' ) !== '' ) {
                return false;
            }
        }

        return empty( $product['image_id'] ) && empty( $product['pros'] ) && empty( $product['cons'] ) && empty( $product['specs'] );
    }

    /**
     * @param array<string,mixed> $product Already sanitized.
     */
    public static function save_product( int $link_id, array $product ): void {
        if ( self::is_empty( $product ) ) {
            \delete_post_meta( $link_id, self::META_PRODUCT );
            return;
        }

        \update_post_meta( $link_id, self::META_PRODUCT, $product );
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_product( int $link_id ): array {
        $stored = \get_post_meta( $link_id, self::META_PRODUCT, true );
        return is_array( $stored ) ? array_merge( self::get_empty_product(), $stored ) : self::get_empty_product();
    }

    public static function has_product( int $link_id ): bool {
        return ! self::is_empty( self::get_product( $link_id ) );
    }

    /**
     * "Label: value" spec lines as pairs.
     *
     * @param string[] $specs
     * @return array<string,string>
     */
    public static function parse_specs( array $specs ): array {
        $pairs = [];
        foreach ( $specs as $line ) {
            $line = (string) $line;
            if ( strpos( $line, ':' ) !== false ) {
                [ $label, $value ] = array_map( 'trim', explode( ':', $line, 2 ) );
            } else {
                $label = $line;
                $value = '✓';
            }
            if ( $label !== '' ) {
                $pairs[ $label ] = $value;
            }
        }

        return $pairs;
    }

    public static function get_image_url( array $product, string $size = 'medium' ): string {
        if ( ! empty( $product['image_id'] ) ) {
            $src = \wp_get_attachment_image_url( (int) $product['image_id'], $size );
            if ( $src ) {
                return (string) $src;
            }
        }

        return (string) ( $product['image_url'] ?? '' );
    }

    /**
     * Numeric price for structured data, or null when the text holds no usable number.
     */
    public static function parse_price( string $price ): ?string {
        if ( ! \preg_match( '/(\d{1,3}(?:[ ,.\x{00A0}]\d{3})*(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?)/u', $price, $m ) ) {
            return null;
        }

        $number = (string) $m[1];
        $number = \preg_replace( '/[ \x{00A0}]/u', '', $number );

        // A trailing ",dd" is a decimal comma; any other separators are thousands separators.
        if ( \preg_match( '/,(\d{1,2})$/', (string) $number ) ) {
            $number = str_replace( '.', '', (string) $number );
            $number = str_replace( ',', '.', (string) $number );
        } else {
            $number = str_replace( ',', '', (string) $number );
            if ( substr_count( (string) $number, '.' ) > 1 || \preg_match( '/\.\d{3}$/', (string) $number ) ) {
                $number = str_replace( '.', '', (string) $number );
            }
        }

        return is_numeric( $number ) ? (string) ( 0 + $number ) : null;
    }

    public static function detect_currency( string $price ): string {
        $symbols = [
            '£'   => 'GBP',
            '€'   => 'EUR',
            '¥'   => 'JPY',
            '₹'   => 'INR',
            'A$'  => 'AUD',
            'C$'  => 'CAD',
            'US$' => 'USD',
            '$'   => 'USD',
        ];

        foreach ( $symbols as $symbol => $code ) {
            if ( strpos( $price, $symbol ) !== false ) {
                return $code;
            }
        }

        if ( \preg_match( '/\b([A-Z]{3})\b/', $price, $m ) ) {
            return $m[1];
        }

        return '';
    }

    // ---------------------------------------------------------------------
    // One-time snapshot fetch
    // ---------------------------------------------------------------------

    /**
     * Read product details from a merchant page's JSON-LD / Open Graph tags.
     *
     * Runs only when an admin clicks "Fetch details". Many large merchants (Amazon included)
     * block automated requests; the admin can always fill the fields in by hand.
     *
     * @return array<string,mixed>|\WP_Error Partial product.
     */
    public static function fetch_snapshot( string $url ) {
        if ( ! \wp_http_validate_url( $url ) ) {
            return new \WP_Error( 'kitgenix_affiliate_fetch_invalid_url', \__( 'The destination URL is not valid.', 'kitgenix-affiliate-link-manager' ) );
        }

        $response = \wp_safe_remote_get(
            $url,
            [
                'timeout'             => 10,
                'redirection'         => 5,
                'limit_response_size' => self::FETCH_MAX_BYTES,
                'user-agent'          => 'Mozilla/5.0 (compatible; WordPress/' . \get_bloginfo( 'version' ) . '; +' . \home_url( '/' ) . ')',
                'headers'             => [ 'Accept' => 'text/html,application/xhtml+xml' ],
            ]
        );

        if ( \is_wp_error( $response ) ) {
            return new \WP_Error( 'kitgenix_affiliate_fetch_failed', sprintf( /* translators: %s: error message. */ \__( 'Could not reach the page: %s', 'kitgenix-affiliate-link-manager' ), $response->get_error_message() ) );
        }

        $code = (int) \wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 300 ) {
            return new \WP_Error( 'kitgenix_affiliate_fetch_failed', sprintf( /* translators: %d: HTTP status code. */ \__( 'The merchant page answered with HTTP %d. Some stores block automated requests, so please enter the details by hand.', 'kitgenix-affiliate-link-manager' ), $code ) );
        }

        $product = self::parse_snapshot_html( (string) \wp_remote_retrieve_body( $response ), $url );
        if ( self::is_empty( $product ) ) {
            return new \WP_Error( 'kitgenix_affiliate_fetch_empty', \__( 'No product details were found on that page. Please enter them by hand.', 'kitgenix-affiliate-link-manager' ) );
        }

        $product['fetched_at'] = time();
        $product['source_url'] = \esc_url_raw( $url );

        return $product;
    }

    /**
     * @return array<string,mixed>
     */
    public static function parse_snapshot_html( string $html, string $base_url = '' ): array {
        $found = [];

        // JSON-LD first: it is the most structured source.
        if ( \preg_match_all( '#<script[^>]+type\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $scripts ) ) {
            foreach ( $scripts[1] as $json ) {
                $data = \json_decode( \html_entity_decode( \trim( (string) $json ), ENT_QUOTES ), true );
                $node = self::find_product_node( $data );
                if ( $node ) {
                    $found = self::map_product_node( $node );
                    break;
                }
            }
        }

        $meta = [];
        if ( \preg_match_all( '#<meta\s[^>]*>#i', $html, $tags ) ) {
            foreach ( $tags[0] as $tag ) {
                if ( \preg_match( '#(?:property|name|itemprop)\s*=\s*["\']([^"\']+)["\']#i', $tag, $k ) && \preg_match( '#content\s*=\s*(["\'])(.*?)\1#is', $tag, $v ) ) {
                    $key = strtolower( \trim( $k[1] ) );
                    if ( ! isset( $meta[ $key ] ) ) {
                        $meta[ $key ] = \html_entity_decode( \trim( $v[2] ), ENT_QUOTES );
                    }
                }
            }
        }

        $fallbacks = [
            'title'       => $meta['og:title'] ?? ( $meta['twitter:title'] ?? '' ),
            'description' => $meta['og:description'] ?? ( $meta['description'] ?? ( $meta['twitter:description'] ?? '' ) ),
            'image_url'   => $meta['og:image'] ?? ( $meta['og:image:secure_url'] ?? ( $meta['twitter:image'] ?? '' ) ),
            'price'       => $meta['product:price:amount'] ?? ( $meta['og:price:amount'] ?? ( $meta['price'] ?? '' ) ),
            'currency'    => $meta['product:price:currency'] ?? ( $meta['og:price:currency'] ?? ( $meta['pricecurrency'] ?? '' ) ),
        ];

        if ( empty( $fallbacks['title'] ) && \preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $t ) ) {
            $fallbacks['title'] = \html_entity_decode( \trim( \wp_strip_all_tags( $t[1] ) ), ENT_QUOTES );
        }

        foreach ( $fallbacks as $key => $value ) {
            if ( empty( $found[ $key ] ) && (string) $value !== '' ) {
                $found[ $key ] = (string) $value;
            }
        }

        if ( ! empty( $found['image_url'] ) && $base_url !== '' && strpos( (string) $found['image_url'], '//' ) === 0 ) {
            $found['image_url'] = ( \wp_parse_url( $base_url, PHP_URL_SCHEME ) ?: 'https' ) . ':' . $found['image_url'];
        }

        if ( ! empty( $found['price'] ) && ! empty( $found['currency'] ) && is_numeric( $found['price'] ) ) {
            $found['price'] = self::format_price( (string) $found['price'], (string) $found['currency'] );
        }

        if ( ! empty( $found['description'] ) ) {
            $found['description'] = \wp_html_excerpt( \wp_strip_all_tags( (string) $found['description'] ), 300, '…' );
        }

        return self::sanitize_product( $found );
    }

    private static function format_price( string $amount, string $currency ): string {
        $symbols = [
            'GBP' => '£',
            'EUR' => '€',
            'USD' => '$',
            'JPY' => '¥',
            'INR' => '₹',
            'AUD' => 'A$',
            'CAD' => 'C$',
        ];
        $currency = strtoupper( $currency );
        $value    = \number_format_i18n( (float) $amount, ( floor( (float) $amount ) == (float) $amount && $currency === 'JPY' ) ? 0 : 2 );

        return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $value : $value . ' ' . $currency;
    }

    /**
     * @param mixed $data
     * @return array<string,mixed>|null
     */
    private static function find_product_node( $data, int $depth = 0 ): ?array {
        if ( ! is_array( $data ) || $depth > 6 ) {
            return null;
        }

        $type = $data['@type'] ?? '';
        $types = is_array( $type ) ? array_map( 'strval', $type ) : [ (string) $type ];
        if ( \in_array( 'Product', $types, true ) || \in_array( 'ProductGroup', $types, true ) ) {
            return $data;
        }

        foreach ( $data as $value ) {
            if ( is_array( $value ) ) {
                $node = self::find_product_node( $value, $depth + 1 );
                if ( $node ) {
                    return $node;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $node
     * @return array<string,mixed>
     */
    private static function map_product_node( array $node ): array {
        $found = [
            'title'       => is_string( $node['name'] ?? null ) ? $node['name'] : '',
            'description' => is_string( $node['description'] ?? null ) ? $node['description'] : '',
        ];

        $image = $node['image'] ?? '';
        if ( is_array( $image ) ) {
            $image = $image['url'] ?? ( $image[0] ?? '' );
            if ( is_array( $image ) ) {
                $image = $image['url'] ?? '';
            }
        }
        $found['image_url'] = is_string( $image ) ? $image : '';

        $offers = $node['offers'] ?? [];
        if ( is_array( $offers ) && isset( $offers[0] ) ) {
            $offers = $offers[0];
        }
        if ( is_array( $offers ) ) {
            $price = $offers['price'] ?? ( $offers['lowPrice'] ?? '' );
            $found['price']    = is_scalar( $price ) ? (string) $price : '';
            $found['currency'] = is_string( $offers['priceCurrency'] ?? null ) ? $offers['priceCurrency'] : '';
        }

        $rating = $node['aggregateRating']['ratingValue'] ?? '';
        if ( is_scalar( $rating ) && is_numeric( $rating ) ) {
            $best              = (float) ( $node['aggregateRating']['bestRating'] ?? 5 );
            $found['rating']   = $best > 0 ? (string) round( (float) $rating / $best * 5, 1 ) : '';
        }

        return $found;
    }

    /**
     * Copy a remote image into the media library and return the attachment ID (or 0).
     */
    public static function sideload_image( string $image_url, int $link_id, string $description = '' ): int {
        if ( $image_url === '' || ! \wp_http_validate_url( $image_url ) ) {
            return 0;
        }

        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $attachment_id = \media_sideload_image( $image_url, 0, $description, 'id' );

        return \is_wp_error( $attachment_id ) ? 0 : (int) $attachment_id;
    }

    /**
     * Fetch a snapshot for a link and merge it into the stored product.
     *
     * @return array<string,mixed>|\WP_Error The saved product.
     */
    public static function fetch_and_save( int $link_id, bool $overwrite = false, bool $sideload = true ) {
        $url = Affiliate_Link_Post_Type::get_destination_url( $link_id );
        if ( $url === '' ) {
            return new \WP_Error( 'kitgenix_affiliate_fetch_invalid_url', \__( 'This link has no destination URL.', 'kitgenix-affiliate-link-manager' ) );
        }

        $snapshot = self::fetch_snapshot( $url );
        if ( \is_wp_error( $snapshot ) ) {
            Event_Log::record( 'product-fetch', 'failed', $snapshot->get_error_message() );
            return $snapshot;
        }

        $product = self::get_product( $link_id );
        foreach ( [ 'title', 'description', 'price', 'currency', 'rating', 'image_url' ] as $key ) {
            if ( ( $overwrite || (string) ( $product[ $key ] ?? '' ) === '' ) && (string) ( $snapshot[ $key ] ?? '' ) !== '' ) {
                $product[ $key ] = $snapshot[ $key ];
            }
        }
        $product['fetched_at'] = (int) $snapshot['fetched_at'];
        $product['source_url'] = (string) $snapshot['source_url'];

        if ( $sideload && ( $overwrite || empty( $product['image_id'] ) ) && ! empty( $snapshot['image_url'] ) ) {
            $attachment_id = self::sideload_image( (string) $snapshot['image_url'], $link_id, (string) ( $product['title'] ?: \get_the_title( $link_id ) ) );
            if ( $attachment_id > 0 ) {
                $product['image_id'] = $attachment_id;
            }
        }

        $product = self::sanitize_product( $product );
        self::save_product( $link_id, $product );

        return $product;
    }

    // ---------------------------------------------------------------------
    // Rendering
    // ---------------------------------------------------------------------

    public static function register_blocks(): void {
        \wp_register_style(
            'kitgenix-affiliate-frontend',
            \plugins_url( 'assets/css/frontend.css', \KITGENIX_AFFILIATE_LINK_MANAGER_FILE ),
            [],
            \KITGENIX_AFFILIATE_LINK_MANAGER_VERSION
        );

        if ( ! function_exists( 'register_block_type' ) ) {
            return;
        }

        $js_file = \KITGENIX_AFFILIATE_LINK_MANAGER_DIR . 'assets/js/product-blocks.js';
        \wp_register_script(
            'kitgenix-affiliate-product-blocks',
            \plugins_url( 'assets/js/product-blocks.js', \KITGENIX_AFFILIATE_LINK_MANAGER_FILE ),
            [ 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-api-fetch', 'wp-i18n' ],
            file_exists( $js_file ) ? (string) filemtime( $js_file ) : \KITGENIX_AFFILIATE_LINK_MANAGER_VERSION,
            true
        );

        if ( function_exists( 'wp_set_script_translations' ) ) {
            \wp_set_script_translations( 'kitgenix-affiliate-product-blocks', 'kitgenix-affiliate-link-manager' );
        }

        \register_block_type(
            self::BLOCK_PRODUCT_BOX,
            [
                'api_version'     => 2,
                'title'           => \__( 'Affiliate product box', 'kitgenix-affiliate-link-manager' ),
                'category'        => 'widgets',
                'editor_script'   => 'kitgenix-affiliate-product-blocks',
                'style'           => 'kitgenix-affiliate-frontend',
                'render_callback' => [ __CLASS__, 'render_product_block' ],
                'attributes'      => [
                    'linkId'     => [ 'type' => 'number', 'default' => 0 ],
                    'buttonText' => [ 'type' => 'string', 'default' => '' ],
                    'showImage'  => [ 'type' => 'boolean', 'default' => true ],
                    'showProsCons' => [ 'type' => 'boolean', 'default' => true ],
                    'className'  => [ 'type' => 'string', 'default' => '' ],
                ],
            ]
        );

        \register_block_type(
            self::BLOCK_COMPARISON,
            [
                'api_version'     => 2,
                'title'           => \__( 'Affiliate comparison table', 'kitgenix-affiliate-link-manager' ),
                'category'        => 'widgets',
                'editor_script'   => 'kitgenix-affiliate-product-blocks',
                'style'           => 'kitgenix-affiliate-frontend',
                'render_callback' => [ __CLASS__, 'render_comparison_block' ],
                'attributes'      => [
                    'linkIds'     => [ 'type' => 'array', 'default' => [], 'items' => [ 'type' => 'number' ] ],
                    'highlightId' => [ 'type' => 'number', 'default' => 0 ],
                    'className'   => [ 'type' => 'string', 'default' => '' ],
                ],
            ]
        );

        \register_block_type(
            self::BLOCK_DISCLOSURE,
            [
                'api_version'     => 2,
                'title'           => \__( 'Affiliate disclosure', 'kitgenix-affiliate-link-manager' ),
                'category'        => 'widgets',
                'editor_script'   => 'kitgenix-affiliate-product-blocks',
                'style'           => 'kitgenix-affiliate-frontend',
                'render_callback' => [ __CLASS__, 'render_disclosure_block' ],
                'attributes'      => [
                    'variant'   => [ 'type' => 'string', 'default' => '' ],
                    'className' => [ 'type' => 'string', 'default' => '' ],
                ],
            ]
        );
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public static function render_product_block( $attributes ): string {
        $attributes = is_array( $attributes ) ? $attributes : [];
        return self::render_box(
            (int) ( $attributes['linkId'] ?? 0 ),
            [
                'button_text' => (string) ( $attributes['buttonText'] ?? '' ),
                'show_image'  => ! isset( $attributes['showImage'] ) || (bool) $attributes['showImage'],
                'show_pros'   => ! isset( $attributes['showProsCons'] ) || (bool) $attributes['showProsCons'],
                'class'       => (string) ( $attributes['className'] ?? '' ),
            ]
        );
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public static function render_comparison_block( $attributes ): string {
        $attributes = is_array( $attributes ) ? $attributes : [];
        return self::render_table(
            array_map( 'intval', (array) ( $attributes['linkIds'] ?? [] ) ),
            (int) ( $attributes['highlightId'] ?? 0 ),
            (string) ( $attributes['className'] ?? '' )
        );
    }

    /**
     * @param array<string,mixed> $attributes
     */
    public static function render_disclosure_block( $attributes ): string {
        $attributes = is_array( $attributes ) ? $attributes : [];
        $post       = \get_post();
        if ( $post instanceof \WP_Post ) {
            // Mark as rendered so automatic insertion does not add a second one.
            Disclosure::mark_rendered( (int) $post->ID );
        }
        return Disclosure::render( \sanitize_key( (string) ( $attributes['variant'] ?? '' ) ) );
    }

    private static function resolve_link_id( string $value ): int {
        $value = \trim( $value );
        if ( $value === '' ) {
            return 0;
        }

        if ( ctype_digit( $value ) ) {
            return (int) $value;
        }

        $post = Affiliate_Link_Post_Type::get_link_post_by_slug( \sanitize_title( $value ) );
        return $post instanceof \WP_Post ? (int) $post->ID : 0;
    }

    /**
     * @param array<string,string>|string $atts
     */
    public static function shortcode_product( $atts ): string {
        $atts = \shortcode_atts(
            [
                'id'          => '',
                'button'      => '',
                'image'       => 'yes',
                'pros'        => 'yes',
                'class'       => '',
            ],
            is_array( $atts ) ? $atts : [],
            self::SHORTCODE_PRODUCT
        );

        return self::render_box(
            self::resolve_link_id( (string) $atts['id'] ),
            [
                'button_text' => (string) $atts['button'],
                'show_image'  => ! \in_array( strtolower( (string) $atts['image'] ), [ 'no', '0', 'false', 'off' ], true ),
                'show_pros'   => ! \in_array( strtolower( (string) $atts['pros'] ), [ 'no', '0', 'false', 'off' ], true ),
                'class'       => (string) $atts['class'],
            ]
        );
    }

    /**
     * @param array<string,string>|string $atts
     */
    public static function shortcode_comparison( $atts ): string {
        $atts = \shortcode_atts(
            [
                'ids'       => '',
                'highlight' => '',
                'class'     => '',
            ],
            is_array( $atts ) ? $atts : [],
            self::SHORTCODE_COMPARISON
        );

        $ids = [];
        foreach ( \preg_split( '/[\s,]+/', (string) $atts['ids'] ) ?: [] as $value ) {
            $id = self::resolve_link_id( (string) $value );
            if ( $id > 0 ) {
                $ids[] = $id;
            }
        }

        return self::render_table( $ids, self::resolve_link_id( (string) $atts['highlight'] ), (string) $atts['class'] );
    }

    /**
     * A published, usable link or null.
     */
    private static function get_renderable_link( int $link_id ): ?\WP_Post {
        $post = Affiliate_Link_Post_Type::get_link_post( $link_id );
        if ( ! ( $post instanceof \WP_Post ) || $post->post_status !== 'publish' ) {
            return null;
        }

        return $post;
    }

    private static function editor_placeholder( string $message ): string {
        if ( ! \current_user_can( 'edit_posts' ) ) {
            return '';
        }

        return '<div class="kitgenix-aff-product kitgenix-aff-product--placeholder" data-kitgenix-noautolink>' . \esc_html( $message ) . '</div>';
    }

    private static function render_stars( string $rating ): string {
        if ( $rating === '' ) {
            return '';
        }

        $value = (float) $rating;
        $label = sprintf(
            /* translators: %s: rating, e.g. 4.5. */
            \__( 'Rated %s out of 5', 'kitgenix-affiliate-link-manager' ),
            \number_format_i18n( $value, 1 )
        );

        return sprintf(
            '<span class="kitgenix-aff-rating" role="img" aria-label="%1$s"><span class="kitgenix-aff-rating__stars" style="--kitgenix-aff-rating:%2$s" aria-hidden="true">★★★★★</span><span class="kitgenix-aff-rating__value" aria-hidden="true">%3$s</span></span>',
            \esc_attr( $label ),
            \esc_attr( (string) round( $value / 5 * 100, 1 ) . '%' ),
            \esc_html( \number_format_i18n( $value, 1 ) )
        );
    }

    private static function render_button( int $link_id, string $slug, string $text ): string {
        $rel = Affiliate_Link_Post_Type::get_rel_value( $link_id );
        return sprintf(
            '<a class="kitgenix-aff-button" href="%1$s"%2$s data-kitgenix-affiliate-link="%3$d">%4$s</a>',
            \esc_url( Settings::build_short_url( $slug ) ),
            $rel !== '' ? ' rel="' . \esc_attr( $rel ) . '"' : '',
            $link_id,
            \esc_html( $text )
        );
    }

    private static function default_button_text(): string {
        /**
         * Filter the default button label used by product boxes and comparison tables.
         *
         * @param string $text
         */
        return (string) \apply_filters( 'kitgenix_affiliate_product_button_text', \__( 'Check price', 'kitgenix-affiliate-link-manager' ) );
    }

    /**
     * @param array<string,mixed> $args button_text, show_image, show_pros, class.
     */
    public static function render_box( int $link_id, array $args = [] ): string {
        $post = $link_id > 0 ? self::get_renderable_link( $link_id ) : null;
        if ( ! $post ) {
            return self::editor_placeholder( \__( 'Choose a published affiliate link to show its product box.', 'kitgenix-affiliate-link-manager' ) );
        }

        Disclosure::enqueue_style();

        $product = self::get_product( $link_id );
        $title   = $product['title'] !== '' ? (string) $product['title'] : \get_the_title( $post );
        $button  = \trim( (string) ( $args['button_text'] ?? '' ) );
        $button  = $button !== '' ? $button : ( $product['button_text'] !== '' ? (string) $product['button_text'] : self::default_button_text() );
        $image   = ! empty( $args['show_image'] ) || ! array_key_exists( 'show_image', $args ) ? self::get_image_url( $product ) : '';
        $classes = trim( 'kitgenix-aff-product ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) ( $args['class'] ?? '' ) ) ?: [] ) ) );
        $show_pros = ! array_key_exists( 'show_pros', $args ) || ! empty( $args['show_pros'] );

        $html  = '<div class="' . \esc_attr( $classes ) . '" data-kitgenix-noautolink data-kitgenix-product="' . (int) $link_id . '">';
        if ( $product['badge'] !== '' ) {
            $html .= '<span class="kitgenix-aff-product__badge">' . \esc_html( (string) $product['badge'] ) . '</span>';
        }
        if ( $image !== '' ) {
            $html .= '<div class="kitgenix-aff-product__media"><img src="' . \esc_url( $image ) . '" alt="' . \esc_attr( $title ) . '" loading="lazy" decoding="async" /></div>';
        }
        $html .= '<div class="kitgenix-aff-product__body">';
        $html .= '<p class="kitgenix-aff-product__title">' . \esc_html( $title ) . '</p>';
        $html .= self::render_stars( (string) $product['rating'] );
        if ( $product['description'] !== '' ) {
            $html .= '<p class="kitgenix-aff-product__description">' . \esc_html( (string) $product['description'] ) . '</p>';
        }

        if ( $show_pros && ( ! empty( $product['pros'] ) || ! empty( $product['cons'] ) ) ) {
            $html .= '<div class="kitgenix-aff-product__proscons">';
            if ( ! empty( $product['pros'] ) ) {
                $html .= '<div class="kitgenix-aff-product__pros"><p class="kitgenix-aff-product__label">' . \esc_html__( 'Pros', 'kitgenix-affiliate-link-manager' ) . '</p><ul>';
                foreach ( (array) $product['pros'] as $line ) {
                    $html .= '<li>' . \esc_html( (string) $line ) . '</li>';
                }
                $html .= '</ul></div>';
            }
            if ( ! empty( $product['cons'] ) ) {
                $html .= '<div class="kitgenix-aff-product__cons"><p class="kitgenix-aff-product__label">' . \esc_html__( 'Cons', 'kitgenix-affiliate-link-manager' ) . '</p><ul>';
                foreach ( (array) $product['cons'] as $line ) {
                    $html .= '<li>' . \esc_html( (string) $line ) . '</li>';
                }
                $html .= '</ul></div>';
            }
            $html .= '</div>';
        }

        $html .= '<div class="kitgenix-aff-product__footer">';
        if ( $product['price'] !== '' ) {
            $html .= '<span class="kitgenix-aff-product__price">' . \esc_html( (string) $product['price'] ) . '</span>';
        }
        $html .= self::render_button( $link_id, (string) $post->post_name, $button );
        $html .= '</div>';
        if ( $product['price'] !== '' && ! empty( $product['fetched_at'] ) ) {
            $html .= '<p class="kitgenix-aff-product__note">' . \esc_html(
                sprintf(
                    /* translators: %s: date the price was captured. */
                    \__( 'Price as of %s. Prices change, so check the store for the latest.', 'kitgenix-affiliate-link-manager' ),
                    \wp_date( (string) \get_option( 'date_format' ), (int) $product['fetched_at'] )
                )
            ) . '</p>';
        }
        $html .= '</div></div>';

        /**
         * Filter the product box HTML.
         *
         * @param string              $html
         * @param int                 $link_id
         * @param array<string,mixed> $product
         * @param array<string,mixed> $args
         */
        return (string) \apply_filters( 'kitgenix_affiliate_product_box_html', $html, $link_id, $product, $args );
    }

    /**
     * @param int[] $link_ids
     */
    public static function render_table( array $link_ids, int $highlight_id = 0, string $class = '' ): string {
        $items = [];
        foreach ( array_slice( array_values( array_unique( array_filter( array_map( 'intval', $link_ids ) ) ) ), 0, self::MAX_COMPARISON_ITEMS ) as $id ) {
            $post = self::get_renderable_link( $id );
            if ( $post ) {
                $items[ $id ] = [
                    'post'    => $post,
                    'product' => self::get_product( $id ),
                ];
            }
        }

        if ( count( $items ) < 1 ) {
            return self::editor_placeholder( \__( 'Choose two or more published affiliate links to compare.', 'kitgenix-affiliate-link-manager' ) );
        }

        Disclosure::enqueue_style();

        $spec_labels = [];
        $has_rating  = false;
        $has_price   = false;
        $has_image   = false;
        foreach ( $items as $id => $item ) {
            $items[ $id ]['specs'] = self::parse_specs( (array) $item['product']['specs'] );
            foreach ( array_keys( $items[ $id ]['specs'] ) as $label ) {
                $spec_labels[ $label ] = true;
            }
            $has_rating = $has_rating || (string) $item['product']['rating'] !== '';
            $has_price  = $has_price || (string) $item['product']['price'] !== '';
            $has_image  = $has_image || self::get_image_url( $item['product'], 'thumbnail' ) !== '';
        }

        $classes = trim( 'kitgenix-aff-compare ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', $class ) ?: [] ) ) );

        $html  = '<div class="' . \esc_attr( $classes ) . '" data-kitgenix-noautolink><div class="kitgenix-aff-compare__scroll"><table class="kitgenix-aff-compare__table">';
        $html .= '<thead><tr><td></td>';
        foreach ( $items as $id => $item ) {
            $title = $item['product']['title'] !== '' ? (string) $item['product']['title'] : \get_the_title( $item['post'] );
            $html .= '<th scope="col" class="' . ( $id === $highlight_id ? 'is-highlighted' : '' ) . '">';
            if ( $id === $highlight_id ) {
                $badge = $item['product']['badge'] !== '' ? (string) $item['product']['badge'] : \__( 'Top pick', 'kitgenix-affiliate-link-manager' );
                $html .= '<span class="kitgenix-aff-product__badge">' . \esc_html( $badge ) . '</span>';
            }
            if ( $has_image ) {
                $img = self::get_image_url( $item['product'], 'thumbnail' );
                $html .= $img !== '' ? '<img src="' . \esc_url( $img ) . '" alt="" loading="lazy" decoding="async" />' : '';
            }
            $html .= '<span class="kitgenix-aff-compare__name">' . \esc_html( $title ) . '</span></th>';
        }
        $html .= '</tr></thead><tbody>';

        if ( $has_rating ) {
            $html .= '<tr><th scope="row">' . \esc_html__( 'Rating', 'kitgenix-affiliate-link-manager' ) . '</th>';
            foreach ( $items as $id => $item ) {
                $html .= '<td class="' . ( $id === $highlight_id ? 'is-highlighted' : '' ) . '">' . ( self::render_stars( (string) $item['product']['rating'] ) ?: '–' ) . '</td>';
            }
            $html .= '</tr>';
        }

        foreach ( array_keys( $spec_labels ) as $label ) {
            $html .= '<tr><th scope="row">' . \esc_html( (string) $label ) . '</th>';
            foreach ( $items as $id => $item ) {
                $html .= '<td class="' . ( $id === $highlight_id ? 'is-highlighted' : '' ) . '">' . \esc_html( $item['specs'][ $label ] ?? '–' ) . '</td>';
            }
            $html .= '</tr>';
        }

        if ( $has_price ) {
            $html .= '<tr><th scope="row">' . \esc_html__( 'Price', 'kitgenix-affiliate-link-manager' ) . '</th>';
            foreach ( $items as $id => $item ) {
                $html .= '<td class="kitgenix-aff-compare__price ' . ( $id === $highlight_id ? 'is-highlighted' : '' ) . '">' . \esc_html( (string) $item['product']['price'] ?: '–' ) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '<tr><td></td>';
        foreach ( $items as $id => $item ) {
            $text  = $item['product']['button_text'] !== '' ? (string) $item['product']['button_text'] : self::default_button_text();
            $html .= '<td class="' . ( $id === $highlight_id ? 'is-highlighted' : '' ) . '">' . self::render_button( $id, (string) $item['post']->post_name, $text ) . '</td>';
        }
        $html .= '</tr></tbody></table></div></div>';

        /**
         * Filter the comparison table HTML.
         *
         * @param string $html
         * @param int[]  $link_ids
         * @param int    $highlight_id
         */
        return (string) \apply_filters( 'kitgenix_affiliate_comparison_table_html', $html, array_keys( $items ), $highlight_id );
    }

    // ---------------------------------------------------------------------
    // Structured data
    // ---------------------------------------------------------------------

    /**
     * Whether a link has enough product data for valid Product markup
     * (Google requires at least an offer price or a rating).
     */
    public static function is_schema_ready( int $link_id ): bool {
        $product = self::get_product( $link_id );
        return (string) $product['rating'] !== '' || null !== self::parse_price( (string) $product['price'] );
    }

    /**
     * Link IDs used in a post that can produce Product markup.
     *
     * @return int[]
     */
    public static function get_schema_link_ids_for_post( \WP_Post $post ): array {
        $index = Content_Index::get_post_index( (int) $post->ID );
        $ids   = $index ? array_map( 'intval', (array) ( $index['link_ids'] ?? [] ) ) : [];
        $ids   = array_merge( $ids, Content_Index::extract_product_link_ids( (string) $post->post_content ) );

        $ready = [];
        foreach ( array_unique( $ids ) as $id ) {
            if ( self::get_renderable_link( (int) $id ) && self::is_schema_ready( (int) $id ) ) {
                $ready[] = (int) $id;
            }
        }

        return $ready;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function build_schema_for_post( \WP_Post $post ): ?array {
        $ids = self::get_schema_link_ids_for_post( $post );
        if ( empty( $ids ) ) {
            return null;
        }

        $currency_default = strtoupper( (string) Settings::get( 'structured_data_currency' ) ) ?: 'USD';
        $author           = \get_the_author_meta( 'display_name', (int) $post->post_author );
        $products         = [];

        foreach ( $ids as $id ) {
            $product = self::get_product( $id );
            $name    = $product['title'] !== '' ? (string) $product['title'] : \get_the_title( $id );
            $node    = [
                '@type' => 'Product',
                'name'  => \wp_strip_all_tags( $name ),
            ];

            if ( $product['description'] !== '' ) {
                $node['description'] = (string) $product['description'];
            }

            $image = self::get_image_url( $product, 'large' );
            if ( $image !== '' ) {
                $node['image'] = $image;
            }

            $price = self::parse_price( (string) $product['price'] );
            if ( null !== $price ) {
                $currency       = $product['currency'] !== '' ? (string) $product['currency'] : ( self::detect_currency( (string) $product['price'] ) ?: $currency_default );
                $node['offers'] = [
                    '@type'         => 'Offer',
                    'price'         => $price,
                    'priceCurrency' => $currency,
                    'url'           => Settings::build_short_url( (string) \get_post_field( 'post_name', $id ) ),
                    'availability'  => 'https://schema.org/InStock',
                ];
            }

            if ( (string) $product['rating'] !== '' ) {
                $node['review'] = [
                    '@type'         => 'Review',
                    'reviewRating'  => [
                        '@type'       => 'Rating',
                        'ratingValue' => (string) $product['rating'],
                        'bestRating'  => '5',
                        'worstRating' => '0',
                    ],
                    'author'        => [
                        '@type' => 'Person',
                        'name'  => $author !== '' ? $author : \get_bloginfo( 'name' ),
                    ],
                    'datePublished' => \get_the_date( 'c', $post ),
                ];

                if ( ! empty( $product['pros'] ) ) {
                    $node['review']['positiveNotes'] = self::item_list( (array) $product['pros'] );
                }
                if ( ! empty( $product['cons'] ) ) {
                    $node['review']['negativeNotes'] = self::item_list( (array) $product['cons'] );
                }
            }

            $products[] = $node;
        }

        if ( count( $products ) === 1 ) {
            $schema = array_merge( [ '@context' => 'https://schema.org' ], $products[0] );
        } else {
            $elements = [];
            foreach ( $products as $position => $node ) {
                $elements[] = [
                    '@type'    => 'ListItem',
                    'position' => $position + 1,
                    'item'     => $node,
                ];
            }
            $schema = [
                '@context'        => 'https://schema.org',
                '@type'           => 'ItemList',
                'name'            => \wp_strip_all_tags( \get_the_title( $post ) ),
                'itemListElement' => $elements,
            ];
        }

        /**
         * Filter the structured data output for a post. Return null to skip it.
         *
         * @param array<string,mixed>|null $schema
         * @param \WP_Post                 $post
         * @param int[]                    $link_ids
         */
        $schema = \apply_filters( 'kitgenix_affiliate_structured_data', $schema, $post, $ids );

        return is_array( $schema ) ? $schema : null;
    }

    /**
     * @param string[] $lines
     * @return array<string,mixed>
     */
    private static function item_list( array $lines ): array {
        $elements = [];
        foreach ( array_values( $lines ) as $i => $line ) {
            $elements[] = [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => (string) $line,
            ];
        }

        return [
            '@type'           => 'ItemList',
            'itemListElement' => $elements,
        ];
    }

    public static function output_structured_data(): void {
        if ( ! Settings::get_bool( 'structured_data_enabled' ) || ! \is_singular() ) {
            return;
        }

        $post = \get_queried_object();
        if ( ! ( $post instanceof \WP_Post ) || ! \in_array( $post->post_type, Content_Index::get_post_types(), true ) ) {
            return;
        }

        // The post already carries its own Product/Review/ItemList JSON-LD (e.g. from a
        // review block); a second Product node would be a duplicate.
        $index = Content_Index::get_post_index( (int) $post->ID );
        if ( $index && ! empty( $index['has_schema'] ) ) {
            return;
        }

        $schema = self::build_schema_for_post( $post );
        if ( ! $schema ) {
            return;
        }

        echo "\n" . '<script type="application/ld+json" class="kitgenix-affiliate-schema">' . \wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with HEX_TAG.
    }

    /**
     * Posts with several managed links that will not get Product/Review markup.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_missing_schema_report( int $min_links = 0 ): array {
        if ( $min_links <= 0 ) {
            /**
             * Filter how many managed links a post needs before missing structured data is reported.
             *
             * @param int $min_links
             */
            $min_links = max( 1, (int) \apply_filters( 'kitgenix_affiliate_schema_report_min_links', 3 ) );
        }

        $enabled = Settings::get_bool( 'structured_data_enabled' );
        $rows    = [];

        foreach ( Content_Index::get_indexed_post_ids( false ) as $post_id ) {
            $index = Content_Index::get_post_index( $post_id );
            if ( ! $index ) {
                continue;
            }

            $link_ids = array_map( 'intval', (array) ( $index['link_ids'] ?? [] ) );
            if ( count( $link_ids ) < $min_links || ! empty( $index['has_schema'] ) ) {
                continue;
            }

            $ready = 0;
            $not_ready = [];
            foreach ( $link_ids as $id ) {
                if ( self::is_schema_ready( $id ) ) {
                    $ready++;
                } else {
                    $not_ready[] = $id;
                }
            }

            if ( $enabled && $ready > 0 ) {
                continue;
            }

            $rows[] = [
                'post_id'         => $post_id,
                'title'           => \get_the_title( $post_id ),
                'edit_url'        => (string) \get_edit_post_link( $post_id, 'raw' ),
                'managed_links'   => count( $link_ids ),
                'ready_links'     => $ready,
                'links_to_fill'   => array_slice( $not_ready, 0, 10 ),
                'reason'          => $enabled ? 'no_product_data' : ( $ready > 0 ? 'disabled' : 'no_product_data' ),
            ];
        }

        usort( $rows, static fn( $a, $b ) => $b['managed_links'] <=> $a['managed_links'] );

        return $rows;
    }
}
