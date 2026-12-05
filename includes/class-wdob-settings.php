<?php
/**
 * Settings: defaults, reading and sanitising.
 *
 * Everything lives in one option `wdob_settings`.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class WDOB_Settings {

	const OPTION = 'wdob_settings';

	/**
	 * Request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'enabled'              => 1,
			'hide_mode'            => 'hide',
			'reason_text'          => '',
			'show_fee_title'       => 1,
			'fee_rounding'         => 'none',
			'fee_incl_tax'         => 'store',
			'convert_currency'     => 1,
			// Rules.
			'restrict_rules'       => array(),
			'fee_rules'            => array(),
			// Cash on delivery by shipping method.
			'ship_fees'            => array(),
			'ship_free_from'       => '',
			'free_after_fees'      => 0,
			'admin_recalc'         => 1,
			'ship_label'           => '',
			'ship_taxable'         => 1,
			// E-mail verification.
			'verify_on'            => 0,
			'verify_rules'         => array(),
			'verify_remember'      => 180,
			'verify_expiry'        => 15,
			'verify_bind'          => 'account',
			// Delivery history.
			'history_on'           => 1,
			'refused_statuses'     => array( 'wc-wdob-refused' ),
			'delivered_statuses'   => array( 'wc-completed' ),
			'history_threshold'    => 2,
			'history_address'      => 1,
			'refused_restock'      => 1,
			'auto_refused_from'    => array(),
			'history_action'       => 'hide',
			'allow_rate'           => '',
			'allow_streak'         => '',
			'block_emails'         => '',
			'block_phones'         => '',
			'block_postcodes'      => '',
			'block_message'        => '',
			'notify_blocked'       => 0,
			'notify_email'         => '',
			'product_message'      => '',
			// Decision log.
			'log_on'               => 1,
			'log_days'             => 30,
			// Uninstall.
			'delete_data'          => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Forget the request cache (after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Save a partial set of settings (only the keys given are replaced).
	 *
	 * @param array $values Sanitised values.
	 */
	public static function update( array $values ) {
		$all = self::all();
		foreach ( $values as $key => $value ) {
			if ( array_key_exists( $key, self::defaults() ) ) {
				$all[ $key ] = $value;
			}
		}
		update_option( self::OPTION, $all, true );
		self::flush();
		do_action( 'wdob_settings_saved', $all );
	}

	/**
	 * Sanitise one field by key.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value (unslashed).
	 * @return mixed
	 */
	public static function sanitize_field( $key, $value ) {
		switch ( $key ) {
			case 'enabled':
			case 'show_fee_title':
			case 'convert_currency':
			case 'verify_on':
			case 'history_on':
			case 'log_on':
			case 'notify_blocked':
			case 'ship_taxable':
			case 'free_after_fees':
			case 'admin_recalc':
			case 'history_address':
			case 'refused_restock':
			case 'delete_data':
				return empty( $value ) ? 0 : 1;

			case 'hide_mode':
				return in_array( $value, array( 'hide', 'notice' ), true ) ? $value : 'hide';
			case 'fee_rounding':
				return in_array( $value, array( 'none', '0.05', '0.1', '0.5', '1', '5', '10' ), true ) ? $value : 'none';
			case 'fee_incl_tax':
				return in_array( $value, array( 'store', 'yes', 'no' ), true ) ? $value : 'store';
			case 'verify_bind':
				return in_array( $value, array( 'email', 'browser', 'account' ), true ) ? $value : 'account';
			case 'history_action':
				return in_array( $value, array( 'hide', 'verify' ), true ) ? $value : 'hide';

			case 'reason_text':
			case 'block_message':
			case 'product_message':
			case 'ship_label':
				return sanitize_text_field( (string) $value );

			case 'block_emails':
			case 'block_phones':
			case 'block_postcodes':
				return implode( "\n", array_map( 'sanitize_text_field', wdob_lines( (string) $value, true ) ) );

			case 'notify_email':
				$emails = array_filter( array_map( 'sanitize_email', wdob_lines( (string) $value, true ) ), 'is_email' );
				return implode( ', ', array_slice( array_values( array_unique( $emails ) ), 0, 5 ) );

			case 'ship_free_from':
				$n = wdob_number( $value );
				return '' === $n ? '' : (string) max( 0, (float) $n );

			case 'ship_fees':
				return self::sanitize_ship_fees( $value );

			case 'allow_rate':
			case 'allow_streak':
				$n = wdob_number( $value );
				return '' === $n ? '' : (string) max( 0, (float) $n );

			case 'history_threshold':
			case 'verify_remember':
			case 'verify_expiry':
			case 'log_days':
				return max( 0, absint( $value ) );

			case 'refused_statuses':
			case 'delivered_statuses':
			case 'auto_refused_from':
				$statuses = array_keys( wc_get_order_statuses() );
				$statuses[] = 'wc-wdob-refused';
				return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), $statuses ) );

			case 'restrict_rules':
			case 'fee_rules':
			case 'verify_rules':
				return self::sanitize_rules( substr( $key, 0, -6 ), $value );
		}
		return null;
	}

	/**
	 * Sanitise the table of shipping methods: { "flat_rate:3": { on: 0|1, amount: "1.5" } }.
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	public static function sanitize_ship_fees( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $value, 0, 300, true ) as $key => $row ) {
			$key = strtolower( (string) $key );
			if ( ! preg_match( '/^[a-z0-9_-]{1,60}:\d{1,9}$/', $key ) || ! is_array( $row ) ) {
				continue;
			}
			$amount = wdob_number( $row['amount'] ?? '' );
			$on     = empty( $row['on'] ) ? 0 : 1;
			if ( $on && '' === $amount ) {
				continue; // Default state, nothing to keep.
			}
			$out[ $key ] = array(
				'on'     => $on,
				'amount' => '' === $amount ? '' : (string) max( 0, (float) $amount ),
			);
		}
		return $out;
	}

	/**
	 * Sanitise a list of rules.
	 *
	 * @param string       $kind  restrict|fee|verify.
	 * @param array|string $rules Rules or their JSON.
	 * @return array
	 */
	public static function sanitize_rules( $kind, $rules ) {
		if ( is_string( $rules ) ) {
			$rules = json_decode( $rules, true );
		}
		if ( ! is_array( $rules ) ) {
			return array();
		}
		$out  = array();
		$seen = array();
		foreach ( array_slice( array_values( $rules ), 0, 100 ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$id = isset( $rule['id'] ) ? sanitize_key( $rule['id'] ) : '';
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = 'r' . strtolower( wp_generate_password( 8, false, false ) );
			}
			$seen[ $id ] = true;
			$clean       = array(
				'id'    => $id,
				'name'  => isset( $rule['name'] ) ? sanitize_text_field( $rule['name'] ) : '',
				'on'    => empty( $rule['on'] ) ? 0 : 1,
				'conds' => WDOB_Conditions::sanitize_list( isset( $rule['conds'] ) ? $rule['conds'] : array() ),
			);
			switch ( $kind ) {
				case 'restrict':
					$clean['message'] = isset( $rule['message'] ) ? sanitize_text_field( $rule['message'] ) : '';
					break;
				case 'fee':
					$clean['type']      = isset( $rule['type'] ) && in_array( $rule['type'], array( 'fixed', 'percent', 'both' ), true ) ? $rule['type'] : 'fixed';
					$clean['amount']    = wdob_number( $rule['amount'] ?? '' );
					$clean['percent']   = wdob_number( $rule['percent'] ?? '' );
					$clean['base']      = isset( $rule['base'] ) && in_array( $rule['base'], array( 'subtotal', 'subtotal_tax', 'subtotal_shipping', 'subtotal_tax_shipping' ), true ) ? $rule['base'] : 'subtotal';
					$clean['min']       = wdob_number( $rule['min'] ?? '' );
					$clean['max']       = wdob_number( $rule['max'] ?? '' );
					$clean['label']     = isset( $rule['label'] ) ? sanitize_text_field( $rule['label'] ) : '';
					$clean['taxable']   = empty( $rule['taxable'] ) ? 0 : 1;
					$clean['tax_class'] = isset( $rule['tax_class'] ) ? sanitize_title( $rule['tax_class'] ) : '';
					$clean['unit']        = isset( $rule['unit'] ) && in_array( $rule['unit'], array( 'weight', 'qty' ), true ) ? $rule['unit'] : '';
					$clean['unit_amount'] = wdob_number( $rule['unit_amount'] ?? '' );
					$clean['unit_from']   = wdob_number( $rule['unit_from'] ?? '' );
					if ( '' !== $clean['unit_from'] ) {
						$clean['unit_from'] = (string) max( 0, (float) $clean['unit_from'] );
					}
					$clean['amounts']   = array();
					if ( ! empty( $rule['amounts'] ) && is_array( $rule['amounts'] ) ) {
						foreach ( $rule['amounts'] as $cur => $val ) {
							$cur = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $cur ) );
							$val = wdob_number( $val );
							if ( 3 === strlen( $cur ) && '' !== $val ) {
								$clean['amounts'][ $cur ] = $val;
							}
						}
					}
					break;
			}
			$out[] = $clean;
		}
		return $out;
	}
}
