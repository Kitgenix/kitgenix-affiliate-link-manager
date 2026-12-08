<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Daily aggregate clicks, conversions and revenue per destination ("variant") of a link.
 *
 * Powers the weighted-rotation winner report: only aggregate counts are stored – no
 * visitor identifiers – in the plugin-owned {prefix}kitgenix_aff_variant_stats table.
 */
final class Variant_Stats {

    public const DB_VERSION        = '1.0.0';
    public const OPTION_DB_VERSION = 'kitgenix_affiliate_link_manager_variant_db_version';
    public const REPORT_DAYS       = 90;

    public static function init(): void {
        \add_action( 'init', [ __CLASS__, 'maybe_install_table' ], 1 );
    }

    public static function get_table_name(): string {
        global $wpdb;
        $prefix = \preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix );
        return ( is_string( $prefix ) ? $prefix : '' ) . 'kitgenix_aff_variant_stats';
    }

    public static function maybe_install_table(): void {
        if ( (string) \get_option( self::OPTION_DB_VERSION, '' ) === self::DB_VERSION ) {
            return;
        }

        self::install_table();
    }

    public static function install_table(): void {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return;
        }

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $table_name      = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            link_id bigint(20) unsigned NOT NULL,
            variant_key char(12) NOT NULL DEFAULT '',
            variant_url varchar(2048) NOT NULL DEFAULT '',
            event_date date NOT NULL,
            clicks bigint(20) unsigned NOT NULL DEFAULT 0,
            conversions bigint(20) unsigned NOT NULL DEFAULT 0,
            revenue decimal(14,4) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY link_variant_date (link_id,variant_key,event_date),
            KEY link_id (link_id),
            KEY event_date (event_date)
        ) {$charset_collate};";

        \dbDelta( $sql );
        \update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
    }

    public static function variant_key( string $url ): string {
        return substr( md5( $url ), 0, 12 );
    }

    private static function today(): string {
        return \wp_date( 'Y-m-d', time(), function_exists( 'wp_timezone' ) ? \wp_timezone() : null );
    }

    public static function record_click( int $link_id, string $url ): void {
        if ( $link_id <= 0 || $url === '' ) {
            return;
        }

        self::maybe_install_table();

        global $wpdb;
        $table = \esc_sql( self::get_table_name() );

        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Aggregate counters in a plugin-owned table.
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is plugin-owned and esc_sql()'d.
                "INSERT INTO {$table} (link_id, variant_key, variant_url, event_date, clicks) VALUES (%d, %s, %s, %s, 1)
                ON DUPLICATE KEY UPDATE clicks = clicks + 1, variant_url = VALUES(variant_url)",
                $link_id,
                self::variant_key( $url ),
                substr( $url, 0, 2048 ),
                self::today()
            )
        );
    }

    /**
     * Record a conversion against a variant. Revenue is optional.
     */
    public static function record_conversion( int $link_id, string $variant_key, float $revenue = 0.0 ): bool {
        $variant_key = strtolower( \preg_replace( '/[^a-f0-9]/i', '', $variant_key ) );
        if ( $link_id <= 0 || strlen( $variant_key ) !== 12 ) {
            return false;
        }

        self::maybe_install_table();

        global $wpdb;
        $table = \esc_sql( self::get_table_name() );

        // Carry the URL over from an earlier row so conversion-only days still show it.
        $known_url = (string) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned table.
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is plugin-owned and esc_sql()'d.
                "SELECT variant_url FROM {$table} WHERE link_id = %d AND variant_key = %s AND variant_url <> '' ORDER BY event_date DESC LIMIT 1",
                $link_id,
                $variant_key
            )
        );

        $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Aggregate counters in a plugin-owned table.
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is plugin-owned and esc_sql()'d.
                "INSERT INTO {$table} (link_id, variant_key, variant_url, event_date, clicks, conversions, revenue) VALUES (%d, %s, %s, %s, 0, 1, %f)
                ON DUPLICATE KEY UPDATE conversions = conversions + 1, revenue = revenue + VALUES(revenue)",
                $link_id,
                $variant_key,
                $known_url,
                self::today(),
                max( 0.0, $revenue )
            )
        );

        return false !== $result;
    }

    public static function reset_link( int $link_id ): void {
        global $wpdb;
        $table = \esc_sql( self::get_table_name() );
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned table.
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is plugin-owned and esc_sql()'d.
                "DELETE FROM {$table} WHERE link_id = %d",
                $link_id
            )
        );
    }

    /**
     * The destinations a link can currently send visitors to, in display order, with labels.
     *
     * @return array<string,array{url:string,label:string,weight:float|null}> Keyed by variant key.
     */
    public static function get_current_variants( int $link_id ): array {
        $variants = [];
        $primary  = Affiliate_Link_Post_Type::get_destination_url( $link_id );
        $mode     = Affiliate_Link_Post_Type::get_rotation_mode( $link_id );
        $pool     = [ $primary ];
        if ( $mode !== 'none' ) {
            $pool = array_values( array_unique( array_filter( array_merge( $pool, Affiliate_Link_Post_Type::get_rotation_destinations( $link_id ) ) ) ) );
        }

        $weights = $mode !== 'none' && count( $pool ) > 1 ? Affiliate_Link_Post_Type::get_effective_weights( $link_id ) : [];
        if ( $mode === 'sequential' || $mode === 'random' ) {
            $even    = count( $pool ) > 0 ? round( 100 / count( $pool ), 2 ) : 0;
            $weights = array_fill_keys( $pool, $even );
        }

        $letter = 0;
        foreach ( $pool as $url ) {
            if ( $url === '' ) {
                continue;
            }
            $variants[ self::variant_key( $url ) ] = [
                'url'    => $url,
                'label'  => sprintf(
                    /* translators: %s: variant letter (A, B, C…). */
                    \__( 'Destination %s', 'kitgenix-affiliate-link-manager' ),
                    self::letter( $letter++ )
                ),
                'weight' => isset( $weights[ $url ] ) ? (float) $weights[ $url ] : null,
            ];
        }

        foreach ( Affiliate_Link_Post_Type::get_geo_rules( $link_id ) as $rule ) {
            $key = self::variant_key( (string) $rule['url'] );
            if ( isset( $variants[ $key ] ) ) {
                continue;
            }
            $variants[ $key ] = [
                'url'    => (string) $rule['url'],
                'label'  => sprintf(
                    /* translators: 1: rule type (country/device/os), 2: matched values. */
                    \__( 'Rule: %1$s %2$s', 'kitgenix-affiliate-link-manager' ),
                    (string) $rule['match'],
                    implode( ', ', (array) $rule['values'] )
                ),
                'weight' => null,
            ];
        }

        return $variants;
    }

    private static function letter( int $index ): string {
        $letters = range( 'A', 'Z' );
        return $letters[ $index % 26 ] . ( $index >= 26 ? (string) intdiv( $index, 26 ) : '' );
    }

    /**
     * Per-variant totals for the last $days days, merged with the link's current variants.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_link_report( int $link_id, int $days = self::REPORT_DAYS ): array {
        global $wpdb;
        self::maybe_install_table();

        $table = \esc_sql( self::get_table_name() );
        $since = \wp_date( 'Y-m-d', time() - ( max( 1, $days ) - 1 ) * DAY_IN_SECONDS );

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned table.
            $wpdb->prepare(
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is plugin-owned and esc_sql()'d.
                "SELECT variant_key, MAX(variant_url) AS variant_url, SUM(clicks) AS clicks, SUM(conversions) AS conversions, SUM(revenue) AS revenue
                FROM {$table} WHERE link_id = %d AND event_date >= %s GROUP BY variant_key",
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $link_id,
                $since
            ),
            ARRAY_A
        );

        $current = self::get_current_variants( $link_id );
        $report  = [];
        foreach ( $current as $key => $variant ) {
            $report[ $key ] = [
                'key'         => $key,
                'label'       => $variant['label'],
                'url'         => $variant['url'],
                'weight'      => $variant['weight'],
                'current'     => true,
                'clicks'      => 0,
                'conversions' => 0,
                'revenue'     => 0.0,
            ];
        }

        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $key = (string) $row['variant_key'];
            if ( ! isset( $report[ $key ] ) ) {
                $report[ $key ] = [
                    'key'     => $key,
                    'label'   => \__( 'Former destination', 'kitgenix-affiliate-link-manager' ),
                    'url'     => (string) $row['variant_url'],
                    'weight'  => null,
                    'current' => false,
                ];
            }
            $report[ $key ]['clicks']      = (int) $row['clicks'];
            $report[ $key ]['conversions'] = (int) $row['conversions'];
            $report[ $key ]['revenue']     = round( (float) $row['revenue'], 2 );
        }

        foreach ( $report as $key => $item ) {
            $report[ $key ]['conversion_rate'] = $item['clicks'] > 0 ? round( ( $item['conversions'] / $item['clicks'] ) * 100, 2 ) : 0.0;
        }

        return array_values( $report );
    }

    /**
     * Plain-language verdict for a report from get_link_report().
     *
     * @param array<int,array<string,mixed>> $report
     * @return array{level:string,message:string,winner:string}
     */
    public static function build_verdict( array $report ): array {
        $total_clicks      = array_sum( array_column( $report, 'clicks' ) );
        $total_conversions = array_sum( array_column( $report, 'conversions' ) );
        $active            = array_values( array_filter( $report, static fn( $row ) => ! empty( $row['current'] ) || (int) $row['clicks'] > 0 ) );

        if ( count( $active ) < 2 ) {
            return [
                'level'   => 'none',
                'message' => \__( 'This link only has one destination, so there is nothing to compare. Add rotation destinations or geo/device rules to run a test.', 'kitgenix-affiliate-link-manager' ),
                'winner'  => '',
            ];
        }

        if ( $total_clicks === 0 ) {
            return [
                'level'   => 'none',
                'message' => \__( 'No clicks recorded yet. Results appear here as visitors use the link.', 'kitgenix-affiliate-link-manager' ),
                'winner'  => '',
            ];
        }

        if ( $total_conversions === 0 ) {
            $shares = [];
            foreach ( $active as $row ) {
                $shares[] = sprintf( '%s %s%%', $row['label'], \number_format_i18n( ( (int) $row['clicks'] / $total_clicks ) * 100, 0 ) );
            }

            return [
                'level'   => 'clicks',
                'message' => sprintf(
                    /* translators: 1: total clicks, 2: click split, e.g. "Destination A 52% / Destination B 48%". */
                    \__( '%1$s clicks so far, split %2$s. No conversions have been reported yet – add a click ID parameter and postback URL, or enable WooCommerce attribution, to see which destination actually converts.', 'kitgenix-affiliate-link-manager' ),
                    \number_format_i18n( $total_clicks ),
                    implode( ' / ', $shares )
                ),
                'winner'  => '',
            ];
        }

        usort(
            $active,
            static function ( $a, $b ) {
                $rate_a = (int) $a['clicks'] > 0 ? $a['conversions'] / $a['clicks'] : 0;
                $rate_b = (int) $b['clicks'] > 0 ? $b['conversions'] / $b['clicks'] : 0;
                return $rate_b <=> $rate_a;
            }
        );

        $best   = $active[0];
        $runner = $active[1];
        $rate_best   = (int) $best['clicks'] > 0 ? $best['conversions'] / $best['clicks'] : 0;
        $rate_runner = (int) $runner['clicks'] > 0 ? $runner['conversions'] / $runner['clicks'] : 0;

        if ( $rate_runner <= 0 ) {
            $message = sprintf(
                /* translators: 1: winning variant label, 2: its conversion count, 3: losing variant label, 4: total clicks. */
                \__( '%1$s has %2$s conversions while %3$s has none yet, with %4$s clicks so far.', 'kitgenix-affiliate-link-manager' ),
                $best['label'],
                \number_format_i18n( (int) $best['conversions'] ),
                $runner['label'],
                \number_format_i18n( $total_clicks )
            );
        } elseif ( abs( $rate_best - $rate_runner ) < 0.00001 ) {
            return [
                'level'   => 'tie',
                'message' => sprintf(
                    /* translators: %s: total clicks. */
                    \__( 'The destinations are converting at the same rate so far, with %s clicks. Keep the test running.', 'kitgenix-affiliate-link-manager' ),
                    \number_format_i18n( $total_clicks )
                ),
                'winner'  => '',
            ];
        } else {
            $message = sprintf(
                /* translators: 1: winning variant label, 2: ratio like 2.3, 3: runner-up label, 4: total clicks. */
                \__( '%1$s is converting at %2$s× %3$s, with %4$s clicks so far.', 'kitgenix-affiliate-link-manager' ),
                $best['label'],
                \number_format_i18n( $rate_best / $rate_runner, 1 ),
                $runner['label'],
                \number_format_i18n( $total_clicks )
            );
        }

        $significant = self::is_significant( (int) $best['clicks'], (int) $best['conversions'], (int) $runner['clicks'], (int) $runner['conversions'] );
        $message    .= ' ' . ( $significant
            ? \__( 'This difference is statistically significant at 95% confidence – you can act on it.', 'kitgenix-affiliate-link-manager' )
            : \__( 'It is too early to call a winner with confidence – keep the test running.', 'kitgenix-affiliate-link-manager' ) );

        return [
            'level'   => $significant ? 'winner' : 'early',
            'message' => $message,
            'winner'  => (string) $best['key'],
        ];
    }

    /**
     * Two-proportion z-test (two-sided, 95%). Requires a minimum sample on both sides.
     */
    public static function is_significant( int $clicks_a, int $conv_a, int $clicks_b, int $conv_b ): bool {
        if ( $clicks_a < 30 || $clicks_b < 30 || ( $conv_a + $conv_b ) < 10 ) {
            return false;
        }

        $p_a    = $conv_a / $clicks_a;
        $p_b    = $conv_b / $clicks_b;
        $pooled = ( $conv_a + $conv_b ) / ( $clicks_a + $clicks_b );
        $se     = sqrt( $pooled * ( 1 - $pooled ) * ( 1 / $clicks_a + 1 / $clicks_b ) );

        if ( $se <= 0 ) {
            return false;
        }

        return abs( $p_a - $p_b ) / $se >= 1.96;
    }

    /**
     * Links that currently split traffic between several destinations.
     *
     * @return int[]
     */
    public static function get_test_link_ids( int $limit = 200 ): array {
        $ids = \get_posts(
            [
                'post_type'        => Affiliate_Link_Post_Type::POST_TYPE,
                'post_status'      => 'publish',
                'fields'           => 'ids',
                'posts_per_page'   => $limit,
                'no_found_rows'    => true,
                'suppress_filters' => false,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin report only.
                'meta_query'       => [
                    'relation' => 'OR',
                    [
                        'key'     => Affiliate_Link_Post_Type::META_ROTATION_MODE,
                        'compare' => 'EXISTS',
                    ],
                    [
                        'key'     => Affiliate_Link_Post_Type::META_GEO_RULES,
                        'compare' => 'EXISTS',
                    ],
                ],
            ]
        );

        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }
}
