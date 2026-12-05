<?php
/**
 * Settings export/import and the import from Smart COD for WooCommerce.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Import.
 */
class WDOB_Import {

	/**
	 * Settings for export.
	 *
	 * @return array
	 */
	public static function export() {
		return array(
			'plugin'   => WDOB_SLUG,
			'version'  => WDOB_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => array_intersect_key( WDOB_Settings::all(), WDOB_Settings::defaults() ),
		);
	}

	/**
	 * Import a JSON export.
	 *
	 * @param string $json JSON.
	 * @return int Number of imported settings.
	 */
	public static function import_json( $json ) {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || empty( $data['settings'] ) || ! is_array( $data['settings'] ) || ( $data['plugin'] ?? '' ) !== WDOB_SLUG ) {
			return 0;
		}
		$values = array();
		foreach ( $data['settings'] as $key => $value ) {
			if ( ! array_key_exists( $key, WDOB_Settings::defaults() ) ) {
				continue;
			}
			$clean = WDOB_Settings::sanitize_field( $key, $value );
			if ( null !== $clean ) {
				$values[ $key ] = $clean;
			}
		}
		if ( $values ) {
			WDOB_Settings::update( $values );
		}
		return count( $values );
	}

	/**
	 * Convert Smart COD settings (stored in woocommerce_cod_settings) to rules.
	 *
	 * Smart COD: restriction_settings = JSON { key: 1 (only allow) | 0 (exclude) }, values in the same option.
	 *
	 * @return array{restrict:int,fee:int}|null
	 */
	public static function from_smart_cod() {
		$cod = get_option( 'woocommerce_cod_settings', array() );
		if ( ! is_array( $cod ) || ( ! isset( $cod['restriction_settings'] ) && ! isset( $cod['extra_fee'] ) ) ) {
			return null;
		}
		$modes = isset( $cod['restriction_settings'] ) ? json_decode( (string) $cod['restriction_settings'], true ) : array();
		$modes = is_array( $modes ) ? $modes : array();
		$fees  = isset( $cod['fee_settings'] ) ? json_decode( (string) $cod['fee_settings'], true ) : array();
		$fees  = is_array( $fees ) ? $fees : array();
		$msg   = '';
		if ( isset( $cod['cod_unavailable_message'] ) ) {
			$msg = is_array( $cod['cod_unavailable_message'] ) ? (string) ( $cod['cod_unavailable_message']['generic'] ?? '' ) : (string) $cod['cod_unavailable_message'];
		}

		$restrict = array();
		$add      = static function ( $name, array $cond ) use ( &$restrict, $msg ) {
			$restrict[] = array(
				'name'    => $name,
				'on'      => 1,
				'conds'   => array( $cond ),
				'message' => $msg,
			);
		};
		$has = static function ( $key ) use ( $cod ) {
			return isset( $cod[ $key ] ) && '' !== $cod[ $key ] && array() !== $cod[ $key ];
		};
		// Smart COD default mode is 0 = exclude.
		$allow = static function ( $key ) use ( $modes ) {
			return isset( $modes[ $key ] ) && 1 === (int) $modes[ $key ];
		};
		$label = 'Smart COD – ';

		if ( $has( 'country_restrictions' ) ) {
			$add(
				$label . __( 'Country', '5pixel-cod-for-woocommerce' ),
				array(
					'type'   => 'country',
					'op'     => $allow( 'country_restrictions' ) ? 'not_in' : 'in',
					'values' => array_values( (array) $cod['country_restrictions'] ),
				)
			);
		}
		if ( $has( 'state_restrictions' ) ) {
			$add(
				$label . __( 'State / region', '5pixel-cod-for-woocommerce' ),
				array(
					'type'   => 'state',
					'op'     => $allow( 'state_restrictions' ) ? 'not_in' : 'in',
					'values' => array_map(
						static function ( $v ) {
							return preg_replace( '/_/', ':', (string) $v, 1 );
						},
						array_values( (array) $cod['state_restrictions'] )
					),
				)
			);
		}
		if ( $has( 'restrict_postals' ) ) {
			$add(
				$label . __( 'Postcode', '5pixel-cod-for-woocommerce' ),
				array(
					'type' => 'postcode',
					'op'   => $allow( 'restrict_postals' ) ? 'not_in' : 'in',
					'text' => implode( "\n", wdob_lines( (string) $cod['restrict_postals'], true ) ),
				)
			);
		}
		if ( $has( 'city_restrictions' ) ) {
			$add(
				$label . __( 'City', '5pixel-cod-for-woocommerce' ),
				array(
					'type' => 'city',
					'op'   => $allow( 'city_restrictions' ) ? 'not_in' : 'in',
					'text' => implode( "\n", wdob_lines( (string) $cod['city_restrictions'], true ) ),
				)
			);
		}
		if ( $has( 'shipping_zone_restrictions' ) ) {
			$add(
				$label . __( 'Shipping zone', '5pixel-cod-for-woocommerce' ),
				array(
					'type'   => 'shipping_zone',
					'op'     => $allow( 'shipping_zone_restrictions' ) ? 'not_in' : 'in',
					'values' => array_map( 'strval', array_values( (array) $cod['shipping_zone_restrictions'] ) ),
				)
			);
		}
		if ( $has( 'shipping_zone_method_restriction' ) ) {
			// Smart COD stores "zoneId_instanceId"; we match the rate "method:instance".
			$values = array();
			foreach ( (array) $cod['shipping_zone_method_restriction'] as $pair ) {
				$parts = explode( '_', (string) $pair, 2 );
				if ( 2 === count( $parts ) ) {
					$instance = WC_Shipping_Zones::get_shipping_method( (int) $parts[1] );
					if ( $instance ) {
						$values[] = $instance->id . ':' . (int) $parts[1];
					}
				}
			}
			if ( $values ) {
				$add(
					$label . __( 'Shipping method', '5pixel-cod-for-woocommerce' ),
					array(
						'type'   => 'shipping_method',
						'op'     => $allow( 'shipping_zone_method_restriction' ) ? 'not_in' : 'in',
						'values' => $values,
					)
				);
			}
		}
		foreach ( array(
			'product_restriction'        => array( 'product', __( 'Product', '5pixel-cod-for-woocommerce' ) ),
			'category_restriction'       => array( 'category', __( 'Product category', '5pixel-cod-for-woocommerce' ) ),
			'shipping_class_restriction' => array( 'shipping_class', __( 'Shipping class', '5pixel-cod-for-woocommerce' ) ),
		) as $key => $map ) {
			if ( ! $has( $key ) ) {
				continue;
			}
			$all = isset( $cod[ $key . '_mode' ] ) && 'all_products' === $cod[ $key . '_mode' ];
			if ( $allow( $key ) ) {
				// Only allowed for: one product in the list (any) / all products in the list (all).
				$op = $all ? 'not_all' : 'none';
			} else {
				$op = $all ? 'all' : 'any';
			}
			$add(
				$label . $map[1],
				array(
					'type'   => $map[0],
					'op'     => $op,
					'values' => array_map( 'strval', array_values( (array) $cod[ $key ] ) ),
				)
			);
		}
		if ( $has( 'user_role_restriction' ) ) {
			$add(
				$label . __( 'User role', '5pixel-cod-for-woocommerce' ),
				array(
					'type'   => 'role',
					'op'     => $allow( 'role_restriction' ) ? 'not_in' : 'in',
					'values' => array_values( (array) $cod['user_role_restriction'] ),
				)
			);
		}

		$fee_rules = array();
		$fee_label = isset( $cod['extra_fee_label'] ) ? sanitize_text_field( (string) $cod['extra_fee_label'] ) : '';
		$taxable   = isset( $cod['extra_fee_tax'] ) && 'enable' === $cod['extra_fee_tax'] ? 1 : 0;
		if ( isset( $cod['method_different_charge_local_pickup'] ) && is_numeric( $cod['method_different_charge_local_pickup'] ) ) {
			$pct         = isset( $fees['method_different_charge_local_pickup'] ) && 'percentage' === $fees['method_different_charge_local_pickup'];
			$fee_rules[] = array(
				'name'    => $label . __( 'Local pickup', '5pixel-cod-for-woocommerce' ),
				'on'      => 1,
				'conds'   => array(
					array(
						'type'   => 'shipping_method',
						'op'     => 'in',
						'values' => array( 'type:local_pickup', 'type:pickup_location' ),
					),
				),
				'type'    => $pct ? 'percent' : 'fixed',
				'amount'  => $pct ? '' : (string) $cod['method_different_charge_local_pickup'],
				'percent' => $pct ? (string) $cod['method_different_charge_local_pickup'] : '',
				'base'    => 'subtotal_tax_shipping',
				'label'   => $fee_label,
				'taxable' => $taxable,
			);
		}
		if ( isset( $cod['extra_fee'] ) && is_numeric( $cod['extra_fee'] ) ) {
			$pct         = isset( $fees['extra_fee'] ) && 'percentage' === $fees['extra_fee'];
			$fee_rules[] = array(
				'name'    => $label . __( 'Fee', '5pixel-cod-for-woocommerce' ),
				'on'      => 1,
				'conds'   => array(),
				'type'    => $pct ? 'percent' : 'fixed',
				'amount'  => $pct ? '' : (string) $cod['extra_fee'],
				'percent' => $pct ? (string) $cod['extra_fee'] : '',
				'base'    => 'subtotal_tax_shipping',
				'label'   => $fee_label,
				'taxable' => $taxable,
			);
		}

		$s = WDOB_Settings::all();
		WDOB_Settings::update(
			array(
				'restrict_rules' => WDOB_Settings::sanitize_rules( 'restrict', array_merge( (array) $s['restrict_rules'], $restrict ) ),
				'fee_rules'      => WDOB_Settings::sanitize_rules( 'fee', array_merge( (array) $s['fee_rules'], $fee_rules ) ),
				'fee_rounding'   => isset( $cod['percentage_rounding'] ) && 'round_up' === $cod['percentage_rounding'] && $fee_rules && 'percent' === end( $fee_rules )['type'] ? '1' : $s['fee_rounding'],
			)
		);
		delete_option( 'wdob_import_offer' );
		update_option( 'wdob_import_done', 1, false );

		return array(
			'restrict' => count( $restrict ),
			'fee'      => count( $fee_rules ),
		);
	}
}
