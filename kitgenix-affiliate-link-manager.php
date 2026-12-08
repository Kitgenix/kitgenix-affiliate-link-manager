<?php
/**
 * Plugin Name:       Kitgenix Affiliate Link Manager
 * Plugin URI:        https://wordpress.org/plugins/kitgenix-affiliate-link-manager/
 * Author Plugin URI: https://kitgenix.com/plugins/kitgenix-affiliate-link-manager
 * Documentation URI: https://kitgenix.com/plugins/kitgenix-affiliate-link-manager/documentation
 * Support URI:       https://wordpress.org/support/plugin/kitgenix-affiliate-link-manager/
 * Author Support URI: https://kitgenix.com/plugins/kitgenix-affiliate-link-manager/support
 * Feature Request URI: https://kitgenix.com/plugins/kitgenix-affiliate-link-manager/feature-request
 * Description:       Manage affiliate short links, branded redirects, and click tracking from one WordPress dashboard.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Kitgenix
 * Author URI:        https://kitgenix.com/
 * Donate link:       https://www.paypal.com/donate/?hosted_button_id=KALF36K6JJ9B2
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       kitgenix-affiliate-link-manager
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

// Shared Kitgenix admin: the Kitgenix menu, the hub page and the shared admin UI
// strings. The newest copy among active Kitgenix plugins is the one that loads.
require_once __DIR__ . '/includes/kitgenix-hub.php';

if ( ! function_exists( 'kitgenix_affiliate_link_manager_register_icons' ) ) {
    /**
     * Register this plugin's brand icon with WordPress 7.1's Icon Registration API
     * (wp_register_icon_collection()/wp_register_icon()), so it is discoverable via
     * wp_get_icon('kitgenix/mark') and the /wp-json/wp/v2/icons REST endpoint.
     *
     * This is unrelated to the wp-admin top-level menu icon (add_menu_page()'s
     * icon_url argument still only accepts a dashicon class, a URL, or a base64
     * data: URI – the Icon API does not feed into it), so the menu icon below keeps
     * using kitgenix_hub_menu_icon() (includes/kitgenix-hub-core.php), on every supported WP version.
     */
    function kitgenix_affiliate_link_manager_register_icons(): void {
        if ( ! function_exists( 'wp_register_icon_collection' ) || ! function_exists( 'wp_register_icon' ) ) {
            return;
        }

        // Several Kitgenix plugins share this same collection/icon slug; only
        // the first one to run on `init` should register it, or every other
        // active Kitgenix plugin triggers an "already registered" notice.
        if ( ! WP_Icon_Collections_Registry::get_instance()->is_registered( 'kitgenix' ) ) {
            wp_register_icon_collection(
                'kitgenix',
                [
                    'label'       => __( 'Kitgenix', 'kitgenix-affiliate-link-manager' ),
                    'description' => __( 'Brand icons shared across Kitgenix plugins.', 'kitgenix-affiliate-link-manager' ),
                ]
            );
        }

        $icon_path = dirname( __FILE__ ) . '/assets/images/logos/kitgenix-wordpress-admin-menu-favicon.svg';
        if ( is_readable( $icon_path ) && ! WP_Icons_Registry::get_instance()->is_registered( 'kitgenix/mark' ) ) {
            wp_register_icon(
                'kitgenix/mark',
                [
                    'label'     => __( 'Kitgenix', 'kitgenix-affiliate-link-manager' ),
                    'file_path' => $icon_path,
                ]
            );
        }
    }
}
add_action( 'init', 'kitgenix_affiliate_link_manager_register_icons' );

if ( ! function_exists( 'kitgenix_affiliate_link_manager_register_admin_ui_style' ) ) {
    function kitgenix_affiliate_link_manager_register_admin_ui_style(): void {
        if ( ! is_admin() ) {
            return;
        }

        if ( function_exists( 'wp_style_is' ) && wp_style_is( 'kitgenix-affiliate-link-manager-admin-ui', 'registered' ) ) {
            return;
        }

        $ver      = defined( 'KITGENIX_AFFILIATE_LINK_MANAGER_VERSION' ) ? (string) KITGENIX_AFFILIATE_LINK_MANAGER_VERSION : '2.3.0';
        $css_file = plugin_dir_path( __FILE__ ) . 'assets/css/kitgenix-admin-ui.css';
        $css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : $ver;

        wp_register_style( 'kitgenix-affiliate-link-manager-admin-ui', plugins_url( 'assets/css/kitgenix-admin-ui.css', __FILE__ ), [], $css_ver );
    }
}
add_action( 'admin_enqueue_scripts', 'kitgenix_affiliate_link_manager_register_admin_ui_style', 5 );

