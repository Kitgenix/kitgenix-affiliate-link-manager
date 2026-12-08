<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Post ↔ link index plus the "claim your existing content" scanner.
 *
 * Every published post of a scanned post type gets a small index stored in post meta:
 * which managed links it uses (by short URL, product box/table or keyword auto-link),
 * which raw affiliate URLs from known networks it still contains, whether it already has
 * a disclosure and whether it carries product markup. The content decay worklist, the
 * disclosure compliance report and the structured-data report all read from this index.
 *
 * Raw URLs can be converted into managed links in one previewable step; every
 * conversion batch is recorded so it can be undone later.
 */
final class Content_Index {

    public const INDEX_VERSION      = 1;
    public const META_INDEX         = '_kitgenix_aff_index';
    public const META_HAS_LINKS     = '_kitgenix_aff_has_links';
    public const META_RAW_COUNT     = '_kitgenix_aff_raw_count';
    public const OPTION_CURSOR      = 'kitgenix_affiliate_link_manager_scan_cursor';
    public const OPTION_STATUS      = 'kitgenix_affiliate_link_manager_scan_status';
    public const OPTION_CONVERSIONS = 'kitgenix_affiliate_link_manager_conversions';
    public const SCAN_CRON_HOOK     = 'kitgenix_affiliate_content_scan';
    public const WEEKLY_CRON_HOOK   = 'kitgenix_affiliate_content_rescan_weekly';
    public const MAX_CONVERSION_BATCHES = 50;
    public const MAX_POSTS_PER_REPORT   = 2000;

    /** @var array<string,int>|null slug => link ID, cached per request. */
    private static ?array $slug_map = null;

    public static function init(): void {
        \add_action( 'wp_after_insert_post', [ __CLASS__, 'on_post_saved' ], 20, 2 );
        \add_action( 'transition_post_status', [ __CLASS__, 'on_status_change' ], 10, 3 );
        \add_action( self::SCAN_CRON_HOOK, [ __CLASS__, 'run_background_scan' ] );
        \add_action( self::WEEKLY_CRON_HOOK, [ __CLASS__, 'start_scan' ] );
        \add_action( 'init', [ __CLASS__, 'maybe_schedule_weekly' ] );
    }

