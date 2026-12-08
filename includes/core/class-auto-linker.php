<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Keyword auto-linking.
 *
 * Each managed link can list keywords. When auto-linking is on, the first occurrences of
 * those keywords in post content become the link's short URL, within per-keyword and
 * per-post limits. Text inside existing links, headings, code, buttons, form fields,
 * scripts and anything marked data-kitgenix-noautolink is never touched, and a link that
 * already appears in the content is not added again.
 */
final class Auto_Linker {

    public const OPTION_MAP = 'kitgenix_affiliate_link_manager_keyword_map';

    /** Tags whose text content must never be auto-linked. */
    private const SKIP_TAGS = [ 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'script', 'style', 'code', 'pre', 'kbd', 'button', 'textarea', 'select', 'option', 'label', 'svg', 'noscript', 'iframe', 'figcaption', 'title' ];

    /** @var array<int,array<string,mixed>>|null */
    private static ?array $map = null;

    public static function init(): void {
        \add_filter( 'the_content', [ __CLASS__, 'filter_content' ], 12 );
        \add_action( 'transition_post_status', [ __CLASS__, 'on_link_status_change' ], 10, 3 );
        \add_action( 'before_delete_post', [ __CLASS__, 'on_link_deleted' ] );
        \add_action( 'update_option_' . Settings::OPTION_NAME, [ __CLASS__, 'on_settings_updated' ], 10, 2 );
    }

    public static function is_enabled(): bool {
        return Settings::get_bool( 'autolink_enabled' );
    }

    public static function is_enabled_for_post_type( string $post_type ): bool {
        return self::is_enabled() && \in_array( $post_type, Settings::get_post_types( 'autolink_post_types' ), true );
    }

    /**
     * @return int[]
     */
    public static function get_excluded_post_ids(): array {
        $ids = [];
        foreach ( Settings::get_lines( 'autolink_exclude_ids', true ) as $value ) {
            if ( ctype_digit( $value ) ) {
                $ids[] = (int) $value;
            }
        }

        return array_values( array_unique( $ids ) );
    }

    public static function is_post_excluded( int $post_id ): bool {
        if ( $post_id <= 0 ) {
            return false;
        }

        $excluded = \in_array( $post_id, self::get_excluded_post_ids(), true );

        /**
         * Filter whether a post is excluded from keyword auto-linking.
         *
         * @param bool $excluded
         * @param int  $post_id
         */
        return (bool) \apply_filters( 'kitgenix_affiliate_autolink_excluded', $excluded, $post_id );
    }

    // ---------------------------------------------------------------------
    // Keyword map
    // ---------------------------------------------------------------------

    public static function flush_keyword_cache(): void {
        self::$map = null;
        \delete_option( self::OPTION_MAP );

        if ( self::is_enabled() && class_exists( Content_Index::class ) ) {
            Content_Index::schedule_rescan();
        }
    }

    public static function on_link_status_change( string $new_status, string $old_status, $post ): void {
        if ( $post instanceof \WP_Post && $post->post_type === Affiliate_Link_Post_Type::POST_TYPE && $new_status !== $old_status ) {
            if ( Affiliate_Link_Post_Type::get_keywords( (int) $post->ID ) ) {
                self::flush_keyword_cache();
            }
        }
    }

    public static function on_link_deleted( int $post_id ): void {
        if ( \get_post_type( $post_id ) === Affiliate_Link_Post_Type::POST_TYPE && Affiliate_Link_Post_Type::get_keywords( $post_id ) ) {
            self::flush_keyword_cache();
        }
    }

    /**
     * @param mixed $old_value
     * @param mixed $value
     */
    public static function on_settings_updated( $old_value, $value ): void {
        $old_value = is_array( $old_value ) ? $old_value : [];
        $value     = is_array( $value ) ? $value : [];

        foreach ( [ 'autolink_enabled', 'autolink_max_per_post', 'autolink_max_per_keyword', 'autolink_post_types', 'autolink_exclude_ids', 'autolink_case_sensitive', 'scan_post_types', 'scan_custom_patterns', 'disclosure_phrases', 'prefix' ] as $key ) {
            if ( ( $old_value[ $key ] ?? null ) !== ( $value[ $key ] ?? null ) ) {
                self::$map = null;
                \delete_option( self::OPTION_MAP );
                Content_Index::reset_caches();
                Content_Index::schedule_rescan();
                return;
            }
        }
    }

