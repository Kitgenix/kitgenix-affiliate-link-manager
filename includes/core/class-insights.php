<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Content decay dashboard: a prioritized worklist of posts that need attention, a link
 * health trend over time, a "needs attention" email digest and a dashboard widget.
 *
 * Priority = (sum of issue weights) × traffic factor, where traffic is the number of
 * affiliate clicks the post sent in the last 30 days (filterable, e.g. to plug in
 * pageviews from an analytics plugin).
 */
final class Insights {

    public const OPTION_TREND       = 'kitgenix_affiliate_link_manager_health_trend';
    public const TRANSIENT_WORKLIST = 'kitgenix_affiliate_link_manager_worklist';
    public const DIGEST_CRON_HOOK   = 'kitgenix_affiliate_send_digest';
    public const TREND_DAYS         = 180;
    public const TRAFFIC_DAYS       = 30;

    /** @var array<int,array<string,mixed>> */
    private static array $link_cache = [];

    public static function init(): void {
        \add_action( 'init', [ __CLASS__, 'maybe_schedule_digest' ] );
        \add_action( self::DIGEST_CRON_HOOK, [ __CLASS__, 'send_digest' ] );
        \add_action( 'wp_dashboard_setup', [ __CLASS__, 'register_dashboard_widget' ] );
        \add_action( 'save_post_' . Affiliate_Link_Post_Type::POST_TYPE, [ __CLASS__, 'flush_cache' ] );
    }

    public static function flush_cache(): void {
        \delete_transient( self::TRANSIENT_WORKLIST );
        self::$link_cache = [];
    }

    // ---------------------------------------------------------------------
    // Health trend
    // ---------------------------------------------------------------------

    /**
     * Store today's link-health counts (called whenever the health summary is rebuilt).
     *
     * @param array<string,int> $counts healthy/warning/critical/unknown.
     */
    public static function record_trend_snapshot( array $counts, int $total ): void {
        $trend = self::get_trend();
        $today = \wp_date( 'Y-m-d' );

        $trend[ $today ] = [
            'healthy'  => (int) ( $counts['healthy'] ?? 0 ),
            'warning'  => (int) ( $counts['warning'] ?? 0 ),
            'critical' => (int) ( $counts['critical'] ?? 0 ),
            'unknown'  => (int) ( $counts['unknown'] ?? 0 ),
            'total'    => $total,
        ];

        ksort( $trend );
        if ( count( $trend ) > self::TREND_DAYS ) {
            $trend = array_slice( $trend, -self::TREND_DAYS, null, true );
        }

        \update_option( self::OPTION_TREND, $trend, false );
        self::flush_cache();
    }

    /**
     * @return array<string,array<string,int>> date => counts, oldest first.
     */
    public static function get_trend( int $days = 0 ): array {
        $trend = \get_option( self::OPTION_TREND, [] );
        $trend = is_array( $trend ) ? $trend : [];
        ksort( $trend );

        if ( $days > 0 ) {
            $cutoff = \wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
            $trend  = array_filter( $trend, static fn( $date ) => (string) $date >= $cutoff, ARRAY_FILTER_USE_KEY );
        }

        return $trend;
    }

