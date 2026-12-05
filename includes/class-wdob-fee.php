<?php
/**
 * Cash on delivery fee in the cart and on the order.
 *
 * The fee is a regular WooCommerce fee line, so invoices (SuperFaktúra, Woo eFakturácia…)
 * and the COD amount of carriers (Packeta…) include it automatically.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fee.
 */
class WDOB_Fee {

	const FEE_ID = 'wdob-cod-fee';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'add_fee' ), 50 );
		add_action( 'woocommerce_checkout_create_order_fee_item', array( __CLASS__, 'mark_fee_item' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'store_order_meta' ), 20 );
		// Block checkout: runs before payment, after WDOB_Blocks::validate_order (priority 20).
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'store_order_meta_and_save' ), 5 );
		add_action( 'woocommerce_order_before_calculate_totals', array( __CLASS__, 'admin_recalculate' ), 10, 2 );
	}

	/**
	 * Block checkout: remember the fee amount and save the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function store_order_meta_and_save( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		self::store_order_meta( $order );
		$order->save();
	}

	/**
	 * Add the fee when cash on delivery is the chosen payment method.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function add_fee( $cart ) {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! WC()->session ) {
			return;
		}
		if ( 'cod' !== WC()->session->get( 'chosen_payment_method' ) ) {
			return;
		}
		$ctx = WDOB_Context::from_cart();
		if ( ! $ctx ) {
			return;
		}
		$d = WDOB_Engine::decide( $ctx );
		if ( ! $d['available'] || ! $d['fee'] || $d['fee']['amount'] <= 0 ) {
			return;
		}
		// The COD gateway itself may be off or removed by WooCommerce (e.g. "Enable for shipping methods").
		if ( ! WDOB_Gateway::cod_enabled() ) {
			return;
		}
		$cart->fees_api()->add_fee(
			array(
				'id'        => self::FEE_ID,
				'name'      => $d['fee']['label'],
				'amount'    => $d['fee']['amount'],
				'taxable'   => $d['fee']['taxable'],
				'tax_class' => $d['fee']['tax_class'],
			)
		);
	}

	/**
	 * Mark our fee line on the order.
	 *
	 * @param WC_Order_Item_Fee $item    Item.
	 * @param string            $fee_key Fee key.
	 * @param object            $fee     Cart fee.
	 * @param WC_Order          $order   Order.
	 */
	public static function mark_fee_item( $item, $fee_key, $fee, $order ) {
		if ( isset( $fee->id ) && self::FEE_ID === $fee->id ) {
			$item->add_meta_data( '_wdob_fee', 1, true );
		}
	}

	/**
	 * Remember the fee amount on the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function store_order_meta( $order ) {
		$total = self::order_fee_total( $order );
		if ( $total > 0 ) {
			$order->update_meta_data( '_wdob_fee', wc_format_decimal( $total ) );
		} else {
			$order->delete_meta_data( '_wdob_fee' );
		}
	}

	/**
	 * Button "Recalculate" in the order editor: add, update or remove the cash on delivery fee
	 * by the current rules (orders created or edited by the shop).
	 *
	 * Only our own fee line is touched, a fee the shop added by hand stays.
	 *
	 * @param bool     $and_taxes Taxes are recalculated too.
	 * @param WC_Order $order     Order.
	 */
	public static function admin_recalculate( $and_taxes, $order ) {
		if ( ! $order instanceof WC_Order || ! wdob_opt( 'admin_recalc', 1 ) || ! wdob_opt( 'enabled', 1 ) || ! doing_action( 'wp_ajax_woocommerce_calc_line_taxes' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		if ( ! check_ajax_referer( 'calc-totals', 'security', false ) ) {
			return;
		}
		$method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : $order->get_payment_method();
		$ours   = array();
		foreach ( $order->get_fees() as $item_id => $item ) {
			if ( $item->get_meta( '_wdob_fee' ) || self::FEE_ID === $item->get_meta( '_legacy_fee_key' ) ) {
				$ours[ $item_id ] = $item;
			}
		}
		$fee = null;
		if ( 'cod' === ( '' !== $method ? $method : $order->get_payment_method() ) ) {
			$ctx = WDOB_Context::from_order( $order );
			$d   = WDOB_Engine::decide( $ctx );
			if ( $d['available'] && $d['fee'] && $d['fee']['amount'] > 0 ) {
				$fee = $d['fee'];
			}
		}
		if ( ! $fee ) {
			foreach ( $ours as $item_id => $item ) {
				$order->remove_item( $item_id );
			}
			return;
		}
		$item = $ours ? array_shift( $ours ) : new WC_Order_Item_Fee();
		foreach ( $ours as $item_id => $extra ) {
			$order->remove_item( $item_id );
		}
		$item->set_name( $fee['label'] );
		$item->set_amount( wc_format_decimal( $fee['amount'] ) );
		$item->set_total( wc_format_decimal( $fee['amount'] ) );
		$item->set_tax_status( $fee['taxable'] ? 'taxable' : 'none' );
		$item->set_tax_class( (string) $fee['tax_class'] );
		if ( ! $fee['taxable'] ) {
			$item->set_taxes( false );
		}
		$item->update_meta_data( '_wdob_fee', 1 );
		if ( ! $item->get_id() ) {
			$order->add_item( $item );
		}
		$item->save();
		$order->update_meta_data( '_wdob_fee', wc_format_decimal( $fee['amount'] ) );
	}

	/**
	 * Our fee lines of an order, with tax.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public static function order_fee_total( $order ) {
		$sum = 0.0;
		foreach ( $order->get_fees() as $item ) {
			if ( $item->get_meta( '_wdob_fee' ) || self::FEE_ID === $item->get_meta( '_legacy_fee_key' ) ) {
				$sum += (float) $item->get_total() + (float) $item->get_total_tax();
			}
		}
		return $sum;
	}
}
