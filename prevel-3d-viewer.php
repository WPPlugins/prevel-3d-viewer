<?php
/**
 * Plugin Name:          Prevel 3D Viewer
 * Plugin URI:           https://getprevel.com/plugins/prevel-3d-viewer/
 * Description:          Show interactive 3D models (GLB, GLTF, STL, OBJ, FBX) on pages, posts and WooCommerce products with a shortcode, a block or an automatic product gallery placement.
 * Version:              1.3.7
 * Requires at least:    6.7
 * Requires PHP:         7.4
 * WC requires at least: 9.8
 * WC tested up to:      11.4
 * Author:               Prevel
 * Author URI:           https://getprevel.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          prevel-3d-viewer
 * Domain Path:          /languages
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

define( 'PR3D_VERSION', '1.3.7' );
define( 'PR3D_FILE', __FILE__ );
define( 'PR3D_DIR', plugin_dir_path( __FILE__ ) );
define( 'PR3D_URL', plugin_dir_url( __FILE__ ) );
define( 'PR3D_MIN_PHP', '7.4' );
define( 'PR3D_MIN_WP', '6.7' );

/*
 * WooCommerce is optional. When it is present, declare that the plugin never touches
 * order data (HPOS safe) and does not change the cart or checkout (block checkout safe).
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PR3D_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PR3D_FILE, true );
		}
	}
);

require_once PR3D_DIR . 'includes/class-pr3d-plugin.php';

register_activation_hook( __FILE__, array( 'PR3D_Plugin', 'activate' ) );

// Bundled translations (languages/). Language packs from translate.wordpress.org take priority when installed.
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'prevel-3d-viewer', false, dirname( plugin_basename( PR3D_FILE ) ) . '/languages' );
	},
	1
);

add_action( 'plugins_loaded', array( 'PR3D_Plugin', 'boot' ), 10 );