    /**
     * Inline SVG: one stacked column per day showing how many links were healthy, warning,
     * broken or not yet checked. One y-axis (number of links); status colors always come
     * with the text legend, a per-column tooltip and a table view.
     */
    public static function render_trend_chart( int $days = 30 ): string {
        $trend = self::get_trend( $days );
        if ( count( $trend ) < 2 ) {
            return '<p class="description">' . \esc_html__( 'The trend appears after link health has been checked on at least two different days.', 'kitgenix-affiliate-link-manager' ) . '</p>';
        }

        $series = [
            'healthy'  => [ \__( 'Healthy', 'kitgenix-affiliate-link-manager' ), '#0aac23' ],
            'warning'  => [ \__( 'Warning', 'kitgenix-affiliate-link-manager' ), '#fbb315' ],
            'critical' => [ \__( 'Broken', 'kitgenix-affiliate-link-manager' ), '#dc3c3d' ],
            'unknown'  => [ \__( 'Not checked', 'kitgenix-affiliate-link-manager' ), '#a3a3a3' ],
        ];

        $width   = 640;
        $height  = 200;
        $pad_l   = 36;
        $pad_r   = 8;
        $pad_t   = 8;
        $pad_b   = 24;
        $plot_w  = $width - $pad_l - $pad_r;
        $plot_h  = $height - $pad_t - $pad_b;
        $max     = max( 1, max( array_map( static fn( $d ) => (int) ( $d['healthy'] + $d['warning'] + $d['critical'] + $d['unknown'] ), $trend ) ) );
        $step    = self::nice_step( $max );
        $top     = (int) ( ceil( $max / $step ) * $step );
        $count   = count( $trend );
        $band    = $plot_w / $count;
        $bar_w   = min( 24, max( 2, $band - 4 ) );
        $gap     = 2;

        $svg  = '<svg class="kitgenix-aff-trend" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-labelledby="kitgenix-aff-trend-title" preserveAspectRatio="xMidYMid meet">';
        $svg .= '<title id="kitgenix-aff-trend-title">' . \esc_html__( 'Link health by day', 'kitgenix-affiliate-link-manager' ) . '</title>';

        for ( $value = 0; $value <= $top; $value += $step ) {
            $y    = $pad_t + $plot_h - ( $value / $top ) * $plot_h;
            $svg .= '<line x1="' . $pad_l . '" x2="' . ( $width - $pad_r ) . '" y1="' . round( $y, 1 ) . '" y2="' . round( $y, 1 ) . '" class="' . ( $value === 0 ? 'kitgenix-aff-trend__axis' : 'kitgenix-aff-trend__grid' ) . '" />';
            $svg .= '<text x="' . ( $pad_l - 6 ) . '" y="' . round( $y + 3, 1 ) . '" text-anchor="end" class="kitgenix-aff-trend__tick">' . \esc_html( \number_format_i18n( $value ) ) . '</text>';
        }

        $i          = 0;
        $date_label = \get_option( 'date_format' );
        foreach ( $trend as $date => $day ) {
            $x       = $pad_l + $i * $band + ( $band - $bar_w ) / 2;
            $y       = $pad_t + $plot_h;
            $tooltip = \wp_date( (string) $date_label, (int) strtotime( $date . ' 12:00:00' ) );
            $parts   = [];

            $svg .= '<g class="kitgenix-aff-trend__col">';
            foreach ( $series as $key => [ $label, $color ] ) {
                $value   = (int) ( $day[ $key ] ?? 0 );
                $parts[] = $label . ': ' . \number_format_i18n( $value );
                if ( $value <= 0 ) {
                    continue;
                }
                $h = ( $value / $top ) * $plot_h;
                $draw_h = max( 0.5, $h - $gap );
                $y -= $h;
                $svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $y + $gap, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $draw_h, 1 ) . '" fill="' . \esc_attr( $color ) . '" />';
            }
            // Full-height transparent hit target carries the tooltip.
            $svg .= '<rect x="' . round( $pad_l + $i * $band, 1 ) . '" y="' . $pad_t . '" width="' . round( $band, 1 ) . '" height="' . $plot_h . '" fill="transparent"><title>' . \esc_html( $tooltip . "\n" . implode( "\n", $parts ) ) . '</title></rect>';
            $svg .= '</g>';

            if ( $i === 0 || $i === $count - 1 || ( $count > 10 && $i === (int) floor( $count / 2 ) ) ) {
                $svg .= '<text x="' . round( $pad_l + $i * $band + $band / 2, 1 ) . '" y="' . ( $height - 6 ) . '" text-anchor="middle" class="kitgenix-aff-trend__tick">' . \esc_html( \wp_date( 'M j', (int) strtotime( $date . ' 12:00:00' ) ) ) . '</text>';
            }
            $i++;
        }
        $svg .= '</svg>';

