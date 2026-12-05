<?php
/**
 * Plugin Name:          5pixel COD for WooCommerce
 * Plugin URI:           https://5pixel.sk/wp-pluginy/zdarma/dobierka-pre-woocommerce
 * Description:          Rules for WooCommerce cash on delivery: fees, restrictions, email verification and protection against uncollected parcels. Works with the classic and the block checkout.
 * Version:              1.0.1
 * Requires at least:    6.4
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               5pixel
 * Author URI:           https://5pixel.sk
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          5pixel-cod-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'WDOB_VERSION', '1.0.1' );
define( 'WDOB_DB_VERSION', '1' );
define( 'WDOB_FILE', __FILE__ );
define( 'WDOB_DIR', plugin_dir_path( __FILE__ ) );
define( 'WDOB_URL', plugin_dir_url( __FILE__ ) );
define( 'WDOB_SLUG', '5pixel-cod-for-woocommerce' );
define( 'WDOB_PAGE_URL', 'https://5pixel.sk/wp-pluginy/zdarma/dobierka-pre-woocommerce' );
define( 'WDOB_DOCS_URL', WDOB_URL . 'docs/' );
define( 'WDOB_SUPPORT_URL', 'https://5pixel.sk/klientska-zona/poziadavky' );

require_once WDOB_DIR . 'includes/functions.php';
require_once WDOB_DIR . 'includes/class-wdob-install.php';

register_activation_hook( __FILE__, array( 'WDOB_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WDOB_Install', 'deactivate' ) );

// Declare compatibility with HPOS and the cart & checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'wdob_missing_wc_notice' );
			return;
		}
		require_once WDOB_DIR . 'includes/class-wdob-plugin.php';
		WDOB_Plugin::instance();
	},
	20
);

/**
 * Admin notice when WooCommerce is not active.
 */
function wdob_missing_wc_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( '5pixel COD for WooCommerce needs the WooCommerce plugin. Install and activate WooCommerce.', '5pixel-cod-for-woocommerce' ) . '</p></div>';
}
