<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

use WP_CLI;
use WP_CLI\Utils;

/**
 * Scan content for affiliate links, convert raw affiliate URLs, and read the content
 * health reports from the command line.
 */
class CLI_Content_Command extends \WP_CLI_Command {

    /**
     * Index every published post of the scanned post types.
     *
     * ## EXAMPLES
     *
     *     wp kitgenix-affiliate content scan
     */
    public function scan( array $args, array $assoc_args ): void {
        Content_Index::start_scan();
        Content_Index::reset_caches();

        $total    = Content_Index::count_scannable_posts();
        $progress = Utils\make_progress_bar( __( 'Scanning content', 'kitgenix-affiliate-link-manager' ), max( 1, $total ) );

        do {
            $batch = Content_Index::scan_batch( 100 );
            for ( $i = 0; $i < (int) $batch['scanned']; $i++ ) {
                $progress->tick();
            }
        } while ( ! $batch['done'] );

        $progress->finish();
        \wp_clear_scheduled_hook( Content_Index::SCAN_CRON_HOOK );

        $summary = Content_Index::get_summary();
        WP_CLI::success(
            sprintf(
                /* translators: 1: posts with links, 2: posts with raw URLs. */
                __( 'Scan complete. %1$d posts use affiliate links; %2$d contain raw affiliate URLs.', 'kitgenix-affiliate-link-manager' ),
                $summary['posts_with_links'],
                $summary['posts_with_raw']
            )
        );
    }

