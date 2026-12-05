<?php
/**
 * Previous orders of the customer: number of paid orders and the amount spent.
 *
 * Logged-in customers by their account, guests by the billing e-mail. The result is kept
 * for a few minutes, so checkout refreshes do not load the orders again.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customer.
 */
class WDOB_Customer {

	/**
	 * Request cache.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'forget_order' ), 10, 4 );
	}

	/**
	 * Paid orders of the customer in the context.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @return array{count:int,spent:float}|null Null for a guest without an e-mail.
	 */
	public static function orders( WDOB_Context $ctx ) {
		$key = self::key( (int) $ctx->user_id, (string) $ctx->email );
		if ( '' === $key ) {
			return null;
		}
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$saved = get_transient( 'wdob_co_' . $key );
		if ( is_array( $saved ) && isset( $saved['count'], $saved['spent'] ) ) {
			self::$cache[ $key ] = $saved;
			return $saved;
		}

		$args = array(
			'status'  => (array) apply_filters( 'wdob_customer_order_statuses', wc_get_is_paid_statuses() ),
			'type'    => 'shop_order',
			'limit'   => (int) apply_filters( 'wdob_customer_order_limit', 300 ),
			'orderby' => 'date',
			'order'   => 'DESC',
		);
		if ( $ctx->user_id ) {
			$args['customer_id'] = (int) $ctx->user_id;
		} else {
			$args['billing_email'] = sanitize_email( (string) $ctx->email );
			$args['customer_id']   = 0;
		}
		$result = array(
			'count' => 0,
			'spent' => 0.0,
		);
		foreach ( wc_get_orders( $args ) as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			if ( $ctx->order && $ctx->order->get_id() === $order->get_id() ) {
				continue;
			}
			++$result['count'];
			$result['spent'] += (float) $order->get_total() - (float) $order->get_total_refunded();
		}
		$result['spent'] = round( $result['spent'], 2 );

		self::$cache[ $key ] = $result;
		set_transient( 'wdob_co_' . $key, $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Cash on delivery orders of the customer that are not finished yet
	 * (pending payment, on hold, processing), so the parcel is still on its way or not sent.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @return int|null Null for a guest without an e-mail.
	 */
	public static function open_cod( WDOB_Context $ctx ) {
		$key = self::key( (int) $ctx->user_id, (string) $ctx->email );
		if ( '' === $key ) {
			return null;
		}
		$cache_key = 'oc' . $key;
		if ( ! isset( self::$cache[ $cache_key ] ) ) {
			$saved = get_transient( 'wdob_oc_' . $key );
			if ( is_array( $saved ) ) {
				self::$cache[ $cache_key ] = $saved;
			} else {
				$args = array(
					'status'         => (array) apply_filters( 'wdob_open_cod_statuses', array( 'pending', 'on-hold', 'processing' ) ),
					'type'           => 'shop_order',
					'payment_method' => 'cod',
					'limit'          => 50,
					'return'         => 'ids',
				);
				if ( $ctx->user_id ) {
					$args['customer_id'] = (int) $ctx->user_id;
				} else {
					$args['billing_email'] = sanitize_email( (string) $ctx->email );
					$args['customer_id']   = 0;
				}
				$ids = array_map( 'absint', (array) wc_get_orders( $args ) );
				self::$cache[ $cache_key ] = $ids;
				set_transient( 'wdob_oc_' . $key, $ids, 10 * MINUTE_IN_SECONDS );
			}
		}
		$ids = self::$cache[ $cache_key ];
		if ( $ctx->order ) {
			$ids = array_diff( $ids, array( $ctx->order->get_id() ) );
		}
		return count( $ids );
	}

	/**
	 * A new paid order changes the numbers.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function forget_order( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		foreach ( array( self::key( (int) $order->get_customer_id(), '' ), self::key( 0, (string) $order->get_billing_email() ) ) as $key ) {
			if ( '' !== $key ) {
				delete_transient( 'wdob_co_' . $key );
				delete_transient( 'wdob_oc_' . $key );
				unset( self::$cache[ $key ], self::$cache[ 'oc' . $key ] );
			}
		}
	}

	/**
	 * Cache key: the account, or a hash of the e-mail.
	 *
	 * @param int    $user_id User.
	 * @param string $email   E-mail.
	 */
	private static function key( $user_id, $email ) {
		if ( $user_id ) {
			return 'u' . $user_id;
		}
		$hash = '' !== $email ? wdob_hash( 'email', $email ) : '';
		return '' === $hash ? '' : 'e' . substr( $hash, 0, 32 );
	}
}
