<?php
/**
 * Decision engine: is cash on delivery available, what fee and verification apply.
 *
 * Order of evaluation:
 * 1. block list (e-mail, phone, postcode), products with cash on delivery off
 * 2. shipping methods with cash on delivery off, restriction rules – the first matching rule hides COD
 * 3. delivery history – hide or verify the e-mail
 * 4. fee rules – the first matching rule sets the fee
 * 5. verification rules
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Engine.
 */
class WDOB_Engine {

	/**
	 * Decisions of this request by context hash.
	 *
	 * @var array<string,array>
	 */
	private static $cache = array();

	/**
	 * Decision for a context.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @return array{available:bool,source:string,message:string,fee:array|null,verify:bool,verified:bool}
	 */
	public static function decide( WDOB_Context $ctx ) {
		$key = $ctx->hash();
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$s = WDOB_Settings::all();
		$d = array(
			'available' => true,
			'source'    => '',
			'message'   => '',
			'fee'       => null,
			'verify'    => false,
			'verified'  => false,
		);

		if ( ! empty( $s['enabled'] ) ) {
			self::evaluate( $ctx, $s, $d );
		}

		$d                   = apply_filters( 'wdob_decision', $d, $ctx );
		self::$cache[ $key ] = $d;
		return $d;
	}

	/**
	 * Forget cached decisions (after the cart changed).
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Fill the decision.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @param array        $s   Settings.
	 * @param array        $d   Decision (by reference).
	 */
	private static function evaluate( WDOB_Context $ctx, array $s, array &$d ) {
		$generic = __( 'Cash on delivery is not available for this order. Please choose another payment method.', '5pixel-cod-for-woocommerce' );

		// 1. Block list.
		if ( self::blocked( $ctx, $s ) ) {
			$d['available'] = false;
			$d['source']    = 'blocklist';
			$d['message']   = wdob_text( 'block_message', $s['block_message'], $generic );
			return;
		}

		// Products with cash on delivery off.
		if ( WDOB_Product::off_in( $ctx ) ) {
			$d['available'] = false;
			$d['source']    = 'product';
			$d['message']   = wdob_text( 'product_message', $s['product_message'], __( 'Cash on delivery is not available for some products in your cart. Please choose another payment method.', '5pixel-cod-for-woocommerce' ) );
			return;
		}

		// 2. Shipping methods with cash on delivery off (Fees tab → by shipping method).
		$ship = self::shipping_rows( $ctx, $s );
		foreach ( $ship as $row ) {
			if ( empty( $row['on'] ) ) {
				$d['available'] = false;
				$d['source']    = 'shipping';
				$d['message']   = wdob_text( 'reason_text', $s['reason_text'], $generic );
				return;
			}
		}

		// Restrictions.
		foreach ( (array) $s['restrict_rules'] as $rule ) {
			if ( empty( $rule['on'] ) || ! WDOB_Conditions::match_all( (array) $rule['conds'], $ctx ) ) {
				continue;
			}
			$d['available'] = false;
			$d['source']    = 'rule:' . $rule['id'];
			$d['message']   = wdob_text( 'restrict_message_' . $rule['id'], $rule['message'] ?? '', wdob_text( 'reason_text', $s['reason_text'], $generic ) );
			return;
		}

		// 3. Delivery history.
		$history_action = WDOB_History::action( $ctx );
		if ( 'hide' === $history_action ) {
			$d['available'] = false;
			$d['source']    = 'history';
			$d['message']   = wdob_text( 'block_message', $s['block_message'], $generic );
			return;
		}

		// 4. Fee: the amount of the shipping method, otherwise the first matching rule.
		$ship_fee = null;
		foreach ( $ship as $row ) {
			if ( '' !== $row['amount'] ) {
				$ship_fee = max( (float) $ship_fee, (float) $row['amount'] );
			}
		}
		if ( null !== $ship_fee ) {
			$free = (string) $s['ship_free_from'];
			$paid = $ctx->subtotal + $ctx->subtotal_tax - ( ! empty( $s['free_after_fees'] ) ? $ctx->discount_fees : 0.0 );
			if ( '' !== $free && $paid >= WDOB_Compat::convert( (float) $free, $ctx->currency ) - 1e-9 ) {
				$ship_fee = 0.0;
			}
			$d['fee'] = self::fee(
				array(
					'id'        => 'shipping',
					'type'      => 'fixed',
					'amount'    => (string) $ship_fee,
					'amounts'   => array(),
					'percent'   => '',
					'base'      => 'subtotal',
					'min'       => '',
					'max'       => '',
					'label'     => $s['ship_label'],
					'taxable'   => $s['ship_taxable'],
					'tax_class' => '',
				),
				$ctx,
				$s
			);
		}
		foreach ( null === $ship_fee ? (array) $s['fee_rules'] : array() as $rule ) {
			if ( empty( $rule['on'] ) || ! WDOB_Conditions::match_all( (array) $rule['conds'], $ctx ) ) {
				continue;
			}
			$d['fee'] = self::fee( $rule, $ctx, $s );
			break;
		}

		// 5. E-mail verification.
		$verify = 'verify' === $history_action;
		if ( ! $verify && ! empty( $s['verify_on'] ) ) {
			foreach ( (array) $s['verify_rules'] as $rule ) {
				if ( ! empty( $rule['on'] ) && WDOB_Conditions::match_all( (array) $rule['conds'], $ctx ) ) {
					$verify = true;
					break;
				}
			}
		}
		if ( $verify ) {
			if ( $ctx->email && WDOB_Verify::is_verified( $ctx->email ) ) {
				$d['verified'] = true;
			} else {
				$d['verify'] = true;
			}
		}
	}