/**
 * Constants (guarded)
 */
if ( ! defined( 'KitgenixAffiliateLinkManager_Version' ) ) {
    define( 'KitgenixAffiliateLinkManager_Version', '2.3.0' );
}
if ( ! defined( 'KITGENIX_AFFILIATE_LINK_MANAGER_VERSION' ) ) {
    define( 'KITGENIX_AFFILIATE_LINK_MANAGER_VERSION', KitgenixAffiliateLinkManager_Version );
}
if ( ! defined( 'KITGENIX_AFFILIATE_LINK_MANAGER_FILE' ) ) {
    define( 'KITGENIX_AFFILIATE_LINK_MANAGER_FILE', __FILE__ );
}
if ( ! defined( 'KitgenixAffiliateLinkManager_Path' ) ) {
    define( 'KitgenixAffiliateLinkManager_Path', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'KITGENIX_AFFILIATE_LINK_MANAGER_DIR' ) ) {
    define( 'KITGENIX_AFFILIATE_LINK_MANAGER_DIR', KitgenixAffiliateLinkManager_Path );
}
if ( ! defined( 'KitgenixAffiliateLinkManager_URL' ) ) {
    define( 'KitgenixAffiliateLinkManager_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'KitgenixAffiliateLinkManager_Includes_Path' ) ) {
    define( 'KitgenixAffiliateLinkManager_Includes_Path', KitgenixAffiliateLinkManager_Path . 'includes/' );
}

/**
 * Requires
 */
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-settings.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-event-log.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-link-history.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-mmdb-reader.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-geo-targeting.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-affiliate-link-post-type.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-analytics.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-variant-stats.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-post-click-stats.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-conversion-tracking.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-auto-linker.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-disclosure.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-product-display.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-content-index.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-insights.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-redirector.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-health-checks.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-rest-api.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-block-editor.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-loader.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-cli-command.php';
    require_once KitgenixAffiliateLinkManager_Includes_Path . 'core/class-cli-content-command.php';
}
require_once KitgenixAffiliateLinkManager_Includes_Path . 'admin/class-admin-options.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'admin/class-settings-ui.php';
require_once KitgenixAffiliateLinkManager_Includes_Path . 'admin/class-feature-ui.php';

/**
 * Admin boot
 */
KitgenixAffiliateLinkManager\Admin\Admin_Options::init();
KitgenixAffiliateLinkManager\Admin\Settings_UI::init();
KitgenixAffiliateLinkManager\Admin\Feature_UI::init();

/**
 * Initialize plugin (after all plugins loaded)
 */
add_action( 'plugins_loaded', function () {
    if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Loader' ) ) {
        \KitgenixAffiliateLinkManager\Core\Loader::init();
        return;
    }

    if ( is_admin() ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p>'
                . esc_html__( 'Kitgenix Affiliate Link Manager: core loader not found. Please reinstall the plugin.', 'kitgenix-affiliate-link-manager' )
                . '</p></div>';
        } );
    }
} );

/**
 * Activation: environment checks + rewrite flush
 */