    /**
     * Keyword entries, longest keyword first so "best running shoes" wins over "running shoes".
     *
     * @return array<int,array{keyword:string,link_id:int,slug:string}>
     */
    public static function get_keyword_map(): array {
        if ( null !== self::$map ) {
            return self::$map;
        }

        $stored = \get_option( self::OPTION_MAP, null );
        if ( is_array( $stored ) ) {
            self::$map = $stored;
            return self::$map;
        }

        $ids = \get_posts(
            [
                'post_type'      => Affiliate_Link_Post_Type::POST_TYPE,
                'post_status'    => 'publish',
                'fields'         => 'ids',
                'posts_per_page' => 1000,
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'no_found_rows'  => true,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Cached; rebuilt only when keywords change.
                'meta_key'       => Affiliate_Link_Post_Type::META_KEYWORDS,
            ]
        );

        $seen = [];
        $map  = [];
        foreach ( is_array( $ids ) ? $ids : [] as $link_id ) {
            $link_id = (int) $link_id;
            if ( ! Affiliate_Link_Post_Type::is_enabled( $link_id ) ) {
                continue;
            }

            $slug = (string) \get_post_field( 'post_name', $link_id );
            foreach ( Affiliate_Link_Post_Type::get_keywords( $link_id ) as $keyword ) {
                $key = self::lower( $keyword );
                if ( isset( $seen[ $key ] ) ) {
                    continue; // The oldest link keeps a shared keyword.
                }
                $seen[ $key ] = true;
                $map[]        = [
                    'keyword' => $keyword,
                    'link_id' => $link_id,
                    'slug'    => $slug,
                ];
            }
        }

        usort( $map, static fn( $a, $b ) => self::length( $b['keyword'] ) <=> self::length( $a['keyword'] ) );

        \update_option( self::OPTION_MAP, $map, false );
        self::$map = $map;

        return $map;
    }

    private static function lower( string $value ): string {
        return function_exists( 'mb_strtolower' ) ? \mb_strtolower( $value ) : strtolower( $value );
    }

    private static function length( string $value ): int {
        return function_exists( 'mb_strlen' ) ? \mb_strlen( $value ) : strlen( $value );
    }

    // ---------------------------------------------------------------------
    // Linking
    // ---------------------------------------------------------------------

    /**
     * @param string $content
     * @return string
     */
    public static function filter_content( $content ) {
        if ( ! is_string( $content ) || $content === '' || ! self::is_enabled() || \is_admin() || \is_feed() ) {
            return $content;
        }

        $post = \get_post();
        if ( ! ( $post instanceof \WP_Post ) || ! self::is_enabled_for_post_type( (string) $post->post_type ) || self::is_post_excluded( (int) $post->ID ) ) {
            return $content;
        }

        $should_run = \is_singular() && \in_the_loop() && \is_main_query();

        /**
         * Filter whether keyword auto-linking runs for this the_content call.
         *
         * By default it only runs for the main post of a singular view.
         *
         * @param bool     $should_run
         * @param \WP_Post $post
         */
        if ( ! \apply_filters( 'kitgenix_affiliate_autolink_should_run', $should_run, $post ) ) {
            return $content;
        }

        $used = [];
        return self::link_keywords( $content, $used, false );
    }

    /**
     * Which links auto-linking would add to this content (no changes made).
     *
     * @return int[]
     */
    public static function find_link_ids( string $content ): array {
        if ( ! self::is_enabled() || $content === '' ) {
            return [];
        }

        $used = [];
        self::link_keywords( $content, $used, true );

        return array_values( array_unique( $used ) );
    }

