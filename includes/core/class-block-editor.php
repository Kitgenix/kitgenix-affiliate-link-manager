<?php
namespace KitgenixAffiliateLinkManager\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Block editor (Gutenberg) integration: an "Affiliate link" rich-text format that lets
 * authors search saved links and insert their branded short URL without copying slugs.
 */
final class Block_Editor {

    public const FORMAT_NAME = 'kitgenix-affiliate-link-manager/affiliate-link';

    public static function init(): void {
        \add_action( 'enqueue_block_editor_assets', [ __CLASS__, 'enqueue_assets' ] );
    }

    private static function user_can_use_picker(): bool {
        $capability = (string) \apply_filters( 'kitgenix_affiliate_picker_capability', 'edit_posts' );
        return \current_user_can( $capability !== '' ? $capability : 'edit_posts' );
    }

    public static function enqueue_assets(): void {
        if ( ! self::user_can_use_picker() ) {
            return;
        }

        $ver      = defined( 'KITGENIX_AFFILIATE_LINK_MANAGER_VERSION' ) ? (string) KITGENIX_AFFILIATE_LINK_MANAGER_VERSION : '2.3.0';
        $base_dir = defined( 'KITGENIX_AFFILIATE_LINK_MANAGER_DIR' ) ? (string) KITGENIX_AFFILIATE_LINK_MANAGER_DIR : '';
        $js_file  = $base_dir ? $base_dir . 'assets/js/block-editor.js' : '';
        $css_file = $base_dir ? $base_dir . 'assets/css/block-editor.css' : '';
        $js_ver   = ( $js_file && file_exists( $js_file ) ) ? (string) filemtime( $js_file ) : $ver;
        $css_ver  = ( $css_file && file_exists( $css_file ) ) ? (string) filemtime( $css_file ) : $ver;

        \wp_register_script(
            'kitgenix-affiliate-link-manager-block-editor',
            \plugins_url( 'assets/js/block-editor.js', \KITGENIX_AFFILIATE_LINK_MANAGER_FILE ),
            [ 'wp-api-fetch', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-rich-text', 'wp-url' ],
            $js_ver,
            true
        );

        \wp_localize_script(
            'kitgenix-affiliate-link-manager-block-editor',
            'kitgenixAffiliatePicker',
            [
                'formatName' => self::FORMAT_NAME,
                'restPath'   => '/kitgenix-affiliate-link-manager/v1/links/picker',
                'manageUrl'  => \current_user_can( Rest_API::get_manage_capability() )
                    ? \admin_url( 'admin.php?page=kitgenix-affiliate-link-manager&tab=links' )
                    : '',
            ]
        );

        if ( function_exists( 'wp_set_script_translations' ) ) {
            \wp_set_script_translations( 'kitgenix-affiliate-link-manager-block-editor', 'kitgenix-affiliate-link-manager' );
        }

        \wp_enqueue_script( 'kitgenix-affiliate-link-manager-block-editor' );

        \wp_register_style(
            'kitgenix-affiliate-link-manager-block-editor',
            \plugins_url( 'assets/css/block-editor.css', \KITGENIX_AFFILIATE_LINK_MANAGER_FILE ),
            [],
            $css_ver
        );
        \wp_enqueue_style( 'kitgenix-affiliate-link-manager-block-editor' );
    }
}
