<?php
/**
 * Compatibility with other plugins: currencies, languages, string translation,
 * subscriptions, bookings, vouchers, vendors and cache plugins.
 *
 * Every integration is optional and only runs when the other plugin is active.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compat.
 */
class WDOB_Compat {

	/**
	 * Hooks.
	 */
	public static function init() {
		// Cache and optimisation plugins: never delay or combine the checkout scripts.
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'js_exclusions' ) );
		add_filter( 'rocket_exclude_defer_js', array( __CLASS__, 'js_exclusions' ) );
		add_filter( 'rocket_exclude_js', array( __CLASS__, 'js_exclusions' ) );
		add_filter( 'litespeed_optm_js_defer_exc', array( __CLASS__, 'js_exclusions' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( __CLASS__, 'js_exclusions' ) );
		add_filter( 'litespeed_optm_gm_js_exc', array( __CLASS__, 'js_exclusions' ) );

		// Translatable texts of the settings (Polylang, WPML).
		add_action( 'admin_init', array( __CLASS__, 'register_strings' ) );
		add_action( 'wdob_settings_saved', array( __CLASS__, 'register_strings' ) );
	}

	/**
	 * Script paths excluded from delaying/combining.
	 *
	 * @param mixed $list Existing exclusions.
	 * @return array
	 */
	public static function js_exclusions( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = '5pixel-cod-for-woocommerce/assets/js/';
		return $list;
	}

	/* ------------------------------------------------------------------ */
	/* Currencies                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Store (base) currency.
	 */
	public static function base_currency() {
		return (string) get_option( 'woocommerce_currency', 'EUR' );
	}

	/**
	 * Convert an amount from the store currency to another currency
	 * using the active multi-currency plugin.
	 *
	 * @param float  $amount   Amount in the store currency.
	 * @param string $currency Target currency ('' = current).
	 * @return float
	 */
	public static function convert( $amount, $currency = '' ) {
		$amount   = (float) $amount;
		$base     = self::base_currency();
		$currency = $currency ? $currency : get_woocommerce_currency();
		if ( ! $amount || $currency === $base || ! wdob_opt( 'convert_currency', 1 ) ) {
			return $amount;
		}

		$custom = apply_filters( 'wdob_convert_amount', null, $amount, $base, $currency );
		if ( null !== $custom ) {
			return (float) $custom;
		}

		// WC Polylang Multi-Currency (5pixel).
		if ( function_exists( 'wcpllc_convert' ) ) {
			return (float) wcpllc_convert( $amount, $base, $currency );
		}
		// WPML WooCommerce Multilingual & Multicurrency.
		if ( defined( 'WCML_VERSION' ) && has_filter( 'wcml_raw_price_amount' ) ) {
			return (float) apply_filters( 'wcml_raw_price_amount', $amount, $currency ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
		}
		// FOX / WOOCS.
		global $WOOCS; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		if ( is_object( $WOOCS ) && method_exists( $WOOCS, 'woocs_exchange_value' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
			return (float) $WOOCS->woocs_exchange_value( $amount ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		}
		// CURCY – Multi Currency for WooCommerce.
		if ( function_exists( 'wmc_get_price' ) ) {
			return (float) wmc_get_price( $amount, $currency );
		}
		// Aelia Currency Switcher.
		if ( has_filter( 'wc_aelia_cs_convert' ) ) {
			return (float) apply_filters( 'wc_aelia_cs_convert', $amount, $base, $currency ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
		}
		// Price Based on Country.
		if ( function_exists( 'wcpbc_the_zone' ) && wcpbc_the_zone() && method_exists( wcpbc_the_zone(), 'get_exchange_rate_price' ) ) {
			return (float) wcpbc_the_zone()->get_exchange_rate_price( $amount );
		}
		return $amount;
	}

	/**
	 * Currencies the store sells in (for per-currency fees in the admin).
	 *
	 * @return string[]
	 */
	public static function currencies() {
		$list = array( self::base_currency() );
		if ( function_exists( 'wcpllc_extra_currencies' ) ) {
			$list = array_merge( $list, (array) wcpllc_extra_currencies() );
		}
		if ( defined( 'WCML_VERSION' ) ) {
			$wcml = get_option( '_wcml_settings' );
			if ( ! empty( $wcml['currency_options'] ) && is_array( $wcml['currency_options'] ) ) {
				$list = array_merge( $list, array_keys( $wcml['currency_options'] ) );
			}
		}
		global $WOOCS; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		if ( is_object( $WOOCS ) && method_exists( $WOOCS, 'get_currencies' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
			$list = array_merge( $list, array_keys( (array) $WOOCS->get_currencies() ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		}
		$curcy = get_option( 'woo_multi_currency_params' );
		if ( function_exists( 'wmc_get_price' ) && ! empty( $curcy['currency'] ) && is_array( $curcy['currency'] ) ) {
			$list = array_merge( $list, $curcy['currency'] );
		}
		$aelia = apply_filters( 'wc_aelia_cs_enabled_currencies', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
		if ( is_array( $aelia ) ) {
			$list = array_merge( $list, $aelia );
		}
		$list = array_filter(
			array_map( 'strtoupper', array_map( 'strval', $list ) ),
			static function ( $c ) {
				return (bool) preg_match( '/^[A-Z]{3}$/', $c );
			}
		);
		return array_values( array_unique( apply_filters( 'wdob_currencies', $list ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Languages and strings                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Languages of the website (Polylang, WPML, TranslatePress). Empty = single language.
	 *
	 * @return array<string,string> code => name
	 */
	public static function languages() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
			$names = pll_languages_list( array( 'fields' => 'name' ) );
			if ( is_array( $slugs ) && is_array( $names ) && count( $slugs ) === count( $names ) ) {
				$cache = array_combine( $slugs, $names );
			}
		} elseif ( has_filter( 'wpml_active_languages' ) ) {
			$langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
			foreach ( (array) $langs as $code => $lang ) {
				$cache[ (string) $code ] = isset( $lang['translated_name'] ) ? (string) $lang['translated_name'] : (string) $code;
			}
		} elseif ( class_exists( 'TRP_Translate_Press' ) ) {
			$trp = get_option( 'trp_settings' );
			foreach ( (array) ( $trp['publish-languages'] ?? array() ) as $code ) {
				$cache[ (string) $code ] = (string) $code;
			}
		}
		if ( count( $cache ) < 2 ) {
			$cache = array();
		}
		return $cache;
	}

	/**
	 * Current language code ('' when unknown).
	 */
	public static function current_language() {
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language( 'slug' );
		}
		if ( has_filter( 'wpml_current_language' ) ) {
			return (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
		}
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		if ( ! empty( $TRP_LANGUAGE ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
			return (string) $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		}
		return '';
	}

	/**
	 * Taxonomy of product brands: WooCommerce Brands, Perfect Brands, YITH Brands ('' when none).
	 *
	 * @return string
	 */
	public static function brand_taxonomy() {
		foreach ( (array) apply_filters( 'wdob_brand_taxonomies', array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) ) as $taxonomy ) {
			if ( is_string( $taxonomy ) && taxonomy_exists( $taxonomy ) ) {
				return $taxonomy;
			}
		}
		return '';
	}

	/**
	 * Texts of the settings that customers see, name => value.
	 *
	 * @return array<string,string>
	 */
	public static function strings() {
		$s   = WDOB_Settings::all();
		$out = array(
			'reason_text'     => $s['reason_text'],
			'block_message'   => $s['block_message'],
			'product_message' => $s['product_message'],
			'ship_label'      => $s['ship_label'],
		);
		foreach ( (array) $s['fee_rules'] as $rule ) {
			$out[ 'fee_label_' . $rule['id'] ] = $rule['label'] ?? '';
		}
		foreach ( (array) $s['restrict_rules'] as $rule ) {
			$out[ 'restrict_message_' . $rule['id'] ] = $rule['message'] ?? '';
		}
		return array_filter( array_map( 'trim', $out ), 'strlen' );
	}

	/**
	 * Register the texts for translation in Polylang (Strings translations) and WPML (String Translation).
	 */
	public static function register_strings() {
		$strings = self::strings();
		if ( function_exists( 'pll_register_string' ) ) {
			foreach ( $strings as $name => $value ) {
				pll_register_string( $name, $value, '5pixel COD for WooCommerce' );
			}
		}
		if ( has_action( 'wpml_register_single_string' ) ) {
			foreach ( $strings as $name => $value ) {
				do_action( 'wpml_register_single_string', '5pixel-cod-for-woocommerce', $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
			}
		}
	}

	/**
	 * Translated text (TranslatePress translates the output itself).
	 *
	 * @param string $name  String name.
	 * @param string $value Original value.
	 */
	public static function translate_string( $name, $value ) {
		if ( function_exists( 'pll__' ) ) {
			return (string) pll__( $value );
		}
		if ( has_filter( 'wpml_translate_single_string' ) ) {
			return (string) apply_filters( 'wpml_translate_single_string', $value, '5pixel-cod-for-woocommerce', $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the multi-currency or translation plugin.
		}
		return $value;
	}

	/* ------------------------------------------------------------------ */
	/* Product kinds                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Subscription item (WooCommerce Subscriptions, Stripe Subscriptions by 5pixel and others).
	 *
	 * @param array $line Context line.
	 */
	public static function is_subscription( array $line ) {
		$product = $line['product'];
		if ( class_exists( 'WC_Subscriptions_Product' ) && WC_Subscriptions_Product::is_subscription( $product ) ) {
			return true;
		}
		if ( class_exists( '\StripeSubs\Checkout\CartDetector' ) ) {
			if ( is_array( $line['item'] ) && \StripeSubs\Checkout\CartDetector::cart_item_is_subscription( $line['item'] ) ) {
				return true;
			}
			if ( $line['item'] instanceof WC_Order_Item_Product && \StripeSubs\Checkout\CartDetector::order_item_is_subscription( $line['item'] ) ) {
				return true;
			}
		}
		if ( false !== strpos( $product->get_type(), 'subscription' ) ) {
			return true;
		}
		return (bool) apply_filters( 'wdob_is_subscription', false, $line );
	}

	/**
	 * Booking item (LatePoint, WooCommerce Bookings, YITH Booking and similar).
	 *
	 * @param array $line Context line.
	 */
	public static function is_booking( array $line ) {
		$product = $line['product'];
		if ( in_array( $product->get_type(), array( 'booking', 'yith_booking', 'appointment', 'accommodation-booking' ), true ) ) {
			return true;
		}
		// LatePoint: booking data in the cart item, or the product sits in the "latepoint" category.
		if ( is_array( $line['item'] ) ) {
			foreach ( array_keys( $line['item'] ) as $key ) {
				if ( 0 === strpos( (string) $key, 'latepoint' ) ) {
					return true;
				}
			}
		} elseif ( $line['item'] instanceof WC_Order_Item_Product ) {
			foreach ( $line['item']->get_meta_data() as $meta ) {
				if ( false !== stripos( (string) $meta->key, 'latepoint' ) ) {
					return true;
				}
			}
		}
		$pid = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		if ( has_term( 'latepoint', 'product_cat', $pid ) ) {
			return true;
		}
		return (bool) apply_filters( 'wdob_is_booking', false, $line );
	}

	/**
	 * Gift voucher (WC LatePoint Vouchers by 5pixel, PW Gift Cards, YITH, WooCommerce Gift Cards).
	 *
	 * @param array $line Context line.
	 */
	public static function is_voucher( array $line ) {
		$product = $line['product'];
		$pid     = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		if ( function_exists( 'wclpv_is_voucher_product' ) && wclpv_is_voucher_product( $pid ) ) {
			return true;
		}
		if ( in_array( $product->get_type(), array( 'pw-gift-card', 'gift-card', 'giftcard' ), true ) ) {
			return true;
		}
		if ( 'yes' === get_post_meta( $pid, '_gift_card', true ) ) {
			return true;
		}
		return (bool) apply_filters( 'wdob_is_voucher', false, $line );
	}

	/* ------------------------------------------------------------------ */
	/* Vendors (Dokan, WCFM) and Woo Veľkoobchod groups                   */
	/* ------------------------------------------------------------------ */

	/**
	 * A marketplace plugin is active.
	 */
	public static function has_vendors() {
		return function_exists( 'dokan_get_vendor_by_product' ) || function_exists( 'wcfm_get_vendor_id_by_post' );
	}

	/**
	 * Vendor (user ID) of a product, 0 when none.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function vendor_id( WC_Product $product ) {
		$pid = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		if ( function_exists( 'dokan_get_vendor_by_product' ) ) {
			$vendor = dokan_get_vendor_by_product( $pid );
			if ( $vendor && method_exists( $vendor, 'get_id' ) ) {
				return (int) $vendor->get_id();
			}
		}
		if ( function_exists( 'wcfm_get_vendor_id_by_post' ) ) {
			return (int) wcfm_get_vendor_id_by_post( $pid );
		}
		return 0;
	}

	/**
	 * Wholesale groups of Woo Veľkoobchod (5pixel), id => name. Empty when inactive.
	 *
	 * @return array<string,string>
	 */
	public static function wvo_groups() {
		if ( ! class_exists( 'WVO_Customer' ) ) {
			return array();
		}
		$groups = class_exists( 'WVO_Groups' ) && method_exists( 'WVO_Groups', 'all' ) ? WVO_Groups::all() : get_option( 'wvo_groups', array() );
		$out    = array();
		foreach ( (array) $groups as $id => $group ) {
			$out[ (string) $id ] = is_array( $group ) && ! empty( $group['name'] ) ? (string) $group['name'] : (string) $id;
		}
		return $out;
	}

	/**
	 * Wholesale group of a user ('' = none).
	 *
	 * @param int $user_id User.
	 */
	public static function wvo_user_group( $user_id ) {
		if ( ! $user_id || ! class_exists( 'WVO_Customer' ) || ! method_exists( 'WVO_Customer', 'group_id' ) ) {
			return '';
		}
		// Only an approved wholesale customer has a group; a rejected or pending one keeps the meta.
		if ( method_exists( 'WVO_Customer', 'is_wholesale' ) && ! WVO_Customer::is_wholesale( (int) $user_id ) ) {
			return '';
		}
		return (string) WVO_Customer::group_id( (int) $user_id );
	}

	/**
	 * Whether the current visitor must not see prices (Woo Veľkoobchod or the filter wdob_prices_hidden).
	 * Then the plugin shows no fee amounts on the website.
	 *
	 * @return bool
	 */
	public static function prices_hidden() {
		$hidden = false;
		if ( class_exists( 'WVO_Rules' ) && method_exists( 'WVO_Rules', 'can_see_prices' ) && ! WVO_Rules::can_see_prices() ) {
			$hidden = true;
		}
		if ( ! $hidden && class_exists( 'WVO_Customer' ) && method_exists( 'WVO_Customer', 'hides_prices' ) && WVO_Customer::hides_prices( get_current_user_id() ) ) {
			$hidden = true;
		}
		return (bool) apply_filters( 'wdob_prices_hidden', $hidden );
	}
}
