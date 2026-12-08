<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Daily aggregate affiliate clicks per *source post* – which of your posts sent the click.
 *
 * When a visitor follows a short link from one of this site's own pages, the same-origin
 * referrer path is resolved to a post ID and a daily counter for (post, link, day) is
 * incremented. Only those three values and a count are stored – never the visitor, their
 * IP or the full referrer. This is the "estimated traffic" signal behind the content decay
 * worklist, and it can be replaced or blended via the
 * `kitgenix_affiliate_post_traffic_estimate` filter.
 */
final class Post_Click_Stats {

    public const DB_VERSION        = '1.0.0';
    public const OPTION_DB_VERSION = 'kitgenix_affiliate_link_manager_post_clicks_db_version';

    public static function init(): void {
        \add_action( 'init', [ __CLASS__, 'maybe_install_table' ], 1 );
        \add_action( 'before_delete_post', [ __CLASS__, 'delete_post_rows' ] );
    }

    public static function get_table_name(): string {
        global $wpdb;
        $prefix = \preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix );
        return ( is_string( $prefix ) ? $prefix : '' ) . 'kitgenix_aff_post_clicks';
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
            post_id bigint(20) unsigned NOT NULL,
            link_id bigint(20) unsigned NOT NULL,
            event_date date NOT NULL,
            clicks bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY post_link_date (post_id,link_id,event_date),
            KEY link_id (link_id),
            KEY event_date (event_date)
        ) {$charset_collate};";

        \dbDelta( $sql );
        \update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
    }

    /**
     * Resolve the current request's same-site referrer to a post ID (0 when unknown).
     */
    public static function get_referring_post_id(): int {
        $referrer = function_exists( 'wp_get_raw_referer' ) ? (string) \wp_get_raw_referer() : '';
        if ( $referrer === '' ) {
            return 0;
        }

        if ( ! Conversion_Tracking::is_internal_destination( $referrer ) ) {
            return 0;
        }

        $path = (string) \wp_parse_url( $referrer, PHP_URL_PATH );
        $query = (string) \wp_parse_url( $referrer, PHP_URL_QUERY );
        $cache_key = 'ref_post:' . md5( $path . '?' . $query );
        $cached    = \wp_cache_get( $cache_key, 'kitgenix_affiliate_link_manager' );
        if ( false !== $cached ) {
            return (int) $cached;
        }

        $post_id = (int) \url_to_postid( \esc_url_raw( $referrer ) );
        if ( $post_id <= 0 && \trim( $path, '/' ) === \trim( (string) \wp_parse_url( \home_url( '/' ), PHP_URL_PATH ), '/' ) ) {
            $post_id = (int) \get_option( 'page_on_front' );
        }

        \wp_cache_set( $cache_key, $post_id, 'kitgenix_affiliate_link_manager', HOUR_IN_SECONDS );

        return $post_id;
    }

    public static function record_click( int $post_id, int $link_id ): void {
        if ( $post_id <= 0 || $link_id <= 0 ) {
            return;
        }

        self::maybe_install_table();

        global $wpdb;
        $table = \esc_sql( self::get_table_name() );
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Aggregate counters in a plugin-owned table.
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is plugin-owned and esc_sql()'d.
                "INSERT INTO {$table} (post_id, link_id, event_date, clicks) VALUES (%d, %d, %s, 1)
                ON DUPLICATE KEY UPDATE clicks = clicks + 1",
                $post_id,
                $link_id,
                \wp_date( 'Y-m-d' )
            )
        );
    }

    /**
     * Click totals per post for two consecutive windows: the last $days days and the
     * $days before that, so decay can be measured.
     *
     * @param int[] $post_ids Restrict to these posts (empty = all).
     * @return array<int,array{current:int,previous:int}>
     */
    public static function get_post_totals( array $post_ids = [], int $days = 30 ): array {
        global $wpdb;
        self::maybe_install_table();

        $table          = \esc_sql( self::get_table_name() );
        $days           = max( 1, $days );
        $current_start  = \wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
        $previous_start = \wp_date( 'Y-m-d', time() - ( 2 * $days - 1 ) * DAY_IN_SECONDS );

        $post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
        $where    = '';
        $params   = [ $current_start, $current_start, $previous_start ];
        if ( ! empty( $post_ids ) ) {
            $where  = ' AND post_id IN (' . implode( ',', array_fill( 0, count( $post_ids ), '%d' ) ) . ')';
            $params = array_merge( $params, $post_ids );
        }

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned table.
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The replacements are passed as one array.
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $table is esc_sql()'d; $where only contains %d placeholders.
                "SELECT post_id,
                    SUM(CASE WHEN event_date >= %s THEN clicks ELSE 0 END) AS current_clicks,
                    SUM(CASE WHEN event_date < %s THEN clicks ELSE 0 END) AS previous_clicks
                FROM {$table}
                WHERE event_date >= %s{$where}
                GROUP BY post_id",
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
                $params
            ),
            ARRAY_A
        );

        $totals = [];
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            $totals[ (int) $row['post_id'] ] = [
                'current'  => (int) $row['current_clicks'],
                'previous' => (int) $row['previous_clicks'],
            ];
        }

        return $totals;
    }

    public static function delete_post_rows( int $post_id ): void {
        global $wpdb;
        if ( (string) \get_option( self::OPTION_DB_VERSION, '' ) === '' ) {
            return;
        }

        $table = \esc_sql( self::get_table_name() );
        $column = \get_post_type( $post_id ) === Affiliate_Link_Post_Type::POST_TYPE ? 'link_id' : 'post_id';
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned table.
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table and $column are fixed values.
                "DELETE FROM {$table} WHERE {$column} = %d",
                $post_id
            )
        );
    }
}
