<?php
/**
 * E-mail to the shop when a customer from the block list or with bad delivery history
 * tries to order with cash on delivery. Sent by the website itself (wp_mail).
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notify.
 */
class WDOB_Notify {

	/**
	 * Sent in this request.
	 *
	 * @var bool
	 */
	private static $sent = false;

	/**
	 * Send the e-mail after a refused checkout attempt, at most once an hour per customer.
	 *
	 * @param WDOB_Context $ctx      Context.
	 * @param array        $d        Decision.
	 * @param int          $order_id Order ID (0 before the order exists).
	 * @return bool Sent.
	 */
	public static function attempt( WDOB_Context $ctx, array $d, $order_id = 0 ) {
		if ( self::$sent || ! wdob_opt( 'notify_blocked', 0 ) || $d['available'] || ! in_array( $d['source'], array( 'blocklist', 'history' ), true ) ) {
			return false;
		}
		$who = $ctx->email ? wdob_hash( 'email', $ctx->email ) : ( $ctx->phone ? wdob_hash( 'phone', $ctx->phone ) : '' );
		if ( '' === $who ) {
			return false;
		}
		$key = 'wdob_ntf_' . substr( $who, 0, 32 );
		if ( get_transient( $key ) ) {
			return false;
		}
		$site = (int) get_transient( 'wdob_ntf_site' );
		if ( $site >= (int) apply_filters( 'wdob_notify_site_limit', 20 ) ) {
			return false;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		set_transient( 'wdob_ntf_site', $site + 1, HOUR_IN_SECONDS );

		$to = (string) wdob_opt( 'notify_email', '' );
		if ( '' === trim( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}
		$blog    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: website name */
		$subject = sprintf( __( '[%s] Blocked customer tried to pay cash on delivery', '5pixel-cod-for-woocommerce' ), $blog );

		$reason = 'blocklist' === $d['source'] ? __( 'Block list', '5pixel-cod-for-woocommerce' ) : __( 'Delivery history', '5pixel-cod-for-woocommerce' );
		$lines  = array(
			__( 'A customer tried to order with cash on delivery, but the plugin did not allow it.', '5pixel-cod-for-woocommerce' ),
			'',
			/* translators: %s: reason */
			sprintf( __( 'Reason: %s', '5pixel-cod-for-woocommerce' ), $reason ),
			/* translators: %s: e-mail */
			sprintf( __( 'E-mail: %s', '5pixel-cod-for-woocommerce' ), $ctx->email ? $ctx->email : '–' ),
			/* translators: %s: phone */
			sprintf( __( 'Phone: %s', '5pixel-cod-for-woocommerce' ), $ctx->phone ? $ctx->phone : '–' ),
			/* translators: %s: postcode, city and country */
			sprintf( __( 'Delivery: %s', '5pixel-cod-for-woocommerce' ), trim( implode( ' ', array_filter( array( (string) $ctx->postcode, (string) $ctx->city, (string) $ctx->country ) ) ) ) ),
			/* translators: %s: amount */
			sprintf( __( 'Order value: %s', '5pixel-cod-for-woocommerce' ), wdob_plain_price( $ctx->total, array( 'currency' => $ctx->currency ) ) ),
		);
		if ( 'history' === $d['source'] ) {
			$stats = WDOB_History::stats( $ctx );
			if ( $stats ) {
				/* translators: 1: collected parcels, 2: uncollected parcels */
				$lines[] = sprintf( __( 'History: %1$d collected, %2$d uncollected.', '5pixel-cod-for-woocommerce' ), $stats['delivered'], $stats['refused'] );
			}
		}
		$order = $order_id ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			/* translators: %s: link */
			$lines[] = sprintf( __( 'Order: %s', '5pixel-cod-for-woocommerce' ), $order->get_edit_order_url() );
		}
		$lines[] = '';
		$lines[] = __( 'The customer could choose another payment method. You can change the block list in the plugin settings:', '5pixel-cod-for-woocommerce' );
		$lines[] = admin_url( 'admin.php?page=' . WDOB_SLUG . '&tab=protect' );

		self::$sent = true;
		return (bool) wp_mail( $to, $subject, implode( "\n", $lines ) );
	}
}
