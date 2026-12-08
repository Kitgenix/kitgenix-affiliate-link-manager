<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Affiliate disclosure: automatic insertion, a shortcode/block for manual placement, and a
 * compliance report of posts that link to affiliate offers without any disclosure.
 */
final class Disclosure {

    public const SHORTCODE = 'kitgenix_affiliate_disclosure';

    /** Posts that already received a disclosure in this request (avoids duplicates on repeated the_content calls). */
    private static array $rendered = [];

    public static function init(): void {
        \add_filter( 'the_content', [ __CLASS__, 'filter_content' ], 20 );
        \add_shortcode( self::SHORTCODE, [ __CLASS__, 'shortcode' ] );
        \add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_style' ] );
    }

    public static function register_style(): void {
        \wp_register_style(
            'kitgenix-affiliate-frontend',
            \plugins_url( 'assets/css/frontend.css', \KITGENIX_AFFILIATE_LINK_MANAGER_FILE ),
            [],
            \KITGENIX_AFFILIATE_LINK_MANAGER_VERSION
        );
    }

    public static function enqueue_style(): void {
        if ( ! \wp_style_is( 'kitgenix-affiliate-frontend', 'registered' ) ) {
            self::register_style();
        }
        \wp_enqueue_style( 'kitgenix-affiliate-frontend' );
    }

    public static function is_enabled_for_post_type( string $post_type ): bool {
        return Settings::get_bool( 'disclosure_enabled' ) && \in_array( $post_type, Settings::get_post_types( 'disclosure_post_types' ), true );
    }

    /**
     * Phrases that count as an existing, hand-written disclosure.
     *
     * @return string[]
     */
    public static function get_phrases(): array {
        $phrases = Settings::get_lines( 'disclosure_phrases' );

        /**
         * Filter the phrases that mark content as already containing an affiliate disclosure.
         *
         * @param string[] $phrases
         */
        return array_values( array_filter( array_map( 'strval', (array) \apply_filters( 'kitgenix_affiliate_disclosure_phrases', $phrases ) ) ) );
    }