register_activation_hook( __FILE__, function ( bool $network_wide = false ) {
    $min_php = '8.2';
    $min_wp  = '6.0';

    if ( version_compare( PHP_VERSION, $min_php, '<' ) || version_compare( get_bloginfo( 'version' ), $min_wp, '<' ) ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        $msg = sprintf(
            /* translators: 1: PHP version, 2: WordPress version */
            esc_html__( 'Kitgenix Affiliate Link Manager requires PHP %1$s+ and WordPress %2$s+.', 'kitgenix-affiliate-link-manager' ),
            esc_html( $min_php ),
            esc_html( $min_wp )
        );
        wp_die(
            esc_html( $msg ),
            esc_html__( 'Plugin Activation Error', 'kitgenix-affiliate-link-manager' ),
            [ 'back_link' => true ]
        );
    }

    $flush_for_current_site = static function (): void {
        // Ensure rewrites exist.
        if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Loader' ) ) {
            \KitgenixAffiliateLinkManager\Core\Loader::init();
        }
        if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Analytics' ) ) {
            \KitgenixAffiliateLinkManager\Core\Analytics::install_table();
        }
        if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Variant_Stats' ) ) {
            \KitgenixAffiliateLinkManager\Core\Variant_Stats::install_table();
        }
        if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Post_Click_Stats' ) ) {
            \KitgenixAffiliateLinkManager\Core\Post_Click_Stats::install_table();
        }
        if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Health_Checks' ) ) {
            \KitgenixAffiliateLinkManager\Core\Health_Checks::maybe_schedule_health_checks();
        }
        if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Redirector' ) ) {
            \KitgenixAffiliateLinkManager\Core\Redirector::add_rewrite();
        }
        flush_rewrite_rules();

        // Some environments don't reliably persist rewrite flushes during activation.
        // Schedule a one-time flush on the next init as a fallback.
        set_transient( 'kitgenix_affiliate_link_manager_do_rewrite_flush', 1, 2 * MINUTE_IN_SECONDS );
    };

    if ( is_multisite() && $network_wide ) {
        $sites = function_exists( 'get_sites' ) ? get_sites( [ 'fields' => 'ids' ] ) : [];
        if ( is_array( $sites ) && ! empty( $sites ) ) {
            foreach ( $sites as $blog_id ) {
                $blog_id = (int) $blog_id;
                if ( $blog_id <= 0 ) {
                    continue;
                }
                switch_to_blog( $blog_id );
                $flush_for_current_site();
                restore_current_blog();
            }
        } else {
            $flush_for_current_site();
        }
    } else {
        $flush_for_current_site();
    }

    // Redirect to settings once after activation.
    set_transient( 'kitgenix_affiliate_link_manager_do_activation_redirect', 1, 30 );
} );

/**
 * One-time rewrite flush fallback after activation.
 */
add_action( 'init', function (): void {
    if ( ! get_transient( 'kitgenix_affiliate_link_manager_do_rewrite_flush' ) ) {
        return;
    }
    delete_transient( 'kitgenix_affiliate_link_manager_do_rewrite_flush' );

    if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Redirector' ) ) {
        \KitgenixAffiliateLinkManager\Core\Redirector::add_rewrite();
    }
    flush_rewrite_rules( false );
}, 20 );

/**
 * Perform the activation redirect once.
 */
add_action( 'admin_init', function () {
    if ( ! get_transient( 'kitgenix_affiliate_link_manager_do_activation_redirect' ) ) {
        return;
    }
    delete_transient( 'kitgenix_affiliate_link_manager_do_activation_redirect' );

    // If bulk-activated, don't redirect.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $_GET['activate-multi'] ) ) {
        return;
    }

    $wp_target = admin_url( 'admin.php?page=kitgenix-affiliate-link-manager' );
    wp_safe_redirect( esc_url_raw( $wp_target ) );
    exit;
} );

register_deactivation_hook( __FILE__, function () {
    // Keep rules tidy.
    if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Health_Checks' ) ) {
        \KitgenixAffiliateLinkManager\Core\Health_Checks::clear_scheduled_health_checks();
    }
    if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Event_Log' ) ) {
        \KitgenixAffiliateLinkManager\Core\Event_Log::clear_scheduled_prune();
    }
    if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Content_Index' ) ) {
        \KitgenixAffiliateLinkManager\Core\Content_Index::clear_scheduled();
    }
    if ( class_exists( 'KitgenixAffiliateLinkManager\\Core\\Insights' ) ) {
        \KitgenixAffiliateLinkManager\Core\Insights::clear_scheduled();
    }
    flush_rewrite_rules();
    delete_transient( 'kitgenix_affiliate_link_manager_do_activation_redirect' );
} );

/**
 * WooCommerce: order attribution only uses the CRUD/HPOS-safe order APIs.
 */
add_action( 'before_woocommerce_init', function (): void {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

/**
 * "Settings" link on Plugins screen
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( array $links ): array {
    $url = admin_url( 'admin.php?page=kitgenix-affiliate-link-manager' );
    $links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'kitgenix-affiliate-link-manager' ) . '</a>';
    return $links;
} );
