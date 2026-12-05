<?php
/**
 * Statistics of cash on delivery: share of orders, uncollected parcels, fees.
 *
 * Read directly from the order tables (HPOS or posts) with one grouped query per period,
 * kept for 10 minutes.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stats.
 */
class WDOB_Stats {

	/**
	 * Statuses that are not orders yet (or any more).
	 */
	const SKIP = array( 'wc-checkout-draft', 'checkout-draft', 'wc-pending', 'wc-failed', 'trash', 'auto-draft', 'draft' );

	/**
	 * Periods for the admin filter.
	 *
	 * @return array<string,string>
	 */
	public static function periods() {
		return array(
			'30d'        => __( 'Last 30 days', '5pixel-cod-for-woocommerce' ),
			'this_month' => __( 'This month', '5pixel-cod-for-woocommerce' ),
			'last_month' => __( 'Last month', '5pixel-cod-for-woocommerce' ),
			'this_year'  => __( 'This year', '5pixel-cod-for-woocommerce' ),
			'12m'        => __( 'Last 12 months', '5pixel-cod-for-woocommerce' ),
		);
	}

	/**
	 * GMT range of a period.
	 *
	 * @param string $period Period key.
	 * @return array{0:string,1:string} From (inclusive), to (exclusive).
	 */
	public static function range( $period ) {
		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );
		switch ( $period ) {
			case 'this_month':
				$from = $now->modify( 'first day of this month' )->setTime( 0, 0 );
				$to   = $now->modify( 'first day of next month' )->setTime( 0, 0 );
				break;
			case 'last_month':
				$from = $now->modify( 'first day of last month' )->setTime( 0, 0 );
				$to   = $now->modify( 'first day of this month' )->setTime( 0, 0 );
				break;
			case 'this_year':
				$from = $now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0 );
				$to   = $now->setDate( (int) $now->format( 'Y' ) + 1, 1, 1 )->setTime( 0, 0 );
				break;
			case '12m':
				$from = $now->modify( 'first day of this month' )->setTime( 0, 0 )->modify( '-11 months' );
				$to   = $now->modify( 'first day of next month' )->setTime( 0, 0 );
				break;
			default:
				$from = $now->setTime( 0, 0 )->modify( '-29 days' );
				$to   = $now->setTime( 0, 0 )->modify( '+1 day' );
		}
		$utc = new DateTimeZone( 'UTC' );
		return array( $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Grouped rows of the orders in a range: status, method, currency, month, count, fee, total.
	 *
	 * @param string $from GMT from.
	 * @param string $to   GMT to.
	 * @return array<int,array>
	 */
	public static function rows( $from, $to ) {
		$key  = 'wdob_stats_' . md5( $from . '|' . $to . '|' . (int) self::hpos() );
		$rows = get_transient( $key );
		if ( is_array( $rows ) ) {
			return $rows;
		}
		global $wpdb;
		if ( self::hpos() ) {
			$orders = $wpdb->prefix . 'wc_orders';
			$meta   = $wpdb->prefix . 'wc_orders_meta';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT o.status AS status, o.payment_method AS method, o.currency AS currency, SUBSTR(o.date_created_gmt, 1, 7) AS ym, COUNT(*) AS n, SUM(o.total_amount) AS total, SUM(f.meta_value) AS fee FROM %i o LEFT JOIN %i f ON f.order_id = o.id AND f.meta_key = '_wdob_fee' WHERE o.type = 'shop_order' AND o.date_created_gmt >= %s AND o.date_created_gmt < %s GROUP BY o.status, o.payment_method, o.currency, SUBSTR(o.date_created_gmt, 1, 7)", $orders, $meta, $from, $to ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.post_status AS status, pm.meta_value AS method, pc.meta_value AS currency, SUBSTR(p.post_date_gmt, 1, 7) AS ym, COUNT(*) AS n, SUM(pt.meta_value) AS total, SUM(pf.meta_value) AS fee FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_payment_method' LEFT JOIN {$wpdb->postmeta} pc ON pc.post_id = p.ID AND pc.meta_key = '_order_currency' LEFT JOIN {$wpdb->postmeta} pt ON pt.post_id = p.ID AND pt.meta_key = '_order_total' LEFT JOIN {$wpdb->postmeta} pf ON pf.post_id = p.ID AND pf.meta_key = '_wdob_fee' WHERE p.post_type = 'shop_order' AND p.post_date_gmt >= %s AND p.post_date_gmt < %s GROUP BY p.post_status, pm.meta_value, pc.meta_value, SUBSTR(p.post_date_gmt, 1, 7)", $from, $to ), ARRAY_A );
		}
		$rows = is_array( $rows ) ? $rows : array();
		set_transient( $key, $rows, 10 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Summary of rows (optionally of one month).
	 *
	 * @param array  $rows  Rows.
	 * @param string $month YYYY-MM or ''.
	 * @return array{orders:int,cod:int,share:float,delivered:int,refused:int,refused_rate:float|null,fees:array<string,float>,cod_value:array<string,float>}
	 */
	public static function summary( array $rows, $month = '' ) {
		$refused_st   = (array) wdob_opt( 'refused_statuses', array() );
		$delivered_st = (array) wdob_opt( 'delivered_statuses', array() );
		$no_fee       = array_merge( $refused_st, array( 'wc-cancelled', 'wc-refunded' ) );
		$sum          = array(
			'orders'       => 0,
			'cod'          => 0,
			'share'        => 0.0,
			'delivered'    => 0,
			'refused'      => 0,
			'refused_rate' => null,
			'fees'         => array(),
			'cod_value'    => array(),
		);
		foreach ( $rows as $row ) {
			if ( '' !== $month && $row['ym'] !== $month ) {
				continue;
			}
			$status = (string) $row['status'];
			if ( in_array( $status, self::SKIP, true ) ) {
				continue;
			}
			$n               = (int) $row['n'];
			$sum['orders']  += $n;
			if ( 'cod' !== $row['method'] ) {
				continue;
			}
			$cur         = $row['currency'] ? (string) $row['currency'] : get_woocommerce_currency();
			$sum['cod'] += $n;
			if ( in_array( $status, $refused_st, true ) ) {
				$sum['refused'] += $n;
			} elseif ( in_array( $status, $delivered_st, true ) ) {
				$sum['delivered'] += $n;
			}
			if ( ! in_array( $status, $no_fee, true ) ) {
				$sum['fees'][ $cur ]      = ( $sum['fees'][ $cur ] ?? 0.0 ) + (float) $row['fee'];
				$sum['cod_value'][ $cur ] = ( $sum['cod_value'][ $cur ] ?? 0.0 ) + (float) $row['total'];
			}
		}
		$sum['share'] = $sum['orders'] ? 100 * $sum['cod'] / $sum['orders'] : 0.0;
		$done         = $sum['delivered'] + $sum['refused'];
		if ( $done ) {
			$sum['refused_rate'] = 100 * $sum['refused'] / $done;
		}
		return $sum;
	}

	/**
	 * Checkout attempts that were not allowed (from the decision log).
	 *
	 * @param string $from GMT from.
	 * @param string $to   GMT to.
	 */
	public static function refused_attempts( $from, $to ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wdob_log WHERE available = 0 AND details LIKE %s AND created >= %s AND created < %s", '%' . $wpdb->esc_like( '"final":true' ) . '%', $from, $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Amounts by currency as text.
	 *
	 * @param array<string,float> $amounts Amounts.
	 */
	public static function money( array $amounts ) {
		$amounts = array_filter(
			$amounts,
			static function ( $v ) {
				return abs( $v ) >= 0.005;
			}
		);
		if ( ! $amounts ) {
			return wdob_plain_price( 0 );
		}
		$out = array();
		foreach ( $amounts as $cur => $amount ) {
			$out[] = wdob_plain_price( $amount, array( 'currency' => $cur ) );
		}
		return implode( ' · ', $out );
	}

	/**
	 * Are orders stored in the HPOS tables?
	 */
	private static function hpos() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}
}