    /**
     * Whether content already carries a disclosure (ours or a hand-written one).
     */
    public static function content_has_disclosure( string $content ): bool {
        if ( $content === '' ) {
            return false;
        }

        if ( \has_shortcode( $content, self::SHORTCODE ) || strpos( $content, 'wp:kitgenix-affiliate/disclosure' ) !== false || strpos( $content, 'kitgenix-affiliate-disclosure' ) !== false ) {
            return true;
        }

        $text = \wp_strip_all_tags( \strip_shortcodes( $content ) );
        $text = function_exists( 'mb_strtolower' ) ? \mb_strtolower( $text ) : strtolower( $text );

        foreach ( self::get_phrases() as $phrase ) {
            $phrase = function_exists( 'mb_strtolower' ) ? \mb_strtolower( $phrase ) : strtolower( $phrase );
            if ( $phrase !== '' && strpos( $text, $phrase ) !== false ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether rendered HTML contains at least one managed affiliate link or product box.
     */
    public static function content_has_managed_links( string $html ): bool {
        if ( strpos( $html, 'data-kitgenix-affiliate-link' ) !== false || strpos( $html, 'kitgenix-aff-product' ) !== false ) {
            return true;
        }

        foreach ( Content_Index::extract_anchors( $html ) as $anchor ) {
            if ( Settings::extract_slug_from_short_url( $anchor['href'] ) !== '' ) {
                return true;
            }
        }

        return false;
    }

    public static function render( string $style = '', string $text = '' ): string {
        $style = \in_array( $style, [ 'box', 'plain', 'italic' ], true ) ? $style : (string) Settings::get( 'disclosure_style' );
        $style = \in_array( $style, [ 'box', 'plain', 'italic' ], true ) ? $style : 'box';
        $text  = $text !== '' ? $text : Settings::get_disclosure_text();

        self::enqueue_style();

        $html = sprintf(
            '<div class="kitgenix-affiliate-disclosure kitgenix-affiliate-disclosure--%1$s" role="note" data-kitgenix-noautolink>%2$s</div>',
            \esc_attr( $style ),
            \wpautop( \wp_kses_post( $text ) )
        );

        /**
         * Filter the affiliate disclosure HTML.
         *
         * @param string $html
         * @param string $style box|plain|italic
         * @param string $text
         */
        return (string) \apply_filters( 'kitgenix_affiliate_disclosure_html', $html, $style, $text );
    }

    public static function mark_rendered( int $post_id ): void {
        self::$rendered[ $post_id ] = true;
    }

    /**
     * @param array<string,string>|string $atts
     */
    public static function shortcode( $atts ): string {
        $atts = \shortcode_atts(
            [
                'style' => '',
                'text'  => '',
            ],
            is_array( $atts ) ? $atts : [],
            self::SHORTCODE
        );

        $post = \get_post();
        if ( $post instanceof \WP_Post ) {
            self::mark_rendered( (int) $post->ID );
        }

        return self::render( \sanitize_key( (string) $atts['style'] ), \sanitize_text_field( (string) $atts['text'] ) );
    }

    /**
     * @param string $content
     * @return string
     */
    public static function filter_content( $content ) {
        if ( ! is_string( $content ) || $content === '' || \is_admin() || ! Settings::get_bool( 'disclosure_enabled' ) ) {
            return $content;
        }

        $post = \get_post();
        if ( ! ( $post instanceof \WP_Post ) || ! self::is_enabled_for_post_type( (string) $post->post_type ) ) {
            return $content;
        }

        if ( ! \is_singular() || ! \in_the_loop() || ! \is_main_query() || isset( self::$rendered[ (int) $post->ID ] ) ) {
            return $content;
        }

        $should_insert = self::content_has_managed_links( $content ) && ! self::content_has_disclosure( $content );

        /**
         * Filter whether the automatic disclosure is added to this post.
         *
         * @param bool     $should_insert
         * @param \WP_Post $post
         * @param string   $content
         */
        if ( ! \apply_filters( 'kitgenix_affiliate_disclosure_should_insert', $should_insert, $post, $content ) ) {
            return $content;
        }

        self::$rendered[ (int) $post->ID ] = true;
        $box      = self::render();
        $position = (string) Settings::get( 'disclosure_position' );

        if ( $position === 'bottom' ) {
            return $content . $box;
        }

        if ( $position === 'both' ) {
            return $box . $content . $box;
        }

        return $box . $content;
    }

    /**
     * Compliance report: every indexed post that uses managed or raw affiliate links,
     * with its disclosure status.
     *
     * Status values: missing (no disclosure and auto-insert will not cover it),
     * auto (auto-insertion covers it), present (the content has its own disclosure).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_compliance_report( bool $problems_only = true ): array {
        $rows = [];

        foreach ( Content_Index::get_indexed_post_ids( false ) as $post_id ) {
            $index = Content_Index::get_post_index( $post_id );
            if ( ! $index ) {
                continue;
            }

            $managed = count( (array) ( $index['link_ids'] ?? [] ) );
            $raw     = count( (array) ( $index['raw'] ?? [] ) );
            if ( $managed + $raw === 0 ) {
                continue;
            }

            if ( ! empty( $index['has_disclosure'] ) ) {
                $status = 'present';
            } elseif ( $managed > 0 && self::is_enabled_for_post_type( (string) \get_post_type( $post_id ) ) ) {
                // Auto-insertion only triggers on managed links; raw-only posts stay uncovered.
                $status = 'auto';
            } else {
                $status = 'missing';
            }

            if ( $problems_only && $status !== 'missing' ) {
                continue;
            }

            $rows[] = [
                'post_id'       => $post_id,
                'title'         => \get_the_title( $post_id ),
                'edit_url'      => (string) \get_edit_post_link( $post_id, 'raw' ),
                'view_url'      => (string) \get_permalink( $post_id ),
                'managed_links' => $managed,
                'raw_links'     => $raw,
                'status'        => $status,
            ];
        }

        return $rows;
    }
}
