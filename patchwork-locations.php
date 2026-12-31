<?php

/**
 * Plugin Name:          Patchwork Locations – Multi-Location Inventory for WooCommerce
 * Plugin URI:           https://patchwork.guru/plugins/
 * Description:          Stock per location for WooCommerce, a location choice at checkout, and stock that comes off the right location on orders, refunds and cancellations.
 * Version:              1.0.5
 * Author:               Patchwork
 * Author URI:           https://patchwork.guru/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          patchwork-locations
 * Requires at least:    6.2
 * Requires PHP:         8.0
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.4
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'PATCHWORK_LOCATIONS_VERSION', '1.0.5' );
define( 'PATCHWORK_LOCATIONS_FILE', __FILE__ );
define( 'PATCHWORK_LOCATIONS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PATCHWORK_LOCATIONS_URL', plugin_dir_url( __FILE__ ) );
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );
// ─── Freemius (opt-in usage data and updates; licences once there's a Pro) ──
// The product ID and public key are public by design. The secret key is never
// in the code: on a development site it goes in wp-config.php as
// define( 'WP_FS__patchwork-locations_SECRET_KEY', 'sk_…' );
const PATCHWORK_LOCATIONS_FS_ID = '44306';
const PATCHWORK_LOCATIONS_FS_KEY = 'pk_3d295f38acd7a1dbb55c899ff4d12';
if ( PATCHWORK_LOCATIONS_FS_ID !== '' && !function_exists( 'patchwork_locations_fs' ) ) {
    function patchwork_locations_fs() {
        global $patchwork_locations_fs;
        if ( !isset( $patchwork_locations_fs ) ) {
            require_once PATCHWORK_LOCATIONS_DIR . 'vendor/freemius/start.php';
            $patchwork_locations_fs = fs_dynamic_init( [
                'id'               => PATCHWORK_LOCATIONS_FS_ID,
                'slug'             => 'patchwork-locations',
                'type'             => 'plugin',
                'public_key'       => PATCHWORK_LOCATIONS_FS_KEY,
                'is_premium'       => false,
                'has_addons'       => false,
                'has_paid_plans'   => false,
                'is_org_compliant' => true,
                'menu'             => [
                    'slug'    => 'patchwork-locations',
                    'parent'  => [
                        'slug' => 'patchwork',
                    ],
                    'account' => false,
                    'contact' => false,
                    'support' => false,
                    'pricing' => false,
                    'addons'  => false,
                ],
                'is_live'          => true,
            ] );
        }
        return $patchwork_locations_fs;
    }

    patchwork_locations_fs();
    patchwork_locations_fs()->add_action( 'after_uninstall', 'patchwork_locations_uninstall' );
    do_action( 'patchwork_locations_fs_loaded' );
}
/**
 * Runs when the plugin is deleted (through Freemius, so it can record the uninstall). Removes settings only. Locations,
 * the stock at each location and each order's location are kept on purpose, so
 * reinstalling picks up where you left off; WooCommerce's own stock is never changed.
 */
function patchwork_locations_uninstall() {
    foreach ( ['patchwork_locations_default', 'patchwork_locations_checkout', 'patchwork_locations_checkout_label'] as $option ) {
        delete_option( $option );
    }
}

// ─── Patchwork Core (shared dashboard; the newest copy across plugins loads) ─
require_once PATCHWORK_LOCATIONS_DIR . 'lib/patchwork-core/bootstrap.php';
require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-locations.php';
require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-stock.php';
require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-orders.php';
require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-checkout.php';
require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-product-admin.php';
require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-split-bridge.php';
// The post type is needed even before WooCommerce is checked (e.g. on activation).
\Patchwork\Locations\Locations::init();
add_action( 'plugins_loaded', function () {
    if ( !class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'Patchwork Locations requires WooCommerce to be installed and active.', 'patchwork-locations' );
            echo '</p></div>';
        } );
        return;
    }
    require_once PATCHWORK_LOCATIONS_DIR . 'includes/class-module.php';
    // extends a core class, so load after the core
    \Patchwork\Core\Core::instance()->register( new \Patchwork\Locations\Module() );
    \Patchwork\Locations\Stock::init();
    \Patchwork\Locations\Orders::init();
    \Patchwork\Locations\Checkout::init();
    \Patchwork\Locations\Product_Admin::init();
    \Patchwork\Locations\Split_Bridge::init();
} );
register_activation_hook( __FILE__, function () {
    \Patchwork\Locations\Locations::register_post_type();
    flush_rewrite_rules( false );
} );