    /**
     * Core linker shared by the content filter and the dry run.
     *
     * @param int[] $used_ids Receives the IDs of links that were (or would be) inserted.
     */
    public static function link_keywords( string $html, array &$used_ids, bool $dry_run = false ): string {
        $map = self::get_keyword_map();
        if ( empty( $map ) ) {
            return $html;
        }

        $max_per_post    = Settings::get_int( 'autolink_max_per_post', 1, 50 );
        $max_per_keyword = Settings::get_int( 'autolink_max_per_keyword', 1, 10 );
        $case_sensitive  = Settings::get_bool( 'autolink_case_sensitive' );
        $new_tab         = Settings::get_bool( 'autolink_new_tab' );

        // Links already in the content are not added again.
        $present = [];
        foreach ( Content_Index::extract_anchors( $html ) as $anchor ) {
            $slug = Settings::extract_slug_from_short_url( $anchor['href'] );
            if ( $slug !== '' ) {
                $present[ $slug ] = true;
            }
        }

        $now     = (int) \current_time( 'timestamp', true );
        $entries = [];
        foreach ( $map as $entry ) {
            if ( isset( $present[ $entry['slug'] ] ) ) {
                continue;
            }
            $state = Affiliate_Link_Post_Type::get_redirect_state( (int) $entry['link_id'], $now );
            if ( $state !== 'active' && Affiliate_Link_Post_Type::get_fallback_url( (int) $entry['link_id'] ) === '' ) {
                continue;
            }
            $entries[ self::lower( $entry['keyword'] ) ] = $entry;
        }

        if ( empty( $entries ) ) {
            return $html;
        }

        $alternation = implode( '|', array_map( static fn( $e ) => preg_quote( $e['keyword'], '/' ), $entries ) );
        $pattern     = '/(?<![\p{L}\p{N}_])(' . $alternation . ')(?![\p{L}\p{N}_])/u' . ( $case_sensitive ? '' : 'i' );

        if ( @\preg_match( $pattern, '' ) === false ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Guard against an invalid UTF-8 pattern.
            return $html;
        }

        $tokens         = \wp_html_split( $html );
        $total          = 0;
        $keyword_counts = [];
        $skip_tag       = '';
        $skip_depth     = 0;
        $linked_ids     = [];

        foreach ( $tokens as $i => $token ) {
            if ( $total >= $max_per_post ) {
                break;
            }

            if ( $token === '' ) {
                continue;
            }

            if ( $token[0] === '<' ) {
                if ( ! \preg_match( '#^<(/?)([a-zA-Z][a-zA-Z0-9-]*)([^>]*)>#', $token, $tag ) ) {
                    continue; // Comment, CDATA or doctype.
                }

                $is_close     = $tag[1] === '/';
                $name         = strtolower( $tag[2] );
                $self_closing = substr( rtrim( $tag[3] ), -1 ) === '/';

                if ( $skip_tag !== '' ) {
                    if ( $name === $skip_tag && ! $self_closing ) {
                        $skip_depth += $is_close ? -1 : 1;
                        if ( $skip_depth <= 0 ) {
                            $skip_tag   = '';
                            $skip_depth = 0;
                        }
                    }
                    continue;
                }

                if ( ! $is_close && ! $self_closing && ( \in_array( $name, self::SKIP_TAGS, true ) || stripos( $tag[3], 'data-kitgenix-noautolink' ) !== false ) ) {
                    $skip_tag   = $name;
                    $skip_depth = 1;
                }
                continue;
            }

            if ( $skip_tag !== '' || \trim( $token ) === '' ) {
                continue;
            }

            $tokens[ $i ] = (string) \preg_replace_callback(
                $pattern,
                static function ( $m ) use ( $entries, $case_sensitive, $max_per_post, $max_per_keyword, $new_tab, $dry_run, &$total, &$keyword_counts, &$linked_ids ) {
                    $key = self::lower( $m[1] );
                    if ( ! isset( $entries[ $key ] ) ) {
                        return $m[0];
                    }
                    $entry = $entries[ $key ];
                    if ( $case_sensitive && $m[1] !== $entry['keyword'] ) {
                        return $m[0];
                    }
                    if ( $total >= $max_per_post || ( $keyword_counts[ $key ] ?? 0 ) >= $max_per_keyword ) {
                        return $m[0];
                    }

                    $total++;
                    $keyword_counts[ $key ] = ( $keyword_counts[ $key ] ?? 0 ) + 1;
                    $linked_ids[]           = (int) $entry['link_id'];

                    if ( $dry_run ) {
                        return $m[0];
                    }

                    return self::build_anchor( (int) $entry['link_id'], (string) $entry['slug'], $m[1], $new_tab );
                },
                $token
            );
        }

        foreach ( $linked_ids as $id ) {
            $used_ids[] = $id;
        }

        return $dry_run ? $html : implode( '', $tokens );
    }

    private static function build_anchor( int $link_id, string $slug, string $text, bool $new_tab ): string {
        $rel = Affiliate_Link_Post_Type::get_rel_value( $link_id );
        if ( $new_tab && strpos( $rel, 'noopener' ) === false ) {
            $rel = \trim( $rel . ' noopener' );
        }

        $html = sprintf(
            '<a href="%1$s" class="kitgenix-affiliate-autolink"%2$s%3$s data-kitgenix-affiliate-link="%4$d">%5$s</a>',
            \esc_url( Settings::build_short_url( $slug ) ),
            $rel !== '' ? ' rel="' . \esc_attr( $rel ) . '"' : '',
            $new_tab ? ' target="_blank"' : '',
            $link_id,
            $text // Already-escaped text from the HTML token.
        );

        /**
         * Filter the HTML of a keyword auto-link.
         *
         * @param string $html
         * @param int    $link_id
         * @param string $text
         */
        return (string) \apply_filters( 'kitgenix_affiliate_autolink_html', $html, $link_id, $text );
    }
}