	/**
	 * Block list match.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @param array        $s   Settings.
	 */
	public static function blocked( WDOB_Context $ctx, array $s ) {
		if ( $ctx->email && $s['block_emails'] ) {
			if ( WDOB_Conditions::match(
				array(
					'type' => 'email',
					'op'   => 'in',
					'text' => $s['block_emails'],
				),
				$ctx
			) ) {
				return true;
			}
		}
		if ( $ctx->phone && $s['block_phones'] ) {
			$phone = wdob_normalize_phone( $ctx->phone );
			if ( '' !== $phone && in_array( $phone, array_map( 'wdob_normalize_phone', wdob_lines( $s['block_phones'], true ) ), true ) ) {
				return true;
			}
		}
		if ( $ctx->postcode && $s['block_postcodes'] && WDOB_Conditions::postcode_matches( $ctx->postcode, wdob_lines( $s['block_postcodes'], true ) ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Rows of the shipping table for the chosen shipping methods.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @param array        $s   Settings.
	 * @return array<int,array{on:int,amount:string}>
	 */
	private static function shipping_rows( WDOB_Context $ctx, array $s ) {
		$table = (array) $s['ship_fees'];
		$rows  = array();
		if ( ! $table ) {
			return $rows;
		}
		foreach ( $ctx->methods as $rate ) {
			$parts = explode( ':', (string) $rate );
			$key   = $parts[0] . ':' . ( $parts[1] ?? '0' );
			if ( isset( $table[ $key ] ) && is_array( $table[ $key ] ) ) {
				$rows[] = array(
					'on'     => empty( $table[ $key ]['on'] ) ? 0 : 1,
					'amount' => (string) ( $table[ $key ]['amount'] ?? '' ),
				);
			}
		}
		return $rows;
	}

	/**
	 * Fee of a matching rule.
	 *
	 * @param array        $rule Fee rule.
	 * @param WDOB_Context $ctx  Context.
	 * @param array        $s    Settings.
	 * @return array{amount:float,gross:float,tax:float,label:string,taxable:bool,tax_class:string,rule:string}
	 */
	public static function fee( array $rule, WDOB_Context $ctx, array $s ) {
		$currency = $ctx->currency ? $ctx->currency : get_woocommerce_currency();
		$fixed    = 0.0;
		if ( in_array( $rule['type'], array( 'fixed', 'both' ), true ) ) {
			if ( isset( $rule['amounts'][ $currency ] ) && '' !== $rule['amounts'][ $currency ] ) {
				$fixed = (float) $rule['amounts'][ $currency ];
			} else {
				$fixed = WDOB_Compat::convert( (float) $rule['amount'], $currency );
			}
		}

		$percent = 0.0;
		if ( in_array( $rule['type'], array( 'percent', 'both' ), true ) && '' !== $rule['percent'] ) {
			$base = $ctx->subtotal;
			switch ( $rule['base'] ) {
				case 'subtotal_tax':
					$base += $ctx->subtotal_tax;
					break;
				case 'subtotal_shipping':
					$base += $ctx->shipping;
					break;
				case 'subtotal_tax_shipping':
					$base += $ctx->subtotal_tax + $ctx->shipping + $ctx->shipping_tax;
					break;
			}
			$percent = $base * (float) $rule['percent'] / 100;
		}

		// Extra amount per weight unit or per item, e.g. 0.50 for every started kg over 5 kg.
		$per_unit = 0.0;
		$unit     = $rule['unit'] ?? '';
		if ( in_array( $unit, array( 'weight', 'qty' ), true ) && '' !== ( $rule['unit_amount'] ?? '' ) ) {
			$units    = 'qty' === $unit ? (float) $ctx->quantity() : $ctx->known_weight();
			$units    = max( 0.0, $units - (float) ( $rule['unit_from'] ?? 0 ) );
			$per_unit = ceil( round( $units, 6 ) ) * WDOB_Compat::convert( (float) $rule['unit_amount'], $currency );
		}

		$value = $fixed + $percent + $per_unit;
		if ( '' !== $rule['min'] ) {
			$value = max( $value, WDOB_Compat::convert( (float) $rule['min'], $currency ) );
		}
		if ( '' !== $rule['max'] ) {
			$value = min( $value, WDOB_Compat::convert( (float) $rule['max'], $currency ) );
		}
		$value = self::round_up( max( 0.0, $value ), $s['fee_rounding'] );

		$taxable   = ! empty( $rule['taxable'] ) && wc_tax_enabled();
		$tax_class = (string) $rule['tax_class'];
		$incl      = 'yes' === $s['fee_incl_tax'] || ( 'store' === $s['fee_incl_tax'] && wc_prices_include_tax() );
		$net       = $value;
		$tax       = 0.0;
		if ( $taxable && $value > 0 ) {
			$rates = self::tax_rates( $ctx, $tax_class );
			if ( $incl ) {
				$tax = array_sum( WC_Tax::calc_tax( $value, $rates, true ) );
				$net = $value - $tax;
			} else {
				$tax = array_sum( WC_Tax::calc_tax( $value, $rates, false ) );
			}
		}

		return array(
			'amount'    => (float) wc_format_decimal( $net, wc_get_price_decimals() + 2 ),
			'gross'     => (float) wc_format_decimal( $net + $tax, wc_get_price_decimals() ),
			'tax'       => (float) $tax,
			'label'     => wdob_text( 'shipping' === $rule['id'] ? 'ship_label' : 'fee_label_' . $rule['id'], $rule['label'] ?? '', __( 'Cash on delivery fee', '5pixel-cod-for-woocommerce' ) ),
			'taxable'   => $taxable,
			'tax_class' => $tax_class,
			'rule'      => (string) $rule['id'],
		);
	}

	/**
	 * Round up to a step.
	 *
	 * @param float  $value Amount.
	 * @param string $step  none or step.
	 */
	private static function round_up( $value, $step ) {
		if ( 'none' === $step || ! is_numeric( $step ) || (float) $step <= 0 ) {
			return round( $value, wc_get_price_decimals() );
		}
		$step = (float) $step;
		return round( ceil( round( $value / $step, 6 ) ) * $step, 2 );
	}

	/**
	 * Tax rates for the fee.
	 *
	 * @param WDOB_Context $ctx       Context.
	 * @param string       $tax_class Tax class.
	 * @return array
	 */
	private static function tax_rates( WDOB_Context $ctx, $tax_class ) {
		if ( 'cart' === $ctx->source && WC()->customer ) {
			return WC_Tax::get_rates( $tax_class, WC()->customer );
		}
		return WC_Tax::find_rates(
			array(
				'country'   => (string) $ctx->country,
				'state'     => (string) $ctx->state,
				'postcode'  => (string) $ctx->postcode,
				'city'      => (string) $ctx->city,
				'tax_class' => $tax_class,
			)
		);
	}
}
