<?php
/**
 * Checkout block integration: loads assets/js/blocks.js only where the checkout block is.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Integration.
 */
class WDOB_Blocks_Integration implements IntegrationInterface {

	/**
	 * Name.
	 */
	public function get_name() {
		return '5pixel-cod-for-woocommerce';
	}

	/**
	 * Register the script.
	 */
	public function initialize() {
		wp_register_script(
			'wdob-blocks',
			WDOB_URL . 'assets/js/blocks.js',
			array( 'wc-blocks-checkout', 'wp-data', 'wp-element', 'wp-i18n' ),
			wdob_asset_ver( 'assets/js/blocks.js' ),
			true
		);
		wp_set_script_translations( 'wdob-blocks', '5pixel-cod-for-woocommerce' );
		wp_register_style( 'wdob-front', WDOB_URL . 'assets/css/front.css', array(), wdob_asset_ver( 'assets/css/front.css' ) );
		wp_enqueue_style( 'wdob-front' );
	}

	/**
	 * Scripts for the frontend.
	 */
	public function get_script_handles() {
		return wdob_opt( 'enabled', 1 ) ? array( 'wdob-blocks' ) : array();
	}

	/**
	 * Scripts for the editor.
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data for the script (wc.wcSettings.getSetting( '5pixel-cod-for-woocommerce_data' )).
	 */
	public function get_script_data() {
		return array(
			'ajax'  => WC_AJAX::get_endpoint( '%%endpoint%%' ),
			'nonce' => wp_create_nonce( 'wdob-verify' ),
		);
	}
}
