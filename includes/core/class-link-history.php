<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Per-link destination change history.
 *
 * Every time a link's primary destination URL changes (including when the link is first
 * created), an entry is appended to a capped post-meta array on the link itself, so the
 * history is removed together with the link and needs no extra table.
 *
 * Storage format (per entry, oldest first):
 *   [ 'id' => string, 'time' => int, 'user_id' => int, 'source' => string, 'from' => string, 'to' => string ]
 */
final class Link_History {

    public const META_HISTORY = '_kitgenix_affiliate_destination_history';

    private const DEFAULT_MAX_ENTRIES = 50;

    /**
     * Maximum number of history entries kept per link (newest are kept).
     */
    private static function get_max_entries(): int {
        $max = (int) \apply_filters( 'kitgenix_affiliate_destination_history_limit', self::DEFAULT_MAX_ENTRIES );
        return $max > 0 ? $max : self::DEFAULT_MAX_ENTRIES;
    }

    /**
     * Work out where a change came from when the caller did not say explicitly.
     */
    private static function detect_source(): string {
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return 'cli';
        }

        if ( function_exists( 'wp_is_serving_rest_request' ) ? \wp_is_serving_rest_request() : ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return 'rest';
        }

        return 'admin';
    }

    /**
     * @return string[]
     */
    private static function get_allowed_sources(): array {
        return [ 'admin', 'rest', 'cli', 'import', 'duplicate', 'restore', 'scanner' ];
    }

    /**
     * Append a destination change to a link's history. No-op when nothing changed.
     */
    public static function record_change( int $post_id, string $from, string $to, string $source = '' ): void {
        if ( $post_id <= 0 || $from === $to ) {
            return;
        }

        $source = \sanitize_key( $source );
        if ( ! \in_array( $source, self::get_allowed_sources(), true ) ) {
            $source = self::detect_source();
        }

        $history   = self::get_raw_entries( $post_id );
        $history[] = [
            'id'      => \strtolower( \wp_generate_password( 12, false, false ) ),
            'time'    => time(),
            'user_id' => (int) \get_current_user_id(),
            'source'  => $source,
            'from'    => \esc_url_raw( $from ),
            'to'      => \esc_url_raw( $to ),
        ];

        $max = self::get_max_entries();
        if ( count( $history ) > $max ) {
            $history = array_slice( $history, -$max );
        }

        \update_post_meta( $post_id, self::META_HISTORY, array_values( $history ) );
    }

    /**
     * Stored entries, oldest first.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function get_raw_entries( int $post_id ): array {
        $history = \get_post_meta( $post_id, self::META_HISTORY, true );
        if ( ! is_array( $history ) ) {
            return [];
        }

        $entries = [];
        foreach ( $history as $entry ) {
            if ( is_array( $entry ) && ! empty( $entry['id'] ) ) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * History entries for a link, newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_entries( int $post_id ): array {
        return array_reverse( self::get_raw_entries( $post_id ) );
    }

    public static function get_entry( int $post_id, string $entry_id ): ?array {
        $entry_id = \sanitize_key( $entry_id );
        if ( $entry_id === '' ) {
            return null;
        }

        foreach ( self::get_raw_entries( $post_id ) as $entry ) {
            if ( (string) $entry['id'] === $entry_id ) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * The address a history entry can restore: the previous destination for a change,
     * or the original destination for the entry recorded when the link was created.
     */
    public static function get_restore_target( array $entry ): string {
        $from = isset( $entry['from'] ) ? (string) $entry['from'] : '';
        return $from !== '' ? $from : (string) ( $entry['to'] ?? '' );
    }

    /**
     * Whether an entry offers an address that differs from the link's current destination.
     */
    public static function can_restore( int $post_id, array $entry ): bool {
        $target = self::get_restore_target( $entry );
        return $target !== '' && $target !== Affiliate_Link_Post_Type::get_destination_url( $post_id );
    }

    /**
     * Restore the destination recorded by a history entry.
     *
     * @return int|\WP_Error Post ID or WP_Error.
     */
    public static function restore( int $post_id, string $entry_id ) {
        $entry = self::get_entry( $post_id, $entry_id );
        if ( null === $entry ) {
            return new \WP_Error( 'kitgenix_affiliate_history_not_found', \__( 'That destination history entry could not be found.', 'kitgenix-affiliate-link-manager' ) );
        }

        $target = self::get_restore_target( $entry );
        if ( $target === '' ) {
            return new \WP_Error( 'kitgenix_affiliate_history_not_restorable', \__( 'That history entry has no address to restore.', 'kitgenix-affiliate-link-manager' ) );
        }

        $result = Affiliate_Link_Post_Type::update_destination( $post_id, $target, 'restore' );
        if ( $result instanceof \WP_Error ) {
            return $result;
        }

        $post = \get_post( $post_id );
        Event_Log::record(
            'link-destination-restore',
            'success',
            \sprintf(
                /* translators: 1: link name, 2: restored destination URL. */
                \__( 'Destination for "%1$s" restored to %2$s', 'kitgenix-affiliate-link-manager' ),
                $post instanceof \WP_Post ? (string) $post->post_title : '#' . $post_id,
                $target
            ),
            'destination_restored'
        );

        return $post_id;
    }

    public static function get_source_label( string $source ): string {
        $labels = [
            'admin'     => \__( 'Admin', 'kitgenix-affiliate-link-manager' ),
            'rest'      => \__( 'REST API', 'kitgenix-affiliate-link-manager' ),
            'cli'       => \__( 'WP-CLI', 'kitgenix-affiliate-link-manager' ),
            'import'    => \__( 'Import', 'kitgenix-affiliate-link-manager' ),
            'duplicate' => \__( 'Duplicate', 'kitgenix-affiliate-link-manager' ),
            'restore'   => \__( 'Restore', 'kitgenix-affiliate-link-manager' ),
            'scanner'   => \__( 'Content scanner', 'kitgenix-affiliate-link-manager' ),
        ];

        return $labels[ $source ] ?? \__( 'Unknown', 'kitgenix-affiliate-link-manager' );
    }

    /**
     * Human-readable name for whoever made a change.
     */
    public static function get_actor_label( array $entry ): string {
        $user_id = isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0;
        if ( $user_id <= 0 ) {
            return ( $entry['source'] ?? '' ) === 'cli'
                ? \__( 'WP-CLI', 'kitgenix-affiliate-link-manager' )
                : \__( 'System', 'kitgenix-affiliate-link-manager' );
        }

        $user = \get_userdata( $user_id );
        if ( $user instanceof \WP_User ) {
            return (string) $user->display_name;
        }

        return \sprintf(
            /* translators: %d: user ID of a user who no longer exists. */
            \__( 'Deleted user #%d', 'kitgenix-affiliate-link-manager' ),
            $user_id
        );
    }

    /**
     * Entry shape returned by the REST API and WP-CLI.
     *
     * @return array<string,mixed>
     */
    public static function format_entry_for_api( int $post_id, array $entry ): array {
        $time = isset( $entry['time'] ) ? (int) $entry['time'] : 0;

        return [
            'id'             => (string) $entry['id'],
            'changed_at'     => $time > 0 ? \gmdate( 'c', $time ) : '',
            'user_id'        => isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0,
            'user_name'      => self::get_actor_label( $entry ),
            'source'         => (string) ( $entry['source'] ?? '' ),
            'from'           => (string) ( $entry['from'] ?? '' ),
            'to'             => (string) ( $entry['to'] ?? '' ),
            'restore_target' => self::get_restore_target( $entry ),
            'can_restore'    => self::can_restore( $post_id, $entry ),
        ];
    }
}