        $legend = '<ul class="kitgenix-aff-trend__legend">';
        foreach ( $series as [ $label, $color ] ) {
            $legend .= '<li><span class="kitgenix-aff-trend__swatch" style="background:' . \esc_attr( $color ) . '" aria-hidden="true"></span>' . \esc_html( $label ) . '</li>';
        }
        $legend .= '</ul>';

        $table  = '<details class="kitgenix-aff-trend__table"><summary>' . \esc_html__( 'Show as table', 'kitgenix-affiliate-link-manager' ) . '</summary><div class="kitgenix-table-wrap"><table class="kitgenix-table"><thead><tr><th scope="col">' . \esc_html__( 'Date', 'kitgenix-affiliate-link-manager' ) . '</th>';
        foreach ( $series as [ $label ] ) {
            $table .= '<th scope="col">' . \esc_html( $label ) . '</th>';
        }
        $table .= '</tr></thead><tbody>';
        foreach ( array_reverse( $trend, true ) as $date => $day ) {
            $table .= '<tr><td>' . \esc_html( \wp_date( (string) $date_label, (int) strtotime( $date . ' 12:00:00' ) ) ) . '</td>';
            foreach ( array_keys( $series ) as $key ) {
                $table .= '<td>' . \esc_html( \number_format_i18n( (int) ( $day[ $key ] ?? 0 ) ) ) . '</td>';
            }
            $table .= '</tr>';
        }
        $table .= '</tbody></table></div></details>';

