<?php
/**
 * Cart & Checkout blocks (Store API).
 *
 * - cart data `extensions.5pixel-cod-for-woocommerce` with availability, reason, fee, verification;
 * - update callback that switches the chosen payment method, so the fee follows the selection;
 * - final check of the order before payment.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * Blocks.
 */
class WDOB_Blocks {

	/**
	 * Hooks.
	 */
	public static function init() {
		// The plugin boots on plugins_loaded 20, after WooCommerce has fired woocommerce_blocks_loaded.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register' ) );
		}
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_order' ), 20, 2 );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( __CLASS__, 'register_integration' ) );
	}

	/**
	 * Store API endpoint data and the update callback.
	 */
	public static function register() {
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) && class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					'namespace'       => WDOB_SLUG,
					'data_callback'   => array( __CLASS__, 'cart_data' ),
					'schema_callback' => array( __CLASS__, 'cart_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => WDOB_SLUG,
					'callback'  => array( __CLASS__, 'update_callback' ),
				)
			);
		}
	}

	/**
	 * Data for the checkout script.
	 *
	 * @return array
	 */
	public static function cart_data() {
		$out = array(
			'available' => true,
			'message'   => '',
			'notice'    => 'notice' === wdob_opt( 'hide_mode', 'hide' ),
			'fee'       => '',
			'verify'    => false,
			'verified'  => false,
		);
		if ( ! wdob_opt( 'enabled', 1 ) ) {
			return $out;
		}
		$ctx = WDOB_Context::from_cart();
		if ( ! $ctx ) {
			return $out;
		}
		$d                = WDOB_Engine::decide( $ctx );
		$out['available'] = $d['available'] && WDOB_Gateway::cod_enabled();
		$out['message']   = $d['available'] ? '' : $d['message'];
		if ( $d['fee'] && $d['fee']['gross'] > 0 ) {
			$shown = 'incl' === get_option( 'woocommerce_tax_display_cart' ) ? $d['fee']['gross'] : $d['fee']['amount'];
			/* translators: 1: fee name, 2: amount */
			$out['fee'] = sprintf( __( '%1$s: %2$s', '5pixel-cod-for-woocommerce' ), $d['fee']['label'], wdob_plain_price( $shown ) );
		}
		$out['verify']   = $d['verify'];
		$out['verified'] = $d['verified'];
		WDOB_Log::maybe( $ctx, $d );
		return $out;
	}

	/**
	 * Schema of the cart data.
	 *
	 * @return array
	 */
	public static function cart_schema() {
		$bool = array(
			'type'     => 'boolean',
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		$text = array(
			'type'     => 'string',
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		return array(
			'available' => $bool,
			'message'   => $text,
			'notice'    => $bool,
			'fee'       => $text,
			'verify'    => $bool,
			'verified'  => $bool,
		);
	}

	/**
	 * The checkout script reports the selected payment method.
	 *
	 * @param array $data { payment_method }.
	 */
	public static function update_callback( $data ) {
		if ( ! WC()->session ) {
			return;
		}
		$method = isset( $data['payment_method'] ) && is_string( $data['payment_method'] ) ? sanitize_key( $data['payment_method'] ) : '';
		// Only a payment method that exists in this shop.
		if ( '' !== $method && WC()->payment_gateways() && array_key_exists( $method, WC()->payment_gateways()->payment_gateways() ) ) {
			WC()->session->set( 'chosen_payment_method', $method );
		}
		WDOB_Engine::flush();
	}

	/**
	 * Final check before payment: availability, verification and the fee on the order.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws RouteException When cash on delivery is not allowed.
	 */
	public static function validate_order( $order, $request ) {
		if ( ! $order instanceof WC_Order || ! wdob_opt( 'enabled', 1 ) ) {
			return;
		}
		$is_cod  = 'cod' === $order->get_payment_method();
		$has_fee = WDOB_Fee::order_fee_total( $order ) > 0;

		if ( $is_cod ) {
			WDOB_Engine::flush();
			$ctx = WDOB_Context::from_order( $order );
			$d   = WDOB_Engine::decide( $ctx );
			WDOB_Log::maybe( $ctx, $d, $order->get_id(), true );
			WDOB_Notify::attempt( $ctx, $d, $order->get_id() );
			$error = WDOB_Gateway::decision_error( $d );
			if ( $error ) {
				throw new RouteException( 'wdob_cod_not_allowed', esc_html( $error ), 400 );
			}
			$expected = $d['fee'] ? (float) $d['fee']['gross'] : 0.0;
			$actual   = WDOB_Fee::order_fee_total( $order );
			if ( abs( $expected - $actual ) > 0.01 ) {
				self::rebuild_from_cart( $order );
			}
		} elseif ( $has_fee ) {
			// Another method was chosen, but the order still carries the COD fee.
			self::rebuild_from_cart( $order );
		}
	}

	/**
	 * Recalculate the cart with the current payment method and copy it to the order.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function rebuild_from_cart( WC_Order $order ) {
		if ( ! WC()->cart || ! WC()->session ) {
			return;
		}
		WC()->session->set( 'chosen_payment_method', $order->get_payment_method() );
		WDOB_Engine::flush();
		WC()->cart->calculate_totals();
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Utilities\OrderController' ) ) {
			$controller = new \Automattic\WooCommerce\StoreApi\Utilities\OrderController();
			if ( method_exists( $controller, 'update_order_from_cart' ) ) {
				$controller->update_order_from_cart( $order, true );
				WDOB_Fee::store_order_meta( $order );
				$order->save();
			}
		}
	}

	/**
	 * Script for the checkout block.
	 *
	 * @param object $registry Integration registry.
	 */
	public static function register_integration( $registry ) {
		if ( ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) || ! is_object( $registry ) || ! method_exists( $registry, 'register' ) ) {
			return;
		}
		require_once WDOB_DIR . 'includes/class-wdob-blocks-integration.php';
		$registry->register( new WDOB_Blocks_Integration() );
	}
}