    /**
     * List raw (unmanaged) affiliate URLs found by the last scan.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format: table, json, csv, or yaml.
     * ---
     * default: table
     * ---
     *
     * @subcommand raw-links
     */
    public function raw_links( array $args, array $assoc_args ): void {
        $items = array_map(
            static function ( array $item ): array {
                return [
                    'url'           => $item['url'],
                    'network'       => $item['network_label'],
                    'posts'         => count( $item['post_ids'] ),
                    'existing_link' => $item['existing_link'] ?: '',
                    'proposed_slug' => $item['proposed_slug'],
                    'proposed_name' => $item['proposed_name'],
                ];
            },
            Content_Index::get_unmanaged_links()
        );

        Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $items, [ 'url', 'network', 'posts', 'existing_link', 'proposed_slug', 'proposed_name' ] );
    }

    /**
     * Convert raw affiliate URLs into managed links and update the posts that use them.
     *
     * ## OPTIONS
     *
     * [<url>...]
     * : One or more raw URLs exactly as listed by `raw-links`.
     *
     * [--all]
     * : Convert every raw URL found by the last scan.
     *
     * [--network=<network>]
     * : With --all, only convert URLs from this network ID (amazon, awin, cj, shareasale, impact, rakuten, clickbank, ebay, custom).
     *
     * [--yes]
     * : Skip the confirmation prompt.
     */
    public function convert( array $args, array $assoc_args ): void {
        $urls = array_map( 'strval', $args );

        if ( Utils\get_flag_value( $assoc_args, 'all', false ) ) {
            $network = \sanitize_key( (string) ( $assoc_args['network'] ?? '' ) );
            foreach ( Content_Index::get_unmanaged_links() as $item ) {
                if ( $network === '' || $item['network'] === $network || ( $network === 'amazon' && $item['network'] === 'amazon_short' ) ) {
                    $urls[] = (string) $item['url'];
                }
            }
        }

        $urls = array_values( array_unique( $urls ) );
        if ( empty( $urls ) ) {
            WP_CLI::error( __( 'Nothing to convert. Pass URLs or use --all.', 'kitgenix-affiliate-link-manager' ) );
        }

        WP_CLI::confirm(
            sprintf(
                /* translators: %d: number of URLs. */
                __( 'Convert %d URL(s) into managed links and update the posts that use them?', 'kitgenix-affiliate-link-manager' ),
                count( $urls )
            ),
            $assoc_args
        );

        $result = Content_Index::convert( $urls );
        if ( $result instanceof \WP_Error ) {
            WP_CLI::error( $result->get_error_message() );
        }

        foreach ( (array) $result['items'] as $item ) {
            if ( ! empty( $item['error'] ) ) {
                WP_CLI::warning( $item['url'] . ': ' . $item['error'] );
            }
        }

        WP_CLI::success(
            sprintf(
                /* translators: 1: posts updated, 2: batch ID. */
                __( 'Updated %1$d post(s). Undo with: wp kitgenix-affiliate content undo %2$s', 'kitgenix-affiliate-link-manager' ),
                (int) $result['posts'],
                (string) $result['id']
            )
        );
    }

    /**
     * Undo a conversion batch.
     *
     * ## OPTIONS
     *
     * <batch>
     * : The batch ID printed by `convert` or listed by `conversions`.
     */
    public function undo( array $args, array $assoc_args ): void {
        $result = Content_Index::undo( (string) ( $args[0] ?? '' ) );
        if ( $result instanceof \WP_Error ) {
            WP_CLI::error( $result->get_error_message() );
        }

        WP_CLI::success(
            sprintf(
                /* translators: 1: posts restored, 2: links trashed. */
                __( '%1$d post(s) restored; %2$d unused link(s) moved to the Trash.', 'kitgenix-affiliate-link-manager' ),
                (int) $result['posts'],
                (int) $result['links']
            )
        );
    }

    /**
     * List recent conversion batches.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format: table, json, csv, or yaml.
     * ---
     * default: table
     * ---
     */
    public function conversions( array $args, array $assoc_args ): void {
        $rows = [];
        foreach ( array_reverse( Content_Index::get_batches() ) as $batch ) {
            $rows[] = [
                'id'     => $batch['id'],
                'date'   => \wp_date( 'Y-m-d H:i', (int) $batch['time'] ),
                'urls'   => count( (array) $batch['items'] ),
                'posts'  => (int) $batch['posts'],
                'undone' => ! empty( $batch['undone'] ) ? 'yes' : 'no',
            ];
        }

        Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, [ 'id', 'date', 'urls', 'posts', 'undone' ] );
    }

    /**
     * Show the prioritized "needs attention" worklist.
     *
     * ## OPTIONS
     *
     * [--limit=<limit>]
     * : Maximum rows.
     * ---
     * default: 25
     * ---
     *
     * [--format=<format>]
     * : Output format: table, json, csv, or yaml.
     * ---
     * default: table
     * ---
     */
    public function worklist( array $args, array $assoc_args ): void {
        $rows = [];
        foreach ( array_slice( Insights::get_worklist( false ), 0, max( 1, (int) ( $assoc_args['limit'] ?? 25 ) ) ) as $row ) {
            $rows[] = [
                'score'   => $row['score'],
                'post_id' => $row['post_id'],
                'title'   => $row['title'],
                'clicks'  => $row['clicks'],
                'issues'  => implode( '; ', array_map( static fn( $i ) => $i['count'] > 1 ? $i['label'] . ' x' . $i['count'] : $i['label'], $row['issues'] ) ),
            ];
        }

        Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, [ 'score', 'post_id', 'title', 'clicks', 'issues' ] );
    }

    /**
     * List posts with affiliate links but no disclosure.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format: table, json, csv, or yaml.
     * ---
     * default: table
     * ---
     */
    public function compliance( array $args, array $assoc_args ): void {
        Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), Disclosure::get_compliance_report( true ), [ 'post_id', 'title', 'managed_links', 'raw_links', 'status' ] );
    }

    /**
     * Send the "needs attention" digest email now.
     */
    public function digest( array $args, array $assoc_args ): void {
        if ( Insights::send_digest( true ) ) {
            WP_CLI::success( __( 'Digest sent.', 'kitgenix-affiliate-link-manager' ) );
            return;
        }

        WP_CLI::error( __( 'The digest could not be sent.', 'kitgenix-affiliate-link-manager' ) );
    }
}
