<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

final class Rest_API {

    private const NAMESPACE = 'kitgenix-affiliate-link-manager/v1';

    public static function init(): void {
        \add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    public static function register_routes(): void {
        \register_rest_route(
            self::NAMESPACE,
            '/links',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ __CLASS__, 'list_links' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ __CLASS__, 'create_link' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/export',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'export_links' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/import',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'import_links' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/picker',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'picker_search' ],
                'permission_callback' => [ __CLASS__, 'picker_permission_callback' ],
                'args'                => [
                    'search' => [
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/history',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_link_history' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/history/(?P<entry>[a-z0-9]+)/restore',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'restore_link_destination' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ __CLASS__, 'get_link' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
                [
                    'methods'             => 'PUT,PATCH',
                    'callback'            => [ __CLASS__, 'update_link' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
                [
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => [ __CLASS__, 'delete_link' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/disable',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'disable_link' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/enable',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'enable_link' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/duplicate',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'duplicate_link' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/reset-clicks',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'reset_link_clicks' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/variants',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_link_variants' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/product/fetch',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'fetch_link_product' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
                'args'                => [
                    'overwrite' => [ 'type' => 'boolean', 'default' => false ],
                    'sideload'  => [ 'type' => 'boolean', 'default' => true ],
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/content/scan',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ __CLASS__, 'get_content_scan' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => [ __CLASS__, 'start_content_scan' ],
                    'permission_callback' => [ __CLASS__, 'permission_callback' ],
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/content/raw-links',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_raw_links' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/content/convert',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'convert_raw_links' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
                'args'                => [
                    'urls'  => [ 'type' => 'array', 'required' => true, 'items' => [ 'type' => 'string' ] ],
                    'names' => [ 'type' => 'object', 'default' => [] ],
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/content/conversions',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_conversion_batches' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/content/conversions/(?P<batch>[a-z0-9]+)/undo',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'undo_conversion_batch' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/insights/worklist',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_worklist' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/insights/compliance',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_compliance' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/insights/structured-data',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_structured_data_report' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/insights/health-trend',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ __CLASS__, 'get_health_trend' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/links/(?P<id>\d+)/check-health',
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ __CLASS__, 'check_link_health' ],
                'permission_callback' => [ __CLASS__, 'permission_callback' ],
            ]
        );
    }

    public static function get_manage_capability(): string {
        $capability = class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
        if ( ! \current_user_can( $capability ) && \current_user_can( 'manage_options' ) ) {
            $capability = 'manage_options';
        }

        $capability = (string) \apply_filters( 'kitgenix_affiliate_manage_capability', $capability );
        return $capability !== '' ? $capability : 'manage_options';
    }

    public static function permission_callback() {
        if ( \current_user_can( self::get_manage_capability() ) ) {
            return true;
        }

        $status = function_exists( 'rest_authorization_required_code' ) ? \rest_authorization_required_code() : 403;
        return new \WP_Error(
            'kitgenix_affiliate_rest_forbidden',
            \__( 'Sorry, you are not allowed to manage affiliate links.', 'kitgenix-affiliate-link-manager' ),
            [ 'status' => $status ]
        );
    }

    /**
     * The block editor link picker only exposes names and public short URLs, so anyone who
     * can write posts may use it – managing links still requires the manage capability.
     */
    public static function picker_permission_callback() {
        $capability = (string) \apply_filters( 'kitgenix_affiliate_picker_capability', 'edit_posts' );
        if ( \current_user_can( $capability !== '' ? $capability : 'edit_posts' ) ) {
            return true;
        }

        $status = function_exists( 'rest_authorization_required_code' ) ? \rest_authorization_required_code() : 403;
        return new \WP_Error(
            'kitgenix_affiliate_rest_forbidden',
            \__( 'Sorry, you are not allowed to insert affiliate links.', 'kitgenix-affiliate-link-manager' ),
            [ 'status' => $status ]
        );
    }

    private static function get_collection_filters( \WP_REST_Request $request ): array {
        $per_page = (int) $request->get_param( 'per_page' );
        if ( $per_page < 1 ) {
            $per_page = 50;
        }
        if ( $per_page > 200 ) {
            $per_page = 200;
        }

        $page = (int) $request->get_param( 'page' );
        if ( $page < 1 ) {
            $page = 1;
        }

        return [
            'search'   => (string) $request->get_param( 'search' ),
            'group'    => (string) $request->get_param( 'group' ),
            'tag'      => (string) $request->get_param( 'tag' ),
            'enabled'  => $request->get_param( 'enabled' ),
            'orderby'  => (string) $request->get_param( 'orderby' ),
            'order'    => (string) $request->get_param( 'order' ),
            'per_page' => $per_page,
            'page'     => $page,
        ];
    }

    public static function list_links( \WP_REST_Request $request ) {
        $filters = self::get_collection_filters( $request );
        $records = Affiliate_Link_Post_Type::list_link_records( $filters );
        $total   = count( $records );
        $per_page = (int) $filters['per_page'];
        $page     = (int) $filters['page'];
        $total_pages = max( 1, (int) ceil( $total / $per_page ) );

        $items = array_values( array_slice( $records, ( $page - 1 ) * $per_page, $per_page ) );
        $response = new \WP_REST_Response(
            [
                'items'      => $items,
                'pagination' => [
                    'page'        => $page,
                    'per_page'    => $per_page,
                    'total_items' => $total,
                    'total_pages' => $total_pages,
                ],
            ],
            200
        );

        $response->header( 'X-WP-Total', (string) $total );
        $response->header( 'X-WP-TotalPages', (string) $total_pages );

        return $response;
    }

    public static function export_links( \WP_REST_Request $request ) {
        $records = Affiliate_Link_Post_Type::list_link_records( self::get_collection_filters( $request ) );
        $rows    = [];

        foreach ( $records as $record ) {
            $rows[] = Affiliate_Link_Post_Type::flatten_link_record_for_export( $record );
        }

        return new \WP_REST_Response(
            [
                'exported' => count( $rows ),
                'headers'  => Affiliate_Link_Post_Type::get_export_headers(),
                'rows'     => $rows,
            ],
            200
        );
    }

    private static function build_upsert_data( \WP_REST_Request $request, ?\WP_Post $existing_post = null ): array {
        $post_id = $existing_post instanceof \WP_Post ? (int) $existing_post->ID : 0;
        $data = [
            'post_id'         => $post_id,
            'title'           => $existing_post instanceof \WP_Post ? (string) $existing_post->post_title : '',
            'slug'            => $existing_post instanceof \WP_Post ? (string) $existing_post->post_name : '',
            'destination_url' => $post_id > 0 ? Affiliate_Link_Post_Type::get_destination_url( $post_id ) : '',
            'starts_at'       => $post_id > 0 ? Affiliate_Link_Post_Type::get_starts_at( $post_id ) : '',
            'expires_at'      => $post_id > 0 ? Affiliate_Link_Post_Type::get_expires_at( $post_id ) : '',
            'fallback_url'    => $post_id > 0 ? Affiliate_Link_Post_Type::get_fallback_url( $post_id ) : '',
            'rotation_mode'   => $post_id > 0 ? Affiliate_Link_Post_Type::get_rotation_mode( $post_id ) : 'none',
            'rotation_destinations' => $post_id > 0 ? Affiliate_Link_Post_Type::get_rotation_destinations( $post_id ) : [],
            'group_name'      => $post_id > 0 ? Affiliate_Link_Post_Type::get_primary_group_name( $post_id ) : '',
            'tag_names'       => $post_id > 0 ? Affiliate_Link_Post_Type::get_tag_names( $post_id ) : [],
            'campaign_note'   => $post_id > 0 ? Affiliate_Link_Post_Type::get_campaign_note( $post_id ) : '',
            'rel'             => $post_id > 0 ? Affiliate_Link_Post_Type::get_rel_value( $post_id ) : 'nofollow sponsored',
            'enabled'         => $post_id > 0 ? Affiliate_Link_Post_Type::is_enabled( $post_id ) : true,
        ];

        if ( $request->has_param( 'title' ) ) {
            $data['title'] = (string) $request->get_param( 'title' );
        }
        if ( $request->has_param( 'slug' ) ) {
            $data['slug'] = (string) $request->get_param( 'slug' );
        }
        if ( $request->has_param( 'destination_url' ) ) {
            $data['destination_url'] = (string) $request->get_param( 'destination_url' );
        }
        if ( $request->has_param( 'starts_at' ) ) {
            $data['starts_at'] = $request->get_param( 'starts_at' );
        }
        if ( $request->has_param( 'expires_at' ) ) {
            $data['expires_at'] = $request->get_param( 'expires_at' );
        }
        if ( $request->has_param( 'fallback_url' ) ) {
            $data['fallback_url'] = (string) $request->get_param( 'fallback_url' );
        }
        if ( $request->has_param( 'rotation_mode' ) ) {
            $data['rotation_mode'] = (string) $request->get_param( 'rotation_mode' );
        }
        if ( $request->has_param( 'rotation_destinations' ) ) {
            $data['rotation_destinations'] = $request->get_param( 'rotation_destinations' );
        } elseif ( $request->has_param( 'rotation_urls' ) ) {
            $data['rotation_destinations'] = $request->get_param( 'rotation_urls' );
        }
        if ( $request->has_param( 'group_name' ) ) {
            $data['group_name'] = (string) $request->get_param( 'group_name' );
        } elseif ( $request->has_param( 'group' ) ) {
            $data['group_name'] = (string) $request->get_param( 'group' );
        }
        if ( $request->has_param( 'tag_names' ) ) {
            $data['tag_names'] = $request->get_param( 'tag_names' );
        } elseif ( $request->has_param( 'tags' ) ) {
            $data['tag_names'] = $request->get_param( 'tags' );
        }
        if ( $request->has_param( 'campaign_note' ) ) {
            $data['campaign_note'] = (string) $request->get_param( 'campaign_note' );
        }
        if ( $request->has_param( 'rel' ) ) {
            $data['rel'] = (string) $request->get_param( 'rel' );
        }
        if ( $request->has_param( 'enabled' ) ) {
            $data['enabled'] = $request->get_param( 'enabled' );
        }
        if ( $request->has_param( 'clicks' ) ) {
            $data['clicks'] = $request->get_param( 'clicks' );
        }

        // 2.3.0 optional fields: only passed on when the request includes them.
        foreach ( [ 'rotation_weights', 'primary_weight', 'geo_rules', 'keywords', 'click_id_param' ] as $key ) {
            if ( $request->has_param( $key ) ) {
                $data[ $key ] = $request->get_param( $key );
            }
        }
        if ( $request->has_param( 'product' ) && is_array( $request->get_param( 'product' ) ) ) {
            $product = $request->get_param( 'product' );
            // Partial updates: merge onto what is stored so unspecified fields are kept.
            if ( $post_id > 0 ) {
                $product = array_merge( Product_Display::get_product( $post_id ), $product );
            }
            $data['product'] = $product;
        }

        return $data;
    }

    public static function create_link( \WP_REST_Request $request ) {
        $result = Affiliate_Link_Post_Type::upsert_link( self::build_upsert_data( $request ) );
        if ( $result instanceof \WP_Error ) {
            return new \WP_Error( $result->get_error_code(), $result->get_error_message(), [ 'status' => 400 ] );
        }

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $result ), 201 );
    }

    private static function get_link_from_request( \WP_REST_Request $request ) {
        $link = Affiliate_Link_Post_Type::get_link_post( (int) $request['id'] );
        if ( $link instanceof \WP_Post ) {
            return $link;
        }

        return new \WP_Error( 'kitgenix_affiliate_rest_not_found', \__( 'Affiliate link not found.', 'kitgenix-affiliate-link-manager' ), [ 'status' => 404 ] );
    }

    public static function get_link( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record_from_post( $link ), 200 );
    }

    public static function update_link( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        $result = Affiliate_Link_Post_Type::upsert_link( self::build_upsert_data( $request, $link ) );
        if ( $result instanceof \WP_Error ) {
            return new \WP_Error( $result->get_error_code(), $result->get_error_message(), [ 'status' => 400 ] );
        }

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $result ), 200 );
    }

    public static function delete_link( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        Affiliate_Link_Post_Type::delete_link( (int) $link->ID );

        return new \WP_REST_Response( [ 'deleted' => true, 'id' => (int) $link->ID ], 200 );
    }

    public static function disable_link( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        Affiliate_Link_Post_Type::set_enabled( (int) $link->ID, false );

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $link->ID ), 200 );
    }