        return '<div class="kitgenix-aff-trend-wrap">' . $legend . $svg . $table . '</div>';
    }

    private static function nice_step( int $max ): int {
        $raw  = max( 1, $max / 4 );
        $mag  = (int) pow( 10, (int) floor( log10( $raw ) ) );
        foreach ( [ 1, 2, 5, 10 ] as $multiple ) {
            if ( $multiple * $mag >= $raw ) {
                return max( 1, $multiple * $mag );
            }
        }

        return max( 1, 10 * $mag );
    }

    // ---------------------------------------------------------------------
    // Worklist
    // ---------------------------------------------------------------------

    /**
     * @return array<string,array{label:string,weight:int}>
     */
    public static function get_issue_types(): array {
        $types = [
            'broken'        => [ 'label' => \__( 'Broken link', 'kitgenix-affiliate-link-manager' ), 'weight' => 10 ],
            'missing_link'  => [ 'label' => \__( 'Short URL points to a deleted link', 'kitgenix-affiliate-link-manager' ), 'weight' => 10 ],
            'expired'       => [ 'label' => \__( 'Expired link with no fallback', 'kitgenix-affiliate-link-manager' ), 'weight' => 8 ],
            'disabled'      => [ 'label' => \__( 'Disabled link with no fallback', 'kitgenix-affiliate-link-manager' ), 'weight' => 8 ],
            'warning'       => [ 'label' => \__( 'Link needs attention', 'kitgenix-affiliate-link-manager' ), 'weight' => 3 ],
            'stale'         => [ 'label' => \__( 'Link not checked recently', 'kitgenix-affiliate-link-manager' ), 'weight' => 2 ],
            'unmanaged'     => [ 'label' => \__( 'Raw affiliate URL (not managed)', 'kitgenix-affiliate-link-manager' ), 'weight' => 3 ],
            'no_disclosure' => [ 'label' => \__( 'No affiliate disclosure', 'kitgenix-affiliate-link-manager' ), 'weight' => 4 ],
            'no_schema'     => [ 'label' => \__( 'No product structured data', 'kitgenix-affiliate-link-manager' ), 'weight' => 1 ],
            'declining'     => [ 'label' => \__( 'Affiliate clicks falling', 'kitgenix-affiliate-link-manager' ), 'weight' => 3 ],
        ];

        /**
         * Filter the worklist issue types and their priority weights.
         *
         * @param array<string,array{label:string,weight:int}> $types
         */
        return (array) \apply_filters( 'kitgenix_affiliate_worklist_issue_types', $types );
    }

    /**
     * Problems with a single managed link, cached per request.
     *
     * @return string[] Issue codes.
     */
    private static function get_link_issues( int $link_id ): array {
        if ( isset( self::$link_cache[ $link_id ] ) ) {
            return self::$link_cache[ $link_id ];
        }

        $issues = [];
        $post   = \get_post( $link_id );
        if ( ! ( $post instanceof \WP_Post ) || $post->post_type !== Affiliate_Link_Post_Type::POST_TYPE || $post->post_status !== 'publish' ) {
            $issues[] = 'missing_link';
        } else {
            $state    = Affiliate_Link_Post_Type::get_redirect_state( $link_id );
            $fallback = Affiliate_Link_Post_Type::get_fallback_url( $link_id );
            if ( $state === 'expired' && $fallback === '' ) {
                $issues[] = 'expired';
            } elseif ( $state === 'disabled' && $fallback === '' ) {
                $issues[] = 'disabled';
            }

            $health = Health_Checks::get_health_status( $link_id );
            if ( $health === 'critical' ) {
                $issues[] = 'broken';
            } elseif ( $health === 'warning' ) {
                $issues[] = 'warning';
            }

            $checked_at = Health_Checks::get_health_checked_at_timestamp( $link_id );
            $stale_days = Settings::get_int( 'stale_after_days', 1, 90 );
            if ( $health !== 'critical' && ( $checked_at === 0 || $checked_at < time() - $stale_days * DAY_IN_SECONDS ) ) {
                $issues[] = 'stale';
            }
        }

        self::$link_cache[ $link_id ] = $issues;
        return $issues;
    }

    /**
     * The prioritized worklist (cached for an hour, flushed on content/link changes).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function get_worklist( bool $use_cache = true ): array {
        if ( $use_cache ) {
            $cached = \get_transient( self::TRANSIENT_WORKLIST );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }

        $post_ids = Content_Index::get_indexed_post_ids( false );
        if ( empty( $post_ids ) ) {
            \set_transient( self::TRANSIENT_WORKLIST, [], HOUR_IN_SECONDS );
            return [];
        }

        $types      = self::get_issue_types();
        $clicks     = Post_Click_Stats::get_post_totals( $post_ids, self::TRAFFIC_DAYS );
        $schema_on  = Settings::get_bool( 'structured_data_enabled' );
        $rows       = [];

        \update_meta_cache( 'post', $post_ids );

        foreach ( $post_ids as $post_id ) {
            $index = Content_Index::get_post_index( $post_id );
            if ( ! $index ) {
                continue;
            }

            $found = [];
            $add   = static function ( string $code, int $count = 1, int $link_id = 0 ) use ( &$found ) {
                if ( ! isset( $found[ $code ] ) ) {
                    $found[ $code ] = [ 'count' => 0, 'link_ids' => [] ];
                }
                $found[ $code ]['count'] += $count;
                if ( $link_id > 0 ) {
                    $found[ $code ]['link_ids'][] = $link_id;
                }
            };

            $link_ids = array_map( 'intval', (array) ( $index['link_ids'] ?? [] ) );
            foreach ( $link_ids as $link_id ) {
                foreach ( self::get_link_issues( $link_id ) as $code ) {
                    $add( $code, 1, $link_id );
                }
            }

            if ( ! empty( $index['missing_slugs'] ) ) {
                $add( 'missing_link', count( (array) $index['missing_slugs'] ) );
            }

            if ( ! empty( $index['raw'] ) ) {
                $add( 'unmanaged', count( (array) $index['raw'] ) );
            }

            $post_type = (string) \get_post_type( $post_id );
            if ( empty( $index['has_disclosure'] ) && ( ! empty( $index['raw'] ) || ! Disclosure::is_enabled_for_post_type( $post_type ) ) && ( ! empty( $link_ids ) || ! empty( $index['raw'] ) ) ) {
                $add( 'no_disclosure' );
            }

            if ( count( $link_ids ) >= 3 && empty( $index['has_schema'] ) ) {
                $ready = false;
                if ( $schema_on ) {
                    foreach ( $link_ids as $link_id ) {
                        if ( Product_Display::is_schema_ready( $link_id ) ) {
                            $ready = true;
                            break;
                        }
                    }
                }
                if ( ! $ready ) {
                    $add( 'no_schema' );
                }
            }

            $current  = (int) ( $clicks[ $post_id ]['current'] ?? 0 );
            $previous = (int) ( $clicks[ $post_id ]['previous'] ?? 0 );
            if ( $previous >= 10 && $current < $previous * 0.5 ) {
                $add( 'declining' );
            }

            if ( empty( $found ) ) {
                continue;
            }

            /**
             * Filter the traffic estimate used to prioritize a post on the worklist.
             * Defaults to affiliate clicks sent by the post in the last 30 days.
             *
             * @param int $traffic
             * @param int $post_id
             */
            $traffic = max( 0, (int) \apply_filters( 'kitgenix_affiliate_post_traffic_estimate', $current, $post_id ) );

            $points = 0;
            $issues = [];
            foreach ( $found as $code => $data ) {
                $weight = (int) ( $types[ $code ]['weight'] ?? 1 );
                // Repeats of one issue add up, but with diminishing returns.
                $points  += $weight * min( 3, (int) $data['count'] );
                $issues[] = [
                    'code'     => $code,
                    'label'    => (string) ( $types[ $code ]['label'] ?? $code ),
                    'count'    => (int) $data['count'],
                    'link_ids' => array_values( array_unique( $data['link_ids'] ) ),
                    'weight'   => $weight,
                ];
            }

            usort( $issues, static fn( $a, $b ) => $b['weight'] <=> $a['weight'] );

            $rows[] = [
                'post_id'  => $post_id,
                'title'    => \html_entity_decode( \get_the_title( $post_id ), ENT_QUOTES ),
                'edit_url' => (string) \get_edit_post_link( $post_id, 'raw' ),
                'view_url' => (string) \get_permalink( $post_id ),
                'clicks'   => $current,
                'previous' => $previous,
                'traffic'  => $traffic,
                'score'    => (int) round( $points * ( 1 + log( 1 + $traffic, 2 ) ) ),
                'issues'   => $issues,
            ];
        }

        usort( $rows, static fn( $a, $b ) => $b['score'] <=> $a['score'] ?: $b['traffic'] <=> $a['traffic'] );

        \set_transient( self::TRANSIENT_WORKLIST, $rows, HOUR_IN_SECONDS );

        return $rows;
    }

    /**
     * Headline numbers for the Insights tab, dashboard widget and digest.
     *
     * @return array<string,int>
     */
    public static function get_overview(): array {
        $worklist = self::get_worklist();
        $count    = static function ( string $code ) use ( $worklist ): int {
            $n = 0;
            foreach ( $worklist as $row ) {
                foreach ( $row['issues'] as $issue ) {
                    if ( $issue['code'] === $code ) {
                        $n++;
                        break;
                    }
                }
            }
            return $n;
        };

        $summary = Health_Checks::get_summary();

        return [
            'needs_attention'    => count( $worklist ),
            'broken_posts'       => $count( 'broken' ) + $count( 'missing_link' ),
            'unmanaged_posts'    => $count( 'unmanaged' ),
            'no_disclosure'      => $count( 'no_disclosure' ),
            'no_schema'          => $count( 'no_schema' ),
            'declining'          => $count( 'declining' ),
            'links_total'        => (int) ( $summary['total'] ?? 0 ),
            'links_critical'     => (int) ( $summary['critical'] ?? 0 ),
            'links_warning'      => (int) ( $summary['warning'] ?? 0 ),
        ];
    }

    // ---------------------------------------------------------------------
    // Digest & dashboard widget
    // ---------------------------------------------------------------------

    public static function maybe_schedule_digest(): void {
        $frequency = (string) Settings::get( 'digest_frequency' );
        $schedule  = \in_array( $frequency, [ 'daily', 'weekly' ], true ) ? $frequency : '';
        $event     = \wp_get_scheduled_event( self::DIGEST_CRON_HOOK );

        if ( $schedule === '' ) {
            if ( $event ) {
                \wp_clear_scheduled_hook( self::DIGEST_CRON_HOOK );
            }
            return;
        }

        if ( $event && $event->schedule !== $schedule ) {
            \wp_clear_scheduled_hook( self::DIGEST_CRON_HOOK );
            $event = false;
        }

        if ( ! $event ) {
            // First send at 08:00 site time tomorrow.
            $tomorrow = new \DateTimeImmutable( 'tomorrow 08:00', \wp_timezone() );
            \wp_schedule_event( $tomorrow->getTimestamp(), $schedule, self::DIGEST_CRON_HOOK );
        }
    }

    public static function clear_scheduled(): void {
        \wp_clear_scheduled_hook( self::DIGEST_CRON_HOOK );
    }

    /**
     * @return string[]
     */
    public static function get_digest_recipients(): array {
        $recipients = [];
        foreach ( Settings::get_lines( 'digest_recipients', true ) as $email ) {
            $email = \sanitize_email( $email );
            if ( $email !== '' && \is_email( $email ) ) {
                $recipients[] = $email;
            }
        }

        if ( empty( $recipients ) ) {
            $recipients[] = (string) \get_option( 'admin_email' );
        }

        return array_values( array_unique( array_filter( $recipients ) ) );
    }

    /**
     * Send the "needs attention" digest. Skips the email when there is nothing to report
     * unless $force is true (used by the "Send test digest" button).
     */
    public static function send_digest( bool $force = false ): bool {
        $worklist = self::get_worklist( false );
        if ( empty( $worklist ) && ! $force ) {
            return false;
        }

        $overview = self::get_overview();
        $site     = \wp_specialchars_decode( (string) \get_bloginfo( 'name' ), ENT_QUOTES );
        $subject  = sprintf(
            /* translators: 1: site name, 2: number of posts. */
            \_n( '[%1$s] %2$d post needs attention', '[%1$s] %2$d posts need attention', count( $worklist ), 'kitgenix-affiliate-link-manager' ),
            $site,
            count( $worklist )
        );

        $lines   = [];
        $lines[] = sprintf(
            /* translators: %s: site name. */
            \__( 'Affiliate content report for %s', 'kitgenix-affiliate-link-manager' ),
            $site
        );
        $lines[] = '';
        $lines[] = sprintf( /* translators: 1: links checked, 2: broken links, 3: links with warnings. */ \__( 'Links checked: %1$d (%2$d broken, %3$d with warnings)', 'kitgenix-affiliate-link-manager' ), $overview['links_total'], $overview['links_critical'], $overview['links_warning'] );
        $lines[] = sprintf( /* translators: %d: count. */ \__( 'Posts with raw affiliate URLs: %d', 'kitgenix-affiliate-link-manager' ), $overview['unmanaged_posts'] );
        $lines[] = sprintf( /* translators: %d: count. */ \__( 'Posts without a disclosure: %d', 'kitgenix-affiliate-link-manager' ), $overview['no_disclosure'] );
        $lines[] = '';

        if ( empty( $worklist ) ) {
            $lines[] = \__( 'Nothing needs attention right now. Nice work!', 'kitgenix-affiliate-link-manager' );
        } else {
            $lines[] = \__( 'Fix these first (highest priority at the top):', 'kitgenix-affiliate-link-manager' );
            $lines[] = '';
            foreach ( array_slice( $worklist, 0, 10 ) as $i => $row ) {
                $lines[] = sprintf( '%d. %s', $i + 1, $row['title'] );
                $lines[] = '   ' . implode( ', ', array_map( static fn( $issue ) => $issue['count'] > 1 ? $issue['label'] . ' ×' . $issue['count'] : $issue['label'], $row['issues'] ) );
                if ( $row['edit_url'] !== '' ) {
                    $lines[] = '   ' . $row['edit_url'];
                }
                $lines[] = '';
            }
        }

        $lines[] = sprintf(
            /* translators: %s: admin URL. */
            \__( 'Open the full worklist: %s', 'kitgenix-affiliate-link-manager' ),
            \admin_url( 'admin.php?page=kitgenix-affiliate-link-manager&tab=insights' )
        );
        $lines[] = '';
        $lines[] = \__( 'You receive this because you are listed as a recipient in Affiliate Link Manager → Settings → Content health.', 'kitgenix-affiliate-link-manager' );

        $sent = \wp_mail( self::get_digest_recipients(), $subject, implode( "\n", $lines ) );

        Event_Log::record( 'digest', $sent ? 'success' : 'failed', $sent ? \__( 'Needs-attention digest emailed.', 'kitgenix-affiliate-link-manager' ) : \__( 'The needs-attention digest could not be sent by wp_mail().', 'kitgenix-affiliate-link-manager' ) );

        return (bool) $sent;
    }

    public static function register_dashboard_widget(): void {
        if ( ! Settings::get_bool( 'dashboard_widget' ) || ! \current_user_can( Rest_API::get_manage_capability() ) ) {
            return;
        }

        \wp_add_dashboard_widget(
            'kitgenix_affiliate_needs_attention',
            \__( 'Affiliate links: needs attention', 'kitgenix-affiliate-link-manager' ),
            [ __CLASS__, 'render_dashboard_widget' ]
        );
    }

    public static function render_dashboard_widget(): void {
        $worklist = self::get_worklist();
        $overview = self::get_overview();
        $url      = \admin_url( 'admin.php?page=kitgenix-affiliate-link-manager&tab=insights' );

        if ( empty( Content_Index::get_status() ) ) {
            echo '<p>' . \esc_html__( 'Your content has not been scanned yet.', 'kitgenix-affiliate-link-manager' ) . ' <a href="' . \esc_url( \admin_url( 'admin.php?page=kitgenix-affiliate-link-manager&tab=content' ) ) . '">' . \esc_html__( 'Scan content', 'kitgenix-affiliate-link-manager' ) . '</a></p>';
            return;
        }

        if ( empty( $worklist ) ) {
            echo '<p>' . \esc_html__( 'Nothing needs attention. All affiliate content looks healthy.', 'kitgenix-affiliate-link-manager' ) . '</p>';
            return;
        }

        echo '<p>' . \esc_html(
            sprintf(
                /* translators: 1: posts needing attention, 2: posts with broken links. */
                \__( '%1$d posts need attention, %2$d with broken or missing links.', 'kitgenix-affiliate-link-manager' ),
                $overview['needs_attention'],
                $overview['broken_posts']
            )
        ) . '</p><ol>';

        foreach ( array_slice( $worklist, 0, 5 ) as $row ) {
            $first = $row['issues'][0]['label'] ?? '';
            echo '<li><a href="' . \esc_url( $row['edit_url'] ) . '">' . \esc_html( $row['title'] ) . '</a> <span class="description">– ' . \esc_html( $first ) . '</span></li>';
        }

        echo '</ol><p><a class="button" href="' . \esc_url( $url ) . '">' . \esc_html__( 'Open worklist', 'kitgenix-affiliate-link-manager' ) . '</a></p>';
    }
}