    public static function maybe_schedule_weekly(): void {
        if ( ! \wp_next_scheduled( self::WEEKLY_CRON_HOOK ) ) {
            \wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::WEEKLY_CRON_HOOK );
        }
    }

    public static function clear_scheduled(): void {
        \wp_clear_scheduled_hook( self::SCAN_CRON_HOOK );
        \wp_clear_scheduled_hook( self::WEEKLY_CRON_HOOK );
    }

    /**
     * @return string[]
     */
    public static function get_post_types(): array {
        $types = Settings::get_post_types( 'scan_post_types' );

        /**
         * Filter the post types whose content is indexed and scanned for affiliate links.
         *
         * @param string[] $types
         */
        $types = (array) \apply_filters( 'kitgenix_affiliate_scan_post_types', $types );

        return array_values( array_filter( array_map( 'sanitize_key', $types ), 'post_type_exists' ) );
    }

    // ---------------------------------------------------------------------
    // Affiliate network recognition
    // ---------------------------------------------------------------------

    /**
     * Known affiliate networks. Each entry has a label, a list of host patterns (regex
     * matched against the lower-cased host) and optional required query parameters.
     *
     * @return array<string,array{label:string,hosts:string[],query?:string[]}>
     */
    public static function get_networks(): array {
        $networks = [
            'amazon' => [
                'label' => 'Amazon',
                'hosts' => [ '/(^|\.)amazon\.(com|ca|co\.uk|de|fr|it|es|nl|se|pl|com\.au|com\.br|com\.mx|co\.jp|in|sg|ae|sa|com\.tr|com\.be|eg)$/' ],
                'query' => [ 'tag' ],
            ],
            'amazon_short' => [
                'label' => 'Amazon',
                'hosts' => [ '/^(amzn\.to|amzn\.eu|a\.co)$/' ],
            ],
            'awin' => [
                'label' => 'Awin',
                'hosts' => [ '/(^|\.)awin1\.com$/', '/^tidd\.ly$/' ],
            ],
            'cj' => [
                'label' => 'CJ',
                'hosts' => [ '/(^|\.)(anrdoezrs\.net|dpbolvw\.net|jdoqocy\.com|kqzyfj\.com|tkqlhce\.com|emjcd\.com|qksrv\.net|ftjcfx\.com|lduhtrp\.net|awltovhc\.com|tqlkg\.com|apmebf\.com)$/' ],
            ],
            'shareasale' => [
                'label' => 'ShareASale',
                'hosts' => [ '/(^|\.)shareasale\.com$/', '/^shrsl\.com$/' ],
            ],
            'impact' => [
                'label' => 'Impact',
                'hosts' => [ '/(^|\.)(sjv\.io|pxf\.io|7eer\.net|ojrq\.net|evyy\.net|ttcs\.net)$/', '/^imp\.i\d+\.net$/' ],
            ],
            'rakuten' => [
                'label' => 'Rakuten',
                'hosts' => [ '/(^|\.)linksynergy\.com$/' ],
            ],
            'clickbank' => [
                'label' => 'ClickBank',
                'hosts' => [ '/(^|\.)hop\.clickbank\.net$/' ],
            ],
            'ebay' => [
                'label' => 'eBay Partner Network',
                'hosts' => [ '/^rover\.ebay\.[a-z.]+$/', '/(^|\.)ebay\.(com|co\.uk|de|fr|it|es|com\.au|ca)$/' ],
                'query' => [ 'campid' ],
            ],
        ];

        /**
         * Filter the affiliate networks recognised by the content scanner.
         *
         * @param array<string,array> $networks
         */
        return (array) \apply_filters( 'kitgenix_affiliate_network_patterns', $networks );
    }

    /**
     * Identify which affiliate network a URL belongs to, or '' if none.
     */
    public static function detect_network( string $url ): string {
        $url = \html_entity_decode( \trim( $url ), ENT_QUOTES );
        if ( ! \preg_match( '#^https?://#i', $url ) ) {
            return '';
        }

        $parts = \wp_parse_url( $url );
        $host  = strtolower( (string) ( $parts['host'] ?? '' ) );
        if ( $host === '' ) {
            return '';
        }

        $query = [];
        if ( ! empty( $parts['query'] ) ) {
            \wp_parse_str( (string) $parts['query'], $query );
        }

        foreach ( self::get_networks() as $id => $network ) {
            $host_match = false;
            foreach ( (array) ( $network['hosts'] ?? [] ) as $pattern ) {
                if ( @\preg_match( (string) $pattern, $host ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filtered patterns may be invalid.
                    $host_match = true;
                    break;
                }
            }

            if ( ! $host_match ) {
                continue;
            }

            if ( ! empty( $network['query'] ) ) {
                $has_param = false;
                foreach ( (array) $network['query'] as $param ) {
                    if ( isset( $query[ $param ] ) && $query[ $param ] !== '' ) {
                        $has_param = true;
                        break;
                    }
                }
                if ( ! $has_param ) {
                    continue;
                }
            }

            return (string) $id;
        }

        foreach ( Settings::get_lines( 'scan_custom_patterns' ) as $pattern ) {
            if ( strlen( $pattern ) > 2 && $pattern[0] === '/' && substr( $pattern, -1 ) === '/' ) {
                if ( @\preg_match( $pattern . 'i', $url ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- User-supplied regex may be invalid.
                    return 'custom';
                }
                continue;
            }

            $pattern_host = strtolower( \trim( (string) preg_replace( '#^https?://#i', '', $pattern ), '/ ' ) );
            $pattern_path = '';
            if ( strpos( $pattern_host, '/' ) !== false ) {
                [ $pattern_host, $pattern_path ] = explode( '/', $pattern_host, 2 );
            }

            if ( $pattern_host !== '' && ( $host === $pattern_host || substr( $host, -strlen( '.' . $pattern_host ) ) === '.' . $pattern_host ) ) {
                if ( $pattern_path === '' || strpos( strtolower( (string) ( $parts['path'] ?? '' ) ), '/' . $pattern_path ) === 0 ) {
                    return 'custom';
                }
            }
        }

        return '';
    }

    public static function get_network_label( string $network ): string {
        if ( $network === 'custom' ) {
            return \__( 'Custom pattern', 'kitgenix-affiliate-link-manager' );
        }

        $networks = self::get_networks();
        return isset( $networks[ $network ]['label'] ) ? (string) $networks[ $network ]['label'] : $network;
    }

    // ---------------------------------------------------------------------
    // Indexing
    // ---------------------------------------------------------------------

    /**
     * @return array<string,int>
     */
    private static function get_slug_map(): array {
        if ( null !== self::$slug_map ) {
            return self::$slug_map;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One lightweight lookup per scan request.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'",
                Affiliate_Link_Post_Type::POST_TYPE
            ),
            ARRAY_A
        );

        self::$slug_map = [];
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            self::$slug_map[ (string) $row['post_name'] ] = (int) $row['ID'];
        }

        return self::$slug_map;
    }

    public static function reset_caches(): void {
        self::$slug_map = null;
    }

    /**
     * Extract every anchor (href + text) from HTML.
     *
     * @return array<int,array{href:string,text:string}>
     */
    public static function extract_anchors( string $html ): array {
        $anchors = [];
        if ( ! \preg_match_all( '#<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER ) ) {
            return $anchors;
        }

        foreach ( $matches as $match ) {
            $anchors[] = [
                'href' => \html_entity_decode( \trim( (string) $match[2] ), ENT_QUOTES ),
                'text' => \trim( \wp_strip_all_tags( \html_entity_decode( (string) $match[3], ENT_QUOTES ) ) ),
            ];
        }

        return $anchors;
    }

    /**
     * Link IDs referenced by this plugin's product box / comparison blocks and shortcodes.
     *
     * @return int[]
     */
    public static function extract_product_link_ids( string $content ): array {
        $ids = [];

        if ( \preg_match_all( '#<!--\s+wp:kitgenix-affiliate/(product-box|comparison-table)\s+(\{.*?\})\s+/?-->#s', $content, $blocks, PREG_SET_ORDER ) ) {
            foreach ( $blocks as $block ) {
                $attrs = \json_decode( (string) $block[2], true );
                if ( ! is_array( $attrs ) ) {
                    continue;
                }
                if ( ! empty( $attrs['linkId'] ) ) {
                    $ids[] = (int) $attrs['linkId'];
                }
                if ( ! empty( $attrs['linkIds'] ) && is_array( $attrs['linkIds'] ) ) {
                    foreach ( $attrs['linkIds'] as $id ) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        if ( \preg_match_all( '#\[kitgenix_affiliate_(product|comparison)\s([^\]]*)\]#', $content, $shortcodes, PREG_SET_ORDER ) ) {
            foreach ( $shortcodes as $shortcode ) {
                $atts = \shortcode_parse_atts( (string) $shortcode[2] );
                $atts = is_array( $atts ) ? $atts : [];
                foreach ( [ 'id', 'ids' ] as $key ) {
                    if ( ! empty( $atts[ $key ] ) ) {
                        foreach ( \preg_split( '/[\s,]+/', (string) $atts[ $key ] ) ?: [] as $value ) {
                            if ( ctype_digit( (string) $value ) ) {
                                $ids[] = (int) $value;
                            } elseif ( $value !== '' ) {
                                $map = self::get_slug_map();
                                if ( isset( $map[ \sanitize_title( $value ) ] ) ) {
                                    $ids[] = $map[ \sanitize_title( $value ) ];
                                }
                            }
                        }
                    }
                }
            }
        }

        return array_values( array_unique( array_filter( $ids ) ) );
    }

    /**
     * Build the index for a piece of content.
     *
     * @return array<string,mixed>
     */
    public static function build_index( string $content, int $post_id = 0, string $post_type = 'post' ): array {
        $slug_map      = self::get_slug_map();
        $link_ids      = [];
        $missing_slugs = [];
        $raw           = [];

        foreach ( self::extract_anchors( $content ) as $anchor ) {
            $href = $anchor['href'];
            $slug = Settings::extract_slug_from_short_url( $href );
            if ( $slug !== '' ) {
                if ( isset( $slug_map[ $slug ] ) ) {
                    $link_ids[] = $slug_map[ $slug ];
                } else {
                    $missing_slugs[ $slug ] = $slug;
                }
                continue;
            }

            $network = self::detect_network( $href );
            if ( $network === '' ) {
                continue;
            }

            if ( ! isset( $raw[ $href ] ) ) {
                $raw[ $href ] = [
                    'url'     => $href,
                    'network' => $network,
                    'text'    => substr( $anchor['text'], 0, 120 ),
                    'count'   => 0,
                ];
            }
            $raw[ $href ]['count']++;
        }

        $product_ids = self::extract_product_link_ids( $content );
        $autolink_ids = Auto_Linker::is_enabled_for_post_type( $post_type ) && ! Auto_Linker::is_post_excluded( $post_id )
            ? Auto_Linker::find_link_ids( $content )
            : [];

        $link_ids = array_values( array_unique( array_map( 'intval', array_merge( $link_ids, $product_ids, $autolink_ids ) ) ) );

        return [
            'v'               => self::INDEX_VERSION,
            'scanned_at'      => time(),
            'hash'            => md5( $content ),
            'link_ids'        => $link_ids,
            'autolink_ids'    => array_values( array_unique( array_map( 'intval', $autolink_ids ) ) ),
            'product_ids'     => $product_ids,
            'missing_slugs'   => array_values( $missing_slugs ),
            'raw'             => array_values( $raw ),
            'has_disclosure'  => Disclosure::content_has_disclosure( $content ),
            'has_product'     => ! empty( $product_ids ),
            'has_schema'      => (bool) \preg_match( '#"@type"\s*:\s*"(Product|Review|ItemList)"#', $content ),
        ];
    }

    public static function index_post( int $post_id ): ?array {
        $post = \get_post( $post_id );
        if ( ! ( $post instanceof \WP_Post ) ) {
            return null;
        }

        if ( $post->post_status !== 'publish' || ! \in_array( $post->post_type, self::get_post_types(), true ) ) {
            self::clear_post_index( $post_id );
            return null;
        }

        $index = self::build_index( (string) $post->post_content, $post_id, (string) $post->post_type );

        \update_post_meta( $post_id, self::META_INDEX, $index );

        $has_links = ! empty( $index['link_ids'] ) || ! empty( $index['raw'] ) || ! empty( $index['missing_slugs'] );
        if ( $has_links ) {
            \update_post_meta( $post_id, self::META_HAS_LINKS, 1 );
        } else {
            \delete_post_meta( $post_id, self::META_HAS_LINKS );
        }

        if ( ! empty( $index['raw'] ) ) {
            \update_post_meta( $post_id, self::META_RAW_COUNT, count( $index['raw'] ) );
        } else {
            \delete_post_meta( $post_id, self::META_RAW_COUNT );
        }

        return $index;
    }

    public static function clear_post_index( int $post_id ): void {
        \delete_post_meta( $post_id, self::META_INDEX );
        \delete_post_meta( $post_id, self::META_HAS_LINKS );
        \delete_post_meta( $post_id, self::META_RAW_COUNT );
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function get_post_index( int $post_id ): ?array {
        $index = \get_post_meta( $post_id, self::META_INDEX, true );
        return is_array( $index ) && (int) ( $index['v'] ?? 0 ) === self::INDEX_VERSION ? $index : null;
    }

    public static function on_post_saved( int $post_id, $post ): void {
        if ( ! ( $post instanceof \WP_Post ) || \wp_is_post_revision( $post_id ) || \wp_is_post_autosave( $post_id ) ) {
            return;
        }

        if ( $post->post_type === Affiliate_Link_Post_Type::POST_TYPE ) {
            self::reset_caches();
            return;
        }

        if ( ! \in_array( $post->post_type, self::get_post_types(), true ) ) {
            return;
        }

        self::reset_caches();
        self::index_post( $post_id );
        Insights::flush_cache();
    }

    public static function on_status_change( string $new_status, string $old_status, $post ): void {
        if ( ! ( $post instanceof \WP_Post ) || $new_status === $old_status ) {
            return;
        }

        if ( $old_status === 'publish' && $new_status !== 'publish' && \in_array( $post->post_type, self::get_post_types(), true ) ) {
            self::clear_post_index( (int) $post->ID );
            Insights::flush_cache();
        }
    }

    // ---------------------------------------------------------------------
    // Batched scanning
    // ---------------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    public static function get_status(): array {
        $status = \get_option( self::OPTION_STATUS, [] );
        return is_array( $status ) ? $status : [];
    }

    /**
     * Begin (or restart) a full scan and process as much as fits in $time_budget seconds.
     * Anything left continues in the background via WP-Cron.
     *
     * @return array<string,mixed> Status.
     */
    public static function start_scan( float $time_budget = 0.0 ): array {
        \update_option( self::OPTION_CURSOR, 0, false );
        \update_option(
            self::OPTION_STATUS,
            [
                'state'      => 'running',
                'started_at' => time(),
                'scanned'    => 0,
                'total'      => self::count_scannable_posts(),
                'finished_at' => 0,
            ],
            false
        );

        if ( $time_budget > 0 ) {
            return self::run_for( $time_budget );
        }

        self::schedule_background_scan( 5 );
        return self::get_status();
    }

    /**
     * Ask for a fresh scan soon (e.g. after auto-link keywords change). Coalesces repeats.
     */
    public static function schedule_rescan(): void {
        $status = self::get_status();
        if ( ( $status['state'] ?? '' ) === 'running' ) {
            return;
        }

        if ( ! \wp_next_scheduled( self::SCAN_CRON_HOOK ) ) {
            \update_option( self::OPTION_CURSOR, 0, false );
            $status['state']   = 'running';
            $status['scanned'] = 0;
            $status['total']   = self::count_scannable_posts();
            $status['started_at'] = time();
            \update_option( self::OPTION_STATUS, $status, false );
            self::schedule_background_scan( MINUTE_IN_SECONDS );
        }
    }

    private static function schedule_background_scan( int $delay ): void {
        if ( ! \wp_next_scheduled( self::SCAN_CRON_HOOK ) ) {
            \wp_schedule_single_event( time() + $delay, self::SCAN_CRON_HOOK );
        }
    }

    /**
     * Keep a scan moving when WP-Cron is not running (disabled, or a low-traffic site):
     * called when an admin opens the Content or Insights tab.
     */
    public static function maybe_continue_stalled_scan( float $seconds = 3.0 ): void {
        $status = self::get_status();
        if ( ( $status['state'] ?? '' ) !== 'running' ) {
            return;
        }

        $next = \wp_next_scheduled( self::SCAN_CRON_HOOK );
        if ( false === $next || $next < time() - 5 * MINUTE_IN_SECONDS || ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
            self::run_for( $seconds );
        }
    }

    public static function run_background_scan(): void {
        self::run_for( 20.0 );
    }

    /**
     * Process batches until done or the time budget is used up.
     *
     * @return array<string,mixed>
     */
    public static function run_for( float $seconds ): array {
        $deadline = microtime( true ) + max( 1.0, $seconds );

        do {
            $result = self::scan_batch( 50 );
        } while ( ! $result['done'] && microtime( true ) < $deadline );

        if ( ! $result['done'] ) {
            self::schedule_background_scan( 30 );
        }

        return self::get_status();
    }

    public static function count_scannable_posts(): int {
        $types = self::get_post_types();
        if ( empty( $types ) ) {
            return 0;
        }

        $total = 0;
        foreach ( $types as $type ) {
            $counts = \wp_count_posts( $type );
            $total += is_object( $counts ) && isset( $counts->publish ) ? (int) $counts->publish : 0;
        }

        return $total;
    }

    /**
     * @return array{done:bool,scanned:int}
     */
    public static function scan_batch( int $limit = 50 ): array {
        global $wpdb;

        $types = self::get_post_types();
        if ( empty( $types ) ) {
            self::finish_scan( 0 );
            return [ 'done' => true, 'scanned' => 0 ];
        }

        $cursor       = max( 0, (int) \get_option( self::OPTION_CURSOR, 0 ) );
        $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Keyset-paginated ID scan; $placeholders only holds %s literals; the replacements are passed as one array.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders}) AND ID > %d ORDER BY ID ASC LIMIT %d",
                array_merge( $types, [ $cursor, max( 1, $limit ) ] )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $ids = array_map( 'intval', is_array( $ids ) ? $ids : [] );
        if ( ! empty( $ids ) ) {
            \_prime_post_caches( $ids, false, true );
        }

        foreach ( $ids as $id ) {
            self::index_post( $id );
        }

        $status            = self::get_status();
        $status['scanned'] = (int) ( $status['scanned'] ?? 0 ) + count( $ids );
        $status['state']   = 'running';
        \update_option( self::OPTION_STATUS, $status, false );

        if ( count( $ids ) < $limit ) {
            self::finish_scan( (int) $status['scanned'] );
            return [ 'done' => true, 'scanned' => count( $ids ) ];
        }

        \update_option( self::OPTION_CURSOR, (int) end( $ids ), false );

        return [ 'done' => false, 'scanned' => count( $ids ) ];
    }

    private static function finish_scan( int $scanned ): void {
        \update_option( self::OPTION_CURSOR, 0, false );
        $status                = self::get_status();
        $status['state']       = 'complete';
        $status['scanned']     = $scanned;
        $status['finished_at'] = time();
        $status['total']       = self::count_scannable_posts();
        \update_option( self::OPTION_STATUS, $status, false );
        \wp_clear_scheduled_hook( self::SCAN_CRON_HOOK );
        Insights::flush_cache();

        Event_Log::record(
            'content-scan',
            'success',
            sprintf(
                /* translators: %d: number of posts scanned. */
                \_n( 'Content scan finished: %d post indexed.', 'Content scan finished: %d posts indexed.', $scanned, 'kitgenix-affiliate-link-manager' ),
                $scanned
            )
        );
    }

    // ---------------------------------------------------------------------
    // Reports
    // ---------------------------------------------------------------------

    /**
     * IDs of indexed posts, optionally only those with raw (unmanaged) affiliate links.
     *
     * @return int[]
     */
    public static function get_indexed_post_ids( bool $raw_only = false ): array {
        $ids = \get_posts(
            [
                'post_type'        => self::get_post_types() ?: [ 'post' ],
                'post_status'      => 'publish',
                'fields'           => 'ids',
                'posts_per_page'   => self::MAX_POSTS_PER_REPORT,
                'no_found_rows'    => true,
                'orderby'          => 'ID',
                'order'            => 'DESC',
                'suppress_filters' => false,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed flag; admin reports only.
                'meta_key'         => $raw_only ? self::META_RAW_COUNT : self::META_HAS_LINKS,
            ]
        );

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * Map of destination URL => link ID for every managed link (for "use existing" matches).
     *
     * @return array<string,int>
     */
    public static function get_destination_map(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin report only.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish'
                ORDER BY pm.post_id ASC",
                Affiliate_Link_Post_Type::META_DESTINATION,
                Affiliate_Link_Post_Type::POST_TYPE
            ),
            ARRAY_A
        );

        $map = [];
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $url = (string) $row['meta_value'];
            if ( $url !== '' && ! isset( $map[ $url ] ) ) {
                $map[ $url ] = (int) $row['post_id'];
            }
        }

        return $map;
    }

    /**
     * Every raw affiliate URL found in indexed content, grouped by URL.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_unmanaged_links(): array {
        $destination_map = self::get_destination_map();
        $grouped         = [];

        foreach ( self::get_indexed_post_ids( true ) as $post_id ) {
            $index = self::get_post_index( $post_id );
            if ( ! $index || empty( $index['raw'] ) ) {
                continue;
            }

            foreach ( (array) $index['raw'] as $item ) {
                $url = (string) ( $item['url'] ?? '' );
                if ( $url === '' ) {
                    continue;
                }

                if ( ! isset( $grouped[ $url ] ) ) {
                    $normalized = \esc_url_raw( $url );
                    $grouped[ $url ] = [
                        'url'           => $url,
                        'network'       => (string) ( $item['network'] ?? '' ),
                        'network_label' => self::get_network_label( (string) ( $item['network'] ?? '' ) ),
                        'text'          => (string) ( $item['text'] ?? '' ),
                        'post_ids'      => [],
                        'occurrences'   => 0,
                        'existing_link' => $destination_map[ $url ] ?? ( $destination_map[ $normalized ] ?? 0 ),
                    ];
                }

                $grouped[ $url ]['post_ids'][]   = $post_id;
                $grouped[ $url ]['occurrences'] += (int) ( $item['count'] ?? 1 );
                if ( $grouped[ $url ]['text'] === '' && ! empty( $item['text'] ) ) {
                    $grouped[ $url ]['text'] = (string) $item['text'];
                }
            }
        }

        foreach ( $grouped as $url => $item ) {
            $grouped[ $url ]['post_ids']      = array_values( array_unique( $item['post_ids'] ) );
            $grouped[ $url ]['proposed_name'] = self::propose_title( $item );
            $grouped[ $url ]['proposed_slug'] = $item['existing_link'] > 0
                ? (string) \get_post_field( 'post_name', $item['existing_link'] )
                : self::propose_slug( $item );
        }

        uasort(
            $grouped,
            static fn( $a, $b ) => count( $b['post_ids'] ) <=> count( $a['post_ids'] ) ?: strcmp( $a['url'], $b['url'] )
        );

        return array_values( $grouped );
    }

    /**
     * @param array<string,mixed> $item
     */
    private static function propose_title( array $item ): string {
        $text = \trim( (string) ( $item['text'] ?? '' ) );
        if ( $text !== '' && ! \preg_match( '#^https?://#i', $text ) && strlen( $text ) <= 80 ) {
            return $text;
        }

        $host = (string) \wp_parse_url( (string) $item['url'], PHP_URL_HOST );
        $path = \trim( (string) \wp_parse_url( (string) $item['url'], PHP_URL_PATH ), '/' );

        if ( ( $item['network'] ?? '' ) === 'amazon' && \preg_match( '#^([^/]+)/dp/#', $path, $m ) && ! ctype_upper( str_replace( [ '-', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ], '', $m[1] ) ) ) {
            return \ucwords( str_replace( '-', ' ', \rawurldecode( $m[1] ) ) );
        }

        return \preg_replace( '/^www\./', '', $host ) . ( $path !== '' ? ' – ' . \wp_html_excerpt( basename( $path ), 40, '' ) : '' );
    }

    /**
     * @param array<string,mixed> $item
     */
    private static function propose_slug( array $item ): string {
        $base = \sanitize_title( self::propose_title( $item ) );
        if ( $base === '' ) {
            $base = 'link';
        }
        $base = substr( $base, 0, 60 );
        $base = \trim( $base, '-' );

        $slug    = $base;
        $map     = self::get_slug_map();
        $counter = 2;
        while ( isset( $map[ $slug ] ) ) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }

    // ---------------------------------------------------------------------
    // Conversion & undo
    // ---------------------------------------------------------------------

    /**
     * All attribute-encoded spellings of a URL that might appear in post_content.
     *
     * @return string[]
     */
    private static function url_variants( string $url ): array {
        $variants = [
            $url,
            str_replace( '&', '&amp;', $url ),
            str_replace( '&', '&#038;', $url ),
            str_replace( '&', '&#38;', $url ),
        ];

        return array_values( array_unique( $variants ) );
    }

    /**
     * Replace href values equal to $from with $to. Returns the number of replacements.
     */
    public static function replace_href( string &$content, string $from, string $to ): int {
        $count = 0;
        foreach ( self::url_variants( $from ) as $variant ) {
            $pattern = '#(href\s*=\s*)(["\'])' . preg_quote( $variant, '#' ) . '\2#i';
            $content = (string) \preg_replace_callback(
                $pattern,
                static function ( $m ) use ( $to ) {
                    return $m[1] . $m[2] . \esc_url( $to ) . $m[2];
                },
                $content,
                -1,
                $replaced
            );
            $count += (int) $replaced;
        }

        return $count;
    }

    /**
     * Write post_content directly so kses/content filters cannot alter unrelated markup
     * (important when running from WP-Cron or WP-CLI as a user without unfiltered_html).
     */
    private static function write_post_content( int $post_id, string $content ): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deliberate raw write, cache cleaned below.
        $updated = $wpdb->update(
            $wpdb->posts,
            [
                'post_content'      => $content,
                'post_modified'     => \current_time( 'mysql' ),
                'post_modified_gmt' => \current_time( 'mysql', true ),
            ],
            [ 'ID' => $post_id ],
            [ '%s', '%s', '%s' ],
            [ '%d' ]
        );

        \clean_post_cache( $post_id );
        if ( function_exists( 'wp_save_post_revision' ) ) {
            \wp_save_post_revision( $post_id );
        }

        return false !== $updated;
    }

    /**
     * Convert raw affiliate URLs into managed links and rewrite the posts that use them.
     *
     * @param string[]                 $urls      Raw URLs exactly as reported by get_unmanaged_links().
     * @param array<string,string>     $overrides Optional URL => desired link name.
     * @return array<string,mixed> Batch record.
     */
    public static function convert( array $urls, array $overrides = [] ) {
        $urls = array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) );
        if ( empty( $urls ) ) {
            return new \WP_Error( 'kitgenix_affiliate_nothing_to_convert', \__( 'Select at least one link to convert.', 'kitgenix-affiliate-link-manager' ) );
        }

        $available = [];
        foreach ( self::get_unmanaged_links() as $item ) {
            $available[ $item['url'] ] = $item;
        }

        $batch = [
            'id'       => strtolower( \wp_generate_password( 10, false, false ) ),
            'time'     => time(),
            'user_id'  => (int) \get_current_user_id(),
            'items'    => [],
            'posts'    => 0,
            'undone'   => 0,
        ];

        $touched_posts = [];

        foreach ( $urls as $url ) {
            if ( ! isset( $available[ $url ] ) ) {
                continue;
            }

            $item    = $available[ $url ];
            $link_id = (int) $item['existing_link'];
            $created = false;

            if ( $link_id <= 0 ) {
                $title  = isset( $overrides[ $url ] ) && \trim( (string) $overrides[ $url ] ) !== '' ? (string) $overrides[ $url ] : (string) $item['proposed_name'];
                $result = Affiliate_Link_Post_Type::upsert_link(
                    [
                        'post_id'         => 0,
                        'title'           => $title,
                        'slug'            => (string) $item['proposed_slug'],
                        'destination_url' => $url,
                        'tag_names'       => [ (string) $item['network_label'] ],
                        'campaign_note'   => \__( 'Created by the content scanner from an existing link in your posts.', 'kitgenix-affiliate-link-manager' ),
                        'history_source'  => 'scanner',
                    ]
                );

                if ( $result instanceof \WP_Error ) {
                    $batch['items'][] = [
                        'url'     => $url,
                        'error'   => $result->get_error_message(),
                        'link_id' => 0,
                        'posts'   => [],
                        'created' => false,
                    ];
                    continue;
                }

                $link_id = (int) $result;
                $created = true;
                self::reset_caches();
            }

            $short_url = Settings::build_short_url( (string) \get_post_field( 'post_name', $link_id ) );
            $posts     = [];

            foreach ( (array) $item['post_ids'] as $post_id ) {
                $post = \get_post( (int) $post_id );
                if ( ! ( $post instanceof \WP_Post ) ) {
                    continue;
                }

                $content  = (string) $post->post_content;
                $replaced = self::replace_href( $content, $url, $short_url );
                if ( $replaced > 0 && self::write_post_content( (int) $post_id, $content ) ) {
                    $posts[]                       = (int) $post_id;
                    $touched_posts[ (int) $post_id ] = true;
                }
            }

            $batch['items'][] = [
                'url'       => $url,
                'link_id'   => $link_id,
                'short_url' => $short_url,
                'created'   => $created,
                'posts'     => $posts,
            ];
        }

        foreach ( array_keys( $touched_posts ) as $post_id ) {
            self::index_post( (int) $post_id );
        }

        $batch['posts'] = count( $touched_posts );
        self::store_batch( $batch );
        Insights::flush_cache();

        Event_Log::record(
            'content-convert',
            'success',
            sprintf(
                /* translators: 1: number of URLs, 2: number of posts. */
                \__( 'Converted %1$d affiliate URL(s) into managed links across %2$d post(s).', 'kitgenix-affiliate-link-manager' ),
                count( array_filter( $batch['items'], static fn( $i ) => ! empty( $i['link_id'] ) ) ),
                $batch['posts']
            )
        );

        return $batch;
    }

    /**
     * @param array<string,mixed> $batch
     */
    private static function store_batch( array $batch ): void {
        $batches   = self::get_batches();
        $batches[] = $batch;
        if ( count( $batches ) > self::MAX_CONVERSION_BATCHES ) {
            $batches = array_slice( $batches, -self::MAX_CONVERSION_BATCHES );
        }

        \update_option( self::OPTION_CONVERSIONS, array_values( $batches ), false );
    }

    /**
     * Conversion batches, oldest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_batches(): array {
        $batches = \get_option( self::OPTION_CONVERSIONS, [] );
        return is_array( $batches ) ? array_values( array_filter( $batches, 'is_array' ) ) : [];
    }

    /**
     * Undo a conversion batch: put the original URLs back into the posts and trash links
     * the batch created, as long as they have not been clicked since.
     *
     * @return array<string,int>|\WP_Error
     */
    public static function undo( string $batch_id ) {
        $batches = self::get_batches();
        $found   = null;
        foreach ( $batches as $index => $batch ) {
            if ( (string) ( $batch['id'] ?? '' ) === $batch_id ) {
                $found = $index;
                break;
            }
        }

        if ( null === $found ) {
            return new \WP_Error( 'kitgenix_affiliate_batch_not_found', \__( 'That conversion could not be found.', 'kitgenix-affiliate-link-manager' ) );
        }

        if ( ! empty( $batches[ $found ]['undone'] ) ) {
            return new \WP_Error( 'kitgenix_affiliate_batch_already_undone', \__( 'That conversion has already been undone.', 'kitgenix-affiliate-link-manager' ) );
        }

        $restored_posts = [];
        $trashed_links  = 0;

        foreach ( (array) $batches[ $found ]['items'] as $item ) {
            $short_url = (string) ( $item['short_url'] ?? '' );
            $url       = (string) ( $item['url'] ?? '' );
            if ( $short_url === '' || $url === '' ) {
                continue;
            }

            foreach ( (array) ( $item['posts'] ?? [] ) as $post_id ) {
                $post = \get_post( (int) $post_id );
                if ( ! ( $post instanceof \WP_Post ) ) {
                    continue;
                }

                $content = (string) $post->post_content;
                // Short URLs may have been saved with or without a trailing slash.
                $replaced = self::replace_href( $content, $short_url, $url ) + self::replace_href( $content, \untrailingslashit( $short_url ), $url );
                if ( $replaced > 0 && self::write_post_content( (int) $post_id, $content ) ) {
                    $restored_posts[ (int) $post_id ] = true;
                }
            }

            $link_id = (int) ( $item['link_id'] ?? 0 );
            if ( ! empty( $item['created'] ) && $link_id > 0 && Affiliate_Link_Post_Type::get_click_count( $link_id ) === 0 ) {
                if ( Affiliate_Link_Post_Type::delete_link( $link_id ) ) {
                    $trashed_links++;
                }
            }
        }

        self::reset_caches();
        foreach ( array_keys( $restored_posts ) as $post_id ) {
            self::index_post( (int) $post_id );
        }

        $batches[ $found ]['undone']    = time();
        $batches[ $found ]['undone_by'] = (int) \get_current_user_id();
        \update_option( self::OPTION_CONVERSIONS, array_values( $batches ), false );
        Insights::flush_cache();

        Event_Log::record(
            'content-convert-undo',
            'success',
            sprintf(
                /* translators: 1: number of posts restored, 2: number of links trashed. */
                \__( 'Undid a content conversion: %1$d post(s) restored, %2$d unused link(s) moved to the Trash.', 'kitgenix-affiliate-link-manager' ),
                count( $restored_posts ),
                $trashed_links
            )
        );

        return [
            'posts' => count( $restored_posts ),
            'links' => $trashed_links,
        ];
    }

    /**
     * Summary counts for the Content tab and REST API.
     *
     * @return array<string,int>
     */
    public static function get_summary(): array {
        $with_links = count( self::get_indexed_post_ids( false ) );
        $with_raw   = count( self::get_indexed_post_ids( true ) );

        return [
            'posts_with_links' => $with_links,
            'posts_with_raw'   => $with_raw,
        ];
    }
}
