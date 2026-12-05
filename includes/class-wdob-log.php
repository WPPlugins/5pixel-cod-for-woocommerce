<?php
/**
 * Decision log: which rule or check decided about cash on delivery and why.
 *
 * Stored locally, without e-mails or phones, deleted after the set number of days.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Log.
 */
class WDOB_Log {

	/**
	 * Signatures logged in this request.
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wdob_daily', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Log a decision when it differs from the last one of this visitor (or always when $force).
	 *
	 * @param WDOB_Context $ctx      Context.
	 * @param array        $d        Decision.
	 * @param int          $order_id Order ID.
	 * @param bool         $force    Log even when nothing changed (checkout attempt).
	 */
	public static function maybe( WDOB_Context $ctx, array $d, $order_id = 0, $force = false ) {
		if ( ! wdob_opt( 'log_on', 1 ) || ! wdob_opt( 'enabled', 1 ) ) {
			return;
		}
		// Ongoing checks only for a real checkout (items and an e-mail or postcode), so bots do not fill the table.
		if ( ! $force && ! $order_id && ( ! $ctx->items || ( ! $ctx->email && ! $ctx->postcode ) ) ) {
			return;
		}
		$fee     = $d['fee'] ? (float) $d['fee']['gross'] : 0.0;
		$sig     = md5( wp_json_encode( array( $d['available'], $d['source'], round( $fee, 2 ), $d['verify'], $ctx->country, $ctx->methods, count( $ctx->items ), round( $ctx->total, 2 ), $order_id ) ) );
		if ( isset( self::$done[ $sig ] ) ) {
			return;
		}
		self::$done[ $sig ] = true;
		if ( ! $force && function_exists( 'WC' ) && WC()->session ) {
			if ( WC()->session->get( 'wdob_log_sig' ) === $sig ) {
				return;
			}
			WC()->session->set( 'wdob_log_sig', $sig );
		}
		$visitor = '';
		if ( function_exists( 'WC' ) && WC()->session ) {
			$visitor = substr( md5( (string) WC()->session->get_customer_id() ), 0, 12 );
		}
		$details = array(
			'country' => $ctx->country,
			'zone'    => $ctx->zones,
			'methods' => $ctx->methods,
			'items'   => count( $ctx->items ),
			'total'   => round( $ctx->total, 2 ),
			'retry'   => $ctx->retry,
			'final'   => (bool) $force,
		);
		if ( ! $d['available'] && $d['message'] ) {
			$details['message'] = $d['message'];
		}
		if ( $d['verified'] ) {
			$details['verified'] = true;
		}
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wdob_log',
			array(
				'created'   => current_time( 'mysql', true ),
				'order_id'  => (int) $order_id,
				'visitor'   => $visitor,
				'available' => $d['available'] ? 1 : 0,
				'source'    => substr( (string) $d['source'], 0, 60 ),
				'fee'       => $fee,
				'verify'    => $d['verify'] ? 1 : 0,
				'currency'  => substr( (string) $ctx->currency, 0, 3 ),
				'details'   => wp_json_encode( $details ),
			),
			array( '%s', '%d', '%s', '%d', '%s', '%f', '%d', '%s', '%s' )
		);
	}

	/**
	 * Delete old entries.
	 */
	public static function cleanup() {
		global $wpdb;
		$days = max( 1, (int) wdob_opt( 'log_days', 30 ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wdob_log WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete everything.
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wdob_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Entries for the admin list.
	 *
	 * @param array $args result (all|hidden|shown), final (bool), page.
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$result = (string) ( $args['result'] ?? '' );
		$avail  = 'hidden' === $result ? 0 : ( 'shown' === $result ? 1 : -1 );
		$orders = empty( $args['orders'] ) ? 0 : 1;
		$per    = 50;
		$page   = max( 1, (int) ( $args['page'] ?? 1 ) );
		$table  = $wpdb->prefix . 'wdob_log';
		$total  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE (%d < 0 OR available = %d) AND (%d = 0 OR order_id > 0)', $table, $avail, $avail, $orders ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE (%d < 0 OR available = %d) AND (%d = 0 OR order_id > 0) ORDER BY id DESC LIMIT %d OFFSET %d', $table, $avail, $avail, $orders, $per, ( $page - 1 ) * $per ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}
}