    public static function enable_link( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        Affiliate_Link_Post_Type::set_enabled( (int) $link->ID, true );

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $link->ID ), 200 );
    }

    public static function duplicate_link( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        $result = Affiliate_Link_Post_Type::duplicate_link( (int) $link->ID );
        if ( $result instanceof \WP_Error ) {
            return new \WP_Error( $result->get_error_code(), $result->get_error_message(), [ 'status' => 400 ] );
        }

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $result ), 201 );
    }

    public static function reset_link_clicks( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        Affiliate_Link_Post_Type::reset_clicks( (int) $link->ID );

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $link->ID ), 200 );
    }

    public static function check_link_health( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        Health_Checks::run_single_check( (int) $link->ID );

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $link->ID ), 200 );
    }

    public static function picker_search( \WP_REST_Request $request ) {
        return new \WP_REST_Response(
            [ 'items' => Affiliate_Link_Post_Type::search_picker_links( (string) $request->get_param( 'search' ) ) ],
            200
        );
    }

    public static function get_link_history( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        $items = [];
        foreach ( Link_History::get_entries( (int) $link->ID ) as $entry ) {
            $items[] = Link_History::format_entry_for_api( (int) $link->ID, $entry );
        }

        return new \WP_REST_Response(
            [
                'id'              => (int) $link->ID,
                'destination_url' => Affiliate_Link_Post_Type::get_destination_url( (int) $link->ID ),
                'items'           => $items,
            ],
            200
        );
    }

    public static function restore_link_destination( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        $result = Link_History::restore( (int) $link->ID, (string) $request['entry'] );
        if ( $result instanceof \WP_Error ) {
            $status = $result->get_error_code() === 'kitgenix_affiliate_history_not_found' ? 404 : 400;
            return new \WP_Error( $result->get_error_code(), $result->get_error_message(), [ 'status' => $status ] );
        }

        return new \WP_REST_Response( Affiliate_Link_Post_Type::get_link_record( (int) $link->ID ), 200 );
    }

    public static function import_links( \WP_REST_Request $request ) {
        $items = $request->get_param( 'links' );
        if ( ! is_array( $items ) ) {
            return new \WP_Error(
                'kitgenix_affiliate_rest_invalid_import',
                \__( 'The import request must include a links array.', 'kitgenix-affiliate-link-manager' ),
                [ 'status' => 400 ]
            );
        }

        $match_existing = (string) $request->get_param( 'match_existing' );
        if ( $match_existing === '' ) {
            $match_existing = 'slug';
        }

        return new \WP_REST_Response( Affiliate_Link_Post_Type::import_links( $items, $match_existing ), 200 );
    }

    // ---------------------------------------------------------------------
    // 2.3.0 endpoints
    // ---------------------------------------------------------------------

    public static function get_link_variants( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        $report = Variant_Stats::get_link_report( (int) $link->ID );

        return new \WP_REST_Response(
            [
                'link_id'  => (int) $link->ID,
                'days'     => Variant_Stats::REPORT_DAYS,
                'variants' => $report,
                'verdict'  => Variant_Stats::build_verdict( $report ),
            ],
            200
        );
    }

    public static function fetch_link_product( \WP_REST_Request $request ) {
        $link = self::get_link_from_request( $request );
        if ( $link instanceof \WP_Error ) {
            return $link;
        }

        $result = Product_Display::fetch_and_save(
            (int) $link->ID,
            (bool) $request->get_param( 'overwrite' ),
            (bool) $request->get_param( 'sideload' ) && \current_user_can( 'upload_files' )
        );
        if ( $result instanceof \WP_Error ) {
            $result->add_data( [ 'status' => 422 ] );
            return $result;
        }

        return new \WP_REST_Response( [ 'link_id' => (int) $link->ID, 'product' => $result ], 200 );
    }

    public static function get_content_scan( \WP_REST_Request $request ) {
        return new \WP_REST_Response(
            [
                'status'  => Content_Index::get_status(),
                'summary' => Content_Index::get_summary(),
            ],
            200
        );
    }

    public static function start_content_scan( \WP_REST_Request $request ) {
        $status = Content_Index::start_scan( 10.0 );

        return new \WP_REST_Response(
            [
                'status'  => $status,
                'summary' => Content_Index::get_summary(),
            ],
            200
        );
    }

    public static function get_raw_links( \WP_REST_Request $request ) {
        return new \WP_REST_Response( [ 'items' => Content_Index::get_unmanaged_links() ], 200 );
    }

    public static function convert_raw_links( \WP_REST_Request $request ) {
        $urls  = array_map( 'strval', (array) $request->get_param( 'urls' ) );
        $names = array_map( 'sanitize_text_field', array_map( 'strval', (array) $request->get_param( 'names' ) ) );

        $result = Content_Index::convert( $urls, $names );
        if ( $result instanceof \WP_Error ) {
            $result->add_data( [ 'status' => 400 ] );
            return $result;
        }

        return new \WP_REST_Response( $result, 200 );
    }

    public static function get_conversion_batches( \WP_REST_Request $request ) {
        return new \WP_REST_Response( [ 'items' => array_reverse( Content_Index::get_batches() ) ], 200 );
    }

    public static function undo_conversion_batch( \WP_REST_Request $request ) {
        $result = Content_Index::undo( (string) $request->get_param( 'batch' ) );
        if ( $result instanceof \WP_Error ) {
            $result->add_data( [ 'status' => 404 ] );
            return $result;
        }

        return new \WP_REST_Response( $result, 200 );
    }

    public static function get_worklist( \WP_REST_Request $request ) {
        return new \WP_REST_Response(
            [
                'overview' => Insights::get_overview(),
                'items'    => Insights::get_worklist(),
            ],
            200
        );
    }

    public static function get_compliance( \WP_REST_Request $request ) {
        return new \WP_REST_Response( [ 'items' => Disclosure::get_compliance_report( ! \rest_sanitize_boolean( $request->get_param( 'all' ) ?? false ) ) ], 200 );
    }

    public static function get_structured_data_report( \WP_REST_Request $request ) {
        return new \WP_REST_Response( [ 'items' => Product_Display::get_missing_schema_report() ], 200 );
    }

    public static function get_health_trend( \WP_REST_Request $request ) {
        $days = max( 1, min( Insights::TREND_DAYS, (int) ( $request->get_param( 'days' ) ?: 30 ) ) );
        return new \WP_REST_Response( [ 'days' => $days, 'items' => Insights::get_trend( $days ) ], 200 );
    }
}